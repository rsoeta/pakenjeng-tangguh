<?php

namespace App\Libraries;

use App\Models\Dtsen\DtsenKkModel;
use App\Traits\WilayahFilterTrait;

class NavBadgeService
{
    use WilayahFilterTrait;

    /**
     * Request-level memoization cache so sidebar, mobile tab bar, dashboard cards,
     * and layout_nav reuse the same counts within a single PHP request.
     *
     * @var array<string, array<string, int>>
     */
    private static array $requestCache = [];

    private const CACHE_TTL_SECONDS = 30;

    /**
     * @return array{submitted:int, usulan_bansos:int, dokumentasi_bansos:int, perlinsos:int}
     */
    public function getCounts(?array $sessionOverride = null, bool $forceRefresh = false): array
    {
        $empty = [
            'submitted'          => 0,
            'usulan_bansos'      => 0,
            'dokumentasi_bansos' => 0,
            'perlinsos'          => 0,
        ];

        $ctx = $sessionOverride ?? (session()->get() ?? []);

        $roleId       = (int) ($ctx['role_id'] ?? 0);
        $userId       = (int) ($ctx['id'] ?? $ctx['id_user'] ?? $ctx['user_id'] ?? 0);
        $userNik      = trim((string) ($ctx['nik'] ?? ''));
        $kodeDesa     = trim((string) ($ctx['kode_desa'] ?? ''));
        $wilayahTugas = trim((string) ($ctx['wilayah_tugas'] ?? ''));
        $level        = trim((string) ($ctx['level'] ?? ''));

        // Role tidak valid atau Petugas Sensus Ekonomi (role 6) tidak menampilkan badge
        if ($roleId <= 0 || $roleId === 6) {
            return $empty;
        }

        $db = \Config\Database::connect();

        // Lengkapi profil wilayah dari DB jika belum lengkap di session
        if ((($roleId >= 4 && $wilayahTugas === '') || $kodeDesa === '' || ($roleId === 4 && $userNik === '')) && $userId > 0) {
            try {
                $userRow = $db->table('dtks_users')
                    ->select('kode_desa, wilayah_tugas, level, nik')
                    ->where('id', $userId)
                    ->get()
                    ->getRowArray();

                if ($userRow) {
                    if ($kodeDesa === '') {
                        $kodeDesa = trim((string) ($userRow['kode_desa'] ?? ''));
                    }
                    if ($wilayahTugas === '') {
                        $wilayahTugas = trim((string) ($userRow['wilayah_tugas'] ?? ''));
                    }
                    if ($level === '') {
                        $level = trim((string) ($userRow['level'] ?? ''));
                    }
                    if ($userNik === '') {
                        $userNik = trim((string) ($userRow['nik'] ?? ''));
                    }
                }
            } catch (\Throwable $e) {
                log_message('error', '[NavBadgeService] Gagal melengkapi data user: ' . $e->getMessage());
            }
        }

        $cacheKey = 'nav_badges_v1_' . md5(implode('|', [$roleId, $userId, $userNik, $kodeDesa, $wilayahTugas, $level]));

        if (!$forceRefresh && isset(self::$requestCache[$cacheKey])) {
            return self::$requestCache[$cacheKey];
        }

        if (!$forceRefresh) {
            try {
                $cached = \Config\Services::cache()->get($cacheKey);
                if (is_array($cached)
                    && isset($cached['submitted'], $cached['usulan_bansos'], $cached['dokumentasi_bansos'], $cached['perlinsos'])) {
                    self::$requestCache[$cacheKey] = [
                        'submitted'          => (int) $cached['submitted'],
                        'usulan_bansos'      => (int) $cached['usulan_bansos'],
                        'dokumentasi_bansos' => (int) $cached['dokumentasi_bansos'],
                        'perlinsos'          => (int) $cached['perlinsos'],
                    ];
                    return self::$requestCache[$cacheKey];
                }
            } catch (\Throwable $e) {
                // Abaikan error cache agar tidak menghambat render halaman
            }
        }

        $counts = [
            'submitted'          => $this->countSubmittedAntre($db, $roleId, $kodeDesa, $wilayahTugas, $level),
            'usulan_bansos'      => $this->countUsulanBansosDraft($db, $roleId, $kodeDesa, $wilayahTugas, $level),
            'dokumentasi_bansos' => $this->countDokumentasiBansosMenunggu($db, $roleId, $kodeDesa, $wilayahTugas, $level),
            'perlinsos'          => $this->countPerlinsosBelumVerifikasi($db, $roleId, $kodeDesa, $userNik),
        ];

        self::$requestCache[$cacheKey] = $counts;

        try {
            \Config\Services::cache()->save($cacheKey, $counts, self::CACHE_TTL_SECONDS);
        } catch (\Throwable $e) {
            // Abaikan error cache
        }

        return $counts;
    }

