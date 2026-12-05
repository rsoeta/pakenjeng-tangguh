<?php

namespace App\Controllers\Dtsen;

use App\Libraries\FastTemplateProcessor;
use App\Models\Dtks\AuthModel;
use App\Models\Dtsen\DtsenArtModel;
use App\Models\Dtsen\DtsenSeModel;
use App\Models\Dtsen\DtsenUsulanBansosModel;
use App\Models\GenModel;
use App\Models\Dtks\Usulan22Model;
use App\Models\Dtks\BansosModel;
use CodeIgniter\Controller;

class UsulanBansos extends Controller
{
    protected $AuthModel;
    protected $artModel;
    protected $seModel;
    protected $usulanModel;
    protected $DtsenUsulanBansosModel;
    protected $BansosModel;
    protected $GenModel;
    protected $session;
    protected $request;
    protected $response;
    protected $validation;
    protected $db;

    public function __construct()
    {
        $this->AuthModel = new AuthModel();
        $this->artModel = new DtsenArtModel();
        $this->seModel = new DtsenSeModel();
        $this->usulanModel = new Usulan22Model();
        $this->DtsenUsulanBansosModel = new DtsenUsulanBansosModel();
        $this->BansosModel = new BansosModel();
        $this->GenModel = new GenModel();
        $this->db = \Config\Database::connect();

        helper(['opdtks_helper', 'opdtsen_helper']);
    }

    /**
     * 🏠 Halaman utama daftar usulan bansos
     */
    public function index()
    {
        $session = session();

        // 🔹 Ambil data user dari model Auth
        $userInfo = $this->AuthModel->getUserId();

        // 🔹 Ambil daftar program bansos dari database
        $bansosModel = new BansosModel();
        $bansos = $bansosModel->select('dbj_id, dbj_nama_bansos')
            ->where('is_active', 1)
            ->orderBy('dbj_id', 'ASC')
            ->findAll();

        $riwayatBa = $this->db->table('dtsen_berita_acara')
            ->where('kode_desa', (string) ($session->get('kode_desa') ?? ''))
            ->orderBy('tahun_data', 'DESC')
            ->orderBy('bulan_data', 'DESC')
            ->orderBy('created_at', 'DESC')
            ->get()
            ->getResultArray();

        // dd($bansos);

        // 🔹 Parsing wilayah_tugas → multi RW–RT (FINAL)
        $wilayahTugas = trim($userInfo['wilayah_tugas'] ?? '');
        $wilayahAktif = [];

        if (!empty($wilayahTugas)) {
            // contoh: 001:005,007|004:002
            $blocks = explode('|', $wilayahTugas);

            foreach ($blocks as $block) {
                [$rw, $rtList] = array_pad(explode(':', $block), 2, '');
                $rw = trim($rw);

                if ($rw !== '') {
                    $rts = array_filter(array_map('trim', explode(',', $rtList)));
                    $wilayahAktif[] = [
                        'rw'  => $rw,
                        'rts' => $rts
                    ];
                }
            }
        }

        // 🔹 Gabungkan data session dan database user
        $userData = array_merge(
            [
                'nama'        => $session->get('fullname') ?? '-',
                'username'    => $session->get('username') ?? '-',
                'kode_desa'   => $session->get('kode_desa') ?? '',
                'role_id'     => $session->get('role_id') ?? '',
                'level'       => $session->get('level') ?? '',
                'nik'         => $session->get('nik') ?? '',
                'user_image'  => 'default.png', // fallback default
            ],
            is_array($userInfo) ? $userInfo : []
        );

        $data = [
            'title'           => 'Usulan Bansos',
            'namaApp'         => nameApp(),
            'bansos'          => $bansos,
            'riwayat_ba'      => $riwayatBa,
            'user_login'      => $userData,
            'wilayah_aktif'   => $wilayahAktif, // ✅ GANTI INI
            'statusRole'      => $this->GenModel->getStatusRole(),
            // 🚀 SUNTIKAN DATA DEADLINE UNTUK OFFCANVAS PENGATURAN AKSES
            'deadline'         => $this->GenModel->getDeadline(),
            'deadline_general' => $this->GenModel->getDeadlinePpks(),
        ];

        return view('dtsen/usulan_bansos/v_usulan_bansos', $data);
    }

