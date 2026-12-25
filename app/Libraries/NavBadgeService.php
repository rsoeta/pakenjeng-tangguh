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
     * @return array{submitted:int, usulan_bansos:int, dokumentasi_bansos:int, perlinsos:int, tanda_terima_honor:int}
     */
    public function getCounts(?array $sessionOverride = null, bool $forceRefresh = false): array
    {
        $empty = [
            'submitted'          => 0,
            'usulan_bansos'      => 0,
            'dokumentasi_bansos' => 0,
            'perlinsos'          => 0,
            'tanda_terima_honor' => 0,
        ];

        $ctx = $sessionOverride ?? (session()->get() ?? []);

        $roleId       = (int) ($ctx['role_id'] ?? 0);
        $userId       = (int) ($ctx['id'] ?? $ctx['id_user'] ?? $ctx['user_id'] ?? 0);
        $userNik      = trim((string) ($ctx['nik'] ?? ''));
        $userEmail    = strtolower(trim((string) ($ctx['email'] ?? '')));
        $kodeDesa     = trim((string) ($ctx['kode_desa'] ?? ''));
        $wilayahTugas = trim((string) ($ctx['wilayah_tugas'] ?? ''));
        $level        = trim((string) ($ctx['level'] ?? ''));

        // Role tidak valid atau Petugas Sensus Ekonomi (role 6) tidak menampilkan badge
        if ($roleId <= 0 || $roleId === 6) {
            return $empty;
        }

        $db = \Config\Database::connect();

        // Lengkapi profil wilayah dari DB jika belum lengkap di session
        if ((($roleId >= 4 && $wilayahTugas === '') || $kodeDesa === '' || ($roleId === 4 && ($userNik === '' || $userEmail === ''))) && $userId > 0) {
            try {
                $userRow = $db->table('dtks_users')
                    ->select('kode_desa, wilayah_tugas, level, nik, email')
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
                    if ($userEmail === '') {
                        $userEmail = strtolower(trim((string) ($userRow['email'] ?? '')));
                    }
                }
            } catch (\Throwable $e) {
                log_message('error', '[NavBadgeService] Gagal melengkapi data user: ' . $e->getMessage());
            }
        }

        $cacheKey = 'nav_badges_v2_' . md5(implode('|', [$roleId, $userId, $userNik, $userEmail, $kodeDesa, $wilayahTugas, $level]));

        if (!$forceRefresh && isset(self::$requestCache[$cacheKey])) {
            return self::$requestCache[$cacheKey];
        }

        if (!$forceRefresh) {
            try {
                $cached = \Config\Services::cache()->get($cacheKey);
                if (is_array($cached)
                    && isset($cached['submitted'], $cached['usulan_bansos'], $cached['dokumentasi_bansos'], $cached['perlinsos'], $cached['tanda_terima_honor'])) {
                    self::$requestCache[$cacheKey] = [
                        'submitted'          => (int) $cached['submitted'],
                        'usulan_bansos'      => (int) $cached['usulan_bansos'],
                        'dokumentasi_bansos' => (int) $cached['dokumentasi_bansos'],
                        'perlinsos'          => (int) $cached['perlinsos'],
                        'tanda_terima_honor' => (int) $cached['tanda_terima_honor'],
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
            'tanda_terima_honor' => $this->countTandaTerimaHonor($db, $roleId, $userId, $kodeDesa, $userNik, $userEmail),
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

    /**
     * Buat variasi format kode desa (asli, hanya angka, dan berformat titik XX.XX.XX.XXXX)
     *
     * @return list<string>
     */
    private function getKodeDesaVariants(string $kodeDesa): array
    {
        $raw = trim($kodeDesa);
        if ($raw === '') {
            return [];
        }

        $variants = [$raw];
        $digits = preg_replace('/[^0-9]/', '', $raw);
        if ($digits !== '') {
            $variants[] = $digits;
            if (strlen($digits) === 10) {
                $variants[] = substr($digits, 0, 2) . '.' . substr($digits, 2, 2) . '.' . substr($digits, 4, 2) . '.' . substr($digits, 6, 4);
            }
        }

        return array_values(array_unique($variants));
    }

    /**
     * 5. Tanda Terima Honor (periode dibuka):
     *    - Admin/Perangkat Desa (role_id <= 3): penerima berhak yang sudah TTD & belum disalurkan
     *    - Petugas Entri (role_id === 4): periode dibuka yang belum di-TTD oleh user login
     */
    private function countTandaTerimaHonor($db, int $roleId, int $userId, string $kodeDesa, string $userNik, string $userEmail): int
    {
        if ($roleId <= 0 || $roleId > 4) {
            return 0;
        }

        try {
            $builder = $db->table('dtsen_honor_penerima p')
                ->select('COUNT(DISTINCT p.id) AS total')
                ->join('dtsen_honor_periode pr', 'pr.id = p.periode_id', 'inner')
                ->where('pr.status', 'dibuka')
                ->where('p.is_berhak', 1);

            if ($roleId <= 3) {
                $builder->where('p.status_ttd', 1)
                    ->where('p.status_distribusi', 0);

                if ($roleId > 2 && $kodeDesa !== '') {
                    $builder->whereIn('pr.kode_desa', $this->getKodeDesaVariants($kodeDesa));
                }
            } else {
                if ($userId <= 0 && $userNik === '' && $userEmail === '') {
                    return 0;
                }

                $builder->where('p.status_ttd', 0);

                if ($kodeDesa !== '') {
                    $builder->whereIn('pr.kode_desa', $this->getKodeDesaVariants($kodeDesa));
                }

                $builder->groupStart();
                $hasCond = false;
                if ($userId > 0) {
                    $builder->where('p.user_id', $userId);
                    $hasCond = true;
                }
                if ($userNik !== '' || $userEmail !== '') {
                    if ($hasCond) {
                        $builder->orGroupStart();
                    } else {
                        $builder->groupStart();
                    }
                    $builder->where('p.user_id IS NULL', null, false)
                        ->groupStart();
                    $hasSub = false;
                    if ($userNik !== '') {
                        $builder->where('p.nik', $userNik);
                        $hasSub = true;
                    }
                    if ($userEmail !== '') {
                        if ($hasSub) {
                            $builder->orWhere('LOWER(p.email)', $userEmail);
                        } else {
                            $builder->where('LOWER(p.email)', $userEmail);
                        }
                    }
                    $builder->groupEnd()
                        ->groupEnd();
                }
                $builder->groupEnd();
            }

            $row = $builder->get()->getRowArray();
            return (int) ($row['total'] ?? 0);
        } catch (\Throwable $e) {
            log_message('error', '[NavBadgeService::countTandaTerimaHonor] ' . $e->getMessage());
            return 0;
        }
    }
}