    /**
     * 1. Submitted (data antre): payload lengkap, status draft/submitted, siks_sync_status null/''/'pending'
     */
    private function countSubmittedAntre($db, int $roleId, string $kodeDesa, string $wilayahTugas, string $level): int
    {
        try {
            $builder = $db->table('dtsen_usulan u')
                ->select('u.id, u.payload')
                ->join('dtsen_kk kk', 'kk.id_kk = u.dtsen_kk_id', 'left')
                ->join('dtsen_rt r', 'r.id_rt = kk.id_rt', 'left')
                ->whereIn('u.status', ['draft', 'submitted'])
                ->where('JSON_LENGTH(u.payload) >', 0)
                ->groupStart()
                    ->where('kk.deleted_at', null)
                    ->orWhere('kk.deleted_at', '0000-00-00 00:00:00')
                    ->orWhere('u.dtsen_kk_id', null)
                ->groupEnd();

            if ($db->fieldExists('siks_sync_status', 'dtsen_usulan')) {
                $builder->groupStart()
                    ->where('u.siks_sync_status', null)
                    ->orWhere('u.siks_sync_status', '')
                    ->orWhere('u.siks_sync_status', 'pending')
                ->groupEnd();
            }

            if ($kodeDesa !== '') {
                $builder->where('r.kode_desa', $kodeDesa);
            }

            if ($roleId >= 4) {
                $map = self::parseWilayahTugasMap($wilayahTugas);
                if (!empty($map)) {
                    $builder->groupStart();
                    foreach ($map as $rw => $rtList) {
                        $rwVariants = self::getWilayahVariants($rw);
                        $builder->orGroupStart()->whereIn('r.rw', $rwVariants);
                        if (!empty($rtList)) {
                            $rtVariants = [];
                            foreach ($rtList as $rt) {
                                $rtVariants = array_merge($rtVariants, self::getWilayahVariants($rt));
                            }
                            if (!empty($rtVariants)) {
                                $builder->whereIn('r.rt', array_values(array_unique($rtVariants)));
                            }
                        }
                        $builder->groupEnd();
                    }
                    $builder->groupEnd();
                } elseif ($level !== '') {
                    $builder->whereIn('r.rw', self::getWilayahVariants($level));
                } else {
                    $builder->where('1 = 0', null, false);
                }
            }

            $rows = $builder->get()->getResultArray();
            if (empty($rows)) {
                return 0;
            }

            $kkModel = new DtsenKkModel();
            $total = 0;

            foreach ($rows as $row) {
                $payload = json_decode($row['payload'] ?? '{}', true) ?? [];
                if (is_array($payload) && $kkModel->isPayloadLengkap($payload)) {
                    $total++;
                }
            }

            return $total;
        } catch (\Throwable $e) {
            log_message('error', '[NavBadgeService::countSubmittedAntre] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 2. Usulan Bansos (data draft) — lintas bulan
     */
    private function countUsulanBansosDraft($db, int $roleId, string $kodeDesa, string $wilayahTugas, string $level): int
    {
        try {
            $builder = $db->table('dtsen_usulan_bansos ub')
                ->select('COUNT(DISTINCT ub.id) AS total')
                ->join('dtsen_kk kk', 'kk.id_kk = ub.id_kk AND kk.deleted_at IS NULL', 'left')
                ->join('dtsen_rt rt', 'rt.id_rt = kk.id_rt', 'left')
                ->where('ub.status', 'draft');

            $this->applyWilayahFilter($builder, [
                'kode_desa'     => $kodeDesa,
                'wilayah_tugas' => $wilayahTugas,
                'level'         => $level,
            ], $roleId);

            $row = $builder->get()->getRowArray();
            return (int) ($row['total'] ?? 0);
        } catch (\Throwable $e) {
            log_message('error', '[NavBadgeService::countUsulanBansosDraft] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 3. Dokumentasi Bansos (menunggu validasi): is_locked = 0 AND status_kelengkapan = 1
     */
    private function countDokumentasiBansosMenunggu($db, int $roleId, string $kodeDesa, string $wilayahTugas, string $level): int
    {
        try {
            $builder = $db->table('dtsen_bansos_kks b')
                ->select('COUNT(DISTINCT b.id) AS total')
                ->join('dtsen_art a', 'a.nik = b.nik_kpm', 'left')
                ->join('dtsen_kk k', 'k.id_kk = a.id_kk', 'left')
                ->join('dtsen_rt rt', 'rt.id_rt = k.id_rt', 'left')
                ->where('b.is_locked', 0)
                ->where('b.status_kelengkapan', 1);

            $this->applyWilayahFilter($builder, [
                'kode_desa'     => $kodeDesa,
                'wilayah_tugas' => $wilayahTugas,
                'level'         => $level,
            ], $roleId);

            $row = $builder->get()->getRowArray();
            return (int) ($row['total'] ?? 0);
        } catch (\Throwable $e) {
            log_message('error', '[NavBadgeService::countDokumentasiBansosMenunggu] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 4. Perlinsos (belum verifikasi): mengikuti logika Perlinsos::getData()
     */
    private function countPerlinsosBelumVerifikasi($db, int $roleId, string $kodeDesa, string $userNik): int
    {
        try {
            $builder = $db->table('dtsen_perlinsos p')
                ->select('COUNT(DISTINCT p.id) AS total')
                ->join('dtsen_art a', 'a.nik = p.nik', 'inner')
                ->join('dtsen_kk k', 'k.id_kk = a.id_kk', 'inner')
                ->join('dtsen_rt r', 'r.id_rt = k.id_rt', 'left')
                ->where('a.deleted_at IS NULL', null, false)
                ->where('k.deleted_at IS NULL', null, false)
                ->groupStart()
                    ->where('p.status !=', 'tersinkron')
                    ->orWhere('p.status IS NULL', null, false)
                ->groupEnd();

            if ($roleId === 4) {
                if ($userNik !== '') {
                    $builder->where('p.created_by', $userNik);
                } else {
                    $builder->where('1 = 0', null, false);
                }
            } else {
                if ($kodeDesa !== '') {
                    $builder->where('r.kode_desa', $kodeDesa);
                }
            }

            $row = $builder->get()->getRowArray();
            return (int) ($row['total'] ?? 0);
        } catch (\Throwable $e) {
            log_message('error', '[NavBadgeService::countPerlinsosBelumVerifikasi] ' . $e->getMessage());
            return 0;
        }
    }
}