    /**
     * 🔍 Cari individu berdasarkan NIK
     * 🔐 Dibatasi wilayah_tugas user login (multi RW–RT) & Kode Desa
     * 🛡️ Anti Data Ganda, Bypass Soft Delete, & Info Status PBI Aktif
     */
    public function searchArt()
    {
        // Bersihkan input agar murni hanya mengeksekusi angka NIK
        $term = preg_replace('/\D/', '', trim((string) $this->request->getGet('q')));
        if (strlen($term) < 3) {
            return $this->response->setJSON(['results' => []]);
        }

        $user = $this->AuthModel->getUserId();
        $kodeDesa = $user['kode_desa'] ?? session()->get('kode_desa');
        $wilayahTugas = trim($user['wilayah_tugas'] ?? '');

        $builder = $this->artModel
            ->select("
                dtsen_art.nik,
                dtsen_art.nama,
                dtsen_art.hubungan_keluarga AS shdk,
                (SELECT jenis_shdk FROM tb_shdk WHERE id = dtsen_art.hubungan_keluarga) AS shdk_nama,
                dtsen_rt.rw,
                dtsen_rt.rt,
                pbi.status_kepesertaan AS pbi_status,
                pbi.jenis_kepesertaan AS pbi_jenis
            ")
            ->join('dtsen_kk', 'dtsen_kk.id_kk = dtsen_art.id_kk AND dtsen_kk.deleted_at IS NULL', 'left')
            ->join('dtsen_rt', 'dtsen_rt.id_rt = dtsen_kk.id_rt', 'left')
            // 🚀 INTEGRASI PBI: Cek apakah NIK ini berstatus Aktif di pbi_master_data
            ->join('pbi_master_data pbi', "pbi.nik = dtsen_art.nik AND pbi.status_kepesertaan = 'Aktif'", 'left')
            ->where('dtsen_art.deleted_at IS NULL')
            ->where('dtsen_kk.deleted_at IS NULL');

        // 🔐 Kunci kepemilikan data level desa
        if (!empty($kodeDesa)) {
            $builder->where('dtsen_rt.kode_desa', $kodeDesa);
        }

        // 🎯 Pencarian murni berdasarkan NIK
        $builder->like('dtsen_art.nik', $term)
            ->groupBy('dtsen_art.nik')
            ->limit(10);

        /* =====================================================
           🔐 PARSE wilayah_tugas → pasangan RW–RT (KUNCI)
           ===================================================== */
        if (!empty($wilayahTugas)) {
            $wilayahPairs = [];
            $blocks = explode('|', $wilayahTugas);

            foreach ($blocks as $block) {
                [$rw, $rtList] = array_pad(explode(':', $block), 2, '');
                $rw = trim($rw);

                foreach (explode(',', $rtList) as $rt) {
                    $rt = trim($rt);
                    if ($rw !== '' && $rt !== '') {
                        $wilayahPairs[] = [
                            'rw' => $rw,
                            'rt' => $rt
                        ];
                    }
                }
            }

            if (!empty($wilayahPairs)) {
                $builder->groupStart();
                foreach ($wilayahPairs as $pair) {
                    $builder->orGroupStart()
                        ->where('dtsen_rt.rw', $pair['rw'])
                        ->where('dtsen_rt.rt', $pair['rt'])
                        ->groupEnd();
                }
                $builder->groupEnd();
            }
        }

        $rows = $builder->get()->getResultArray();

        $results = array_map(function ($row) {
            $isPbiAktif = (strtoupper(trim($row['pbi_status'] ?? '')) === 'AKTIF');
            return [
                'id'           => $row['nik'],
                'text'         => $row['nik'] . ' - ' . strtoupper($row['nama']),
                'nik'          => $row['nik'],
                'nama'         => $row['nama'],
                'shdk'         => (int) ($row['shdk'] ?? 0),
                'shdk_nama'    => $row['shdk_nama'] ?? '-',
                'rw'           => $row['rw'] ?? '',
                'rt'           => $row['rt'] ?? '',
                'is_pbi_aktif' => $isPbiAktif,
                'pbi_jenis'    => $row['pbi_jenis'] ?? 'PBI-JKN'
            ];
        }, $rows);

        return $this->response->setJSON([
            'results' => $results
        ]);
    }

    /**
     * 🔎 Cek kategori desil & Status PBI Aktif berdasarkan NIK
     * 🔐 Terproteksi kepemilikan wilayah desa & Soft Delete KK
     */
    public function checkDesil()
    {
        $nik = trim((string) $this->request->getGet('nik'));
        $kodeDesa = session()->get('kode_desa');

        if (!$nik) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Parameter NIK tidak diberikan.'
            ]);
        }

        try {
            // 1️⃣ Ambil id_kk dari dtsen_art dan pastikan KK-nya berstatus AKTIF & sesuai Desa
            $artBuilder = $this->artModel
                ->select('dtsen_art.id_kk, dtsen_rt.kode_desa')
                ->join('dtsen_kk', 'dtsen_kk.id_kk = dtsen_art.id_kk', 'left')
                ->join('dtsen_rt', 'dtsen_rt.id_rt = dtsen_kk.id_rt', 'left')
                ->where('dtsen_art.nik', $nik)
                ->where('dtsen_art.deleted_at IS NULL')
                ->where('dtsen_kk.deleted_at IS NULL');

            if (!empty($kodeDesa)) {
                $artBuilder->where('dtsen_rt.kode_desa', $kodeDesa);
            }

            $art = $artBuilder->orderBy('dtsen_art.id_art', 'DESC')->first();

            if (!$art || empty($art['id_kk'])) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Data individu tidak ditemukan di wilayah Anda atau KK sudah tidak aktif.'
                ]);
            }

            // 2️⃣ Ambil kategori_desil dari dtsen_se
            $se = $this->seModel
                ->select('kategori_desil')
                ->where('id_kk', $art['id_kk'])
                ->first();

            // 3️⃣ 🚀 CEK STATUS KEPESERTAAN DI PBI MASTER DATA
            $pbiBuilder = $this->db->table('pbi_master_data')
                ->select('id, no_kis, jenis_kepesertaan, status_kepesertaan')
                ->where('nik', $nik)
                ->where('status_kepesertaan', 'Aktif');

            if (!empty($kodeDesa)) {
                $pbiBuilder->where('kode_desa', $kodeDesa);
            }

            $pbiAktif = $pbiBuilder->get()->getRowArray();

            if ($se && isset($se['kategori_desil'])) {
                return $this->response->setJSON([
                    'success'        => true,
                    'kategori_desil' => (int) $se['kategori_desil'],
                    'is_pbi_aktif'   => !empty($pbiAktif),
                    'pbi_info'       => $pbiAktif ? [
                        'no_kis'            => $pbiAktif['no_kis'] ?? '-',
                        'jenis_kepesertaan' => $pbiAktif['jenis_kepesertaan'] ?? 'PBI-JKN'
                    ] : null
                ]);
            }

            return $this->response->setJSON([
                'success' => false,
                'message' => 'Data desil tidak tersedia untuk KK ini.'
            ]);
        } catch (\Throwable $e) {
            log_message('error', "[checkDesil] ERROR: {$e->getMessage()}");
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Terjadi kesalahan server saat memeriksa kelayakan.'
            ]);
        }
    }

    /**
     * 💾 Simpan usulan bansos baru
     * 🔐 Dilengkapi validasi SHDK – DESIL – PROGRAM – MASTER PBI AKTIF
     */
    public function save()
    {
        $request = service('request');

        $nik     = preg_replace('/\D/', '', trim((string) $request->getPost('nik_peserta')));
        $program = (int) $request->getPost('program_bansos');
        $catatan = trim(strip_tags((string) $request->getPost('catatan')));

        $kodeDesa = session()->get('kode_desa');
        $db = db_connect();

        /* =====================================================
           1️⃣ Validasi ART & Kepemilikan Wilayah Desa
           ===================================================== */
        $artBuilder = $db->table('dtsen_art')
            // 🚀 PERBAIKAN: Tambahkan dtsen_kk.no_kk di sini agar Nomor KK ikut terbawa
            ->select('dtsen_art.*, dtsen_kk.no_kk, dtsen_rt.kode_desa')
            ->join('dtsen_kk', 'dtsen_kk.id_kk = dtsen_art.id_kk', 'left')
            ->join('dtsen_rt', 'dtsen_rt.id_rt = dtsen_kk.id_rt', 'left')
            ->where('dtsen_art.nik', $nik)
            ->where('dtsen_art.deleted_at IS NULL')
            ->where('dtsen_kk.deleted_at IS NULL');

        if (!empty($kodeDesa)) {
            $artBuilder->where('dtsen_rt.kode_desa', $kodeDesa);
        }

        $art = $artBuilder->orderBy('dtsen_art.id_art', 'DESC')->get()->getRowArray();

        if (!$art) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Data individu tidak ditemukan atau di luar wilayah kerja Anda.'
            ]);
        }

        /* =====================================================
           2️⃣ Cek Nama Program yang Dipilih (Deteksi Apakah PBI)
           ===================================================== */
        $rowProgram = $db->table('dtks_bansos_jenis')
            ->select('dbj_id, dbj_nama_bansos')
            ->where('dbj_id', $program)
            ->get()
            ->getRowArray();

        if (!$rowProgram) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Program bantuan sosial tidak valid.'
            ]);
        }

        // Deteksi apakah program ini adalah PBI (baik berdasarkan ID = 5 maupun teks 'PBI')
        $namaProgramUpper = strtoupper(trim($rowProgram['dbj_nama_bansos'] ?? ''));
        $isProgramPbi = ($program === 5 || strpos($namaProgramUpper, 'PBI') !== false);

        /* =====================================================
           3️⃣ 🚀 GATEKEEPER PBI AKTIF: Tolak jika sudah PBI Aktif!
           ===================================================== */
        if ($isProgramPbi) {
            $cekPbiBuilder = $db->table('pbi_master_data')
                ->select('id, jenis_kepesertaan, no_kis')
                ->where('nik', $nik)
                ->where('status_kepesertaan', 'Aktif');

            if (!empty($kodeDesa)) {
                $cekPbiBuilder->where('kode_desa', $kodeDesa);
            }

            $sudahPbiAktif = $cekPbiBuilder->get()->getRowArray();

            if ($sudahPbiAktif) {
                $jenisPbi = $sudahPbiAktif['jenis_kepesertaan'] ?: 'PBI-JKN';
                return $this->response->setJSON([
                    'success' => false,
                    'message' => "Pengajuan ditolak! Warga dengan NIK {$nik} sudah terdaftar sebagai peserta {$jenisPbi} AKTIF."
                ]);
            }
        }

        /* =====================================================
           4️⃣ Validasi DESIL & PROGRAM BANSOS (Aturan Kemensos)
           ===================================================== */
        $se = $db->table('dtsen_se')
            ->where('id_kk', $art['id_kk'])
            ->get()
            ->getRowArray();

        $desil = (int) ($se['kategori_desil'] ?? 0);

        if ($desil <= 0 || $desil > 5) {
            return $this->response->setJSON([
                'success' => false,
                'message' => "Kategori Desil {$desil} tidak memenuhi syarat kelayakan usulan bansos."
            ]);
        }

        if ($desil === 5 && !$isProgramPbi) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Desil 5 HANYA diperbolehkan untuk program PBI-JK.'
            ]);
        }

        /* =====================================================
           5️⃣ VALIDASI SHDK × DESIL × PROGRAM
           ===================================================== */
        $shdk = (int) ($art['hubungan_keluarga'] ?? 0);

        if ($shdk !== 1 && $shdk !== 3) {
            if (!$isProgramPbi) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Anggota keluarga selain Kepala Keluarga & Istri hanya diperbolehkan untuk usulan PBI.'
                ]);
            }
        }

        // /* =====================================================
        //    6️⃣ Cek Duplikasi Bulan Berjalan
        //    ===================================================== */
        // $cekDuplikat = $db->table('dtsen_usulan_bansos')
        //     ->where('nik', $nik)
        //     ->where('MONTH(created_at)', date('m'))
        //     ->where('YEAR(created_at)', date('Y'))
        //     ->countAllResults();

        // if ($cekDuplikat > 0) {
        //     return $this->response->setJSON([
        //         'success' => false,
        //         'message' => 'Usulan untuk NIK ini sudah pernah dibuat pada bulan ini.'
        //     ]);
        // }
        /* =====================================================
           4️⃣ 🚀 CEK DUPLIKASI & PEMBATASAN KELUARGA (BERBASIS NO KK)
           - PKH / Sembako (Non-PBI): Maksimal 1 usulan per No. KK per bulan!
           - PBI-JK: Pengecualian, boleh multiple dalam 1 KK.
           ===================================================== */
        $idKk = $art['id_kk'];
        $noKk = $art['no_kk'] ?? '-';

        // Ambil daftar usulan aktif (selain ditolak) pada KK yang sama di bulan & tahun berjalan
        $builderCekKk = $db->table('dtsen_usulan_bansos us')
            ->select('us.id, us.nik, us.program_bansos, dbj.dbj_nama_bansos')
            ->join('dtsen_art a', 'a.nik = us.nik', 'left')
            // 🚀 INI BARIS PENYELAMATNYA: Join tabel bansos agar alias 'dbj' dikenali database
            ->join('dtks_bansos_jenis dbj', 'dbj.dbj_id = us.program_bansos', 'left')
            ->where('a.id_kk', $idKk)
            ->where('us.status !=', 'ditolak')
            ->where('MONTH(us.created_at)', date('m'))
            ->where('YEAR(us.created_at)', date('Y'));

        $usulanExistingKk = $builderCekKk->get()->getResultArray();

        foreach ($usulanExistingKk as $existing) {
            // Jika NIK yang diusulkan persis sama (duplikasi individu langsung)
            if ($existing['nik'] === $nik) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Usulan untuk NIK ini sudah pernah dibuat pada bulan ini.'
                ]);
            }

            // Jika program yang ingin diajukan saat ini BUKAN PBI, 
            // DAN di KK ini sudah ada usulan non-PBI (PKH/Sembako) pada bulan ini -> TOLAK!
            $existingNamaProg = strtoupper(trim($existing['dbj_nama_bansos'] ?? ''));
            $existingIsPbi    = ($existing['program_bansos'] === 5 || strpos($existingNamaProg, 'PBI') !== false);

            if (!$isProgramPbi && !$existingIsPbi) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => "Pengajuan ditolak! Dalam 1 Keluarga (No. KK: {$noKk}) pada bulan ini sudah terdapat usulan bansos reguler ({$existing['dbj_nama_bansos']}). Setiap KK hanya diperbolehkan 1 usulan PKH/Sembako per periode."
                ]);
            }
        }

        /* =====================================================
           7️⃣ Simpan Data & Update Flag ART
           ===================================================== */
        $this->DtsenUsulanBansosModel->insert([
            'id_kk'          => $art['id_kk'],
            'nik'            => $nik,
            'program_bansos' => $program,
            'catatan'        => $catatan,
            'status'         => 'draft',
            'created_at'     => date('Y-m-d H:i:s'),
            'created_by'     => session()->get('nik') ?? 'system',
        ]);

        $db->table('dtsen_art')
            ->where('id_art', $art['id_art'])
            ->update([
                'usulan_status'    => 'draft',
                'is_usulan_bansos' => 1
            ]);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Usulan bansos berhasil disimpan!'
        ]);
    }

    /**
     * 🚫 Tolak usulan bansos (Audit Trail: status = ditolak + catatan alasan + notifikasi WA)
     */
    public function tolak($id = null)
    {
        try {
            $session = session();
            $roleId  = (int) $session->get('role_id');
            $userNik = $session->get('nik') ?? $session->get('user_nik') ?? 'system';

            // 🔒 Hanya role 1..3 yang berhak menolak usulan
            if ($roleId <= 0 || $roleId > 3) {
                log_message('warning', "[tolak] Akses ditolak untuk role_id={$roleId}, user={$userNik}");
                return $this->response->setStatusCode(403)->setJSON([
                    'success'   => false,
                    'message'   => 'Anda tidak memiliki hak untuk menolak usulan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $usulanId = filter_var($id, FILTER_VALIDATE_INT);
            if ($usulanId === false || $usulanId <= 0) {
                return $this->response->setStatusCode(400)->setJSON([
                    'success'   => false,
                    'message'   => 'ID usulan tidak valid.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $alasan = trim(strip_tags((string) $this->request->getPost('alasan')));
            if ($alasan === '') {
                return $this->response->setStatusCode(422)->setJSON([
                    'success'   => false,
                    'message'   => 'Alasan penolakan wajib diisi.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $usulan = $this->findUsulanWithWilayah($usulanId);
            if (!$usulan) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success'   => false,
                    'message'   => 'Data usulan tidak ditemukan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];
            $wilayahFilter = $this->getUsulanWilayahFilter($userInfo, $roleId);

            if (!DtsenUsulanBansosModel::isRecordAllowed(
                $wilayahFilter,
                $roleId,
                $usulan['kode_desa'] ?? null,
                $usulan['rw'] ?? null,
                $usulan['rt'] ?? null
            )) {
                log_message('warning', "[tolak] IDOR/Wilayah ditolak untuk usulan ID {$usulanId}, user={$userNik}");
                return $this->response->setStatusCode(403)->setJSON([
                    'success'   => false,
                    'message'   => 'Anda tidak memiliki akses ke wilayah data usulan ini.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            if (($usulan['status'] ?? '') !== 'draft') {
                return $this->response->setStatusCode(422)->setJSON([
                    'success'   => false,
                    'message'   => 'Hanya usulan berstatus Draft yang dapat ditolak.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $existingCatatan = trim((string) ($usulan['catatan'] ?? ''));
            $catatanBaru = $existingCatatan !== ''
                ? "Alasan penolakan: {$alasan} | Catatan awal: {$existingCatatan}"
                : $alasan;

            $this->db->transBegin();

            $updated = $this->DtsenUsulanBansosModel->update($usulanId, [
                'status'     => 'ditolak',
                'catatan'    => $catatanBaru,
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $userNik,
            ]);

            if (!$updated) {
                $this->db->transRollback();
                return $this->response->setStatusCode(500)->setJSON([
                    'success'   => false,
                    'message'   => 'Gagal memperbarui status penolakan usulan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $this->syncArtUsulanStatus(
                (string) ($usulan['nik'] ?? ''),
                !empty($usulan['id_kk']) ? (int) $usulan['id_kk'] : null,
                'ditolak'
            );

            if (!$this->db->transStatus()) {
                $this->db->transRollback();
                return $this->response->setStatusCode(500)->setJSON([
                    'success'   => false,
                    'message'   => 'Gagal menyimpan perubahan penolakan ke database.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $this->db->transCommit();

            $waResult = $this->sendWaRejected($usulan, $alasan);

            log_message('info', "[tolak] ID {$usulanId} ditolak oleh " . ($session->get('fullname') ?? $userNik) . ". WA sent=" . ($waResult['sent'] ? 'true' : 'false'));

            return $this->response->setJSON([
                'success'   => true,
                'message'   => 'Usulan berhasil ditolak.',
                'wa_sent'   => $waResult['sent'],
                'wa_reason' => $waResult['reason'],
                'wa_url'    => $waResult['wa_url'],
                'csrfToken' => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            log_message('error', '[tolak] Error: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success'   => false,
                'message'   => 'Terjadi kesalahan server saat menolak usulan.',
                'csrfToken' => csrf_hash(),
            ]);
        }
    }

    /**
     * 🗑️ Hapus usulan bansos
     */
    public function delete($id = null)
    {
        try {
            $session = session();
            $role_id = (int) $session->get('role_id');
            $userNik = $session->get('nik') ?? $session->get('user_nik') ?? 'system';

            // 🔒 Proteksi: hanya operator dan di bawahnya (role_id 1..4)
            if ($role_id <= 0 || $role_id > 4) {
                return $this->response->setStatusCode(403)->setJSON([
                    'success'   => false,
                    'message'   => 'Anda tidak memiliki izin untuk menghapus data.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $usulanId = filter_var($id, FILTER_VALIDATE_INT);
            if ($usulanId === false || $usulanId <= 0) {
                return $this->response->setStatusCode(400)->setJSON([
                    'success'   => false,
                    'message'   => 'ID usulan tidak valid.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $data = $this->findUsulanWithWilayah($usulanId);
            if (!$data) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success'   => false,
                    'message'   => 'Data usulan tidak ditemukan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];
            $wilayahFilter = $this->getUsulanWilayahFilter($userInfo, $role_id);

            if (!DtsenUsulanBansosModel::isRecordAllowed(
                $wilayahFilter,
                $role_id,
                $data['kode_desa'] ?? null,
                $data['rw'] ?? null,
                $data['rt'] ?? null
            )) {
                log_message('warning', "[delete] IDOR/Wilayah ditolak untuk usulan ID {$usulanId}, user={$userNik}");
                return $this->response->setStatusCode(403)->setJSON([
                    'success'   => false,
                    'message'   => 'Anda tidak memiliki akses untuk menghapus data wilayah ini.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            if (($data['status'] ?? '') !== 'draft') {
                return $this->response->setStatusCode(422)->setJSON([
                    'success'   => false,
                    'message'   => 'Hanya usulan berstatus Draft yang dapat dihapus.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $this->db->transBegin();

            // 🚮 Lakukan penghapusan & sinkronkan flag pada dtsen_art
            $deleted = $this->DtsenUsulanBansosModel->delete($usulanId);
            if (!$deleted) {
                $this->db->transRollback();
                return $this->response->setStatusCode(500)->setJSON([
                    'success'   => false,
                    'message'   => 'Gagal menghapus data usulan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $this->syncArtUsulanStatus(
                (string) ($data['nik'] ?? ''),
                !empty($data['id_kk']) ? (int) $data['id_kk'] : null,
                null
            );

            if (!$this->db->transStatus()) {
                $this->db->transRollback();
                return $this->response->setStatusCode(500)->setJSON([
                    'success'   => false,
                    'message'   => 'Gagal menyelesaikan penghapusan data usulan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $this->db->transCommit();

            return $this->response->setJSON([
                'success'   => true,
                'message'   => 'Data usulan berhasil dihapus.',
                'csrfToken' => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            log_message('error', '[delete] Error: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success'   => false,
                'message'   => 'Terjadi kesalahan server saat menghapus data.',
                'csrfToken' => csrf_hash(),
            ]);
        }
    }

    public function getDataBulanIni()
    {
        $session = session();
        $roleId = (int) $session->get('role_id');

        $bulan  = $this->request->getVar('bulan');
        $tahun  = $this->request->getVar('tahun');

        $status     = $this->request->getVar('status');
        $program    = $this->request->getVar('program');
        $createdBy  = $this->request->getVar('created_by');
        $rw         = $this->request->getVar('rw');
        $rt         = $this->request->getVar('rt');
        $userInfo   = $this->AuthModel->getUserId();
        $userInfo   = is_array($userInfo) ? $userInfo : [];

        $builder = $this->db->table('dtsen_usulan_bansos')
            ->select("
            dtsen_usulan_bansos.*,
            dtsen_kk.no_kk, 
            dtsen_kk.alamat,      
            rt.rt,
            rt.rw,
            dtsen_art.nama,
            dtsen_art.tanggal_lahir,
            dbj.dbj_nama_bansos,
            u1.fullname AS created_by_name,
            u1.nope    AS created_by_nope,
            u2.fullname AS updated_by_name
        ")
            // 🚀 BUG FIX: Filter soft-delete langsung di dalam JOIN
            ->join('dtsen_kk', 'dtsen_kk.id_kk = dtsen_usulan_bansos.id_kk AND dtsen_kk.deleted_at IS NULL', 'left')
            ->join('dtsen_rt rt', 'rt.id_rt = dtsen_kk.id_rt', 'left')
            ->join('dtsen_art', 'dtsen_art.nik = dtsen_usulan_bansos.nik AND dtsen_art.deleted_at IS NULL', 'left')
            ->join('dtks_bansos_jenis dbj', 'dbj.dbj_id = dtsen_usulan_bansos.program_bansos', 'left')
            ->join('dtks_users u1', 'u1.nik = dtsen_usulan_bansos.created_by', 'left')
            ->join('dtks_users u2', 'u2.nik = dtsen_usulan_bansos.updated_by', 'left')
            // 🚀 BUG FIX: Sabuk pengaman agar 1 ID Usulan hanya dirender 1 baris
            ->groupBy('dtsen_usulan_bansos.id');

        // 👉 DEFAULT hanya jika dua-duanya kosong
        if (empty($bulan) && empty($tahun)) {
            $bulan = date('m');
            $tahun = date('Y');
        }

        // 👉 FILTER DINAMIS
        if (!empty($bulan)) {
            $builder->where('MONTH(dtsen_usulan_bansos.created_at)', $bulan);
        }

        if (!empty($tahun)) {
            $builder->where('YEAR(dtsen_usulan_bansos.created_at)', $tahun);
        }

        // 👉 FILTER TAMBAHAN
        if (!empty($status)) {
            $builder->where('dtsen_usulan_bansos.status', $status);
        }

        if (!empty($program)) {
            $builder->where('dtsen_usulan_bansos.program_bansos', $program);
        }

        if (!empty($createdBy)) {
            $builder->where('dtsen_usulan_bansos.created_by', $createdBy);
        }

        $this->DtsenUsulanBansosModel->filterUsulanByWilayah(
            $builder,
            $this->getUsulanWilayahFilter($userInfo, $roleId, $rw, $rt),
            $roleId
        );

        $builder->orderBy('dtsen_usulan_bansos.created_at', 'ASC');

        try {
            $data = $builder->get()->getResultArray();
            $programCounts = [];
            $uniqueRecipients = [];
            $uniqueHouseholds = [];
            foreach ($data as $row) {
                $programName = trim((string) ($row['dbj_nama_bansos'] ?? '')) ?: 'Program tidak diketahui';
                if (!isset($programCounts[$programName])) {
                    $programCounts[$programName] = [
                        'count' => 0,
                        'jiwa' => [],
                        'kk' => [],
                    ];
                }
                $programCounts[$programName]['count']++;

                $nikPenerima = trim((string) ($row['nik'] ?? ''));
                if ($nikPenerima !== '') {
                    $uniqueRecipients[$nikPenerima] = true;
                    $programCounts[$programName]['jiwa'][$nikPenerima] = true;
                }

                $noKk = trim((string) ($row['no_kk'] ?? ''));
                if ($noKk !== '') {
                    $uniqueHouseholds[$noKk] = true;
                    $programCounts[$programName]['kk'][$noKk] = true;
                }
            }
            ksort($programCounts, SORT_NATURAL | SORT_FLAG_CASE);
            $summary = [
                'total' => count($data),
                'jiwa' => count($uniqueRecipients),
                'kk' => count($uniqueHouseholds),
                'programs' => array_map(
                    static fn($name, $counts) => [
                        'name' => $name,
                        'count' => $counts['count'],
                        'jiwa' => count($counts['jiwa']),
                        'kk' => count($counts['kk']),
                    ],
                    array_keys($programCounts),
                    array_values($programCounts)
                ),
            ];
            log_message('info', "✅ getDataBulanIni() memuat " . count($data) . " data untuk role={$roleId}, status={$status}, bulan={$bulan}, tahun={$tahun}");
            return $this->response->setJSON(['data' => $data, 'summary' => $summary]);
        } catch (\Throwable $e) {
            log_message('error', "❌ getDataBulanIni() error: " . $e->getMessage());
            return $this->response->setJSON(['data' => [], 'error' => $e->getMessage()]);
        }
    }

    private function getUsulanWilayahFilter(array $userInfo, int $roleId, $rw = null, $rt = null): array
    {
        return [
            'kode_desa' => $roleId >= 3
                ? ($userInfo['kode_desa'] ?? session()->get('kode_desa'))
                : null,
            'rw' => $rw,
            'rt' => $rt,
            'wilayah_tugas' => $userInfo['wilayah_tugas'] ?? session()->get('wilayah_tugas'),
            'level' => $userInfo['level'] ?? session()->get('level'),
        ];
    }

    /**
     * API: check-deadline
     * Mengembalikan { allowed: bool, start: datetime, end: datetime }
     */
    public function checkDeadline()
    {
        try {
            $roleId = session()->get('role_id');

            $db = \Config\Database::connect();
            $dataWaktu = $db->table('dtks_deadline')
                ->where('dd_role', $roleId)
                ->get()->getRowArray();

            if (!$dataWaktu) {
                return $this->response->setJSON([
                    'allowed' => false,
                    'message' => 'Deadline tidak ditemukan.'
                ]);
            }

            // Pastikan semua DateTime memakai Asia/Jakarta
            $tz = new \DateTimeZone('Asia/Jakarta');

            $start = new \DateTime($dataWaktu['dd_waktu_start'], $tz);
            $end   = new \DateTime($dataWaktu['dd_waktu_end'], $tz);
            $now   = new \DateTime('now', $tz);

            $allowed = ($now >= $start && $now <= $end);

            return $this->response->setJSON([
                'allowed' => $allowed,
                'start'   => $start->format('Y-m-d H:i:s'),
                'end'     => $end->format('Y-m-d H:i:s'),
                'now'     => $now->format('Y-m-d H:i:s')
            ]);
        } catch (\Throwable $e) {
            log_message('error', '[checkDeadline] ' . $e->getMessage());
            return $this->response->setJSON(['allowed' => false]);
        }
    }

    public function verifikasi($id)
    {
        try {
            $session = session();
            $roleId = (int) $session->get('role_id');
            $userNik = $session->get('nik') ?? $session->get('user_nik') ?? null;

            // Hanya role 1..3 yang boleh verifikasi
            if ($roleId > 3) {
                log_message('warning', "[verifikasi] Akses ditolak untuk role_id={$roleId}, user={$userNik}");
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Anda tidak memiliki hak untuk melakukan verifikasi.'
                ])->setStatusCode(403);
            }

            $usulan = $this->DtsenUsulanBansosModel->find($id);
            if (!$usulan) {
                return $this->response->setJSON(['success' => false, 'message' => 'Data tidak ditemukan.'])->setStatusCode(404);
            }

            // Optional: jika ingin membatasi verifikasi hanya untuk usulan di bulan ini juga, cek tanggal created_at
            // $bulan = date('m'); $tahun = date('Y'); if (date('m', strtotime($usulan['created_at'])) != $bulan) { ... }

            // Update status
            $this->DtsenUsulanBansosModel->update($id, [
                'status'     => 'diverifikasi',
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $userNik
            ]);

            // Ambil ulang data lengkap untuk WA
            $usulanLengkap = $this->DtsenUsulanBansosModel
                ->select("
                            dtsen_usulan_bansos.*,
                            dtsen_art.nama,
                            dbj.dbj_nama_bansos,
                            u1.fullname AS created_by_name,
                            u1.nope    AS created_by_nope
                        ")
                ->join('dtsen_art', 'dtsen_art.nik = dtsen_usulan_bansos.nik', 'left')
                ->join('dtks_bansos_jenis dbj', 'dbj.dbj_id = dtsen_usulan_bansos.program_bansos', 'left')
                ->join('dtks_users u1', 'u1.nik = dtsen_usulan_bansos.created_by', 'left')
                ->where('dtsen_usulan_bansos.id', $id)
                ->first();

            // Kirim WA ke petugas entri
            try {
                if (!empty($usulanLengkap['created_by_nope'])) {
                    $this->sendWaVerified($usulanLengkap);
                } else {
                    log_message('warning', "[WA Verified] Nomor petugas kosong untuk usulan ID {$id}");
                }
            } catch (\Throwable $waError) {
                log_message('error', '[WA Verified] Gagal kirim WA: ' . $waError->getMessage());
            }

            log_message('info', "[verifikasi] ID {$id} diverifikasi oleh " . ($session->get('fullname') ?? $userNik));
            return $this->response->setJSON(['success' => true, 'message' => 'Usulan berhasil diverifikasi.']);
        } catch (\Throwable $e) {
            log_message('error', "[verifikasi] Error: " . $e->getMessage());
            return $this->response->setJSON(['success' => false, 'message' => 'Terjadi kesalahan server.']);
        }
    }

    private function sendWaVerified(array $usulan)
    {
        $nomorWA = preg_replace('/[^0-9]/', '', $usulan['created_by_nope']);

        // Normalisasi ke format 62
        if (substr($nomorWA, 0, 1) === '0') {
            $nomorWA = '62' . substr($nomorWA, 1);
        }

        // $tanggal = date('d-m-Y H:i');
        // === Format tanggal Indonesia ===
        $hari = [
            'Sunday'    => 'Minggu',
            'Monday'    => 'Senin',
            'Tuesday'   => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday'  => 'Kamis',
            'Friday'    => 'Jumat',
            'Saturday'  => 'Sabtu'
        ];

        $bulan = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember'
        ];

        $now  = date('Y-m-d H:i:s');
        $hariIndo = $hari[date('l', strtotime($now))];
        $tgl      = date('d', strtotime($now));
        $bln      = $bulan[intval(date('m', strtotime($now)))];
        $thn      = date('Y', strtotime($now));
        $jam      = date('H:i', strtotime($now)) . " WIB";

        $tanggalLengkap = "{$hariIndo}, {$tgl} {$bln} {$thn}, {$jam}";

        $pesan = "== SINDEN System ==\n"
            . "🔔 *Notifikasi Verifikasi Usulan Bansos*\n\n"
            . "Halo {$usulan['created_by_name']},\n\n"
            . "Usulan atas nama:\n"
            . "> Nama   : *{$usulan['nama']}*\n"
            . "> NIK    : {$usulan['nik']}\n"
            . "> Program: {$usulan['dbj_nama_bansos']}\n"
            . "> Status : *Berhasil diverifikasi*\n\n"
            . "*_Waktu: {$tanggalLengkap}_*";

        $wa = new \App\Libraries\WaService();
        $send = $wa->sendText($nomorWA, $pesan);

        log_message('info', "[WA Verified] Terkirim ke {$nomorWA}");
    }

    /**
     * Ambil satu data usulan beserta info pemohon, program, pengusul, dan wilayah RT/RW/Desa.
     */
    private function findUsulanWithWilayah(int $id): ?array
    {
        $row = $this->db->table('dtsen_usulan_bansos')
            ->select("
                dtsen_usulan_bansos.*,
                dtsen_art.nama,
                dbj.dbj_nama_bansos,
                u1.fullname AS created_by_name,
                u1.nope AS created_by_nope,
                rt.kode_desa,
                rt.rw,
                rt.rt
            ")
            ->join('dtsen_kk', 'dtsen_kk.id_kk = dtsen_usulan_bansos.id_kk', 'left')
            ->join('dtsen_rt rt', 'rt.id_rt = dtsen_kk.id_rt', 'left')
            ->join('dtsen_art', 'dtsen_art.nik = dtsen_usulan_bansos.nik AND dtsen_art.deleted_at IS NULL', 'left')
            ->join('dtks_bansos_jenis dbj', 'dbj.dbj_id = dtsen_usulan_bansos.program_bansos', 'left')
            ->join('dtks_users u1', 'u1.nik = dtsen_usulan_bansos.created_by', 'left')
            ->where('dtsen_usulan_bansos.id', $id)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Sinkronkan kolom is_usulan_bansos dan usulan_status pada dtsen_art
     * berdasarkan apakah NIK masih memiliki usulan aktif selain 'ditolak'.
     */
    private function syncArtUsulanStatus(string $nik, ?int $idKk = null, ?string $fallbackStatus = null): void
    {
        $nik = trim($nik);
        if ($nik === '') {
            return;
        }

        $activeBuilder = $this->db->table('dtsen_usulan_bansos')
            ->select('status')
            ->where('nik', $nik)
            ->where('status !=', 'ditolak');

        if ($idKk !== null && $idKk > 0) {
            $activeBuilder->where('id_kk', $idKk);
        }

        $activeUsulan = $activeBuilder
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        $artUpdate = $this->db->table('dtsen_art')
            ->where('nik', $nik)
            ->where('deleted_at IS NULL');

        if ($idKk !== null && $idKk > 0) {
            $artUpdate->where('id_kk', $idKk);
        }

        if ($activeUsulan) {
            $mappedStatus = $activeUsulan['status'] === 'disetujui'
                ? 'diverifikasi'
                : ($activeUsulan['status'] ?: 'draft');

            $artUpdate->update([
                'is_usulan_bansos' => 1,
                'usulan_status'    => $mappedStatus,
            ]);
            return;
        }

        $artUpdate->update([
            'is_usulan_bansos' => 0,
            'usulan_status'    => $fallbackStatus === 'ditolak' ? 'ditolak' : 'draft',
        ]);
    }

    /**
     * Kirim notifikasi WA penolakan usulan via WaService dan siapkan fallback URL wa.me.
     */
    private function sendWaRejected(array $usulan, string $alasan): array
    {
        $wa = new \App\Libraries\WaService();
        $nomorWA = $wa->normalizeNumber((string) ($usulan['created_by_nope'] ?? ''));

        $hari = [
            'Sunday'    => 'Minggu',
            'Monday'    => 'Senin',
            'Tuesday'   => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday'  => 'Kamis',
            'Friday'    => 'Jumat',
            'Saturday'  => 'Sabtu'
        ];

        $bulanIndo = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $now      = date('Y-m-d H:i:s');
        $hariIndo = $hari[date('l', strtotime($now))];
        $tgl      = date('d', strtotime($now));
        $bln      = $bulanIndo[intval(date('m', strtotime($now)))];
        $thn      = date('Y', strtotime($now));
        $jam      = date('H:i', strtotime($now)) . ' WIB';

        $tanggalLengkap = "{$hariIndo}, {$tgl} {$bln} {$thn}, {$jam}";

        $periode = '-';
        if (!empty($usulan['created_at'])) {
            $ts = strtotime((string) $usulan['created_at']);
            if ($ts !== false) {
                $periode = ($bulanIndo[(int) date('n', $ts)] ?? date('F', $ts)) . ' ' . date('Y', $ts);
            }
        }

        $pengusul     = $usulan['created_by_name'] ?? '-';
        $bansos       = $usulan['dbj_nama_bansos'] ?? '-';
        $nama         = $usulan['nama'] ?? '-';
        $nik          = $usulan['nik'] ?? '-';
        $alasanQuoted = preg_replace('/\r\n|\r|\n/', "\n> ", $alasan);

        $pesan = "== SINDEN System ==\n"
            . "⚠️ *Notifikasi Penolakan Usulan Bansos*\n\n"
            . "Halo {$pengusul},\n\n"
            . "Usulan atas nama:\n"
            . "> Nama   : *{$nama}*\n"
            . "> NIK    : {$nik}\n"
            . "> Program: {$bansos}\n"
            . "> Periode: {$periode}\n"
            . "> Status : *Ditolak*\n"
            . "> Alasan : *{$alasanQuoted}*\n\n"
            . "*_Waktu: {$tanggalLengkap}_*";

        $waUrl = $nomorWA !== '' ? ('https://wa.me/' . $nomorWA . '?text=' . rawurlencode($pesan)) : null;

        if ($nomorWA === '') {
            log_message('warning', '[WA Rejected] Nomor WA pengusul kosong untuk usulan ID ' . ($usulan['id'] ?? '-'));
            return [
                'sent'      => false,
                'reason'    => 'Nomor WhatsApp pengusul tidak ditemukan.',
                'wa_number' => '',
                'wa_url'    => null,
            ];
        }

        try {
            $send = $wa->sendText($nomorWA, $pesan);
            $sent = !empty($send['status']);

            if ($sent) {
                log_message('info', "[WA Rejected] Terkirim ke {$nomorWA} untuk usulan ID " . ($usulan['id'] ?? '-'));
                return [
                    'sent'      => true,
                    'reason'    => '',
                    'wa_number' => $nomorWA,
                    'wa_url'    => $waUrl,
                ];
            }

            $errDetail = $send['error'] ?? $send['exception'] ?? 'Gagal mengirim via gateway WA.';
            $errText = is_string($errDetail) ? $errDetail : json_encode($errDetail);
            log_message('warning', "[WA Rejected] Gagal kirim ke {$nomorWA}: {$errText}");

            return [
                'sent'      => false,
                'reason'    => $errText,
                'wa_number' => $nomorWA,
                'wa_url'    => $waUrl,
            ];
        } catch (\Throwable $e) {
            log_message('error', '[WA Rejected] Exception: ' . $e->getMessage());
            return [
                'sent'      => false,
                'reason'    => $e->getMessage(),
                'wa_number' => $nomorWA,
                'wa_url'    => $waUrl,
            ];
        }
    }

    public function getFilterOptions()
    {
        try {

            $bulan     = date('m');
            $tahun     = date('Y');
            $roleId    = (int) session()->get('role_id');
            $userInfo  = $this->AuthModel->getUserId();
            $userInfo  = is_array($userInfo) ? $userInfo : [];
            $wilayahFilter = $this->getUsulanWilayahFilter($userInfo, $roleId);

            /* ==============================
           1️⃣ PROGRAM BANSOS
        ============================== */
            $program = $this->db->table('dtks_bansos_jenis')
                ->select('dbj_id, dbj_nama_bansos')
                ->orderBy('dbj_nama_bansos', 'ASC')
                ->get()
                ->getResult();


            /* ==============================
           2️⃣ PENGUSUL (CREATED BY)
        ============================== */
            $createdByBuilder = $this->db->table('dtsen_usulan_bansos')
                ->select('dtsen_usulan_bansos.created_by, dtks_users.fullname')
                ->join('dtks_users', 'dtks_users.nik = dtsen_usulan_bansos.created_by', 'left')
                ->join('dtsen_kk', 'dtsen_kk.id_kk = dtsen_usulan_bansos.id_kk', 'left')
                ->join('dtsen_rt rt', 'rt.id_rt = dtsen_kk.id_rt', 'left')
                ->where('MONTH(dtsen_usulan_bansos.created_at)', $bulan)
                ->where('YEAR(dtsen_usulan_bansos.created_at)', $tahun)
                ->where('dtsen_usulan_bansos.status !=', 'ditolak')
                ->where('dtsen_usulan_bansos.created_by IS NOT NULL')
                ->groupBy('dtsen_usulan_bansos.created_by')
                ->orderBy('dtks_users.fullname', 'ASC');
            $this->DtsenUsulanBansosModel->filterUsulanByWilayah($createdByBuilder, $wilayahFilter, $roleId);
            $createdBy = $createdByBuilder->get()
                ->getResult();


            /* ==============================
           3️⃣ RW (UNIQUE, by desa)
        ============================== */
            $rwBuilder = $this->db->table('dtsen_rt rt')
                ->select('rt.rw')
                ->where('rt.rw IS NOT NULL')
                ->groupBy('rt.rw')
                ->orderBy('rt.rw', 'ASC');
            $this->DtsenUsulanBansosModel->filterUsulanByWilayah($rwBuilder, $wilayahFilter, $roleId);
            $rw = $rwBuilder->get()->getResult();


            /* ==============================
           4️⃣ RT (UNIQUE, by desa)
        ============================== */
            $rtBuilder = $this->db->table('dtsen_rt rt')
                ->select('rt.rt')
                ->where('rt.rt IS NOT NULL')
                ->groupBy('rt.rt')
                ->orderBy('rt.rt', 'ASC');
            $this->DtsenUsulanBansosModel->filterUsulanByWilayah($rtBuilder, $wilayahFilter, $roleId);
            $rt = $rtBuilder->get()->getResult();


            return $this->response->setJSON([
                'program'    => $program,
                'created_by' => $createdBy,
                'rw'         => $rw,
                'rt'         => $rt
            ]);
        } catch (\Throwable $e) {

            log_message('error', '[FilterOptions] ' . $e->getMessage());

            return $this->response->setJSON([
                'error' => $e->getMessage()
            ]);
        }
    }

    public function getRTByRW($rw)
    {
        try {
            $roleId = (int) session()->get('role_id');
            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];
            $builder = $this->db->table('dtsen_rt rt')
                ->select('rt.rt')
                ->where('rt.rt IS NOT NULL')
                ->groupBy('rt.rt')
                ->orderBy('rt.rt', 'ASC');
            $this->DtsenUsulanBansosModel->filterUsulanByWilayah(
                $builder,
                $this->getUsulanWilayahFilter($userInfo, $roleId, $rw),
                $roleId
            );
            $rtList = $builder->get()->getResult();

            return $this->response->setJSON([
                'rt' => $rtList
            ]);
        } catch (\Throwable $e) {

            log_message('error', '[getRTByRW] ' . $e->getMessage());

            return $this->response->setJSON([
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * 📋 API: Ambil daftar saran alasan penolakan dari riwayat dtsen_usulan_bansos
     */
    public function getListAlasanTolak()
    {
        try {
            $roleId = (int) session()->get('role_id');
            if ($roleId <= 0 || $roleId > 3) {
                return $this->response->setStatusCode(403)->setJSON([
                    'success' => false,
                    'data'    => [],
                ]);
            }

            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];
            $wilayahFilter = $this->getUsulanWilayahFilter($userInfo, $roleId);

            $builder = $this->db->table('dtsen_usulan_bansos')
                ->select('dtsen_usulan_bansos.catatan, dtsen_usulan_bansos.updated_at, dtsen_usulan_bansos.created_at')
                ->join('dtsen_kk', 'dtsen_kk.id_kk = dtsen_usulan_bansos.id_kk', 'left')
                ->join('dtsen_rt rt', 'rt.id_rt = dtsen_kk.id_rt', 'left')
                ->where('dtsen_usulan_bansos.status', 'ditolak')
                ->where('dtsen_usulan_bansos.catatan IS NOT NULL', null, false)
                ->where("TRIM(dtsen_usulan_bansos.catatan) !=", '');

            $this->DtsenUsulanBansosModel->filterUsulanByWilayah($builder, $wilayahFilter, $roleId);

            $rows = $builder
                ->orderBy('COALESCE(dtsen_usulan_bansos.updated_at, dtsen_usulan_bansos.created_at)', 'DESC', false)
                ->limit(500)
                ->get()
                ->getResultArray();

            $aggregated = [];
            foreach ($rows as $row) {
                $raw = trim((string) ($row['catatan'] ?? ''));
                if ($raw === '') {
                    continue;
                }

                if (preg_match('/^Alasan penolakan:\s*(.*?)\s*\|\s*Catatan awal:/su', $raw, $m)) {
                    $clean = trim($m[1]);
                } else {
                    $clean = $raw;
                }

                if ($clean === '') {
                    continue;
                }

                $key = mb_strtolower($clean, 'UTF-8');
                $ts  = strtotime((string) ($row['updated_at'] ?? $row['created_at'] ?? '')) ?: 0;

                if (!isset($aggregated[$key])) {
                    $aggregated[$key] = [
                        'alasan'    => $clean,
                        'count'     => 1,
                        'last_used' => $ts,
                    ];
                } else {
                    $aggregated[$key]['count']++;
                    if ($ts > $aggregated[$key]['last_used']) {
                        $aggregated[$key]['last_used'] = $ts;
                        $aggregated[$key]['alasan']    = $clean;
                    }
                }
            }

            $list = array_values($aggregated);
            usort($list, static function ($a, $b) {
                if ($b['count'] !== $a['count']) {
                    return $b['count'] <=> $a['count'];
                }
                return $b['last_used'] <=> $a['last_used'];
            });

            $data = array_map(
                static fn($item) => [
                    'alasan' => $item['alasan'],
                    'count'  => $item['count'],
                ],
                array_slice($list, 0, 20)
            );

            return $this->response->setJSON([
                'success' => true,
                'data'    => $data,
            ]);
        } catch (\Throwable $e) {
            log_message('error', '[getListAlasanTolak] ' . $e->getMessage());
            return $this->response->setJSON([
                'success' => false,
                'data'    => [],
            ]);
        }
    }

    /**
     * 📋 API: Ambil daftar unik alasan non-aktif dari pbi_master_data untuk dropdown sanggah
     */
    public function getListAlasanPbi()
    {
        try {
            $kodeDesa = session()->get('kode_desa');
            $db = \Config\Database::connect();

            $builder = $db->table('pbi_master_data')
                ->select('alasan_nonaktif')
                ->where('alasan_nonaktif IS NOT NULL')
                ->where('alasan_nonaktif !=', '')
                ->groupBy('alasan_nonaktif')
                ->orderBy('alasan_nonaktif', 'ASC');

            if (!empty($kodeDesa)) {
                $builder->where('kode_desa', $kodeDesa);
            }

            $list = $builder->get()->getResultArray();

            if (empty($list)) {
                $list = [
                    ['alasan_nonaktif' => 'MENINGGAL DUNIA'],
                    ['alasan_nonaktif' => 'PINDAH DOMISILI'],
                    ['alasan_nonaktif' => 'MAMPU / TIDAK LAYAK'],
                    ['alasan_nonaktif' => 'GANDA / SUDAH MENERIMA BANTUAN LAIN'],
                    ['alasan_nonaktif' => 'TIDAK DITEMUKAN / TIDAK DIKENAL']
                ];
            }

            return $this->response->setJSON(['status' => true, 'data' => $list]);
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * 🚀 API: Eksekusi Sanggah Status PBI Aktif (Ubah jadi Non-Aktif & Simpan Bukti)
     */
    public function prosesSanggahPbi()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => false, 'message' => 'Akses ditolak']);
        }

        $nik    = preg_replace('/\D/', '', trim((string) $this->request->getPost('nik')));
        $alasan = trim(strip_tags((string) $this->request->getPost('alasan')));
        $file   = $this->request->getFile('bukti_foto');
        $userId = session()->get('id_user') ?? session()->get('id') ?? 1;
        $kodeDesa = session()->get('kode_desa');

        if (strlen($nik) !== 16 || empty($alasan)) {
            return $this->response->setJSON(['status' => false, 'message' => 'NIK atau Alasan Sanggahan tidak valid!']);
        }

        if (!$file || !$file->isValid() || $file->hasMoved()) {
            return $this->response->setJSON(['status' => false, 'message' => 'File bukti screenshot wajib diunggah dengan benar!']);
        }

        // Validasi ekstensi file gambar
        $ext = strtolower($file->getClientExtension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            return $this->response->setJSON(['status' => false, 'message' => 'Format file bukti harus berupa gambar (JPG, PNG, WEBP)!']);
        }

        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            // Cek apakah data PBI Aktifnya ada
            $pbiRowBuilder = $db->table('pbi_master_data')
                ->where('nik', $nik)
                ->where('status_kepesertaan', 'Aktif');

            if (!empty($kodeDesa)) {
                $pbiRowBuilder->where('kode_desa', $kodeDesa);
            }
            $pbiRow = $pbiRowBuilder->get()->getRowArray();

            if (!$pbiRow) {
                return $this->response->setJSON(['status' => false, 'message' => 'Data PBI Aktif untuk NIK tersebut tidak ditemukan di wilayah Anda.']);
            }

            // Simpan file bukti screenshot ke folder /writable/uploads/sanggah_pbi/ atau /public/data/sanggah_pbi/
            $uploadDir = FCPATH . 'data/sanggah_pbi/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $newName = 'sanggah_' . $nik . '_' . time() . '.' . $ext;
            $file->move($uploadDir, $newName);
            $pathFileDb = 'data/sanggah_pbi/' . $newName;

            // Update status pbi_master_data menjadi Non-Aktif
            $db->table('pbi_master_data')
                ->where('id', $pbiRow['id'])
                ->update([
                    'status_kepesertaan' => 'Non-Aktif',
                    'alasan_nonaktif'    => 'SANGGAH PENTRI: ' . $alasan,
                    'tanggal_nonaktif'   => date('Y-m-d'),
                    'dinonaktifkan_oleh' => $userId,
                    'updated_at'         => date('Y-m-d H:i:s')
                ]);

            // Catat log sanggahan (opsional, jika ingin tabel riwayat sanggah terpisah, atau cukup di log_message)
            log_message('info', "[SANGGAH PBI] NIK {$nik} disanggah dan dinonaktifkan oleh User ID {$userId}. Alasan: {$alasan}. Bukti: {$pathFileDb}");

            $db->transCommit();

            return $this->response->setJSON([
                'status'  => true,
                'message' => 'Sanggahan berhasil diproses! Status PBI warga telah diubah menjadi Non-Aktif. Silakan pilih kembali program bansos untuk diusulkan.'
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Gagal memproses sanggahan: ' . $e->getMessage()
            ]);
        }
    }

    // =========================================================================
    // 🖨️ FITUR CETAK BERITA ACARA (PHPWORD)
    // =========================================================================
    public function cetakBa()
    {
        $post = $this->request->getPost();
        $kodeDesa = session()->get('kode_desa');
        $db = \Config\Database::connect();
        $historicalBaId = filter_var($post['ba_id'] ?? null, FILTER_VALIDATE_INT);
        $isHistoricalReprint = $historicalBaId !== false && $historicalBaId !== null;

        if ($isHistoricalReprint) {
            $baRecord = $db->table('dtsen_berita_acara')
                ->where('id', $historicalBaId)
                ->where('kode_desa', (string) ($kodeDesa ?? ''))
                ->get()
                ->getRowArray();

            if ($baRecord === null) {
                return redirect()->back()->with('error', 'Riwayat berita acara tidak ditemukan.');
            }

            $bulan = str_pad($baRecord['bulan_data'], 2, '0', STR_PAD_LEFT);
            $tahun = $baRecord['tahun_data'];
            $nomorSurat = $baRecord['nomor_surat'];
            $post['tanggal_musyawarah'] = $baRecord['tanggal_musyawarah'];
            $post['tanggal_ttd'] = $baRecord['tanggal_ttd'];
            $baIdentity = [
                'nomor_surat' => $nomorSurat,
                'bulan_data'  => $bulan,
                'tahun_data'  => $tahun,
                'kode_desa'   => (string) ($kodeDesa ?? ''),
            ];
        } else {
            $bulan = str_pad($post['bulan_data'], 2, '0', STR_PAD_LEFT);
            $tahun = $post['tahun_data'];
            $nomorSurat = trim($post['nomor_surat'] ?? '');
            $baIdentity = [
                'nomor_surat' => $nomorSurat,
                'bulan_data'  => $bulan,
                'tahun_data'  => $tahun,
                'kode_desa'   => (string) ($kodeDesa ?? ''),
            ];
            $baRecord = $db->table('dtsen_berita_acara')
                ->where($baIdentity)
                ->get()
                ->getRowArray();
        }

        $baId = $baRecord['id'] ?? null;

        /* ---------------------------------------------------------
           1. AMBIL DATA USULAN BANSOS (HANYA YANG DIVERIFIKASI)
           --------------------------------------------------------- */
        $builderBansos = $db->table('dtsen_usulan_bansos u')
            ->select('u.program_bansos, dbj.dbj_nama_bansos, a.nama, a.nik, k.no_kk, k.alamat, r.rt, r.rw')
            ->join('dtsen_art a', 'a.nik = u.nik AND a.id_kk = u.id_kk AND a.deleted_at IS NULL', 'inner')
            ->join('dtsen_kk k', 'k.id_kk = u.id_kk AND k.deleted_at IS NULL', 'inner')
            ->join('dtsen_rt r', 'r.id_rt = k.id_rt', 'inner')
            ->join('dtks_bansos_jenis dbj', 'dbj.dbj_id = u.program_bansos', 'left')
            ->where('u.status', 'diverifikasi')
            ->where('u.nik IS NOT NULL', null, false)
            ->where('u.nik !=', '')
            ->where('MONTH(u.created_at)', $bulan)
            ->where('YEAR(u.created_at)', $tahun)
            ->orderBy('a.id_art', 'DESC')
            ->orderBy('u.id', 'ASC');

        if (!empty($kodeDesa)) {
            $builderBansos->where('r.kode_desa', $kodeDesa);
        }

        $dataBansos = $builderBansos->get()->getResultArray();

        $dataPkh = [];
        $dataSmb = [];
        $dataPbi = [];
        $seenNiks = [
            'pkh' => [],
            'sembako' => [],
            'pbi' => [],
        ];
        foreach ($dataBansos as $row) {
            $prog = strtoupper(trim($row['dbj_nama_bansos'] ?? ''));
            if (strpos($prog, 'PKH') !== false) {
                $kategori = 'pkh';
            } elseif (strpos($prog, 'SEMBAKO') !== false || strpos($prog, 'BPNT') !== false) {
                $kategori = 'sembako';
            } elseif (strpos($prog, 'PBI') !== false) {
                $kategori = 'pbi';
            } else {
                continue;
            }

            $nik = preg_replace('/\D+/', '', trim((string) ($row['nik'] ?? '')));
            if ($nik === '' || isset($seenNiks[$kategori][$nik])) {
                continue;
            }
            $seenNiks[$kategori][$nik] = true;

            $alamatLengkap = ($row['alamat'] ?? '-') . ' RT ' . str_pad($row['rt'] ?? '0', 3, '0', STR_PAD_LEFT) . ' RW ' . str_pad($row['rw'] ?? '0', 3, '0', STR_PAD_LEFT);
            $item = [
                'nama'   => htmlspecialchars(strtoupper($row['nama'] ?? '-')),
                'nik'    => htmlspecialchars($nik),
                'no_kk'  => htmlspecialchars($row['no_kk'] ?? '-'),
                'alamat' => htmlspecialchars($alamatLengkap)
            ];

            if ($kategori === 'pkh') {
                $dataPkh[] = $item;
            } elseif ($kategori === 'sembako') {
                $dataSmb[] = $item;
            } elseif ($kategori === 'pbi') {
                $dataPbi[] = $item;
            }
        }

        /* ---------------------------------------------------------
           2. AMBIL DATA PEMBARUAN SOSIAL EKONOMI (REMINDER LOG)
           --------------------------------------------------------- */
        $builderPmb = $db->table('dtsen_kk_reminder_log log')
            ->select('log.id as log_id, log.ba_id, k.no_kk, k.kepala_keluarga as nama, k.alamat, r.rt, r.rw')
            ->join('dtsen_kk k', 'k.id_kk = log.kk_id', 'left')
            ->join('dtsen_rt r', 'r.id_rt = k.id_rt', 'left');

        if ($isHistoricalReprint) {
            $builderPmb->where('log.ba_id', $baId);
        } elseif ($baId !== null) {
            $builderPmb->groupStart()
                ->where('log.ba_id', $baId)
                ->orGroupStart()
                ->where('log.ba_id', null)
                ->where('log.is_ba_printed', 0)
                ->groupEnd()
                ->groupEnd();
        } else {
            $builderPmb->where('log.ba_id', null)
                ->where('log.is_ba_printed', 0);
        }

        if (!empty($kodeDesa)) {
            $builderPmb->where('r.kode_desa', $kodeDesa);
        }

        $dataPmbRow = $builderPmb->get()->getResultArray();
        $dataPmb = [];
        $logIdsToUpdate = [];

        foreach ($dataPmbRow as $row) {
            $alamatLengkap = ($row['alamat'] ?? '-') . ' RT ' . str_pad($row['rt'] ?? '0', 3, '0', STR_PAD_LEFT) . ' RW ' . str_pad($row['rw'] ?? '0', 3, '0', STR_PAD_LEFT);
            $dataPmb[] = [
                'nama'   => htmlspecialchars(strtoupper($row['nama'] ?? '-')),
                'no_kk'  => htmlspecialchars($row['no_kk'] ?? '-'),
                'alamat' => htmlspecialchars($alamatLengkap)
            ];
            if ($row['ba_id'] === null) {
                $logIdsToUpdate[] = $row['log_id'];
            }
        }

        /* ---------------------------------------------------------
           3. HITUNG REKAPITULASI (JIWA & KK)
           --------------------------------------------------------- */
        $rekap = [
            'jml_pkh_jiwa'  => count($dataPkh),
            'jml_pkh_kk'    => count(array_unique(array_column($dataPkh, 'no_kk'))),
            'jml_smb_jiwa'  => count($dataSmb),
            'jml_smb_kk'    => count(array_unique(array_column($dataSmb, 'no_kk'))),
            'jml_pbi_jiwa'  => count($dataPbi),
            'jml_pbi_kk'    => count(array_unique(array_column($dataPbi, 'no_kk'))),
            'jml_pmb_jiwa'  => count($dataPmb),
            'jml_pmb_kk'    => count(array_unique(array_column($dataPmb, 'no_kk'))),
            'jml_bbl_jiwa'  => 0,
            'jml_bbl_kk'  => 0, // Dikosongkan sementara
            'jml_reak_jiwa' => 0,
            'jml_reak_kk' => 0  // Dikosongkan sementara
        ];

        /* ---------------------------------------------------------
           4. PERSIAPAN VARIABEL TANGGAL & TEXT
           --------------------------------------------------------- */
        $tglMusdes = $baRecord['tanggal_musyawarah'] ?? $post['tanggal_musyawarah'];
        $timestamp = strtotime($tglMusdes);

        $hariIndo = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
        $bulanIndo = ['01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April', '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus', '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'];

        $hariText  = $hariIndo[date('l', $timestamp)];
        $tglText   = trim($this->terbilangTanggal(date('j', $timestamp))); // 🚀 Ditrim di sini
        $blnText   = $bulanIndo[date('m', $timestamp)];
        $thnText   = ucwords(trim($this->terbilangTanggal(date('Y', $timestamp)))); // 🚀 Ditrim di sini sebelum ucwords
        $blnKop    = strtoupper($bulanIndo[$bulan]);

        /* ---------------------------------------------------------
           5. INISIALISASI PHPWORD TEMPLATE PROCESSOR
           --------------------------------------------------------- */
        // 🚀 SESUAIKAN PATH KE FOLDER BARU
        $templatePath = FCPATH . 'uploads/templates/BA_Musdes_Template.docx';

        if (!file_exists($templatePath)) {
            return redirect()->back()->with('error', 'File Template Word tidak ditemukan di folder public/uploads/templates!');
        }

        $template = new FastTemplateProcessor($templatePath);

        // A. Set Variabel Teks Header & Rekap
        $template->setValues([
            'nomor_surat'      => htmlspecialchars($nomorSurat),
            'bln_kop'          => $blnKop,
            'thn_kop'          => $tahun,
            'hari_musdes'      => $hariText,
            'tgl_musdes_huruf' => ucwords($tglText),
            'bln_musdes_kata'  => $blnText,
            'thn_musdes_kata'  => $thnText,
            'tgl_ttd'          => htmlspecialchars($baRecord['tanggal_ttd'] ?? $post['tanggal_ttd']),
        ]);

        foreach ($rekap as $key => $val) {
            $template->setValue($key, $val);
        }

        // B. Clone Baris Tabel BNBA
        $this->cloneWordRow($template, 'no_pkh', $dataPkh, ['nama_pkh' => 'nama', 'nik_pkh' => 'nik', 'alamat_pkh' => 'alamat']);
        $this->cloneWordRow($template, 'no_smb', $dataSmb, ['nama_smb' => 'nama', 'nik_smb' => 'nik', 'alamat_smb' => 'alamat']);
        $this->cloneWordRow($template, 'no_pbi', $dataPbi, ['nama_pbi' => 'nama', 'nik_pbi' => 'nik', 'alamat_pbi' => 'alamat']);
        $this->cloneWordRow($template, 'no_pmb', $dataPmb, ['nama_pmb' => 'nama', 'kk_pmb' => 'no_kk', 'alamat_pmb' => 'alamat']);

        // C. Set Foto Dokumentasi Lampiran III
        $files = $this->request->getFiles();
        if (isset($files['foto_kegiatan'])) {
            $i = 1;
            foreach ($files['foto_kegiatan'] as $file) {
                if ($file->isValid() && !$file->hasMoved() && $i <= 4) {
                    $template->setImageValue("foto_{$i}", [
                        'path'   => $file->getTempName(),
                        'width'  => 400, // Ukuran lebar proporsional
                        'height' => 300,
                        'ratio'  => true
                    ]);
                }
                $i++;
            }
        }

        /* ---------------------------------------------------------
           6. FINISHING (UPDATE DB & DOWNLOAD FILE)
           --------------------------------------------------------- */
        $namaFileMata = "BA_DTSEN_{$blnKop}_{$tahun}.docx";
        $tempFile = tempnam(sys_get_temp_dir(), 'PHPWord');
        $template->saveAs($tempFile);

        if (!$isHistoricalReprint && ($baId === null || !empty($logIdsToUpdate))) {
            $db->transBegin();

            try {
                if ($baId === null) {
                    $inserted = $db->table('dtsen_berita_acara')->insert([
                        ...$baIdentity,
                        'tanggal_musyawarah' => $post['tanggal_musyawarah'],
                        'tanggal_ttd'        => $post['tanggal_ttd'],
                        'created_at'         => date('Y-m-d H:i:s'),
                    ]);

                    if (!$inserted || !$db->transStatus()) {
                        $db->transRollback();
                        log_message('error', 'Gagal menyimpan berita acara DTSEN: ' . $db->error()['message']);
                        return redirect()->back()->with('error', 'Gagal menyimpan identitas berita acara.');
                    }

                    $baId = $db->insertID();
                }

                if (!empty($logIdsToUpdate)) {
                    $updated = $db->table('dtsen_kk_reminder_log')
                        ->whereIn('id', $logIdsToUpdate)
                        ->where('ba_id', null)
                        ->where('is_ba_printed', 0)
                        ->update([
                            'ba_id'         => $baId,
                            'is_ba_printed' => 1,
                        ]);

                    if (!$updated || !$db->transStatus()) {
                        $db->transRollback();
                        log_message('error', 'Gagal menghubungkan reminder ke berita acara DTSEN ID ' . $baId);
                        return redirect()->back()->with('error', 'Gagal menghubungkan data reminder ke berita acara.');
                    }
                }

                $db->transCommit();
            } catch (\Throwable $e) {
                $db->transRollback();
                log_message('error', 'Gagal menyimpan berita acara DTSEN: ' . $e->getMessage());
                return redirect()->back()->with('error', 'Gagal menyimpan data berita acara.');
            }
        }

        return $this->response->download($tempFile, null)->setFileName($namaFileMata);
    }

    /**
     * Helper Private: Clone Baris Tabel PHPWord agar Dinamis
     */
    private function cloneWordRow($template, $varNo, $dataArray, $mapKeys)
    {
        if (empty($dataArray)) {
            // Jika kosong, sisakan 1 baris strip
            $emptyValues = [$varNo => ''];
            foreach ($mapKeys as $tplKey => $dbKey) {
                $emptyValues[$tplKey] = '-';
            }
            $template->cloneRowAndSetValues($varNo, [$emptyValues]);
            return;
        }

        $values = [];
        $no = 1;
        foreach ($dataArray as $row) {
            $item = [$varNo => $no++];
            foreach ($mapKeys as $tplKey => $dbKey) {
                $item[$tplKey] = $row[$dbKey] ?? '-';
            }
            $values[] = $item;
        }
        $template->cloneRowAndSetValues($varNo, $values);
    }

    /**
     * Helper Private: Konversi Angka ke Terbilang Bahasa Indonesia
     */
    private function terbilangTanggal($angka)
    {
        $angka = abs((int)$angka);
        $baca = ["", "satu", "dua", "tiga", "empat", "lima", "enam", "tujuh", "delapan", "sembilan", "sepuluh", "sebelas"];
        $terbilang = "";

        if ($angka < 12) {
            $terbilang = " " . $baca[$angka];
        } elseif ($angka < 20) {
            $terbilang = $this->terbilangTanggal($angka - 10) . " belas";
        } elseif ($angka < 100) {
            $terbilang = $this->terbilangTanggal((int)($angka / 10)) . " puluh" . $this->terbilangTanggal($angka % 10);
        } elseif ($angka < 200) {
            $terbilang = " seratus" . $this->terbilangTanggal($angka - 100);
        } elseif ($angka < 1000) {
            $terbilang = $this->terbilangTanggal((int)($angka / 100)) . " ratus" . $this->terbilangTanggal($angka % 100);
        } elseif ($angka < 2000) {
            $terbilang = " seribu" . $this->terbilangTanggal($angka - 1000);
        } elseif ($angka < 1000000) {
            $terbilang = $this->terbilangTanggal((int)($angka / 1000)) . " ribu" . $this->terbilangTanggal($angka % 1000);
        }

        // 🚀 KUNCI PERBAIKAN: Hapus trim() di sini agar spasi antar-kata tidak hilang saat rekursif
        return $terbilang;
    }

    /**
     * Memetakan nama/ID program SINDEN ke target program SIKS-NG (/usulan-bansos).
     * Hanya PKH dan SEMBAKO/BPNT yang didukung; PBI-JK mengembalikan null (dilewati).
     */
    private function resolveSiksProgramTarget(?string $namaProgram, int $programId = 0): ?string
    {
        $upper = strtoupper(trim((string) $namaProgram));
        if ($programId === 5 || strpos($upper, 'PBI') !== false) {
            return null;
        }
        if (strpos($upper, 'PKH') !== false || $programId === 1) {
            return 'PKH';
        }
        if (strpos($upper, 'SEMBAKO') !== false || strpos($upper, 'BPNT') !== false || $programId === 2) {
            return 'SEMBAKO';
        }
        return null;
    }

    /**
     * Memastikan kolom siks_sync_status pada dtsen_usulan_bansos sudah dimigrasi.
     */
    private function ensureSiksSyncColumnsSafe(): bool
    {
        try {
            return $this->db->fieldExists('siks_sync_status', 'dtsen_usulan_bansos');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Membaca request body JSON atau POST form sebagai array asosiatif.
     */
    private function getRequestDataAssoc(): array
    {
        $post = $this->request->getPost();
        if (is_array($post) && !empty($post)) {
            return $post;
        }
        $raw = trim((string) $this->request->getBody());
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    }

    /**
     * GET /usulan-bansos/siks-queue
     * Mengembalikan antrean Usulan Bansos berstatus draft (khusus PKH & SEMBAKO/BPNT) untuk diproses bridge SIKS-NG.
     */
    public function siksQueue()
    {
        $session = session();
        $roleId = (int) ($session->get('role_id') ?? 99);
        if ($roleId <= 0 || $roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'forbidden',
                'message' => 'Akses jembatan SIKS-NG Usulan Bansos hanya untuk Superadmin/Admin/Operator (role <= 3).',
            ]);
        }

        try {
            $hasSyncCols = $this->ensureSiksSyncColumnsSafe();
            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];

            $limit = (int) ($this->request->getGet('limit') ?? 20);
            $limit = max(1, min(200, $limit));
            $usulanId = (int) ($this->request->getGet('usulan_id') ?? 0);
            $usulanIdsRaw = trim((string) ($this->request->getGet('usulan_ids') ?? ''));
            $usulanIds = [];
            if ($usulanIdsRaw !== '') {
                foreach (explode(',', $usulanIdsRaw) as $part) {
                    $parsedId = (int) trim($part);
                    if ($parsedId > 0) {
                        $usulanIds[] = $parsedId;
                        if (count($usulanIds) >= 200) {
                            break;
                        }
                    }
                }
                $usulanIds = array_values(array_unique($usulanIds));
            }
            if (!empty($usulanIds)) {
                $limit = max($limit, count($usulanIds));
            }

            $nikFilter = preg_replace('/\D+/', '', (string) ($this->request->getGet('nik') ?? ''));
            $includeHold = (int) ($this->request->getGet('include_hold') ?? 0) === 1;
            $bulan = trim((string) ($this->request->getGet('bulan') ?? ''));
            $tahun = trim((string) ($this->request->getGet('tahun') ?? ''));

            // Default ke bulan/tahun berjalan hanya bila tidak ada filter ID/NIK eksplisit
            if ($bulan === '' && $tahun === '' && $usulanId <= 0 && empty($usulanIds) && $nikFilter === '') {
                $bulan = date('m');
                $tahun = date('Y');
            }

            $selectCols = "
                ub.id,
                ub.id_kk,
                ub.nik,
                ub.program_bansos,
                ub.catatan,
                ub.status,
                ub.created_at,
                kk.no_kk,
                kk.alamat,
                rt.rt,
                rt.rw,
                art.nama,
                art.tanggal_lahir,
                dbj.dbj_nama_bansos
            ";
            if ($hasSyncCols) {
                $selectCols .= ", ub.siks_sync_status, ub.siks_synced_at, ub.siks_sync_note";
            }

            $builder = $this->db->table('dtsen_usulan_bansos ub')
                ->select($selectCols)
                ->join('dtsen_kk kk', 'kk.id_kk = ub.id_kk AND kk.deleted_at IS NULL', 'left')
                ->join('dtsen_rt rt', 'rt.id_rt = kk.id_rt', 'left')
                ->join('dtsen_art art', 'art.nik = ub.nik AND art.deleted_at IS NULL', 'left')
                ->join('dtks_bansos_jenis dbj', 'dbj.dbj_id = ub.program_bansos', 'left')
                ->where('ub.status', 'draft')
                ->groupBy('ub.id');

            if ($bulan !== '' && ctype_digit($bulan)) {
                $builder->where('MONTH(ub.created_at)', (int) $bulan);
            }
            if ($tahun !== '' && ctype_digit($tahun)) {
                $builder->where('YEAR(ub.created_at)', (int) $tahun);
            }

            if ($usulanId > 0) {
                $builder->where('ub.id', $usulanId);
            } elseif (!empty($usulanIds)) {
                $builder->whereIn('ub.id', $usulanIds);
            } elseif ($nikFilter !== '') {
                $builder->where('ub.nik', $nikFilter);
            } elseif ($hasSyncCols && !$includeHold) {
                $builder->groupStart()
                    ->where('ub.siks_sync_status', null)
                    ->orWhere('ub.siks_sync_status', '')
                    ->orWhere('ub.siks_sync_status', 'pending')
                    ->groupEnd();
            }

            $this->DtsenUsulanBansosModel->filterUsulanByWilayah(
                $builder,
                $this->getUsulanWilayahFilter($userInfo, $roleId),
                $roleId
            );

            if ($hasSyncCols) {
                $builder->orderBy("CASE WHEN ub.siks_sync_status IN ('hold_manual', 'error') THEN 1 ELSE 0 END", 'ASC', false);
            }
            $rows = $builder->orderBy('ub.created_at', 'ASC')->get()->getResultArray();

            $items = [];
            foreach ($rows as $row) {
                $targetProgram = $this->resolveSiksProgramTarget(
                    $row['dbj_nama_bansos'] ?? null,
                    (int) ($row['program_bansos'] ?? 0)
                );
                if ($targetProgram === null) {
                    continue; // Lewati PBI-JK dan program di luar PKH/SEMBAKO
                }

                $items[] = [
                    'usulan_id'           => (int) $row['id'],
                    'id_kk'               => !empty($row['id_kk']) ? (int) $row['id_kk'] : null,
                    'nik'                 => preg_replace('/\D+/', '', (string) ($row['nik'] ?? '')),
                    'no_kk'               => preg_replace('/\D+/', '', (string) ($row['no_kk'] ?? '')),
                    'nama'                => trim((string) ($row['nama'] ?? '-')),
                    'tanggal_lahir'       => trim((string) ($row['tanggal_lahir'] ?? '')),
                    'program_bansos'      => (int) ($row['program_bansos'] ?? 0),
                    'program_nama'        => trim((string) ($row['dbj_nama_bansos'] ?? $targetProgram)),
                    'siks_program_target' => $targetProgram,
                    'siks_sync_status'    => $hasSyncCols ? ($row['siks_sync_status'] ?: 'pending') : 'pending',
                    'siks_sync_note'      => $hasSyncCols ? ($row['siks_sync_note'] ?? null) : null,
                    'created_at'          => $row['created_at'] ?? null,
                ];

                if (count($items) >= $limit) {
                    break;
                }
            }

            if (!empty($usulanIds) && count($items) > 1) {
                $orderMap = array_flip($usulanIds);
                usort($items, static function (array $a, array $b) use ($orderMap): int {
                    $posA = $orderMap[(int) ($a['usulan_id'] ?? 0)] ?? PHP_INT_MAX;
                    $posB = $orderMap[(int) ($b['usulan_id'] ?? 0)] ?? PHP_INT_MAX;
                    return $posA <=> $posB;
                });
            }

            return $this->response->setJSON([
                'status'  => 'success',
                'count'   => count($items),
                'periode' => [
                    'bulan' => $bulan !== '' ? str_pad((string) (int) $bulan, 2, '0', STR_PAD_LEFT) : null,
                    'tahun' => $tahun !== '' ? $tahun : null,
                    'label' => ($bulan !== '' && $tahun !== '') ? sprintf('%02d/%s', (int) $bulan, $tahun) : 'Semua/Terpilih',
                ],
                'items' => $items,
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [UsulanBansos::siksQueue] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * POST /usulan-bansos/siks-status
     * Memperbarui siks_sync_status ('pending' | 'hold_manual' | 'error') dan catatan pada 1 usulan bansos.
     */
    public function siksStatus()
    {
        $session = session();
        $roleId  = (int) ($session->get('role_id') ?? 99);
        $userNik = (string) ($session->get('nik') ?? $session->get('user_nik') ?? 'system');

        if ($roleId <= 0 || $roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'forbidden',
                'success'   => false,
                'message'   => 'Akses jembatan SIKS-NG hanya untuk Superadmin/Admin/Operator (role <= 3).',
                'csrfToken' => csrf_hash(),
            ]);
        }

        if (!$this->ensureSiksSyncColumnsSafe()) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Kolom siks_sync_status belum tersedia. Jalankan php spark migrate terlebih dahulu.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        try {
            $input    = $this->getRequestDataAssoc();
            $usulanId = (int) ($input['usulan_id'] ?? 0);
            $status   = trim((string) ($input['status'] ?? ''));
            $noteRaw  = $input['note'] ?? null;

            if ($usulanId <= 0 || !in_array($status, ['pending', 'hold_manual', 'error'], true)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Parameter usulan_id atau status tidak valid.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $usulan = $this->findUsulanWithWilayah($usulanId);
            if (!$usulan) {
                return $this->response->setStatusCode(404)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Data usulan bansos tidak ditemukan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];
            $wilayahFilter = $this->getUsulanWilayahFilter($userInfo, $roleId);
            if (!DtsenUsulanBansosModel::isRecordAllowed(
                $wilayahFilter,
                $roleId,
                $usulan['kode_desa'] ?? null,
                $usulan['rw'] ?? null,
                $usulan['rt'] ?? null
            )) {
                return $this->response->setStatusCode(403)->setJSON([
                    'status'    => 'forbidden',
                    'success'   => false,
                    'message'   => 'Anda tidak memiliki akses wilayah untuk usulan ini.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $note = $noteRaw !== null ? mb_substr(trim((string) $noteRaw), 0, 2000) : null;
            $updateData = [
                'siks_sync_status' => $status,
                'siks_sync_note'   => ($status === 'pending' && ($note === null || $note === '')) ? null : $note,
                'updated_at'       => date('Y-m-d H:i:s'),
                'updated_by'       => $userNik,
            ];
            if ($status === 'pending') {
                $updateData['siks_synced_at'] = null;
            }

            $this->DtsenUsulanBansosModel->update($usulanId, $updateData);

            return $this->response->setJSON([
                'status'           => 'success',
                'success'          => true,
                'usulan_id'        => $usulanId,
                'siks_sync_status' => $status,
                'siks_sync_note'   => $updateData['siks_sync_note'],
                'csrfToken'        => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [UsulanBansos::siksStatus] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => $e->getMessage(),
                'csrfToken' => csrf_hash(),
            ]);
        }
    }

    /**
     * POST /usulan-bansos/siks-status-bulk
     * Memperbarui siks_sync_status secara massal (hingga 200 baris).
     */
    public function siksStatusBulk()
    {
        $session = session();
        $roleId  = (int) ($session->get('role_id') ?? 99);
        $userNik = (string) ($session->get('nik') ?? $session->get('user_nik') ?? 'system');

        if ($roleId <= 0 || $roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'forbidden',
                'success'   => false,
                'message'   => 'Akses bulk SIKS-NG hanya untuk Superadmin/Admin/Operator (role <= 3).',
                'csrfToken' => csrf_hash(),
            ]);
        }

        if (!$this->ensureSiksSyncColumnsSafe()) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Kolom siks_sync_status belum tersedia. Jalankan php spark migrate terlebih dahulu.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        try {
            $input  = $this->getRequestDataAssoc();
            $rawIds = $input['usulan_ids'] ?? [];
            if (is_string($rawIds)) {
                $rawIds = explode(',', $rawIds);
            }
            if (!is_array($rawIds) || empty($rawIds)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Daftar usulan_ids tidak boleh kosong.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $ids = [];
            foreach ($rawIds as $rawId) {
                $idNum = (int) $rawId;
                if ($idNum > 0) {
                    $ids[] = $idNum;
                    if (count($ids) >= 200) {
                        break;
                    }
                }
            }
            $ids = array_values(array_unique($ids));

            $status = trim((string) ($input['status'] ?? 'pending'));
            if (empty($ids) || !in_array($status, ['pending', 'hold_manual', 'error'], true)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Parameter usulan_ids atau status tidak valid.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $noteRaw = $input['note'] ?? null;
            $note    = $noteRaw !== null ? mb_substr(trim((string) $noteRaw), 0, 2000) : null;

            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];
            $wilayahFilter = $this->getUsulanWilayahFilter($userInfo, $roleId);

            $updatedCount = 0;
            foreach ($ids as $idNum) {
                $usulan = $this->findUsulanWithWilayah($idNum);
                if (!$usulan || ($usulan['status'] ?? '') !== 'draft') {
                    continue;
                }
                if (!DtsenUsulanBansosModel::isRecordAllowed(
                    $wilayahFilter,
                    $roleId,
                    $usulan['kode_desa'] ?? null,
                    $usulan['rw'] ?? null,
                    $usulan['rt'] ?? null
                )) {
                    continue;
                }

                $updateData = [
                    'siks_sync_status' => $status,
                    'siks_sync_note'   => ($status === 'pending' && ($note === null || $note === '')) ? null : $note,
                    'updated_at'       => date('Y-m-d H:i:s'),
                    'updated_by'       => $userNik,
                ];
                if ($status === 'pending') {
                    $updateData['siks_synced_at'] = null;
                }
                $this->DtsenUsulanBansosModel->update($idNum, $updateData);
                $updatedCount++;
            }

            return $this->response->setJSON([
                'status'        => 'success',
                'success'       => true,
                'updated_count' => $updatedCount,
                'message'       => "{$updatedCount} usulan berhasil direset ke antrean SIKS-NG.",
                'csrfToken'     => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [UsulanBansos::siksStatusBulk] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => $e->getMessage(),
                'csrfToken' => csrf_hash(),
            ]);
        }
    }

    /**
     * POST /usulan-bansos/siks-complete
     * Menandai usulan synced -> status 'diverifikasi' + sync dtsen_art + kirim WA verifikasi.
     */
    public function siksComplete()
    {
        $session = session();
        $roleId  = (int) ($session->get('role_id') ?? 99);
        $userNik = (string) ($session->get('nik') ?? $session->get('user_nik') ?? 'system');

        if ($roleId <= 0 || $roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'forbidden',
                'success'   => false,
                'message'   => 'Akses jembatan SIKS-NG hanya untuk Superadmin/Admin/Operator (role <= 3).',
                'csrfToken' => csrf_hash(),
            ]);
        }

        if (!$this->ensureSiksSyncColumnsSafe()) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Kolom siks_sync_status belum tersedia. Jalankan php spark migrate terlebih dahulu.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        try {
            $input      = $this->getRequestDataAssoc();
            $usulanId   = (int) ($input['usulan_id'] ?? 0);
            $noteRaw    = trim((string) ($input['note'] ?? 'Berhasil disinkronkan ke SIKS-NG'));
            $resultCode = trim((string) ($input['result_code'] ?? ''));

            if ($usulanId <= 0) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Parameter usulan_id tidak valid.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $usulan = $this->findUsulanWithWilayah($usulanId);
            if (!$usulan) {
                return $this->response->setStatusCode(404)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Data usulan bansos tidak ditemukan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];
            $wilayahFilter = $this->getUsulanWilayahFilter($userInfo, $roleId);
            if (!DtsenUsulanBansosModel::isRecordAllowed(
                $wilayahFilter,
                $roleId,
                $usulan['kode_desa'] ?? null,
                $usulan['rw'] ?? null,
                $usulan['rt'] ?? null
            )) {
                return $this->response->setStatusCode(403)->setJSON([
                    'status'    => 'forbidden',
                    'success'   => false,
                    'message'   => 'Anda tidak memiliki akses wilayah untuk usulan ini.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $alreadyVerified = (($usulan['status'] ?? '') === 'diverifikasi');
            $finalNote = $noteRaw !== '' ? mb_substr($noteRaw, 0, 2000) : 'Berhasil disinkronkan ke SIKS-NG';

            $this->db->transBegin();

            $this->DtsenUsulanBansosModel->update($usulanId, [
                'status'           => 'diverifikasi',
                'siks_sync_status' => 'synced',
                'siks_synced_at'   => date('Y-m-d H:i:s'),
                'siks_sync_note'   => $finalNote,
                'updated_at'       => date('Y-m-d H:i:s'),
                'updated_by'       => $userNik,
            ]);

            $this->syncArtUsulanStatus(
                (string) ($usulan['nik'] ?? ''),
                !empty($usulan['id_kk']) ? (int) $usulan['id_kk'] : null,
                'diverifikasi'
            );

            if (!$this->db->transStatus()) {
                $this->db->transRollback();
                return $this->response->setStatusCode(500)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Gagal menyimpan pembaruan status verifikasi ke database.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $this->db->transCommit();

            $waSent = false;
            if (!$alreadyVerified) {
                $usulanLengkap = $this->findUsulanWithWilayah($usulanId);
                try {
                    if ($usulanLengkap && !empty($usulanLengkap['created_by_nope'])) {
                        $this->sendWaVerified($usulanLengkap);
                        $waSent = true;
                    } else {
                        log_message('warning', "[UsulanBansos::siksComplete] Nomor WA petugas kosong untuk usulan ID {$usulanId}");
                    }
                } catch (\Throwable $waError) {
                    log_message('error', '[UsulanBansos::siksComplete] Gagal kirim WA: ' . $waError->getMessage());
                }
            }

            return $this->response->setJSON([
                'status'      => 'success',
                'success'     => true,
                'usulan_id'   => $usulanId,
                'verified'    => true,
                'result_code' => $resultCode,
                'wa_notified' => $waSent,
                'message'     => 'Usulan berhasil disinkronkan ke SIKS-NG dan diverifikasi.',
                'csrfToken'   => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            log_message('error', '❌ [UsulanBansos::siksComplete] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => $e->getMessage(),
                'csrfToken' => csrf_hash(),
            ]);
        }
    }

    /**
     * POST /usulan-bansos/siks-reject
     * Menandai usulan ditolak otomatis akibat penolakan SIKS-NG (mis. SV-DTSENBE-APU-18: masih penerima aktif)
     * + sync dtsen_art + kirim WA penolakan resmi ke pengusul.
     */
    public function siksReject()
    {
        $session = session();
        $roleId  = (int) ($session->get('role_id') ?? 99);
        $userNik = (string) ($session->get('nik') ?? $session->get('user_nik') ?? 'system');

        if ($roleId <= 0 || $roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'forbidden',
                'success'   => false,
                'message'   => 'Akses jembatan SIKS-NG hanya untuk Superadmin/Admin/Operator (role <= 3).',
                'csrfToken' => csrf_hash(),
            ]);
        }

        if (!$this->ensureSiksSyncColumnsSafe()) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Kolom siks_sync_status belum tersedia. Jalankan php spark migrate terlebih dahulu.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        try {
            $input      = $this->getRequestDataAssoc();
            $usulanId   = (int) ($input['usulan_id'] ?? 0);
            $resultCode = trim((string) ($input['result_code'] ?? 'SV-DTSENBE-APU-18'));
            $alasanRaw  = trim(strip_tags((string) ($input['alasan'] ?? $input['note'] ?? '')));
            $noteRaw    = trim((string) ($input['note'] ?? $alasanRaw));

            if ($usulanId <= 0) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Parameter usulan_id tidak valid.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $usulan = $this->findUsulanWithWilayah($usulanId);
            if (!$usulan) {
                return $this->response->setStatusCode(404)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Data usulan bansos tidak ditemukan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];
            $wilayahFilter = $this->getUsulanWilayahFilter($userInfo, $roleId);
            if (!DtsenUsulanBansosModel::isRecordAllowed(
                $wilayahFilter,
                $roleId,
                $usulan['kode_desa'] ?? null,
                $usulan['rw'] ?? null,
                $usulan['rt'] ?? null
            )) {
                return $this->response->setStatusCode(403)->setJSON([
                    'status'    => 'forbidden',
                    'success'   => false,
                    'message'   => 'Anda tidak memiliki akses wilayah untuk usulan ini.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $alasan    = $alasanRaw !== '' ? mb_substr($alasanRaw, 0, 1000) : 'Masih penerima aktif bansos di SIKS-NG';
            $finalNote = $noteRaw !== '' ? mb_substr($noteRaw, 0, 2000) : $alasan;

            $alreadyRejected = (($usulan['status'] ?? '') === 'ditolak');
            $existingCatatan = trim((string) ($usulan['catatan'] ?? ''));
            if ($existingCatatan !== '' && stripos($existingCatatan, $alasan) === false) {
                $catatanBaru = mb_substr("Alasan penolakan: {$alasan} | Catatan awal: {$existingCatatan}", 0, 2000);
            } else {
                $catatanBaru = mb_substr($alasan, 0, 2000);
            }

            $this->db->transBegin();

            $this->DtsenUsulanBansosModel->update($usulanId, [
                'status'           => 'ditolak',
                'catatan'          => $catatanBaru,
                'siks_sync_status' => 'rejected',
                'siks_synced_at'   => date('Y-m-d H:i:s'),
                'siks_sync_note'   => $finalNote,
                'updated_at'       => date('Y-m-d H:i:s'),
                'updated_by'       => $userNik,
            ]);

            $this->syncArtUsulanStatus(
                (string) ($usulan['nik'] ?? ''),
                !empty($usulan['id_kk']) ? (int) $usulan['id_kk'] : null,
                'ditolak'
            );

            if (!$this->db->transStatus()) {
                $this->db->transRollback();
                return $this->response->setStatusCode(500)->setJSON([
                    'status'    => 'error',
                    'success'   => false,
                    'message'   => 'Gagal menyimpan penolakan otomatis SIKS-NG ke database.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $this->db->transCommit();

            $waResult = ['sent' => false, 'reason' => $alreadyRejected ? 'Sudah berstatus ditolak.' : ''];
            if (!$alreadyRejected) {
                $usulanLengkap = $this->findUsulanWithWilayah($usulanId);
                try {
                    if ($usulanLengkap) {
                        $waResult = $this->sendWaRejected($usulanLengkap, $alasan);
                    }
                } catch (\Throwable $waError) {
                    log_message('error', '[UsulanBansos::siksReject] Gagal kirim WA penolakan: ' . $waError->getMessage());
                    $waResult = ['sent' => false, 'reason' => $waError->getMessage()];
                }
            }

            return $this->response->setJSON([
                'status'      => 'success',
                'success'     => true,
                'usulan_id'   => $usulanId,
                'rejected'    => true,
                'result_code' => $resultCode,
                'wa_notified' => !empty($waResult['sent']),
                'wa_reason'   => (string) ($waResult['reason'] ?? ''),
                'message'     => 'Usulan ditolak otomatis sesuai respons SIKS-NG.',
                'csrfToken'   => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            log_message('error', '❌ [UsulanBansos::siksReject] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => $e->getMessage(),
                'csrfToken' => csrf_hash(),
            ]);
        }
    }

    /**
     * POST /usulan-bansos/rollback/(:num)
     * Mengembalikan usulan berstatus 'diverifikasi' atau 'ditolak' ke 'draft' (tanpa mengirim WA).
     */
    public function rollback($id = null)
    {
        try {
            $session = session();
            $roleId  = (int) ($session->get('role_id') ?? 99);
            $userNik = (string) ($session->get('nik') ?? $session->get('user_nik') ?? 'system');

            if ($roleId <= 0 || $roleId > 3) {
                return $this->response->setStatusCode(403)->setJSON([
                    'success'   => false,
                    'message'   => 'Anda tidak memiliki hak untuk rollback usulan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $usulanId = filter_var($id, FILTER_VALIDATE_INT);
            if ($usulanId === false || $usulanId <= 0) {
                return $this->response->setStatusCode(400)->setJSON([
                    'success'   => false,
                    'message'   => 'ID usulan tidak valid.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $usulan = $this->findUsulanWithWilayah($usulanId);
            if (!$usulan) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success'   => false,
                    'message'   => 'Data usulan tidak ditemukan.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $userInfo = $this->AuthModel->getUserId();
            $userInfo = is_array($userInfo) ? $userInfo : [];
            $wilayahFilter = $this->getUsulanWilayahFilter($userInfo, $roleId);

            if (!DtsenUsulanBansosModel::isRecordAllowed(
                $wilayahFilter,
                $roleId,
                $usulan['kode_desa'] ?? null,
                $usulan['rw'] ?? null,
                $usulan['rt'] ?? null
            )) {
                return $this->response->setStatusCode(403)->setJSON([
                    'success'   => false,
                    'message'   => 'Anda tidak memiliki akses wilayah untuk usulan ini.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $prevStatus = (string) ($usulan['status'] ?? '');
            if (!in_array($prevStatus, ['diverifikasi', 'ditolak'], true)) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success'   => false,
                    'message'   => 'Hanya usulan berstatus Diverifikasi atau Ditolak yang dapat dikembalikan ke Draft.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $updateData = [
                'status'     => 'draft',
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $userNik,
            ];
            if ($this->ensureSiksSyncColumnsSafe()) {
                $updateData['siks_sync_status'] = 'pending';
                $updateData['siks_synced_at']   = null;
                $updateData['siks_sync_note']   = null;
            }

            $this->db->transBegin();

            $updated = $this->DtsenUsulanBansosModel->update($usulanId, $updateData);
            if (!$updated) {
                $this->db->transRollback();
                return $this->response->setStatusCode(500)->setJSON([
                    'success'   => false,
                    'message'   => 'Gagal mengembalikan status usulan ke Draft.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $this->syncArtUsulanStatus(
                (string) ($usulan['nik'] ?? ''),
                !empty($usulan['id_kk']) ? (int) $usulan['id_kk'] : null,
                'draft'
            );

            if (!$this->db->transStatus()) {
                $this->db->transRollback();
                return $this->response->setStatusCode(500)->setJSON([
                    'success'   => false,
                    'message'   => 'Gagal menyimpan rollback usulan ke database.',
                    'csrfToken' => csrf_hash(),
                ]);
            }

            $this->db->transCommit();

            log_message('info', "[rollback] Usulan ID {$usulanId} dikembalikan dari {$prevStatus} ke draft oleh " . ($session->get('fullname') ?? $userNik));

            return $this->response->setJSON([
                'success'         => true,
                'status'          => 'success',
                'usulan_id'       => $usulanId,
                'previous_status' => $prevStatus,
                'message'         => 'Usulan berhasil dikembalikan ke Draft.',
                'csrfToken'       => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            log_message('error', '❌ [UsulanBansos::rollback] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success'   => false,
                'message'   => 'Terjadi kesalahan server saat rollback usulan.',
                'csrfToken' => csrf_hash(),
            ]);
        }
    }
}
