<?php

namespace App\Controllers\Dtsen;

use App\Controllers\BaseController;
use App\Models\Dtks\AuthModel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class TandaTerimaHonor extends BaseController
{
    protected $db;
    protected $authModel;

    protected const BULAN_FIELDS = [
        'jan' => 'Januari',
        'feb' => 'Februari',
        'mar' => 'Maret',
        'apr' => 'April',
        'mei' => 'Mei',
        'jun' => 'Juni',
        'jul' => 'Juli',
        'ags' => 'Agustus',
        'sep' => 'September',
        'okt' => 'Oktober',
        'nov' => 'November',
        'des' => 'Desember',
    ];

    protected const ALLOWED_METODE = [
        'Transfer Bank',
        'E-Wallet',
        'Tunai / Cash',
    ];

    public function __construct()
    {
        $this->db = \Config\Database::connect();
        $this->authModel = new AuthModel();
    }

    /**
     * Ambil konteks user yang sedang login
     */
    protected function getUserContext(): array
    {
        $session = session();
        $u = [];
        try {
            $u = $this->authModel->getUserId() ?: [];
        } catch (\Throwable $e) {
            $u = [];
        }

        $userId = (int)($u['id_user'] ?? $u['id'] ?? $session->get('id') ?? $session->get('id_user') ?? $session->get('user_id') ?? 0);
        $roleId = (int)($session->get('role_id') ?? $u['role_id'] ?? 99);
        $kodeDesa = trim((string)($session->get('kode_desa') ?? $u['kode_desa'] ?? ''));

        // Normalisasi kode desa jika format tanpa titik (3205332006 -> 32.05.33.2006)
        if (strlen($kodeDesa) === 10 && strpos($kodeDesa, '.') === false) {
            $kodeDesa = substr($kodeDesa, 0, 2) . '.' . substr($kodeDesa, 2, 2) . '.' . substr($kodeDesa, 4, 2) . '.' . substr($kodeDesa, 6, 4);
        }

        return [
            'user_id'   => $userId,
            'role_id'   => $roleId,
            'kode_desa' => $kodeDesa,
            'fullname'  => trim((string)($u['fullname'] ?? $session->get('fullname') ?? '')),
            'email'     => strtolower(trim((string)($u['email'] ?? $session->get('email') ?? ''))),
            'nik'       => trim((string)($u['nik'] ?? $session->get('nik') ?? '')),
        ];
    }

    /**
     * Guard khusus Admin/Perangkat Desa (role_id <= 3)
     */
    protected function assertAdmin(array $ctx)
    {
        if ($ctx['role_id'] > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => false,
                'message' => 'Akses ditolak! Fitur ini hanya untuk Admin/Perangkat Desa.'
            ]);
        }
        return null;
    }

    /**
     * Guard akses ke periode tertentu (mencegah lintas desa kecuali superadmin)
     */
    protected function getPeriodeIfAllowed(int $periodeId, array $ctx): ?array
    {
        $periode = $this->db->table('dtsen_honor_periode')
            ->where('id', $periodeId)
            ->get()
            ->getRowArray();

        if (!$periode) {
            return null;
        }

        if ($ctx['role_id'] > 2 && !empty($ctx['kode_desa']) && !empty($periode['kode_desa'])) {
            if ($this->normalizeKodeDesa($periode['kode_desa']) !== $this->normalizeKodeDesa($ctx['kode_desa'])) {
                return null;
            }
        }

        return $periode;
    }

    protected function normalizeKodeDesa(?string $kode): string
    {
        $k = preg_replace('/[^0-9]/', '', (string)$kode);
        if (strlen($k) === 10) {
            return substr($k, 0, 2) . '.' . substr($k, 2, 2) . '.' . substr($k, 4, 2) . '.' . substr($k, 6, 4);
        }
        return trim((string)$kode);
    }

    /**
     * Pastikan direktori upload tersedia
     */
    protected function ensureUploadDirs(): array
    {
        $ttdDir = FCPATH . 'uploads/honor/ttd/';
        $buktiDir = FCPATH . 'uploads/honor/bukti/';

        if (!is_dir($ttdDir)) {
            mkdir($ttdDir, 0755, true);
        }
        if (!is_dir($buktiDir)) {
            mkdir($buktiDir, 0755, true);
        }

        return [
            'ttd'   => $ttdDir,
            'bukti' => $buktiDir,
        ];
    }

    /**
     * Cari baris penerima honor milik user yang login pada suatu periode.
     * Jika user_id masih NULL namun NIK/Email cocok, otomatis ikat ke user_id.
     */
    protected function findMyRecipientRow(int $periodeId, array $ctx): ?array
    {
        if ($ctx['user_id'] <= 0) {
            return null;
        }

        $row = $this->db->table('dtsen_honor_penerima')
            ->where('periode_id', $periodeId)
            ->where('user_id', $ctx['user_id'])
            ->where('is_berhak', 1)
            ->get()
            ->getRowArray();

        if ($row) {
            return $row;
        }

        // Fallback: cari baris yang user_id-nya belum tertaut namun NIK / Email cocok
        if (!empty($ctx['nik']) || !empty($ctx['email'])) {
            $b = $this->db->table('dtsen_honor_penerima')
                ->where('periode_id', $periodeId)
                ->where('user_id', null)
                ->where('is_berhak', 1)
                ->groupStart();

            $hasCond = false;
            if (!empty($ctx['nik'])) {
                $b->where('nik', $ctx['nik']);
                $hasCond = true;
            }
            if (!empty($ctx['email'])) {
                if ($hasCond) {
                    $b->orWhere('LOWER(email)', $ctx['email']);
                } else {
                    $b->where('LOWER(email)', $ctx['email']);
                }
            }
            $b->groupEnd();

            $fallback = $b->get()->getRowArray();
            if ($fallback) {
                $this->db->table('dtsen_honor_penerima')
                    ->where('id', $fallback['id'])
                    ->update([
                        'user_id'    => $ctx['user_id'],
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                $fallback['user_id'] = $ctx['user_id'];
                return $fallback;
            }
        }

        return null;
    }

    /**
     * Ambil profil rekening terakhir milik user untuk auto-fill (selain Tunai / Cash)
     */
    protected function getLastPaymentProfile(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = $this->db->table('dtsen_honor_penerima')
            ->select('metode_pembayaran, nama_bank, no_rekening, atas_nama')
            ->where('user_id', $userId)
            ->whereIn('metode_pembayaran', ['Transfer Bank', 'E-Wallet'])
            ->where('no_rekening IS NOT NULL', null, false)
            ->where('no_rekening !=', '')
            ->orderBy('waktu_submit', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Ambil kode desa default untuk Admin/Superadmin jika session kode_desa kosong
     */
    protected function resolveDefaultKodeDesa(array $ctx): string
    {
        if (!empty($ctx['kode_desa'])) {
            return $ctx['kode_desa'];
        }
        return '32.05.33.2006';
    }

    /**
     * Format angka nominal dari sel Excel
     */
    protected function parseNumericCell($val): int
    {
        if ($val === null || $val === '' || $val === '-') {
            return 0;
        }
        if (is_int($val) || is_float($val)) {
            return (int)round($val);
        }
        $str = trim((string)$val);
        if ($str === '' || $str === '-') {
            return 0;
        }
        // Hilangkan simbol mata uang, spasi unicode, dll.
        $str = preg_replace('/[^\d.,-]/', '', $str);
        if ($str === '' || $str === '-') {
            return 0;
        }
        // Jika format 12,250.00 atau 12.250,00
        if (strpos($str, ',') !== false && strpos($str, '.') !== false) {
            if (strrpos($str, '.') > strrpos($str, ',')) {
                $str = str_replace(',', '', $str);
            } else {
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            }
        } elseif (strpos($str, ',') !== false) {
            $parts = explode(',', $str);
            if (count($parts) === 2 && strlen($parts[1]) === 2) {
                $str = $parts[0] . '.' . $parts[1];
            } else {
                $str = str_replace(',', '', $str);
            }
        } elseif (strpos($str, '.') !== false) {
            $parts = explode('.', $str);
            if (count($parts) > 2 || (count($parts) === 2 && strlen($parts[1]) === 3)) {
                $str = str_replace('.', '', $str);
            }
        }
        return (int)round((float)$str);
    }

    /**
     * Pastikan baris nominal tersedia untuk setiap pasangan komponen & penerima pada periode
     */
    protected function ensureNominalRows(int $periodeId, int $penerimaId): void
    {
        $komponens = $this->db->table('dtsen_honor_komponen')
            ->select('id')
            ->where('periode_id', $periodeId)
            ->get()
            ->getResultArray();

        foreach ($komponens as $k) {
            $exists = $this->db->table('dtsen_honor_nominal')
                ->where('komponen_id', $k['id'])
                ->where('penerima_id', $penerimaId)
                ->countAllResults();

            if ($exists === 0) {
                $this->db->table('dtsen_honor_nominal')->insert([
                    'periode_id'  => $periodeId,
                    'komponen_id' => $k['id'],
                    'penerima_id' => $penerimaId,
                    'jumlah'      => 0,
                ]);
            }
        }
    }

    /**
     * Bangun struktur data honor pribadi milik user yang login
     */
    protected function buildMyHonorPayload(array $ctx): array
    {
        $periodeBuilder = $this->db->table('dtsen_honor_periode');
        if ($ctx['role_id'] > 2 && !empty($ctx['kode_desa'])) {
            $periodeBuilder->where('kode_desa', $ctx['kode_desa']);
        }
        $periodes = $periodeBuilder
            ->whereIn('status', ['dibuka', 'ditutup'])
            ->orderBy('tahun_anggaran', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        $myItems = [];
        $bulanLabels = self::BULAN_FIELDS;

        foreach ($periodes as $p) {
            $rec = $this->findMyRecipientRow((int)$p['id'], $ctx);
            if (!$rec) {
                continue;
            }

            $komponens = $this->db->table('dtsen_honor_komponen')
                ->where('periode_id', $p['id'])
                ->orderBy('urutan', 'ASC')
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            $nomRows = $this->db->table('dtsen_honor_nominal')
                ->where('periode_id', $p['id'])
                ->where('penerima_id', $rec['id'])
                ->get()
                ->getResultArray();

            $nomByKomp = [];
            foreach ($nomRows as $nr) {
                $nomByKomp[(int)$nr['komponen_id']] = $nr;
            }

            $rincianKomponen = [];
            $totalDiterima = 0;

            foreach ($komponens as $k) {
                $nr = $nomByKomp[(int)$k['id']] ?? [];
                $subtotal = 0;
                $bulanAktif = [];
                foreach ($bulanLabels as $col => $namaBulan) {
                    $val = (int)($nr[$col] ?? 0);
                    $subtotal += $val;
                    if ($val > 0) {
                        $bulanAktif[] = [
                            'key'   => $col,
                            'bulan' => $namaBulan,
                            'nilai' => $val,
                        ];
                    }
                }
                $totalDiterima += $subtotal;
                $rincianKomponen[] = [
                    'komponen_id'   => (int)$k['id'],
                    'nama_komponen' => $k['nama_komponen'],
                    'bulan_aktif'   => $bulanAktif,
                    'subtotal'      => $subtotal,
                ];
            }

            $myItems[] = [
                'periode'            => $p,
                'penerima'           => [
                    'id'                 => (int)$rec['id'],
                    'no_urut'            => (int)$rec['no_urut'],
                    'nama_petugas'       => $rec['nama_petugas'],
                    'jabatan'            => $rec['jabatan'],
                    'email'              => $rec['email'],
                    'nik'                => $rec['nik'],
                    'status_ttd'         => (int)$rec['status_ttd'],
                    'metode_pembayaran'  => $rec['metode_pembayaran'],
                    'nama_bank'          => $rec['nama_bank'],
                    'no_rekening'        => $rec['no_rekening'],
                    'atas_nama'          => $rec['atas_nama'],
                    'ttd_url'            => !empty($rec['ttd_file']) ? base_url('uploads/honor/ttd/' . $rec['ttd_file']) : null,
                    'waktu_submit'       => $rec['waktu_submit'],
                    'status_distribusi'  => (int)$rec['status_distribusi'],
                    'bukti_url'          => !empty($rec['bukti_distribusi']) ? base_url('uploads/honor/bukti/' . $rec['bukti_distribusi']) : null,
                    'bukti_ext'          => !empty($rec['bukti_distribusi']) ? strtolower(pathinfo($rec['bukti_distribusi'], PATHINFO_EXTENSION)) : null,
                    'catatan_distribusi' => $rec['catatan_distribusi'],
                    'waktu_distribusi'   => $rec['waktu_distribusi'],
                ],
                'rincian_komponen'   => $rincianKomponen,
                'total_diterima'     => $totalDiterima,
                'is_multi_peran'     => count($rincianKomponen) > 1,
            ];
        }

        return [
            'items'        => $myItems,
            'last_profile' => $this->getLastPaymentProfile($ctx['user_id']),
        ];
    }

    /**
     * Halaman Utama Modul Tanda Terima Honor
     */
    public function index()
    {
        $ctx = $this->getUserContext();
        if ($ctx['role_id'] > 4) {
            return redirect()->to(base_url('lockscreen'));
        }

        $isAdmin = ($ctx['role_id'] <= 3);

        $periodes = [];
        if ($isAdmin) {
            $pb = $this->db->table('dtsen_honor_periode');
            if ($ctx['role_id'] > 2 && !empty($ctx['kode_desa'])) {
                $pb->where('kode_desa', $ctx['kode_desa']);
            }
            $periodes = $pb->orderBy('tahun_anggaran', 'DESC')
                ->orderBy('id', 'DESC')
                ->get()
                ->getResultArray();
        }

        $myHonor = $this->buildMyHonorPayload($ctx);

        // Nama desa untuk default judul
        $kodeDesaDefault = $this->resolveDefaultKodeDesa($ctx);
        $vilRow = $this->db->table('tb_villages')->select('name')->where('id', $kodeDesaDefault)->get()->getRowArray();
        $namaDesa = $vilRow['name'] ?? 'PASIRLANGU';

        return view('dtsen/honor/v_honor_index', [
            'title'            => 'Tanda Terima Honor',
            'user'             => session()->get(),
            'user_ctx'         => $ctx,
            'is_admin'         => $isAdmin,
            'nama_desa'        => $namaDesa,
            'periodes'         => $periodes,
            'my_honor_items'   => $myHonor['items'],
            'last_profile'     => $myHonor['last_profile'],
            'has_my_honor'     => !empty($myHonor['items']),
            'bulan_labels'     => self::BULAN_FIELDS,
        ]);
    }

    /**
     * Ambil data honor milik user yang login (AJAX GET)
     */
    public function getMyHonorData()
    {
        $ctx = $this->getUserContext();
        if ($ctx['role_id'] > 4) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak.']);
        }

        $payload = $this->buildMyHonorPayload($ctx);
        return $this->response->setJSON([
            'status' => true,
            'data'   => $payload,
        ]);
    }

    /**
     * Simpan (Buat / Edit) Periode Honor (Admin <= 3)
     */
    public function savePeriode()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $id = (int)($this->request->getPost('id') ?? 0);
        $namaPeriode = trim((string)$this->request->getPost('nama_periode'));
        $tahunAnggaran = (int)($this->request->getPost('tahun_anggaran') ?? date('Y'));
        $status = trim((string)($this->request->getPost('status') ?? 'dibuka'));

        if ($namaPeriode === '') {
            return $this->response->setJSON(['status' => false, 'message' => 'Nama periode wajib diisi.']);
        }
        if (!in_array($status, ['draft', 'dibuka', 'ditutup'], true)) {
            $status = 'dibuka';
        }

        $data = [
            'nama_periode'          => $namaPeriode,
            'judul_form'            => trim((string)$this->request->getPost('judul_form')) ?: 'FORM PENYALURAN OPERASIONAL BAGI PETUGAS PENTRI',
            'tahun_anggaran'        => $tahunAnggaran > 2000 ? $tahunAnggaran : (int)date('Y'),
            'bidang'                => trim((string)$this->request->getPost('bidang')),
            'sub_bidang'            => trim((string)$this->request->getPost('sub_bidang')),
            'kegiatan'              => trim((string)$this->request->getPost('kegiatan')),
            'waktu_pelaksanaan'     => trim((string)$this->request->getPost('waktu_pelaksanaan')),
            'output_keluaran'       => trim((string)$this->request->getPost('output_keluaran')),
            'tempat_tanggal_cetak'  => trim((string)$this->request->getPost('tempat_tanggal_cetak')),
            'ttd_kades_jabatan'     => trim((string)$this->request->getPost('ttd_kades_jabatan')) ?: 'Kepala Desa/PKPKD',
            'ttd_kades_nama'        => trim((string)$this->request->getPost('ttd_kades_nama')),
            'ttd_ppkd_jabatan'      => trim((string)$this->request->getPost('ttd_ppkd_jabatan')) ?: 'PPKD-Pasirlangu',
            'ttd_ppkd_nama'         => trim((string)$this->request->getPost('ttd_ppkd_nama')),
            'ttd_kaur_jabatan'      => trim((string)$this->request->getPost('ttd_kaur_jabatan')) ?: 'Kaur Keuangan',
            'ttd_kaur_nama'         => trim((string)$this->request->getPost('ttd_kaur_nama')),
            'ttd_pelaksana_jabatan' => trim((string)$this->request->getPost('ttd_pelaksana_jabatan')) ?: 'Kasi Kesejahteraan',
            'ttd_pelaksana_nama'    => trim((string)$this->request->getPost('ttd_pelaksana_nama')),
            'status'                => $status,
            'updated_at'            => date('Y-m-d H:i:s'),
        ];

        if ($id > 0) {
            $existing = $this->getPeriodeIfAllowed($id, $ctx);
            if (!$existing) {
                return $this->response->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan atau di luar wilayah Anda.']);
            }
            $this->db->table('dtsen_honor_periode')->where('id', $id)->update($data);
            return $this->response->setJSON([
                'status'     => true,
                'message'    => 'Periode honor berhasil diperbarui.',
                'periode_id' => $id,
            ]);
        }

        $data['kode_desa'] = $this->resolveDefaultKodeDesa($ctx);
        $data['created_by'] = $ctx['user_id'];
        $data['created_at'] = date('Y-m-d H:i:s');

        $this->db->table('dtsen_honor_periode')->insert($data);
        $newId = (int)$this->db->insertID();

        // Otomatis buat 2 komponen default sesuai format FORM 900 KEU
        $now = date('Y-m-d H:i:s');
        $this->db->table('dtsen_honor_komponen')->insertBatch([
            [
                'periode_id'    => $newId,
                'nama_komponen' => 'Operasional Petugas Pentri',
                'urutan'        => 1,
                'created_at'    => $now,
            ],
            [
                'periode_id'    => $newId,
                'nama_komponen' => 'Operasional Pulsa/Kuota Petugas Pentri',
                'urutan'        => 2,
                'created_at'    => $now,
            ],
        ]);

        return $this->response->setJSON([
            'status'     => true,
            'message'    => 'Periode honor baru berhasil dibuat lengkap dengan 2 komponen default.',
            'periode_id' => $newId,
        ]);
    }

    /**
     * Hapus Periode Honor beserta seluruh data & file terkait (Admin <= 3)
     */
    public function deletePeriode()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $id = (int)($this->request->getPost('id') ?? 0);
        $periode = $this->getPeriodeIfAllowed($id, $ctx);
        if (!$periode) {
            return $this->response->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan.']);
        }

        $dirs = $this->ensureUploadDirs();
        $penerimaRows = $this->db->table('dtsen_honor_penerima')
            ->select('ttd_file, bukti_distribusi')
            ->where('periode_id', $id)
            ->get()
            ->getResultArray();

        foreach ($penerimaRows as $r) {
            if (!empty($r['ttd_file']) && is_file($dirs['ttd'] . $r['ttd_file'])) {
                @unlink($dirs['ttd'] . $r['ttd_file']);
            }
            if (!empty($r['bukti_distribusi']) && is_file($dirs['bukti'] . $r['bukti_distribusi'])) {
                @unlink($dirs['bukti'] . $r['bukti_distribusi']);
            }
        }

        $this->db->table('dtsen_honor_nominal')->where('periode_id', $id)->delete();
        $this->db->table('dtsen_honor_penerima')->where('periode_id', $id)->delete();
        $this->db->table('dtsen_honor_komponen')->where('periode_id', $id)->delete();
        $this->db->table('dtsen_honor_periode')->where('id', $id)->delete();

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Periode honor beserta seluruh data turunannya berhasil dihapus.',
        ]);
    }

    /**
     * Ubah Status Periode (draft / dibuka / ditutup)
     */
    public function updateStatusPeriode()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $id = (int)($this->request->getPost('id') ?? 0);
        $status = trim((string)$this->request->getPost('status'));
        if (!in_array($status, ['draft', 'dibuka', 'ditutup'], true)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Status tidak valid.']);
        }

        $periode = $this->getPeriodeIfAllowed($id, $ctx);
        if (!$periode) {
            return $this->response->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan.']);
        }

        $this->db->table('dtsen_honor_periode')->where('id', $id)->update([
            'status'     => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Status periode diubah menjadi ' . strtoupper($status) . '.',
        ]);
    }

    /**
     * Tambah atau Edit Komponen Honor pada suatu periode
     */
    public function saveKomponen()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $id = (int)($this->request->getPost('id') ?? 0);
        $periodeId = (int)($this->request->getPost('periode_id') ?? 0);
        $nama = trim((string)$this->request->getPost('nama_komponen'));

        if ($nama === '') {
            return $this->response->setJSON(['status' => false, 'message' => 'Nama komponen tidak boleh kosong.']);
        }

        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return $this->response->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan.']);
        }

        if ($id > 0) {
            $urutan = (int)($this->request->getPost('urutan') ?? 1);
            $this->db->table('dtsen_honor_komponen')
                ->where('id', $id)
                ->where('periode_id', $periodeId)
                ->update([
                    'nama_komponen' => $nama,
                    'urutan'        => $urutan > 0 ? $urutan : 1,
                ]);
            return $this->response->setJSON(['status' => true, 'message' => 'Komponen berhasil diperbarui.']);
        }

        $maxRow = $this->db->table('dtsen_honor_komponen')
            ->selectMax('urutan', 'max_u')
            ->where('periode_id', $periodeId)
            ->get()
            ->getRowArray();
        $nextUrutan = ((int)($maxRow['max_u'] ?? 0)) + 1;

        $this->db->table('dtsen_honor_komponen')->insert([
            'periode_id'    => $periodeId,
            'nama_komponen' => $nama,
            'urutan'        => $nextUrutan,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
        $kompId = (int)$this->db->insertID();

        // Buat baris nominal 0 untuk seluruh penerima di periode tersebut
        $penerimaList = $this->db->table('dtsen_honor_penerima')
            ->select('id')
            ->where('periode_id', $periodeId)
            ->get()
            ->getResultArray();
        $batch = [];
        foreach ($penerimaList as $p) {
            $batch[] = [
                'periode_id'  => $periodeId,
                'komponen_id' => $kompId,
                'penerima_id' => (int)$p['id'],
                'jumlah'      => 0,
            ];
        }
        if (!empty($batch)) {
            $this->db->table('dtsen_honor_nominal')->insertBatch($batch);
        }

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Komponen baru berhasil ditambahkan.',
        ]);
    }

    /**
     * Hapus Komponen Honor
     */
    public function deleteKomponen()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $id = (int)($this->request->getPost('id') ?? 0);
        $periodeId = (int)($this->request->getPost('periode_id') ?? 0);

        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return $this->response->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan.']);
        }

        $countKomp = $this->db->table('dtsen_honor_komponen')->where('periode_id', $periodeId)->countAllResults();
        if ($countKomp <= 1) {
            return $this->response->setJSON(['status' => false, 'message' => 'Minimal harus ada 1 komponen honor pada setiap periode.']);
        }

        $this->db->table('dtsen_honor_nominal')->where('komponen_id', $id)->where('periode_id', $periodeId)->delete();
        $this->db->table('dtsen_honor_komponen')->where('id', $id)->where('periode_id', $periodeId)->delete();

        return $this->response->setJSON(['status' => true, 'message' => 'Komponen honor berhasil dihapus.']);
    }

    /**
     * Data monitoring penerima, nominal, komponen, dan KPI untuk Admin (AJAX GET)
     */
    public function getPenerimaList($periodeId)
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $periodeId = (int)$periodeId;
        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return $this->response->setStatusCode(404)->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan.']);
        }

        $komponens = $this->db->table('dtsen_honor_komponen')
            ->where('periode_id', $periodeId)
            ->orderBy('urutan', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $penerimaRows = $this->db->table('dtsen_honor_penerima p')
            ->select('p.*, u.fullname as user_fullname, u.role_id as user_role_id, u.email as user_email, u.nik as user_nik, d.fullname as distributor_nama')
            ->join('dtks_users u', 'u.id = p.user_id', 'left')
            ->join('dtks_users d', 'd.id = p.didistribusikan_oleh', 'left')
            ->where('p.periode_id', $periodeId)
            ->where('p.is_berhak', 1)
            ->orderBy('p.no_urut', 'ASC')
            ->orderBy('p.id', 'ASC')
            ->get()
            ->getResultArray();

        $nominalRows = $this->db->table('dtsen_honor_nominal')
            ->where('periode_id', $periodeId)
            ->get()
            ->getResultArray();

        $nomMap = [];
        foreach ($nominalRows as $nr) {
            $nomMap[(int)$nr['penerima_id']][(int)$nr['komponen_id']] = $nr;
        }

        $totalPenerima = count($penerimaRows);
        $totalTtd = 0;
        $totalDistribusi = 0;
        $totalTransferEwallet = 0;
        $totalTunai = 0;
        $totalAnggaran = 0;

        $items = [];
        foreach ($penerimaRows as $p) {
            $pid = (int)$p['id'];
            $pTotal = 0;
            $kompData = [];

            foreach ($komponens as $k) {
                $kid = (int)$k['id'];
                $nr = $nomMap[$pid][$kid] ?? [];
                $months = [];
                $subtotal = 0;
                foreach (array_keys(self::BULAN_FIELDS) as $mKey) {
                    $v = (int)($nr[$mKey] ?? 0);
                    $months[$mKey] = $v;
                    $subtotal += $v;
                }
                $pTotal += $subtotal;
                $kompData[] = [
                    'komponen_id'   => $kid,
                    'nama_komponen' => $k['nama_komponen'],
                    'months'        => $months,
                    'subtotal'      => $subtotal,
                ];
            }

            $totalAnggaran += $pTotal;
            if ((int)$p['status_ttd'] === 1) {
                $totalTtd++;
            }
            if ((int)$p['status_distribusi'] === 1) {
                $totalDistribusi++;
                if ($p['metode_pembayaran'] === 'Tunai / Cash') {
                    $totalTunai++;
                } else {
                    $totalTransferEwallet++;
                }
            }

            $items[] = [
                'id'                 => $pid,
                'user_id'            => $p['user_id'] ? (int)$p['user_id'] : null,
                'user_role_id'       => $p['user_role_id'] ? (int)$p['user_role_id'] : null,
                'no_urut'            => (int)$p['no_urut'],
                'nama_petugas'       => $p['nama_petugas'],
                'jabatan'            => $p['jabatan'],
                'email'              => $p['email'] ?: ($p['user_email'] ?? ''),
                'nik'                => $p['nik'] ?: ($p['user_nik'] ?? ''),
                'is_linked_user'     => !empty($p['user_id']),
                'status_ttd'         => (int)$p['status_ttd'],
                'metode_pembayaran'  => $p['metode_pembayaran'],
                'nama_bank'          => $p['nama_bank'],
                'no_rekening'        => $p['no_rekening'],
                'atas_nama'          => $p['atas_nama'],
                'ttd_url'            => !empty($p['ttd_file']) ? base_url('uploads/honor/ttd/' . $p['ttd_file']) : null,
                'waktu_submit'       => $p['waktu_submit'],
                'status_distribusi'  => (int)$p['status_distribusi'],
                'bukti_url'          => !empty($p['bukti_distribusi']) ? base_url('uploads/honor/bukti/' . $p['bukti_distribusi']) : null,
                'bukti_ext'          => !empty($p['bukti_distribusi']) ? strtolower(pathinfo($p['bukti_distribusi'], PATHINFO_EXTENSION)) : null,
                'catatan_distribusi' => $p['catatan_distribusi'],
                'waktu_distribusi'   => $p['waktu_distribusi'],
                'distributor_nama'   => $p['distributor_nama'],
                'komponen_nominal'   => $kompData,
                'total_nominal'      => $pTotal,
            ];
        }

        return $this->response->setJSON([
            'status'    => true,
            'periode'   => $periode,
            'komponens' => $komponens,
            'items'     => $items,
            'kpi'       => [
                'total_penerima'         => $totalPenerima,
                'total_ttd'              => $totalTtd,
                'persen_ttd'             => $totalPenerima > 0 ? round(($totalTtd / $totalPenerima) * 100, 1) : 0,
                'total_distribusi'       => $totalDistribusi,
                'persen_distribusi'      => $totalPenerima > 0 ? round(($totalDistribusi / $totalPenerima) * 100, 1) : 0,
                'total_transfer_ewallet' => $totalTransferEwallet,
                'total_tunai'            => $totalTunai,
                'total_anggaran'         => $totalAnggaran,
            ],
        ]);
    }

    /**
     * Ambil daftar user kandidat (dtks_users) untuk checklist siapa yang berhak (Admin <= 3)
     */
    public function getEligibleUsers($periodeId)
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $periodeId = (int)$periodeId;
        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return $this->response->setStatusCode(404)->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan.']);
        }

        $kodeDesa = $periode['kode_desa'] ?: $this->resolveDefaultKodeDesa($ctx);

        // Ambil user aktif role_id 3 & 4 pada desa ini
        $users = $this->db->table('dtks_users')
            ->select('id, fullname, nik, email, role_id')
            ->where('kode_desa', $kodeDesa)
            ->where('status', 1)
            ->whereIn('role_id', [3, 4])
            ->orderBy('role_id', 'DESC') // Role 4 (Pentri) paling atas
            ->orderBy('fullname', 'ASC')
            ->get()
            ->getResultArray();

        $existingRows = $this->db->table('dtsen_honor_penerima')
            ->where('periode_id', $periodeId)
            ->get()
            ->getResultArray();

        $existingByUser = [];
        $maxNoUrut = 0;
        foreach ($existingRows as $er) {
            if (!empty($er['user_id'])) {
                $existingByUser[(int)$er['user_id']] = $er;
            }
            if ((int)$er['no_urut'] > $maxNoUrut) {
                $maxNoUrut = (int)$er['no_urut'];
            }
        }

        $result = [];
        foreach ($users as $u) {
            $uid = (int)$u['id'];
            $ex = $existingByUser[$uid] ?? null;
            $roleId = (int)$u['role_id'];
            $defaultJabatan = ($roleId === 3) ? 'Pentri Desa' : 'Pentri Wilayah';

            $result[] = [
                'user_id'           => $uid,
                'fullname'          => $u['fullname'],
                'nik'               => $u['nik'] ?? '',
                'email'             => $u['email'] ?? '',
                'role_id'           => $roleId,
                'is_berhak'         => $ex ? (int)$ex['is_berhak'] : 0,
                'no_urut'           => $ex ? (int)$ex['no_urut'] : 0,
                'jabatan'           => $ex ? $ex['jabatan'] : $defaultJabatan,
                'penerima_id'       => $ex ? (int)$ex['id'] : null,
                'status_ttd'        => $ex ? (int)$ex['status_ttd'] : 0,
                'status_distribusi' => $ex ? (int)$ex['status_distribusi'] : 0,
            ];
        }

        return $this->response->setJSON([
            'status'      => true,
            'users'       => $result,
            'max_no_urut' => $maxNoUrut,
        ]);
    }

    /**
     * Simpan checklist siapa saja user SINDEN yang berhak menerima honor (Admin <= 3)
     */
    public function saveEligibleUsers()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $periodeId = (int)($this->request->getPost('periode_id') ?? 0);
        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return $this->response->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan.']);
        }

        $selectionsJson = $this->request->getPost('selections');
        $selections = is_string($selectionsJson) ? json_decode($selectionsJson, true) : $selectionsJson;
        if (!is_array($selections)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Format data pilihan tidak valid.']);
        }

        $now = date('Y-m-d H:i:s');
        $selectedUserIds = [];

        // Cari no_urut berikutnya jika ada yang belum diberi angka
        $nextNo = 1;
        $usedNos = [];
        foreach ($selections as $sel) {
            if (!empty($sel['is_berhak']) && (int)($sel['no_urut'] ?? 0) > 0) {
                $usedNos[] = (int)$sel['no_urut'];
            }
        }
        $maxUsed = !empty($usedNos) ? max($usedNos) : 0;

        foreach ($selections as $sel) {
            $uid = (int)($sel['user_id'] ?? 0);
            if ($uid <= 0) continue;

            $isBerhak = !empty($sel['is_berhak']) ? 1 : 0;
            $existing = $this->db->table('dtsen_honor_penerima')
                ->where('periode_id', $periodeId)
                ->where('user_id', $uid)
                ->get()
                ->getRowArray();

            if ($isBerhak === 1) {
                $selectedUserIds[] = $uid;
                $userRow = $this->db->table('dtks_users')
                    ->select('id, fullname, email, nik, role_id')
                    ->where('id', $uid)
                    ->get()
                    ->getRowArray();
                if (!$userRow) continue;

                $noUrut = (int)($sel['no_urut'] ?? 0);
                if ($noUrut <= 0) {
                    $maxUsed++;
                    $noUrut = $maxUsed;
                }
                $jabatan = trim((string)($sel['jabatan'] ?? ''));
                if ($jabatan === '') {
                    $jabatan = ((int)$userRow['role_id'] === 3) ? 'Pentri Desa' : 'Pentri Wilayah';
                }

                if ($existing) {
                    $this->db->table('dtsen_honor_penerima')->where('id', $existing['id'])->update([
                        'is_berhak'    => 1,
                        'no_urut'      => $noUrut,
                        'jabatan'      => $jabatan,
                        'nama_petugas' => $userRow['fullname'],
                        'email'        => $userRow['email'] ?? '',
                        'nik'          => $userRow['nik'] ?? '',
                        'updated_at'   => $now,
                    ]);
                    $this->ensureNominalRows($periodeId, (int)$existing['id']);
                } else {
                    $this->db->table('dtsen_honor_penerima')->insert([
                        'periode_id'   => $periodeId,
                        'user_id'      => $uid,
                        'no_urut'      => $noUrut,
                        'nama_petugas' => $userRow['fullname'],
                        'jabatan'      => $jabatan,
                        'email'        => $userRow['email'] ?? '',
                        'nik'          => $userRow['nik'] ?? '',
                        'is_berhak'    => 1,
                        'status_ttd'   => 0,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                    $newPenId = (int)$this->db->insertID();
                    $this->ensureNominalRows($periodeId, $newPenId);
                }
            } elseif ($existing) {
                // Nonaktifkan hak tanpa menghapus jejak audit
                $this->db->table('dtsen_honor_penerima')->where('id', $existing['id'])->update([
                    'is_berhak'  => 0,
                    'updated_at' => $now,
                ]);
            }
        }

        return $this->response->setJSON([
            'status'  => true,
            'message' => count($selectedUserIds) . ' penerima honor berhak berhasil disimpan.',
        ]);
    }

    /**
     * Simpan rincian nominal 12 bulan (single penerima atau isi massal 1 komponen)
     */
    public function saveNominal()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $mode = trim((string)($this->request->getPost('mode') ?? 'single'));
        $periodeId = (int)($this->request->getPost('periode_id') ?? 0);
        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return $this->response->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan.']);
        }

        $bulanKeys = array_keys(self::BULAN_FIELDS);

        if ($mode === 'bulk') {
            $komponenId = (int)($this->request->getPost('komponen_id') ?? 0);
            $nominal = $this->parseNumericCell($this->request->getPost('nominal'));
            $selectedMonths = $this->request->getPost('months') ?? [];
            if (!is_array($selectedMonths) || empty($selectedMonths)) {
                return $this->response->setJSON(['status' => false, 'message' => 'Pilih minimal 1 bulan terlebih dahulu.']);
            }

            $validMonths = array_values(array_intersect($bulanKeys, $selectedMonths));
            if (empty($validMonths)) {
                return $this->response->setJSON(['status' => false, 'message' => 'Bulan yang dipilih tidak valid.']);
            }

            $komp = $this->db->table('dtsen_honor_komponen')
                ->where('id', $komponenId)
                ->where('periode_id', $periodeId)
                ->get()
                ->getRowArray();
            if (!$komp) {
                return $this->response->setJSON(['status' => false, 'message' => 'Komponen tidak ditemukan.']);
            }

            $penerimas = $this->db->table('dtsen_honor_penerima')
                ->select('id')
                ->where('periode_id', $periodeId)
                ->where('is_berhak', 1)
                ->get()
                ->getResultArray();

            foreach ($penerimas as $p) {
                $pid = (int)$p['id'];
                $row = $this->db->table('dtsen_honor_nominal')
                    ->where('komponen_id', $komponenId)
                    ->where('penerima_id', $pid)
                    ->get()
                    ->getRowArray();

                $saveData = [
                    'periode_id'  => $periodeId,
                    'komponen_id' => $komponenId,
                    'penerima_id' => $pid,
                ];
                foreach ($bulanKeys as $m) {
                    $saveData[$m] = in_array($m, $validMonths, true) ? $nominal : (int)($row[$m] ?? 0);
                }
                $saveData['jumlah'] = 0;
                foreach ($bulanKeys as $m) {
                    $saveData['jumlah'] += $saveData[$m];
                }

                if ($row) {
                    $this->db->table('dtsen_honor_nominal')->where('id', $row['id'])->update($saveData);
                } else {
                    $this->db->table('dtsen_honor_nominal')->insert($saveData);
                }
            }

            return $this->response->setJSON([
                'status'  => true,
                'message' => 'Nominal massal berhasil diterapkan ke ' . count($penerimas) . ' penerima.',
            ]);
        }

        // Mode Single Penerima (bisa update banyak komponen sekaligus)
        $penerimaId = (int)($this->request->getPost('penerima_id') ?? 0);
        $penerima = $this->db->table('dtsen_honor_penerima')
            ->where('id', $penerimaId)
            ->where('periode_id', $periodeId)
            ->get()
            ->getRowArray();
        if (!$penerima) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data penerima tidak ditemukan.']);
        }

        $itemsJson = $this->request->getPost('items');
        $items = is_string($itemsJson) ? json_decode($itemsJson, true) : $itemsJson;
        if (!is_array($items)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Format rincian nominal tidak valid.']);
        }

        foreach ($items as $item) {
            $kid = (int)($item['komponen_id'] ?? 0);
            if ($kid <= 0) continue;

            $months = $item['months'] ?? [];
            $saveData = [
                'periode_id'  => $periodeId,
                'komponen_id' => $kid,
                'penerima_id' => $penerimaId,
            ];
            $total = 0;
            foreach ($bulanKeys as $m) {
                $v = max(0, $this->parseNumericCell($months[$m] ?? 0));
                $saveData[$m] = $v;
                $total += $v;
            }
            $saveData['jumlah'] = $total;

            $existing = $this->db->table('dtsen_honor_nominal')
                ->where('komponen_id', $kid)
                ->where('penerima_id', $penerimaId)
                ->get()
                ->getRowArray();

            if ($existing) {
                $this->db->table('dtsen_honor_nominal')->where('id', $existing['id'])->update($saveData);
            } else {
                $this->db->table('dtsen_honor_nominal')->insert($saveData);
            }
        }

        // Update opsional jabatan & no_urut jika dikirim
        $noUrutPost = $this->request->getPost('no_urut');
        $jabatanPost = $this->request->getPost('jabatan');
        $updatePen = [];
        if ($noUrutPost !== null && (int)$noUrutPost > 0) {
            $updatePen['no_urut'] = (int)$noUrutPost;
        }
        if ($jabatanPost !== null && trim($jabatanPost) !== '') {
            $updatePen['jabatan'] = trim($jabatanPost);
        }
        if (!empty($updatePen)) {
            $updatePen['updated_at'] = date('Y-m-d H:i:s');
            $this->db->table('dtsen_honor_penerima')->where('id', $penerimaId)->update($updatePen);
        }

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Rincian nominal honor berhasil disimpan.',
        ]);
    }

    /**
     * Parser cerdas Import Excel format FORM 900 KEU.2026 (multi-komponen dalam 1 sheet)
     */
    public function importExcel()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $periodeId = (int)($this->request->getPost('periode_id') ?? 0);
        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return $this->response->setJSON(['status' => false, 'message' => 'Periode tidak ditemukan.']);
        }

        $file = $this->request->getFile('file_excel');
        if (!$file || !$file->isValid()) {
            return $this->response->setJSON(['status' => false, 'message' => 'Pilih file Excel (.xlsx / .xls) yang valid.']);
        }

        $ext = strtolower($file->getClientExtension());
        if (!in_array($ext, ['xlsx', 'xls'], true)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Format file harus .xlsx atau .xls.']);
        }

        $importBankInfo = (bool)$this->request->getPost('import_bank_info');

        try {
            $spreadsheet = IOFactory::load($file->getTempName());
            // Cari sheet yang diawali FORM 900, fallback ke sheet pertama
            $sheet = $spreadsheet->getSheet(0);
            foreach ($spreadsheet->getAllSheets() as $s) {
                if (stripos($s->getTitle(), 'FORM 900') !== false) {
                    $sheet = $s;
                    break;
                }
            }

            $rows = $sheet->toArray(null, true, false, false);
            $rowCount = count($rows);

            // Indeks user SINDEN dalam kode_desa untuk auto-matching
            $kodeDesa = $periode['kode_desa'] ?: $this->resolveDefaultKodeDesa($ctx);
            $desaUsers = $this->db->table('dtks_users')
                ->select('id, fullname, email, nik, role_id')
                ->where('kode_desa', $kodeDesa)
                ->get()
                ->getResultArray();

            $byNik = [];
            $byEmail = [];
            $byName = [];
            foreach ($desaUsers as $du) {
                $n = preg_replace('/[^0-9]/', '', (string)($du['nik'] ?? ''));
                $e = strtolower(trim((string)($du['email'] ?? '')));
                $nm = strtolower(preg_replace('/\s+/', ' ', trim((string)($du['fullname'] ?? ''))));
                if ($n !== '') $byNik[$n] = $du;
                if ($e !== '') $byEmail[$e] = $du;
                if ($nm !== '') $byName[$nm] = $du;
            }

            // Deteksi metadata header (baris 1-10)
            $metaUpdate = [];
            for ($i = 0; $i < min(10, $rowCount); $i++) {
                $colA = strtolower(trim((string)($rows[$i][0] ?? '')));
                $valD = ltrim(trim((string)($rows[$i][3] ?? '')), ': ');
                if ($valD === '') continue;

                if (strpos($colA, 'bidang') !== false && strpos($colA, 'sub') === false) {
                    $metaUpdate['bidang'] = $valD;
                } elseif (strpos($colA, 'sub') !== false) {
                    $metaUpdate['sub_bidang'] = $valD;
                } elseif (strpos($colA, 'kegiatan') !== false) {
                    $metaUpdate['kegiatan'] = $valD;
                } elseif (strpos($colA, 'waktu') !== false) {
                    $metaUpdate['waktu_pelaksanaan'] = $valD;
                } elseif (strpos($colA, 'outfut') !== false || strpos($colA, 'output') !== false) {
                    $metaUpdate['output_keluaran'] = $valD;
                }
            }
            if (!empty($metaUpdate)) {
                $metaUpdate['updated_at'] = date('Y-m-d H:i:s');
                $this->db->table('dtsen_honor_periode')->where('id', $periodeId)->update($metaUpdate);
            }

            $bulanKeys = array_keys(self::BULAN_FIELDS);
            $komponenCount = 0;
            $importedPenerimaIds = [];
            $matchedUserIds = [];
            $unmatchedNames = [];
            $now = date('Y-m-d H:i:s');

            $i = 0;
            while ($i < $rowCount) {
                $colA = strtolower(trim((string)($rows[$i][0] ?? '')));
                $nextColF = isset($rows[$i + 1]) ? strtolower(trim((string)($rows[$i + 1][5] ?? ''))) : '';

                // Deteksi baris header tabel FORM 900: Kolom A = "no" dan baris bawah kolom F = "januari"
                if ($colA === 'no' && strpos($nextColF, 'jan') !== false) {
                    $rawKompName = trim((string)($rows[$i][5] ?? ''));
                    $cleanKompName = trim(preg_replace('/\s+/', ' ', rtrim($rawKompName, "* \t\n\r")));
                    if ($cleanKompName === '') {
                        $cleanKompName = 'Komponen ' . ($komponenCount + 1);
                    }

                    $komponenCount++;
                    // Cari atau buat komponen
                    $kompRow = $this->db->table('dtsen_honor_komponen')
                        ->where('periode_id', $periodeId)
                        ->where('LOWER(nama_komponen)', strtolower($cleanKompName))
                        ->get()
                        ->getRowArray();

                    if ($kompRow) {
                        $kompId = (int)$kompRow['id'];
                    } else {
                        $this->db->table('dtsen_honor_komponen')->insert([
                            'periode_id'    => $periodeId,
                            'nama_komponen' => $cleanKompName,
                            'urutan'        => $komponenCount,
                            'created_at'    => $now,
                        ]);
                        $kompId = (int)$this->db->insertID();
                    }

                    // Baca baris data mulai i + 2
                    $r = $i + 2;
                    while ($r < $rowCount) {
                        $rowA = trim((string)($rows[$r][0] ?? ''));
                        if (stripos($rowA, 'JUMLAH') !== false) {
                            break;
                        }
                        if ($rowA === '' || !is_numeric($rowA)) {
                            $r++;
                            continue;
                        }

                        $noUrut = (int)$rowA;
                        $nama = trim(preg_replace('/\s+/', ' ', (string)($rows[$r][1] ?? '')));
                        if ($nama === '') {
                            $r++;
                            continue;
                        }

                        $jabatan = trim((string)($rows[$r][4] ?? '')) ?: 'Pentri Wilayah';
                        $email = strtolower(trim((string)($rows[$r][18] ?? '')));
                        $nik = preg_replace('/[^0-9]/', '', (string)($rows[$r][19] ?? ''));

                        // Match ke dtks_users
                        $matchedUser = null;
                        if ($nik !== '' && isset($byNik[$nik])) {
                            $matchedUser = $byNik[$nik];
                        } elseif ($email !== '' && isset($byEmail[$email])) {
                            $matchedUser = $byEmail[$email];
                        } else {
                            $normName = strtolower($nama);
                            if (isset($byName[$normName])) {
                                $matchedUser = $byName[$normName];
                            }
                        }

                        $userId = $matchedUser ? (int)$matchedUser['id'] : null;

                        // Cari penerima eksisting di periode ini
                        $penRow = null;
                        if ($userId !== null) {
                            $penRow = $this->db->table('dtsen_honor_penerima')
                                ->where('periode_id', $periodeId)
                                ->where('user_id', $userId)
                                ->get()
                                ->getRowArray();
                        }
                        if (!$penRow && $nik !== '') {
                            $penRow = $this->db->table('dtsen_honor_penerima')
                                ->where('periode_id', $periodeId)
                                ->where('nik', $nik)
                                ->get()
                                ->getRowArray();
                        }
                        if (!$penRow) {
                            $penRow = $this->db->table('dtsen_honor_penerima')
                                ->where('periode_id', $periodeId)
                                ->where('LOWER(nama_petugas)', strtolower($nama))
                                ->get()
                                ->getRowArray();
                        }

                        $penData = [
                            'no_urut'      => $noUrut,
                            'nama_petugas' => $nama,
                            'jabatan'      => $jabatan,
                            'email'        => $email ?: ($matchedUser['email'] ?? null),
                            'nik'          => $nik ?: ($matchedUser['nik'] ?? null),
                            'is_berhak'    => 1,
                            'updated_at'   => $now,
                        ];

                        if ($userId !== null) {
                            $penData['user_id'] = $userId;
                        }

                        if ($importBankInfo && (!$penRow || (int)$penRow['status_ttd'] === 0)) {
                            $metode = trim((string)($rows[$r][20] ?? ''));
                            $bank = trim((string)($rows[$r][21] ?? ''));
                            $noRek = trim((string)($rows[$r][22] ?? ''));
                            $atasNama = trim((string)($rows[$r][23] ?? ''));
                            if ($metode !== '' && in_array($metode, self::ALLOWED_METODE, true)) {
                                $penData['metode_pembayaran'] = $metode;
                                $penData['nama_bank'] = $bank ?: null;
                                $penData['no_rekening'] = $noRek ?: null;
                                $penData['atas_nama'] = $atasNama ?: null;
                            }
                        }

                        if ($penRow) {
                            $this->db->table('dtsen_honor_penerima')->where('id', $penRow['id'])->update($penData);
                            $penId = (int)$penRow['id'];
                        } else {
                            $penData['periode_id'] = $periodeId;
                            $penData['status_ttd'] = 0;
                            $penData['created_at'] = $now;
                            $this->db->table('dtsen_honor_penerima')->insert($penData);
                            $penId = (int)$this->db->insertID();
                        }

                        $importedPenerimaIds[$penId] = true;
                        if ($userId !== null) {
                            $matchedUserIds[$userId] = true;
                        } else {
                            $unmatchedNames[$nama] = true;
                        }

                        // Upsert nominal 12 bulan (kolom F=5 .. Q=16)
                        $nomData = [
                            'periode_id'  => $periodeId,
                            'komponen_id' => $kompId,
                            'penerima_id' => $penId,
                        ];
                        $sum = 0;
                        foreach ($bulanKeys as $idx => $mKey) {
                            $val = $this->parseNumericCell($rows[$r][5 + $idx] ?? 0);
                            $nomData[$mKey] = max(0, $val);
                            $sum += $nomData[$mKey];
                        }
                        $nomData['jumlah'] = $sum;

                        $exNom = $this->db->table('dtsen_honor_nominal')
                            ->where('komponen_id', $kompId)
                            ->where('penerima_id', $penId)
                            ->get()
                            ->getRowArray();
                        if ($exNom) {
                            $this->db->table('dtsen_honor_nominal')->where('id', $exNom['id'])->update($nomData);
                        } else {
                            $this->db->table('dtsen_honor_nominal')->insert($nomData);
                        }

                        $r++;
                    }
                    $i = $r + 1;
                    continue;
                }
                $i++;
            }

            if ($komponenCount === 0) {
                return $this->response->setJSON([
                    'status'  => false,
                    'message' => 'Format tabel FORM 900 KEU tidak terdeteksi. Pastikan baris header memuat "No" di kolom A dan "Januari" di kolom F.'
                ]);
            }

            return $this->response->setJSON([
                'status'          => true,
                'message'         => "Impor berhasil! {$komponenCount} komponen dan " . count($importedPenerimaIds) . " penerima berhasil diproses (" . count($matchedUserIds) . " terhubung ke akun SINDEN).",
                'komponen_count'  => $komponenCount,
                'penerima_count'  => count($importedPenerimaIds),
                'matched_count'   => count($matchedUserIds),
                'unmatched_names' => array_keys($unmatchedNames),
            ]);
        } catch (\Throwable $e) {
            log_message('error', '[TandaTerimaHonor::importExcel] ' . $e->getMessage());
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Gagal membaca file Excel: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * Submit Metode Pembayaran & Tanda Tangan Digital oleh Petugas yang Berhak
     */
    public function submitTtd()
    {
        $ctx = $this->getUserContext();
        if ($ctx['role_id'] > 4 || $ctx['user_id'] <= 0) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak.']);
        }

        $periodeId = (int)($this->request->getPost('periode_id') ?? 0);
        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return $this->response->setJSON(['status' => false, 'message' => 'Periode honor tidak ditemukan.']);
        }
        if ($periode['status'] !== 'dibuka') {
            return $this->response->setJSON(['status' => false, 'message' => 'Periode pengisian tanda terima ini sudah ditutup.']);
        }

        $penerima = $this->findMyRecipientRow($periodeId, $ctx);
        if (!$penerima) {
            return $this->response->setJSON(['status' => false, 'message' => 'Akun Anda tidak terdaftar sebagai penerima honor pada periode ini.']);
        }
        if ((int)$penerima['status_ttd'] === 1) {
            return $this->response->setJSON(['status' => false, 'message' => 'Anda sudah mengirimkan data dan tanda tangan. Data terkunci dan tidak dapat diubah ulang.']);
        }

        $metode = trim((string)$this->request->getPost('metode_pembayaran'));
        if (!in_array($metode, self::ALLOWED_METODE, true)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Pilih metode penerimaan yang valid.']);
        }

        $namaBank = null;
        $noRek = null;
        $atasNama = null;

        if ($metode !== 'Tunai / Cash') {
            $namaBank = trim((string)$this->request->getPost('nama_bank'));
            $noRek = trim((string)$this->request->getPost('no_rekening'));
            $atasNama = trim((string)$this->request->getPost('atas_nama'));

            if ($namaBank === '' || $noRek === '' || $atasNama === '') {
                return $this->response->setJSON([
                    'status'  => false,
                    'message' => 'Nama Bank/E-Wallet, Nomor Rekening/HP, dan Atas Nama wajib diisi untuk metode ' . $metode . '.'
                ]);
            }
        }

        $signature = (string)$this->request->getPost('signature');
        if (strpos($signature, 'data:image/png;base64,') !== 0) {
            return $this->response->setJSON(['status' => false, 'message' => 'Format tanda tangan tidak valid. Silakan tanda tangani ulang.']);
        }

        $base64 = substr($signature, strlen('data:image/png;base64,'));
        $binary = base64_decode($base64, true);
        if ($binary === false || strlen($binary) < 500 || substr($binary, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return $this->response->setJSON(['status' => false, 'message' => 'Tanda tangan masih kosong atau terlalu kecil. Silakan ulangi.']);
        }

        $dirs = $this->ensureUploadDirs();
        $fileName = 'ttd_p' . $periodeId . '_r' . $penerima['id'] . '_' . time() . '.png';
        if (file_put_contents($dirs['ttd'] . $fileName, $binary) === false) {
            return $this->response->setJSON(['status' => false, 'message' => 'Gagal menyimpan file tanda tangan ke server.']);
        }

        // Hapus file lama jika ada
        if (!empty($penerima['ttd_file']) && is_file($dirs['ttd'] . $penerima['ttd_file'])) {
            @unlink($dirs['ttd'] . $penerima['ttd_file']);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('dtsen_honor_penerima')->where('id', $penerima['id'])->update([
            'status_ttd'        => 1,
            'metode_pembayaran' => $metode,
            'nama_bank'         => $namaBank,
            'no_rekening'       => $noRek,
            'atas_nama'         => $atasNama,
            'ttd_file'          => $fileName,
            'waktu_submit'      => $now,
            'updated_at'        => $now,
        ]);

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Data penerimaan dan tanda tangan Anda berhasil disimpan!',
        ]);
    }

    /**
     * Upload Bukti Penyaluran Honor oleh Admin (Transfer Bank / E-Wallet / Serah Terima Tunai)
     */
    public function saveDistribusi()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $penerimaId = (int)($this->request->getPost('penerima_id') ?? 0);
        $penerima = $this->db->table('dtsen_honor_penerima')->where('id', $penerimaId)->get()->getRowArray();
        if (!$penerima) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data penerima tidak ditemukan.']);
        }

        $periode = $this->getPeriodeIfAllowed((int)$penerima['periode_id'], $ctx);
        if (!$periode) {
            return $this->response->setJSON(['status' => false, 'message' => 'Akses ditolak untuk periode ini.']);
        }

        if ((int)$penerima['status_ttd'] !== 1) {
            return $this->response->setJSON(['status' => false, 'message' => 'Penerima belum melakukan tanda tangan. Bukti penyaluran hanya dapat diunggah setelah TTD selesai.']);
        }

        $file = $this->request->getFile('bukti_distribusi');
        $hasExistingFile = !empty($penerima['bukti_distribusi']);

        if ((!$file || !$file->isValid()) && !$hasExistingFile) {
            return $this->response->setJSON(['status' => false, 'message' => 'Bukti penyaluran (bukti transfer / foto serah terima tunai) wajib diunggah!']);
        }

        $catatan = trim((string)$this->request->getPost('catatan_distribusi'));
        $fileName = $penerima['bukti_distribusi'];

        if ($file && $file->isValid()) {
            $ext = strtolower($file->getClientExtension());
            $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
            if (!in_array($ext, $allowedExt, true)) {
                return $this->response->setJSON(['status' => false, 'message' => 'Format file bukti harus JPG, PNG, WEBP, atau PDF.']);
            }
            if ($file->getSize() > 5 * 1024 * 1024) {
                return $this->response->setJSON(['status' => false, 'message' => 'Ukuran file bukti maksimal 5 MB.']);
            }

            $dirs = $this->ensureUploadDirs();
            $newFileName = 'bukti_p' . $penerima['periode_id'] . '_r' . $penerimaId . '_' . time() . '.' . $ext;
            $file->move($dirs['bukti'], $newFileName);

            if (!empty($penerima['bukti_distribusi']) && is_file($dirs['bukti'] . $penerima['bukti_distribusi'])) {
                @unlink($dirs['bukti'] . $penerima['bukti_distribusi']);
            }
            $fileName = $newFileName;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('dtsen_honor_penerima')->where('id', $penerimaId)->update([
            'status_distribusi'   => 1,
            'bukti_distribusi'    => $fileName,
            'catatan_distribusi'  => $catatan,
            'waktu_distribusi'    => $now,
            'didistribusikan_oleh'=> $ctx['user_id'],
            'updated_at'          => $now,
        ]);

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Bukti penyaluran honor berhasil disimpan!',
        ]);
    }

    /**
     * Rollback TTD Petugas (Admin <= 3, hanya jika belum disalurkan)
     */
    public function rollbackTtd()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $penerimaId = (int)($this->request->getPost('penerima_id') ?? 0);
        $penerima = $this->db->table('dtsen_honor_penerima')->where('id', $penerimaId)->get()->getRowArray();
        if (!$penerima) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data penerima tidak ditemukan.']);
        }
        if (!$this->getPeriodeIfAllowed((int)$penerima['periode_id'], $ctx)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Akses ditolak.']);
        }
        if ((int)$penerima['status_distribusi'] === 1) {
            return $this->response->setJSON(['status' => false, 'message' => 'Tidak dapat membatalkan TTD karena dana sudah ditandai tersalurkan. Batalkan bukti penyaluran terlebih dahulu.']);
        }

        $dirs = $this->ensureUploadDirs();
        if (!empty($penerima['ttd_file']) && is_file($dirs['ttd'] . $penerima['ttd_file'])) {
            @unlink($dirs['ttd'] . $penerima['ttd_file']);
        }

        $this->db->table('dtsen_honor_penerima')->where('id', $penerimaId)->update([
            'status_ttd'   => 0,
            'ttd_file'     => null,
            'waktu_submit' => null,
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Tanda tangan berhasil direset. Petugas dapat mengisi & menandatangani ulang.',
        ]);
    }

    /**
     * Rollback Bukti Penyaluran (Admin <= 3)
     */
    public function rollbackDistribusi()
    {
        $ctx = $this->getUserContext();
        if ($deny = $this->assertAdmin($ctx)) {
            return $deny;
        }

        $penerimaId = (int)($this->request->getPost('penerima_id') ?? 0);
        $penerima = $this->db->table('dtsen_honor_penerima')->where('id', $penerimaId)->get()->getRowArray();
        if (!$penerima) {
            return $this->response->setJSON(['status' => false, 'message' => 'Data penerima tidak ditemukan.']);
        }
        if (!$this->getPeriodeIfAllowed((int)$penerima['periode_id'], $ctx)) {
            return $this->response->setJSON(['status' => false, 'message' => 'Akses ditolak.']);
        }

        $dirs = $this->ensureUploadDirs();
        if (!empty($penerima['bukti_distribusi']) && is_file($dirs['bukti'] . $penerima['bukti_distribusi'])) {
            @unlink($dirs['bukti'] . $penerima['bukti_distribusi']);
        }

        $this->db->table('dtsen_honor_penerima')->where('id', $penerimaId)->update([
            'status_distribusi'    => 0,
            'bukti_distribusi'     => null,
            'catatan_distribusi'   => null,
            'waktu_distribusi'     => null,
            'didistribusikan_oleh' => null,
            'updated_at'           => date('Y-m-d H:i:s'),
        ]);

        return $this->response->setJSON([
            'status'  => true,
            'message' => 'Bukti penyaluran berhasil dihapus dan status dikembalikan menjadi Belum Disalurkan.',
        ]);
    }

    /**
     * Export Excel 2 Sheet Identik FORM 900 KEU.{tahun} (dengan TTD Zig-Zag PNG) + TF
     */
    public function exportExcel($periodeId)
    {
        $ctx = $this->getUserContext();
        if ($ctx['role_id'] > 3) {
            return redirect()->to(base_url('tanda-terima-honor'))->with('error', 'Akses ditolak.');
        }

        $periodeId = (int)$periodeId;
        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return redirect()->to(base_url('tanda-terima-honor'))->with('error', 'Periode tidak ditemukan.');
        }

        try {
            $spreadsheet = $this->buildHonorSpreadsheet($periode);

            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            $safeName = preg_replace('/[^A-Za-z0-9_-]+/', '_', $periode['nama_periode']);
            $filename = 'FORM_900_KEU_' . $periode['tahun_anggaran'] . '_' . trim($safeName, '_') . '_' . date('Ymd_His') . '.xlsx';

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: max-age=0');
            header('Pragma: public');

            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;
        } catch (\Throwable $e) {
            log_message('error', '[TandaTerimaHonor::exportExcel] ' . $e->getMessage());
            return redirect()->to(base_url('tanda-terima-honor'))->with('error', 'Gagal mengekspor Excel: ' . $e->getMessage());
        }
    }

    /**
     * Generator objek Spreadsheet (dipisah agar dapat diuji langsung dari script CLI)
     */
    public function buildHonorSpreadsheet(array $periode): Spreadsheet
    {
        $periodeId = (int)$periode['id'];

        $komponens = $this->db->table('dtsen_honor_komponen')
            ->where('periode_id', $periodeId)
            ->orderBy('urutan', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $penerimas = $this->db->table('dtsen_honor_penerima')
            ->where('periode_id', $periodeId)
            ->where('is_berhak', 1)
            ->orderBy('no_urut', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $nominalRows = $this->db->table('dtsen_honor_nominal')
            ->where('periode_id', $periodeId)
            ->get()
            ->getResultArray();

        $nomMap = [];
        foreach ($nominalRows as $nr) {
            $nomMap[(int)$nr['penerima_id']][(int)$nr['komponen_id']] = $nr;
        }

        $dirs = $this->ensureUploadDirs();
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $titleSheet1 = substr(str_replace(['*', ':', '/', '\\', '?', '[', ']'], '', 'FORM 900 KEU.' . $periode['tahun_anggaran']), 0, 31);
        $sheet->setTitle($titleSheet1);

        $bulanKeys = array_keys(self::BULAN_FIELDS);
        $bulanLabels = array_values(self::BULAN_FIELDS);
        $bulanCols = ['F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q'];

        $borderAll = [
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']],
            ],
        ];
        $headerFill = [
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFDCE6F1'],
            ],
        ];

        $cursorRow = 1;
        $totalGabunganPerPenerima = [];

        foreach ($komponens as $kompIdx => $komp) {
            $kid = (int)$komp['id'];

            // Kop Judul
            $sheet->mergeCells("A{$cursorRow}:AA{$cursorRow}");
            $sheet->setCellValue("A{$cursorRow}", strtoupper($periode['judul_form']));
            $sheet->getStyle("A{$cursorRow}")->getFont()->setBold(true)->setSize(13);
            $sheet->getStyle("A{$cursorRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $cursorRow++;

            $sheet->mergeCells("A{$cursorRow}:AA{$cursorRow}");
            $sheet->setCellValue("A{$cursorRow}", 'TAHUN ANGGARAN ' . $periode['tahun_anggaran']);
            $sheet->getStyle("A{$cursorRow}")->getFont()->setBold(true)->setSize(11);
            $sheet->getStyle("A{$cursorRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $cursorRow += 2;

            // 5 Baris Metadata
            $metas = [
                ['Bidang', $periode['bidang']],
                ['Sub.Bidang', $periode['sub_bidang']],
                ['Kegiatan', $periode['kegiatan']],
                ['Waktu pelaksanaan', $periode['waktu_pelaksanaan']],
                ['Output/keluaran', $periode['output_keluaran']],
            ];
            foreach ($metas as $mt) {
                $sheet->setCellValue("A{$cursorRow}", $mt[0]);
                $sheet->getStyle("A{$cursorRow}")->getFont()->setBold(true);
                $sheet->setCellValue("D{$cursorRow}", ': ' . $mt[1]);
                $cursorRow++;
            }
            $cursorRow++;

            // Header 2 baris
            $h1 = $cursorRow;
            $h2 = $cursorRow + 1;

            $sheet->setCellValue("A{$h1}", 'No');
            $sheet->mergeCells("A{$h1}:A{$h2}");
            $sheet->setCellValue("B{$h1}", 'Nama petugas');
            $sheet->mergeCells("B{$h1}:D{$h2}");
            $sheet->setCellValue("E{$h1}", 'Jabatan');
            $sheet->mergeCells("E{$h1}:E{$h2}");

            $sheet->setCellValue("F{$h1}", $komp['nama_komponen']);
            $sheet->mergeCells("F{$h1}:R{$h1}");
            foreach ($bulanCols as $bIdx => $colLetter) {
                $sheet->setCellValue("{$colLetter}{$h2}", $bulanLabels[$bIdx]);
            }
            $sheet->setCellValue("R{$h2}", 'Jumlah');

            $extraHeaders = [
                'S' => 'Email',
                'T' => 'NIK',
                'U' => 'Metode Pembayaran',
                'V' => 'Nama Bank/E-Wallet',
                'W' => 'No. Rekening/HP',
                'X' => 'Atas Nama',
                'Y' => 'Waktu Submit',
            ];
            foreach ($extraHeaders as $cLet => $cLabel) {
                $sheet->setCellValue("{$cLet}{$h1}", $cLabel);
                $sheet->mergeCells("{$cLet}{$h1}:{$cLet}{$h2}");
            }
            $sheet->setCellValue("Z{$h1}", 'Tanda Tangan');
            $sheet->mergeCells("Z{$h1}:AA{$h2}");

            $sheet->getStyle("A{$h1}:AA{$h2}")->applyFromArray($borderAll);
            $sheet->getStyle("A{$h1}:AA{$h2}")->applyFromArray($headerFill);
            $sheet->getStyle("A{$h1}:AA{$h2}")->getFont()->setBold(true)->setSize(9);
            $sheet->getStyle("A{$h1}:AA{$h2}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $sheet->getRowDimension($h1)->setRowHeight(22);
            $sheet->getRowDimension($h2)->setRowHeight(22);

            $dataStart = $h2 + 1;
            $rowIdx = $dataStart;
            $pCount = count($penerimas);

            for ($idx = 0; $idx < $pCount; $idx++) {
                $p = $penerimas[$idx];
                $pid = (int)$p['id'];
                $nr = $nomMap[$pid][$kid] ?? [];

                $sheet->setCellValue("A{$rowIdx}", (int)$p['no_urut']);
                $sheet->mergeCells("B{$rowIdx}:D{$rowIdx}");
                $sheet->setCellValue("B{$rowIdx}", $p['nama_petugas']);
                $sheet->setCellValue("E{$rowIdx}", $p['jabatan']);

                $rowSum = 0;
                foreach ($bulanKeys as $bIdx => $bKey) {
                    $v = (int)($nr[$bKey] ?? 0);
                    $rowSum += $v;
                    $sheet->setCellValue("{$bulanCols[$bIdx]}{$rowIdx}", $v);
                }
                $sheet->setCellValue("R{$rowIdx}", "=SUM(F{$rowIdx}:Q{$rowIdx})");

                $totalGabunganPerPenerima[$pid] = ($totalGabunganPerPenerima[$pid] ?? 0) + $rowSum;

                $sheet->setCellValue("S{$rowIdx}", $p['email'] ?? '');
                $sheet->setCellValueExplicit("T{$rowIdx}", (string)($p['nik'] ?? ''), DataType::TYPE_STRING);
                $sheet->setCellValue("U{$rowIdx}", $p['metode_pembayaran'] ?? '');
                $sheet->setCellValue("V{$rowIdx}", $p['nama_bank'] ?? '');
                $sheet->setCellValueExplicit("W{$rowIdx}", (string)($p['no_rekening'] ?? ''), DataType::TYPE_STRING);
                $sheet->setCellValue("X{$rowIdx}", $p['atas_nama'] ?? '');
                $sheet->setCellValue("Y{$rowIdx}", !empty($p['waktu_submit']) ? date('d/m/Y H:i:s', strtotime($p['waktu_submit'])) : '');

                $sheet->getRowDimension($rowIdx)->setRowHeight(28);
                $sheet->getStyle("A{$rowIdx}:AA{$rowIdx}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle("A{$rowIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("F{$rowIdx}:R{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0');

                // Logika Zig-Zag Merge Kolom TTD (Z & AA)
                $isFirstOfPair = ($idx % 2 === 0);
                $hasPartner = ($idx + 1 < $pCount);

                if ($isFirstOfPair && $hasPartner) {
                    $nextRow = $rowIdx + 1;
                    $sheet->mergeCells("Z{$rowIdx}:Z{$nextRow}");
                    $sheet->mergeCells("AA{$rowIdx}:AA{$nextRow}");
                }

                // Tentukan koordinat sel tempat TTD ditaruh (atas pasangan merge)
                if ($isFirstOfPair) {
                    $ttdCoord = "Z{$rowIdx}";
                } else {
                    $topPairRow = $rowIdx - 1;
                    $ttdCoord = "AA{$topPairRow}";
                }

                $sheet->setCellValue($ttdCoord, $p['no_urut'] . '.');
                $sheet->getStyle($ttdCoord)->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setHorizontal(Alignment::HORIZONTAL_LEFT);
                $sheet->getStyle($ttdCoord)->getFont()->setSize(8);

                if (!empty($p['ttd_file'])) {
                    $ttdPath = $dirs['ttd'] . $p['ttd_file'];
                    if (is_file($ttdPath)) {
                        $drawing = new Drawing();
                        $drawing->setName('TTD_' . $p['no_urut']);
                        $drawing->setDescription('TTD ' . $p['nama_petugas']);
                        $drawing->setPath($ttdPath);
                        $drawing->setHeight(36);
                        $drawing->setCoordinates($ttdCoord);
                        $drawing->setOffsetX(16);
                        $drawing->setOffsetY(4);
                        $drawing->setWorksheet($sheet);
                    }
                }

                $rowIdx++;
            }

            $dataEnd = $rowIdx - 1;

            // Baris JUMLAH
            $sumRow = $rowIdx;
            $sheet->mergeCells("A{$sumRow}:E{$sumRow}");
            $sheet->setCellValue("A{$sumRow}", 'JUMLAH');
            $sheet->getStyle("A{$sumRow}:AA{$sumRow}")->getFont()->setBold(true);
            $sheet->getStyle("A{$sumRow}:E{$sumRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            if ($dataEnd >= $dataStart) {
                foreach ($bulanCols as $colLetter) {
                    $sheet->setCellValue("{$colLetter}{$sumRow}", "=SUM({$colLetter}{$dataStart}:{$colLetter}{$dataEnd})");
                }
                $sheet->setCellValue("R{$sumRow}", "=SUM(F{$sumRow}:Q{$sumRow})");
                $sheet->getStyle("F{$sumRow}:R{$sumRow}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("A{$dataStart}:AA{$sumRow}")->applyFromArray($borderAll);
            }
            $sheet->getStyle("A{$sumRow}:AA{$sumRow}")->applyFromArray($headerFill);
            $sheet->getRowDimension($sumRow)->setRowHeight(22);

            // Blok Pengesahan 4 Pejabat Desa
            $signRow = $sumRow + 2;
            $tglCetak = !empty($periode['tempat_tanggal_cetak']) ? $periode['tempat_tanggal_cetak'] : ('Pasirlangu, ' . date('F Y'));
            $sheet->setCellValue("P{$signRow}", $tglCetak);
            $signRow++;

            $sheet->mergeCells("B{$signRow}:D{$signRow}");
            $sheet->setCellValue("B{$signRow}", 'Mengetahui');
            $sheet->mergeCells("G{$signRow}:I{$signRow}");
            $sheet->setCellValue("G{$signRow}", 'Diverifikasi Oleh');
            $sheet->mergeCells("M{$signRow}:O{$signRow}");
            $sheet->setCellValue("M{$signRow}", 'Dibayarkan Oleh:');
            $sheet->mergeCells("P{$signRow}:R{$signRow}");
            $sheet->setCellValue("P{$signRow}", 'Pelaksana Kegiatan');
            $signRow++;

            $sheet->mergeCells("B{$signRow}:D{$signRow}");
            $sheet->setCellValue("B{$signRow}", $periode['ttd_kades_jabatan']);
            $sheet->mergeCells("G{$signRow}:I{$signRow}");
            $sheet->setCellValue("G{$signRow}", $periode['ttd_ppkd_jabatan']);
            $sheet->mergeCells("M{$signRow}:O{$signRow}");
            $sheet->setCellValue("M{$signRow}", $periode['ttd_kaur_jabatan']);
            $sheet->mergeCells("P{$signRow}:R{$signRow}");
            $sheet->setCellValue("P{$signRow}", $periode['ttd_pelaksana_jabatan']);
            $sheet->getStyle("B" . ($signRow - 1) . ":R{$signRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $nameRow = $signRow + 4;
            $sheet->mergeCells("B{$nameRow}:D{$nameRow}");
            $sheet->setCellValue("B{$nameRow}", $periode['ttd_kades_nama']);
            $sheet->mergeCells("G{$nameRow}:I{$nameRow}");
            $sheet->setCellValue("G{$nameRow}", $periode['ttd_ppkd_nama']);
            $sheet->mergeCells("M{$nameRow}:O{$nameRow}");
            $sheet->setCellValue("M{$nameRow}", $periode['ttd_kaur_nama']);
            $sheet->mergeCells("P{$nameRow}:R{$nameRow}");
            $sheet->setCellValue("P{$nameRow}", $periode['ttd_pelaksana_nama']);
            $sheet->getStyle("B{$nameRow}:R{$nameRow}")->getFont()->setBold(true)->setUnderline(true);
            $sheet->getStyle("B{$nameRow}:R{$nameRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $cursorRow = $nameRow + 3;
        }

        // Lebar kolom Sheet 1
        $widths1 = [
            'A' => 5, 'B' => 14, 'C' => 8, 'D' => 8, 'E' => 16,
            'F' => 11, 'G' => 11, 'H' => 11, 'I' => 11, 'J' => 11, 'K' => 11,
            'L' => 11, 'M' => 11, 'N' => 11, 'O' => 11, 'P' => 11, 'Q' => 11, 'R' => 13,
            'S' => 26, 'T' => 20, 'U' => 17, 'V' => 16, 'W' => 19, 'X' => 20, 'Y' => 19,
            'Z' => 17, 'AA' => 17,
        ];
        foreach ($widths1 as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        // ==========================================
        // SHEET 2: TF (Rekap Transfer & Distribusi)
        // ==========================================
        $tfSheet = $spreadsheet->createSheet();
        $tfSheet->setTitle('TF');

        $tfHeaders = [
            'A1' => 'No',
            'B1' => 'Waktu Submit',
            'C1' => 'Nama Petugas',
            'D1' => 'Jabatan',
            'E1' => 'Metode Pembayaran',
            'F1' => 'Nama Bank / E-Wallet',
            'G1' => 'No. Rekening / HP',
            'H1' => 'Atas Nama',
            'I1' => 'Total Jumlah (Rp)',
            'J1' => 'Status Distribusi',
            'K1' => 'Waktu Distribusi',
            'L1' => 'Catatan',
        ];
        foreach ($tfHeaders as $cell => $text) {
            $tfSheet->setCellValue($cell, $text);
        }
        $tfSheet->getStyle('A1:L1')->applyFromArray($borderAll);
        $tfSheet->getStyle('A1:L1')->applyFromArray($headerFill);
        $tfSheet->getStyle('A1:L1')->getFont()->setBold(true);
        $tfSheet->getStyle('A1:L1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $tfSheet->getRowDimension(1)->setRowHeight(24);

        $tfRow = 2;
        $grandTotalTf = 0;
        foreach ($penerimas as $p) {
            $pid = (int)$p['id'];
            $tot = (int)($totalGabunganPerPenerima[$pid] ?? 0);
            $grandTotalTf += $tot;

            $tfSheet->setCellValue("A{$tfRow}", (int)$p['no_urut']);
            $tfSheet->setCellValue("B{$tfRow}", !empty($p['waktu_submit']) ? date('d/m/Y H:i:s', strtotime($p['waktu_submit'])) : '-');
            $tfSheet->setCellValue("C{$tfRow}", $p['nama_petugas']);
            $tfSheet->setCellValue("D{$tfRow}", $p['jabatan']);
            $tfSheet->setCellValue("E{$tfRow}", $p['metode_pembayaran'] ?? '-');
            $tfSheet->setCellValue("F{$tfRow}", $p['nama_bank'] ?? '-');
            $tfSheet->setCellValueExplicit("G{$tfRow}", (string)($p['no_rekening'] ?? '-'), DataType::TYPE_STRING);
            $tfSheet->setCellValue("H{$tfRow}", $p['atas_nama'] ?? '-');
            $tfSheet->setCellValue("I{$tfRow}", $tot);
            $tfSheet->setCellValue("J{$tfRow}", (int)$p['status_distribusi'] === 1 ? 'Sudah Disalurkan' : ((int)$p['status_ttd'] === 1 ? 'Menunggu Salur' : 'Belum TTD'));
            $tfSheet->setCellValue("K{$tfRow}", !empty($p['waktu_distribusi']) ? date('d/m/Y H:i:s', strtotime($p['waktu_distribusi'])) : '-');
            $tfSheet->setCellValue("L{$tfRow}", $p['catatan_distribusi'] ?? '');

            $tfSheet->getStyle("I{$tfRow}")->getNumberFormat()->setFormatCode('#,##0');
            $tfSheet->getStyle("A{$tfRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $tfSheet->getStyle("J{$tfRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $tfRow++;
        }

        // Total Row TF
        $tfSheet->mergeCells("A{$tfRow}:H{$tfRow}");
        $tfSheet->setCellValue("A{$tfRow}", 'JUMLAH TOTAL');
        $tfSheet->setCellValue("I{$tfRow}", $grandTotalTf);
        $tfSheet->getStyle("I{$tfRow}")->getNumberFormat()->setFormatCode('#,##0');
        $tfSheet->getStyle("A{$tfRow}:L{$tfRow}")->getFont()->setBold(true);
        $tfSheet->getStyle("A{$tfRow}:H{$tfRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $tfSheet->getStyle("A{$tfRow}:L{$tfRow}")->applyFromArray($headerFill);
        $tfSheet->getStyle("A1:L{$tfRow}")->applyFromArray($borderAll);

        foreach (range('A', 'L') as $col) {
            $tfSheet->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);
        return $spreadsheet;
    }

    /**
     * Halaman Cetak SPJ FORM 900 KEU (Siap Print / Save PDF F4 Landscape)
     */
    public function cetakSpj($periodeId)
    {
        $ctx = $this->getUserContext();
        if ($ctx['role_id'] > 3) {
            return redirect()->to(base_url('tanda-terima-honor'))->with('error', 'Akses ditolak.');
        }

        $periodeId = (int)$periodeId;
        $periode = $this->getPeriodeIfAllowed($periodeId, $ctx);
        if (!$periode) {
            return redirect()->to(base_url('tanda-terima-honor'))->with('error', 'Periode tidak ditemukan.');
        }

        $komponens = $this->db->table('dtsen_honor_komponen')
            ->where('periode_id', $periodeId)
            ->orderBy('urutan', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $penerimas = $this->db->table('dtsen_honor_penerima')
            ->where('periode_id', $periodeId)
            ->where('is_berhak', 1)
            ->orderBy('no_urut', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $nominalRows = $this->db->table('dtsen_honor_nominal')
            ->where('periode_id', $periodeId)
            ->get()
            ->getResultArray();

        $nomMap = [];
        foreach ($nominalRows as $nr) {
            $nomMap[(int)$nr['penerima_id']][(int)$nr['komponen_id']] = $nr;
        }

        return view('dtsen/honor/v_honor_cetak_spj', [
            'title'        => 'Cetak SPJ - ' . $periode['nama_periode'],
            'periode'      => $periode,
            'komponens'    => $komponens,
            'penerimas'    => $penerimas,
            'nom_map'      => $nomMap,
            'bulan_fields' => self::BULAN_FIELDS,
        ]);
    }
}
