<?php

namespace App\Controllers\Dtsen;

use App\Controllers\BaseController;
use App\Models\Dtks\AuthModel;
use App\Traits\WilayahFilterTrait;


class BansosKKS extends BaseController
{
    use WilayahFilterTrait;

    protected $db;
    protected $authModel;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
        $this->authModel = new AuthModel();
    }

    public function index()
    {
        $user = $this->authModel->getUserId();
        $kodeDesa = session()->get('kode_desa') ?? ($user['kode_desa'] ?? '');

        // 🚀 Ambil daftar petugas entri yang aktif di desa ini
        $petugasList = $this->db->table('dtks_users')
            ->select('id, fullname')
            ->where('kode_desa', $kodeDesa)
            ->where('role_id >=', 4)
            ->where('status', 1)
            ->get()->getResultArray();

        $data = [
            'title'        => 'Dokumentasi Bansos',
            'user'         => session()->get(),
            'petugas_list' => $petugasList // Bawa data ke dropdown frontend
        ];

        return view('dtsen/bansos_kks/v_bansos_kks', $data);
    }

    public function datatable()
    {
        $user = $this->authModel->getUserId();
        $roleId = session()->get('role_id') ?? 4;
        $kodeDesa = session()->get('kode_desa') ?? ($user['kode_desa'] ?? '');

        // 🚀 TANGKAP REQUEST FILTER DARI VIEW
        $filterPetugas = $this->request->getPost('filter_petugas'); // 🚀 TANGKAP PETUGAS
        $filterRw = $this->request->getPost('filter_rw');
        $filterRt = $this->request->getPost('filter_rt');
        $filterTahap = $this->request->getPost('filter_tahap');
        $filterLocked = $this->request->getPost('filter_locked');
        $filterJenis = $this->request->getPost('filter_jenis');

        $builder = $this->db->table('dtsen_bansos_kks b')
            ->select('b.*, MAX(m.alamat) as alamat, MAX(m.rt) as rt, MAX(m.rw) as rw', false)
            ->join('dtsen_master_kks m', 'm.nik = b.nik_kpm', 'left')
            ->join('dtsen_art a', 'a.nik = b.nik_kpm', 'left')
            ->join('dtsen_kk k', 'k.id_kk = a.id_kk', 'left')
            ->join('dtsen_rt rt', 'rt.id_rt = k.id_rt', 'left');

        // =======================================================
        // 🔐 TERAPKAN TRAIT WILAYAH FILTER DENGAN MODE PENYAMARAN
        // =======================================================
        $wilayahTugas = trim($user['wilayah_tugas'] ?? '');
        $roleTarget = $roleId;

        // 🚀 Jika Admin (Role <= 3) memfilter Petugas Entri tertentu
        if ($roleId <= 3 && !empty($filterPetugas)) {
            $petugas = $this->db->table('dtks_users')->select('wilayah_tugas')->where('id', $filterPetugas)->get()->getRowArray();
            if ($petugas) {
                // Admin "meminjam" wilayah kerja petugas tersebut
                $wilayahTugas = trim($petugas['wilayah_tugas'] ?? '');
                $roleTarget = 4; // Paksa Trait memotong data layaknya Pentri biasa
            }
        }

        $filterData = [
            'kode_desa'     => $kodeDesa,
            'wilayah_tugas' => $wilayahTugas
        ];

        // 💥 Boom! Gunakan mesin Trait!
        $this->applyWilayahFilter($builder, $filterData, $roleTarget);

        // ==========================================
        // 🔍 FILTER DINAMIS DARI FRONTEND (Manual)
        // ==========================================
        // 🚀 PERBAIKAN: Ubah r.rw dan r.rt menjadi m.rw dan m.rt
        if (!empty($filterRw)) {
            $builder->where('m.rw', str_pad($filterRw, 3, '0', STR_PAD_LEFT));
        }
        if (!empty($filterRt)) {
            $builder->where('m.rt', str_pad($filterRt, 3, '0', STR_PAD_LEFT));
        }
        if (!empty($filterTahap)) {
            $builder->where('b.tahap_salur', $filterTahap);
        }
        // 🚀 TERAPKAN FILTER KUNCI & STATUS KELENGKAPAN JIKA DIPILIH
        if ($filterLocked !== '' && $filterLocked !== null) {
            if ($filterLocked === 'divalidasi') {
                $builder->where('b.is_locked', 1);
            } elseif ($filterLocked === 'terbuka') {
                $builder->where('b.is_locked', 0); // Gabungan Menunggu & PR
            } elseif ($filterLocked === 'siap_siks') {
                $builder->where('b.is_locked', 0)
                    ->where('b.siks_sync_status', 'ready_siks')
                    ->groupStart()
                        ->where('b.status_kelengkapan', 1)
                        ->orWhere("(b.status_salur IS NOT NULL AND b.status_salur != '')", null, false)
                        ->orWhere("(b.foto_kpm_kks IS NOT NULL AND b.foto_kpm_kks != '')", null, false)
                    ->groupEnd();
            } elseif ($filterLocked === 'menunggu') {
                $builder->where('b.is_locked', 0);
                $builder->where('b.status_kelengkapan', 1); // Sudah diisi foto tapi belum dikunci admin
            } elseif ($filterLocked === 'pr') {
                $builder->where('b.is_locked', 0);
                $builder->where('b.status_kelengkapan', 0); // Masih kosong
            }
        }
        // 🚀 Terapkan Filter Jenis Bansos (Logika Inklusi MIX)
        if (!empty($filterJenis)) {
            if ($filterJenis === 'PKH') {
                $builder->whereIn('b.jenis_bansos', ['PKH', 'PKH + SEMBAKO']);
            } elseif ($filterJenis === 'SEMBAKO') {
                $builder->whereIn('b.jenis_bansos', ['SEMBAKO', 'PKH + SEMBAKO']);
            } else {
                $builder->where('b.jenis_bansos', $filterJenis);
            }
        }

        // Kunci Data Unik agar tidak duplikat dan Urutkan yang terbaru paling atas
        $builder->groupBy('b.id')->orderBy('b.updated_at', 'ASC');

        $query = $builder->get()->getResultArray();
        $data = [];
        $no = 1;

        // --- 🛡️ FUNGSI BANTUAN: SENSOR DATA SENSITIF + TOMBOL SALIN ---
        $maskNumber = function ($number, $type) {
            $number = trim($number ?? '');
            if (empty($number) || $number === '-' || $number === 'NOKKS') return esc($number);

            $full = esc($number);
            $len = strlen($full);

            // Tentukan Class dan Title Tombol berdasarkan jenis data
            $btnClass = ($type === 'nik') ? 'btnCopyNik' : 'btnCopyNoKK';
            $btnTitle = ($type === 'nik') ? 'Salin NIK' : 'Salin No KK';

            if ($len <= 8) {
                $masked = $full;
                $hoverEffect = '';
            } else {
                $masked = substr($full, 0, 8) . str_repeat('*', $len - 8);
                $hoverEffect = ' onmouseenter="this.innerText=\'' . $full . '\'" onmouseleave="this.innerText=\'' . $masked . '\'" ontouchstart="this.innerText=\'' . $full . '\'" ontouchend="this.innerText=\'' . $masked . '\'" title="Tahan/Arahkan kursor untuk melihat utuh" ';
            }

            return '
            <div class="d-inline-flex align-items-center" style="gap: 5px;">
                <span class="fw-bold text-primary" style="cursor:pointer;"' . $hoverEffect . '>' . $masked . '</span>
                <button type="button" class="btn btn-outline-secondary btn-xs ' . $btnClass . ' py-0 px-1" data-value="' . $full . '" title="' . $btnTitle . '">
                    <i class="fas fa-copy"></i>
                </button>
            </div>';
        };

        foreach ($query as $row) {
            // 🚀 1. DETEKSI STATUS KUNCI & KELENGKAPAN
            $isLocked = (int)($row['is_locked'] ?? 0);
            $statusKelengkapan = (int)($row['status_kelengkapan'] ?? 0);

            // 🚀 PERBAIKAN LOGIKA: Lindungi data lama. 
            // Jika di database statusnya 0 tapi ternyata sudah ada status salur/fotonya, paksa anggap lengkap (1)
            if (!empty($row['status_salur']) || !empty($row['foto_kpm_kks'])) {
                $statusKelengkapan = 1;
            }

            // 🚀 2. LOGIKA TAMPILAN DATA BERDASARKAN KELENGKAPAN
            if ($statusKelengkapan == 0) {
                // JIKA MASIH DRAFT (PR DARI ADMIN BENERAN KOSONG)
                $fotoPath = base_url('assets/img/no-image.svg');

                $nominal = ($row['nominal_cair'] > 0)
                    ? 'Rp ' . number_format($row['nominal_cair'], 0, ',', '.')
                    : '<span class="text-muted"><i class="fas fa-minus"></i></span>';

                $badgeStatus = '<span class="badge bg-warning text-dark p-2 shadow-sm"><i class="fas fa-clock"></i> Draft/Menunggu Foto</span>';
            } else {
                // JIKA SUDAH LENGKAP ATAU STATUS GAGAL SALUR
                $fotoPath = !empty($row['foto_kpm_kks']) ? base_url('uploads/bansos/' . $row['foto_kpm_kks']) : base_url('assets/img/no-image.svg');
                $nominal = 'Rp ' . number_format($row['nominal_cair'], 0, ',', '.');

                $statusAsli = trim($row['status_salur'] ?? '');
                $status_cek = strtolower($statusAsli);

                // 🚀 SABUK PENGAMAN: Jika di database terlanjur kosong, tampilkan teks default
                $teksStatus = !empty($statusAsli) ? esc($statusAsli) : 'Tidak Transaksi / Gagal Salur';

                $badgeStatus = ($status_cek == 'sukses salur')
                    ? '<span class="badge bg-success p-2 shadow-sm"><i class="fas fa-check-circle"></i> Sukses Salur</span>'
                    : '<span class="badge bg-danger p-2 shadow-sm text-wrap text-left" style="max-width: 250px; line-height: 1.4;"><i class="fas fa-times-circle"></i> ' . $teksStatus . '</span>';
            }

            $colFoto = '<a href="' . $fotoPath . '" data-lightbox="gallery-kpm" data-title="Foto KPM: ' . esc($row['nama_kpm']) . '"><img src="' . $fotoPath . '" class="rounded shadow-sm" style="width: 70px; height: 90px; object-fit: cover; border: 2px solid #fff; cursor: pointer;" title="Klik untuk memperbesar"></a>';

            $nikMasked = $maskNumber($row['nik_kpm'], 'nik');
            $kksMasked = $maskNumber($row['nomor_kks'], 'nokk');

            // 🚀 3. INDIKATOR GEMBOK & STATUS SYNC SIKS-NG VISUAL
            $badgeLock = $isLocked ? '<span class="badge bg-danger p-2 shadow-sm" title="Data Telah Diverifikasi & Dikunci"><i class="fas fa-lock"></i></span>' : '';
            $syncStatus = strtolower(trim((string) ($row['siks_sync_status'] ?? '')));
            $syncNote = trim((string) ($row['siks_sync_note'] ?? ''));
            $syncNoteEsc = esc($syncNote !== '' ? (mb_strlen($syncNote) > 80 ? mb_substr($syncNote, 0, 77) . '...' : $syncNote) : '');
            $syncTitleEsc = esc($syncNote !== '' ? $syncNote : $syncStatus);
            $badgeSync = '';
            if ($roleId <= 3 && $syncStatus !== '') {
                if ($syncStatus === 'synced') {
                    $badgeSync = '<div class="mt-1"><span class="badge bg-success" title="' . $syncTitleEsc . '"><i class="fas fa-check-double mr-1"></i>Tersinkron SIKS</span></div>';
                } elseif ($syncStatus === 'hold_manual') {
                    $badgeSync = '<div class="mt-1"><span class="badge bg-warning text-dark" title="' . $syncTitleEsc . '"><i class="fas fa-exclamation-triangle mr-1"></i>Hold Manual</span>'
                        . ($syncNoteEsc !== '' ? '<div class="small text-muted mt-1" style="max-width:260px;white-space:normal;line-height:1.2;" title="' . $syncTitleEsc . '">' . $syncNoteEsc . '</div>' : '')
                        . '</div>';
                } elseif ($syncStatus === 'error') {
                    $badgeSync = '<div class="mt-1"><span class="badge bg-danger" title="' . $syncTitleEsc . '"><i class="fas fa-times-circle mr-1"></i>Error SIKS</span>'
                        . ($syncNoteEsc !== '' ? '<div class="small text-danger mt-1" style="max-width:260px;white-space:normal;line-height:1.2;" title="' . $syncTitleEsc . '">' . $syncNoteEsc . '</div>' : '')
                        . '</div>';
                } elseif ($syncStatus === 'ready_siks' && $isLocked === 0 && $statusKelengkapan === 1) {
                    $badgeSync = '<div class="mt-1"><span class="badge bg-info text-dark" title="' . $syncTitleEsc . '"><i class="fas fa-bullseye mr-1"></i>Siap Verifikasi SIKS-NG</span></div>';
                } elseif ($syncStatus === 'pending' && $isLocked === 0 && $statusKelengkapan === 1) {
                    $badgeSync = '<div class="mt-1"><span class="badge bg-light text-secondary border" title="' . $syncTitleEsc . '"><i class="fas fa-hourglass-half mr-1"></i>Antre SIKS</span></div>';
                }
            }

            // 🚀 PERBAIKAN 2: Hapus d-none d-md-block! Gunakan d-flex flex-wrap agar badge otomatis rapi di layar HP maupun Desktop
            $colDetail = '
            <div class="row">
                <span style="display: none;">' . esc($row['nik_kpm']) . ' ' . esc($row['nomor_kks']) . '</span>

                <div class="col-md-6">
                    <span class="fw-bold text-dark d-block" style="font-size:1.1rem;">' . esc($row['nama_kpm']) . '</span>
                    <div class="text-muted small mt-1 d-flex align-items-center"><i class="fas fa-id-card mr-2"></i> ' . $nikMasked . '</div>
                    <div class="small text-muted mt-1"><i class="fas fa-map-marker-alt text-danger mr-1"></i> ' . esc($row['alamat'] ?? '-') . ' RT' . ($row['rt'] ?? '00') . '/RW' . ($row['rw'] ?? '00') . '</div>
                </div>
                
                <!-- Pembatas garis horizontal khusus di HP -->
                <div class="col-12 d-md-none"><hr class="my-2 border-light"></div>

                <div class="col-md-6 text-md-right">
                    <div class="mb-1 d-flex flex-wrap align-items-center justify-content-start justify-content-md-end" style="gap: 5px;">
                        <span class="badge bg-primary p-2 shadow-sm">' . esc($row['jenis_bansos']) . '</span>
                        ' . $badgeStatus . '
                        <span class="badge bg-success p-2 shadow-sm">' . $nominal . '</span>
                        ' . $badgeLock . ' 
                    </div>
                    ' . $badgeSync . '
                    <div class="small text-muted mt-2 d-flex align-items-center justify-content-start justify-content-md-end">
                         <i class="fas fa-credit-card mr-2"></i> ' . $kksMasked . '
                    </div>
                </div>
            </div>';

            // ==========================================
            // 🚀 4. LOGIKA TOMBOL AKSI BERDASARKAN ROLE & KELENGKAPAN
            // ==========================================
            $btnActionHTML = '';

            if ($roleId <= 3) {
                // === EKSKLUSIF ADMIN (ROLE <= 3) ===
                $btnLock = $isLocked
                    ? '<button class="btn btn-sm btn-danger btn-toggle-lock shadow-sm" data-id="' . $row['id'] . '" data-status="1" title="Buka Kunci"><i class="fas fa-lock"></i></button>'
                    : '<button class="btn btn-sm btn-outline-secondary btn-toggle-lock" data-id="' . $row['id'] . '" data-status="0" title="Kunci Data"><i class="fas fa-unlock"></i></button>';

                $btnResetSiks = '';
                if ($isLocked === 0 && in_array($syncStatus, ['hold_manual', 'error'], true)) {
                    $btnResetSiks = '<button type="button" class="btn btn-sm btn-outline-secondary btn-reset-siks-kks" data-id="' . $row['id'] . '" title="Reset Status SIKS-NG ke Antre"><i class="fas fa-redo"></i></button>';
                }

                // Admin bisa edit apa saja (tambahkan atribut data-kelengkapan agar JS tahu ini mode apa)
                $btnEdit = '<button class="btn btn-sm btn-outline-warning btn-edit shadow-sm" data-id="' . $row['id'] . '" data-kelengkapan="' . $statusKelengkapan . '" title="Edit Data"><i class="fas fa-edit"></i></button>';
                $btnDelete = '<button class="btn btn-sm btn-outline-danger btn-delete shadow-sm" data-id="' . $row['id'] . '" title="Hapus"><i class="fas fa-trash-alt"></i></button>';

                $btnActionHTML = $btnLock . $btnResetSiks . $btnEdit . $btnDelete;
            } else {
                // === EKSKLUSIF PENTRI (ROLE >= 4) ===
                if ($statusKelengkapan == 0) {
                    // Jika data masih Draft -> Tombol LENGKAPI (Kamera)
                    $btnActionHTML = '<button class="btn btn-sm btn-primary btn-edit shadow-sm px-3" data-id="' . $row['id'] . '" data-kelengkapan="0" title="Lengkapi Dokumentasi Lapangan"><i class="fas fa-camera mr-1"></i> Lengkapi</button>';
                } else {
                    // Jika sudah lengkap -> Tombol READ-ONLY (Mata)
                    $btnActionHTML = '<button class="btn btn-sm btn-info btn-edit shadow-sm px-3" data-id="' . $row['id'] . '" data-kelengkapan="1" title="Lihat Detail (Read-Only)"><i class="fas fa-eye mr-1"></i> Lihat</button>';
                }
            }

            // Gabungkan semua tombol ke dalam wrapper flex
            $btnAction = '<div class="d-flex flex-row justify-content-center align-items-center" style="gap: 5px;">' . $btnActionHTML . '</div>';

            if ($roleId <= 3) {
                $isEligibleChk = ($statusKelengkapan === 1 && $isLocked === 0);
                $chkTitle = $isLocked === 1
                    ? 'Sudah dikunci/tervalidasi'
                    : ($statusKelengkapan === 0 ? 'Belum lengkap (menunggu foto)' : 'Pilih untuk verifikasi SIKS-NG');
                $colCheck = '<input type="checkbox" class="form-check-input kks-chk" value="' . (int) $row['id'] . '" data-id="' . (int) $row['id'] . '" data-sync="' . esc($syncStatus) . '"' . ($isEligibleChk ? '' : ' disabled') . ' title="' . esc($chkTitle) . '" aria-label="Pilih KPM #' . (int) $row['id'] . '">';
                $data[] = [$colCheck, $no++, $colFoto, $colDetail, $btnAction];
            } else {
                $data[] = [$no++, $colFoto, $colDetail, $btnAction];
            }
        }

        return $this->response->setJSON(['data' => $data]);
    }

    // ========================================================
    // 🔍 PENCARIAN AJAX (Validasi Silang & Filter Wilayah Tugas)
    // ========================================================
    public function cari_nik_ajax()
    {
        $searchTerm = trim((string)$this->request->getPost('searchTerm'));

        // 1. Ambil info akun & role yang sedang login
        $user = $this->authModel->getUserId();
        $roleId = session()->get('role_id') ?? ($user['role_id'] ?? 4);

        // 2. Build Query Utama (Join ART -> KK -> RT)
        // 🛡️ Abaikan NIK (ART) dan KK yang telah di-soft-delete (deleted_at IS NOT NULL)
        $builder = $this->db->table('dtsen_master_kks m')
            ->select('a.nik, a.nama as nama_kpm, m.no_kks')
            ->join('dtsen_art a', 'a.nik = m.nik AND a.deleted_at IS NULL') // Validasi penduduk aktif
            ->join('dtsen_kk k', 'k.id_kk = a.id_kk AND k.deleted_at IS NULL') // Validasi KK aktif
            ->join('dtsen_rt r', 'r.id_rt = k.id_rt', 'left') // Ambil data RW & RT
            ->where('a.deleted_at IS NULL')
            ->where('k.deleted_at IS NULL');

        if (!empty($searchTerm)) {
            $builder->groupStart()
                ->like('a.nik', $searchTerm)
                ->orLike('m.no_kks', $searchTerm)
                // ->orLike('a.nama', $searchTerm)
                ->groupEnd();
        }

        // 🛡️ KUNCI UTAMA: GroupBy NIK agar tidak muncul ganda jika ada data join yang double
        $builder->groupBy('a.nik')
            ->limit(15);

        // 3. 🔐 Terapkan Filter Wilayah Tugas via Trait
        $filterData = [
            'wilayah_tugas' => trim($user['wilayah_tugas'] ?? '')
        ];
        $this->applyWilayahFilter($builder, $filterData, $roleId);

        // 4. Eksekusi Query dan Format Hasil untuk Select2
        $query = $builder->get()->getResultArray();

        $data = [];
        foreach ($query as $row) {
            $data[] = [
                'id'       => $row['nik'],
                'text'     => "NIK: " . $row['nik'] . " - " . strtoupper($row['nama_kpm']) . " (KKS: " . ($row['no_kks'] ?? '-') . ")",
                'nama_kpm' => strtoupper($row['nama_kpm']),
                'no_kks'   => $row['no_kks'] ?? '-'
            ];
        }

        return $this->response->setJSON($data);
    }

    // ========================================================
    // 💾 SIMPAN DATA (Insert & Update, Logika Draft, & Validasi Double)
    // ========================================================
    public function simpan()
    {
        try {
            $post = $this->request->getPost();
            $id = $post['id'] ?? null; // Ambil ID jika ada (untuk Update)

            if (empty($post['nik_kpm'])) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Data KPM tidak valid!']);
            }

            $roleId = session()->get('role_id');

            // 🚀 LOGIKA CERDAS: Deteksi Mode Draft
            // Jika yang login Admin (Role <= 3) dan status salur dikosongkan, berarti ini pembuatan PR/Draft
            $isDraft = ($roleId <= 3 && empty($post['status_salur']));

            // Gabungkan Tahun dan Tahap
            $tahun = $post['tahun_salur'] ?? date('Y');
            $tahap_salur_final = $post['tahap_salur'] . ' Tahun ' . $tahun;

            $jenisBansos = $post['jenis_bansos'];
            $nik = $post['nik_kpm'];

            // ==========================================
            // 🛡️ VALIDASI DOUBLE DATA (NIK + TAHAP + JENIS)
            // ==========================================
            $builderCek = $this->db->table('dtsen_bansos_kks')
                ->where('nik_kpm', $nik)
                ->where('tahap_salur', $tahap_salur_final)
                ->groupStart()
                ->where('jenis_bansos', $jenisBansos)
                // 🚀 TAMBAHAN: Cegah dobel jika KPM sudah terlanjur punya data MIX legacy
                ->orWhere('jenis_bansos', 'PKH + SEMBAKO')
                ->groupEnd();

            // Jika sedang proses UPDATE, kecualikan ID yang sedang diedit
            if ($id) {
                $builderCek->where('id !=', $id);
            }

            if ($builderCek->countAllResults() > 0) {
                // Return JSON Error yang akan ditangkap oleh SweetAlert2 di frontend
                return $this->response->setJSON([
                    'status' => 'error',
                    'message' => 'Gagal! NIK ini sudah terdaftar untuk ' . $jenisBansos . ' pada ' . $tahap_salur_final . '.'
                ]);
            }
            // ==========================================

            $kks = (!empty($post['no_kks']) && $post['no_kks'] !== '-') ? $post['no_kks'] : 'NOKKS';
            $lat = $post['latitude'] ?: '0';
            $lng = $post['longitude'] ?: '0';
            $timestamp = time();

            // 1. Ambil data lama jika ini proses UPDATE
            $oldData = null;
            if ($id) {
                $oldData = $this->db->table('dtsen_bansos_kks')->where('id', $id)->get()->getRowArray();
            }

            $namaFotoKpm = ($id && $oldData) ? $oldData['foto_kpm_kks'] : '';
            $namaFotoBukti = ($id && $oldData) ? $oldData['foto_bukti_transaksi'] : '';

            // 2. LOGIKA FILE FOTO & NOMINAL (Draft vs Selesai)
            if (!$isDraft) {
                // === MODE LENGKAPI / FULL SUBMIT ===
                $fotoKpm   = $this->request->getFile('foto_kpm_kks');
                $fotoBukti = $this->request->getFile('foto_bukti_transaksi');
                $uploadPath = FCPATH . 'uploads/bansos/';
                if (!is_dir($uploadPath)) mkdir($uploadPath, 0777, true);

                // 🚀 Tentukan apakah ini mode sukses atau gagal
                $isSukses = ($post['status_salur'] === 'Sukses Salur');

                // -- Proses Foto KPM --
                if ($fotoKpm && $fotoKpm->isValid()) {
                    $namaFotoKpm = "KPM_{$nik}_{$kks}_{$timestamp}.jpg";
                    $this->_applyWatermark($fotoKpm, $uploadPath . $namaFotoKpm, $post);
                } elseif (!$id && empty($oldData['foto_kpm_kks']) && $isSukses) {
                    // Wajib jika Sukses Salur
                    return $this->response->setJSON(['status' => 'error', 'message' => 'Foto KPM & KKS wajib diunggah untuk transaksi sukses!']);
                }

                // -- Proses Foto Bukti --
                if ($fotoBukti && $fotoBukti->isValid()) {
                    $namaFotoBukti = "STRUK_{$nik}_{$kks}_{$timestamp}.jpg";
                    $this->_applyWatermark($fotoBukti, $uploadPath . $namaFotoBukti, $post);
                } elseif (!$id && empty($oldData['foto_bukti_transaksi']) && $isSukses) {
                    return $this->response->setJSON(['status' => 'error', 'message' => 'Foto Struk/Uang wajib diunggah untuk transaksi sukses!']);
                }

                // 🚀 JIKA GAGAL, PAKSA NOMINAL JADI 0
                $nominalCair = $isSukses ? (int) str_replace('.', '', $post['nominal_cair'] ?? 0) : 0;
                $statusSalur = $post['status_salur'];
                $statusKelengkapan = 1; // Selesai dilaporkan (baik sukses maupun gagal dianggap tuntas)
            } else {
                // === MODE DRAFT / TUGAS ADMIN (Bypass Foto) ===
                $nominalCair = (int) str_replace('.', '', $post['nominal_cair'] ?? 0);
                $statusSalur = null;
                $statusKelengkapan = 0; // Masih PR/Draft
            }

            // 3. PREPARASI DATA
            $dataSave = [
                'nik_kpm'              => $nik,
                'nama_kpm'             => $post['nama_kpm'],
                'nomor_kks'            => $kks,
                'jenis_bansos'         => $jenisBansos,
                'tahap_salur'          => $tahap_salur_final,
                'nominal_cair'         => $nominalCair,
                'status_salur'         => $statusSalur,
                'foto_kpm_kks'         => $namaFotoKpm,
                'foto_bukti_transaksi' => $namaFotoBukti,
                'latitude'             => $lat,
                'longitude'            => $lng,
                'status_kelengkapan'   => $statusKelengkapan // Kolom penanda baru
            ];

            // 4. EKSEKUSI (INSERT vs UPDATE)
            if ($id) {
                // PROSES UPDATE / MELENGKAPI
                $dataSave['updated_at'] = date('Y-m-d H:i:s');
                $this->db->table('dtsen_bansos_kks')->where('id', $id)->update($dataSave);
                $msg = ($statusKelengkapan == 1) ? 'Dokumentasi berhasil dilengkapi!' : 'Draft Tugas diperbarui!';
            } else {
                // PROSES INSERT
                $dataSave['created_by'] = session()->get('user_id') ?? 0;
                $dataSave['created_at'] = date('Y-m-d H:i:s');
                $dataSave['updated_at'] = date('Y-m-d H:i:s');
                $this->db->table('dtsen_bansos_kks')->insert($dataSave);
                $msg = ($statusKelengkapan == 1) ? 'Dokumentasi berhasil disimpan!' : 'Draft Tugas berhasil dibuat!';
            }

            return $this->response->setJSON(['status' => 'success', 'message' => $msg]);
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    // ========================================================
    // 🖼️ FUNGSI WATERMARK: NATIVE GD PREMIUM (SINDEN STYLE)
    // ========================================================
    private function _applyWatermark($file, $destinationPath, $post)
    {
        // 1. Pindahkan file terlebih dahulu dari form ke folder uploads
        $file->move(dirname($destinationPath), basename($destinationPath), true);

        // 2. Bersihkan cache server agar PHP tidak membaca status file lama
        clearstatcache();

        // 3. Cek fisik: Apakah file benar-benar sudah mendarat di folder?
        if (!file_exists($destinationPath)) {
            throw new \Exception("File foto menguap! Gagal ditulis ke dalam disk hosting.");
        }

        // 4. AUTO-ROTATE (EXIF) dengan Pelindung Try-Catch
        try {
            if (function_exists('exif_imagetype') && exif_imagetype($destinationPath) === IMAGETYPE_JPEG) {
                $exif = @exif_read_data($destinationPath); // Gunakan @ agar warning disembunyikan
                if ($exif && isset($exif['Orientation'])) {
                    $source = @imagecreatefromjpeg($destinationPath);
                    if ($source) {
                        $deg = 0;
                        switch ($exif['Orientation']) {
                            case 3:
                                $deg = 180;
                                break;
                            case 6:
                                $deg = 270;
                                break;
                            case 8:
                                $deg = 90;
                                break;
                        }
                        if ($deg) {
                            $source = imagerotate($source, $deg, 0);
                            imagejpeg($source, $destinationPath, 95);
                        }
                        imagedestroy($source);
                    }
                }
            }
        } catch (\Throwable $th) {
            // Jika HP mengirim metadata EXIF yang cacat, abaikan saja, jangan hancurkan prosesnya
            log_message('warning', 'Rotasi EXIF gagal (diabaikan): ' . $th->getMessage());
        }

        // 5. Resize awal pakai CI4 agar ukuran tidak terlalu raksasa (hemat hosting)
        try {
            \Config\Services::image('gd')
                ->withFile($destinationPath)
                ->resize(1280, 1280, true, 'auto')
                ->save($destinationPath);
        } catch (\Throwable $th) {
            throw new \Exception("Gagal melakukan Resize Gambar: " . $th->getMessage());
        }

        // ============================================================
        // 6. MULAI NATIVE GD WATERMARK (Adaptasi applyWatermarkPremium)
        // (Lanjutkan dengan kode watermark layer hitam transparan Anda di sini...)
        // ============================================================
        $info = getimagesize($destinationPath);
        $mime = $info['mime'];

        switch ($mime) {
            case 'image/jpeg':
                $image = imagecreatefromjpeg($destinationPath);
                break;
            case 'image/png':
                $image = imagecreatefrompng($destinationPath);
                break;
            default:
                return false;
        }

        $width  = imagesx($image);
        $height = imagesy($image);

        // Responsive Font Size (Premium Scaling)
        $baseFont = max(16, intval($width * 0.015));
        $lineSpacing = intval($baseFont * 1.45);

        // Load Fonts (Coba Ubuntu, jika tidak ada fallback ke Arial)
        $fontBold    = FCPATH . "assets/fonts/Ubuntu-Bold.ttf";
        $fontRegular = FCPATH . "assets/fonts/Ubuntu-Regular.ttf";

        if (!file_exists($fontBold)) $fontBold = FCPATH . "assets/fonts/arial.ttf";
        if (!file_exists($fontRegular)) $fontRegular = FCPATH . "assets/fonts/arial.ttf";

        // Siapkan Data Teks
        $kks   = $post['no_kks'] !== '-' && !empty($post['no_kks']) ? $post['no_kks'] : 'TIDAK BAWA KKS';
        $waktu = date('d/m/Y H:i:s') . ' WIB';

        $textLines = [
            ['font' => $fontBold,    'text' => "== SINDEN BANSOS =="],
            ['font' => $fontRegular, 'text' => "KPM: {$post['nama_kpm']} • NIK: {$post['nik_kpm']}"],
            ['font' => $fontRegular, 'text' => "Bansos: {$post['jenis_bansos']} • KKS: {$kks}"],
            ['font' => $fontRegular, 'text' => "Lokasi: {$post['latitude']}, {$post['longitude']} • Validated"],
            ['font' => $fontRegular, 'text' => "Waktu Salur: {$waktu}"]
        ];

        // Hitung Box Width agar Pas
        $padding = 28;
        $maxTextWidth = 0;

        foreach ($textLines as $line) {
            if (file_exists($line['font'])) {
                $bbox = imagettfbbox($baseFont, 0, $line['font'], $line['text']);
                $lineW = intval($bbox[2] - $bbox[0]);
                if ($lineW > $maxTextWidth) {
                    $maxTextWidth = $lineW;
                }
            }
        }

        $boxWidth  = intval($maxTextWidth + ($padding * 2));
        $boxHeight = intval(($lineSpacing * count($textLines)) + ($padding * 1.2));

        // Posisi Box (Kiri Bawah Premium)
        $boxX = 20;
        $boxY = intval($height - $boxHeight - 20);

        // Layer Background (Glass Dark)
        $layer = imagecreatetruecolor($boxWidth, $boxHeight);
        imagesavealpha($layer, true);
        $trans = imagecolorallocatealpha($layer, 0, 0, 0, 127);
        imagefill($layer, 0, 0, $trans);

        $bgColor = imagecolorallocatealpha($layer, 0, 0, 0, 68);
        $radius = 18;

        // Rounded rectangle manual
        imagefilledrectangle($layer, $radius, 0, $boxWidth - $radius, $boxHeight, $bgColor);
        imagefilledrectangle($layer, 0, $radius, $boxWidth, $boxHeight - $radius, $bgColor);
        imagefilledellipse($layer, $radius, $radius, $radius * 2, $radius * 2, $bgColor);
        imagefilledellipse($layer, $boxWidth - $radius, $radius, $radius * 2, $radius * 2, $bgColor);
        imagefilledellipse($layer, $radius, $boxHeight - $radius, $radius * 2, $radius * 2, $bgColor);
        imagefilledellipse($layer, $boxWidth - $radius, $boxHeight - $radius, $radius * 2, $radius * 2, $bgColor);

        // Text Colors
        $white = imagecolorallocate($layer, 255, 255, 255);
        $shadow = imagecolorallocatealpha($layer, 0, 0, 0, 74);

        // Draw Text + Shadow
        $cursorY = $padding;
        foreach ($textLines as $line) {
            if (file_exists($line['font'])) {
                imagettftext($layer, $baseFont, 0, intval($padding + 2), intval($cursorY + 2), $shadow, $line['font'], $line['text']);
                imagettftext($layer, $baseFont, 0, intval($padding), intval($cursorY), $white, $line['font'], $line['text']);
            }
            $cursorY += intval($lineSpacing);
        }

        // Merge ke Main Image
        imagecopy($image, $layer, intval($boxX), intval($boxY), 0, 0, $boxWidth, $boxHeight);

        // Save Image
        if ($mime === 'image/jpeg') {
            imagejpeg($image, $destinationPath, 95);
        } else {
            imagepng($image, $destinationPath);
        }

        imagedestroy($image);
        imagedestroy($layer);
    }

    // --- TAMBAHKAN FUNGSI BARU DI BAWAHNYA ---
    public function edit_ajax($id)
    {
        // Ambil data detail beserta join wilayah agar Select2 bisa sinkron
        $data = $this->db->table('dtsen_bansos_kks b')
            ->select('b.*, m.no_kks')
            ->join('dtsen_master_kks m', 'm.nik = b.nik_kpm', 'left')
            ->where('b.id', $id)
            ->get()
            ->getRowArray();

        if ($data) {
            return $this->response->setJSON([
                'status' => 'success',
                'data'   => $data
            ]);
        }

        return $this->response->setJSON([
            'status' => 'error',
            'message' => 'Data tidak ditemukan'
        ]);
    }

    // ========================================================
    // 🌍 GET DYNAMIC RW (Filter Role, Wilayah & Kode Desa)
    // ========================================================
    public function get_rw_ajax()
    {
        $user = $this->authModel->getUserId();
        $wilayahTugas = trim($user['wilayah_tugas'] ?? '');
        $roleId = session()->get('role_id') ?? 4;

        // 🚀 SUPER AMAN: Cek di session, kalau tidak ada cek di data user db
        $kodeDesa = session()->get('kode_desa') ?? ($user['kode_desa'] ?? '');

        if ($roleId <= 3 || empty($wilayahTugas)) {

            // 🛡️ PENCEGAHAN KEBOCORAN MUTLAK
            if (empty($kodeDesa)) {
                return $this->response->setJSON([]);
            }

            $query = $this->db->table('dtsen_rt')
                ->select('rw')
                ->distinct()
                ->where('kode_desa', $kodeDesa) // 🔒 Gembok paten
                ->orderBy('rw', 'ASC')
                ->get()
                ->getResultArray();

            $rwList = array_column($query, 'rw');
        } else {
            // Operator: Ekstrak RW dari string wilayah_tugas
            $rwList = [];
            $blocks = explode('|', $wilayahTugas);
            foreach ($blocks as $block) {
                [$rw,] = array_pad(explode(':', $block), 2, '');
                if (trim($rw) !== '') {
                    $rwList[] = str_pad(trim($rw), 3, '0', STR_PAD_LEFT);
                }
            }
            $rwList = array_unique($rwList);
            sort($rwList);
        }

        return $this->response->setJSON($rwList);
    }

    // ========================================================
    // 🌍 GET DYNAMIC RT (Berdasarkan Pilihan RW & Kode Desa)
    // ========================================================
    public function get_rt_ajax()
    {
        $rw = $this->request->getGet('rw');
        $user = $this->authModel->getUserId();
        $wilayahTugas = trim($user['wilayah_tugas'] ?? '');
        $roleId = session()->get('role_id') ?? 4;

        // 🚀 SUPER AMAN: Cek di session, kalau tidak ada cek di data user db
        $kodeDesa = session()->get('kode_desa') ?? ($user['kode_desa'] ?? '');

        if ($roleId <= 3 || empty($wilayahTugas)) {

            // 🛡️ PENCEGAHAN KEBOCORAN MUTLAK
            if (empty($kodeDesa)) {
                return $this->response->setJSON([]);
            }

            $builder = $this->db->table('dtsen_rt')
                ->select('rt')
                ->distinct()
                ->where('kode_desa', $kodeDesa); // 🔒 Gembok paten

            if (!empty($rw)) {
                $builder->where('rw', str_pad($rw, 3, '0', STR_PAD_LEFT));
            }

            $query = $builder->orderBy('rt', 'ASC')->get()->getResultArray();
            $rtList = array_column($query, 'rt');
        } else {
            // Operator: Ekstrak RT khusus untuk RW yang dipilih
            $rtList = [];
            $blocks = explode('|', $wilayahTugas);
            foreach ($blocks as $block) {
                [$blokRw, $rtCSV] = array_pad(explode(':', $block), 2, '');

                if (str_pad(trim($blokRw), 3, '0', STR_PAD_LEFT) === str_pad($rw, 3, '0', STR_PAD_LEFT)) {
                    $rts = explode(',', $rtCSV);
                    foreach ($rts as $rt) {
                        if (trim($rt) !== '') {
                            $rtList[] = str_pad(trim($rt), 3, '0', STR_PAD_LEFT);
                        }
                    }
                }
            }
            $rtList = array_unique($rtList);
            sort($rtList);
        }

        return $this->response->setJSON($rtList);
    }

    // ========================================================
    // 🗑️ HAPUS DOKUMENTASI (Termasuk Hapus Foto Fisik dari Server)
    // ========================================================
    public function hapus()
    {
        try {
            $id = $this->request->getPost('id');
            if (empty($id)) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'ID tidak valid!']);
            }

            // 🛡️ Cek Otorisasi (Hanya Admin & Kades / Role 1-3 yang bisa hapus)
            $roleId = session()->get('role_id') ?? 4;
            if ($roleId > 3) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Anda tidak memiliki akses untuk menghapus data!']);
            }

            // 1. Ambil data sebelum dihapus untuk mengetahui nama file fotonya
            $data = $this->db->table('dtsen_bansos_kks')->where('id', $id)->get()->getRowArray();

            if ($data) {
                $uploadPath = FCPATH . 'uploads/bansos/';

                // 2. Sapu bersih Foto KPM dari server (jika ada)
                if (!empty($data['foto_kpm_kks']) && file_exists($uploadPath . $data['foto_kpm_kks'])) {
                    unlink($uploadPath . $data['foto_kpm_kks']);
                }

                // 3. Sapu bersih Foto Bukti/Struk dari server (jika ada)
                if (!empty($data['foto_bukti_transaksi']) && file_exists($uploadPath . $data['foto_bukti_transaksi'])) {
                    unlink($uploadPath . $data['foto_bukti_transaksi']);
                }

                // 4. Hapus baris data permanen dari database
                $this->db->table('dtsen_bansos_kks')->where('id', $id)->delete();

                return $this->response->setJSON(['status' => 'success', 'message' => 'Data dan foto dokumentasi berhasil dihapus permanen!']);
            } else {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Data tidak ditemukan di database!']);
            }
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()]);
        }
    }

    // ==========================================
    // 🔒 FUNGSI KUNCI/BUKA KUNCI DATA BANSOS
    // ==========================================
    public function toggleLock()
    {
        $id = $this->request->getPost('id');
        $status = $this->request->getPost('status'); // Berisi 1 atau 0
        $roleId = session()->get('role_id');

        // Proteksi Lapis Ganda: Hanya Role Desa (3) ke atas (Kecamatan/Admin) yang boleh eksekusi
        if ($roleId > 3) {
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'Akses ditolak! Anda tidak memiliki wewenang untuk mengunci/membuka data.'
            ]);
        }

        try {
            $this->db->table('dtsen_bansos_kks')
                ->where('id', $id)
                ->update(['is_locked' => $status]);

            $pesan = ($status == 1) ? 'Data berhasil dikunci dan diamankan!' : 'Kunci data berhasil dibuka!';

            return $this->response->setJSON([
                'status' => 'success',
                'message' => $pesan
            ]);
        } catch (\Throwable $e) {
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'Terjadi kesalahan pada database: ' . $e->getMessage()
            ]);
        }
    }

    // ========================================================
    // 📥 IMPORT EXCEL TUGAS DARI SIKS-NG (KHUSUS ADMIN)
    // ========================================================
    // public function importTugasExcel()
    // {
    //     if (session()->get('role_id') > 3) {
    //         return redirect()->to('/bansos-kks')->with('error', 'Akses ditolak!');
    //     }

    //     $file = $this->request->getFile('file_excel');
    //     if (!$file || !$file->isValid()) {
    //         return redirect()->to('/bansos-kks')->with('error', 'Pilih file Excel yang valid!');
    //     }

    //     try {
    //         $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getTempName());
    //         $sheet = $spreadsheet->getActiveSheet();
    //         $rows = $sheet->toArray();

    //         $insertData = [];
    //         $jumlahDouble = 0; // Menghitung berapa data yang di-skip karena duplikat

    //         foreach ($rows as $index => $row) {
    //             if ($index == 0) continue; // Skip header di Baris 1

    //             $nik = trim($row[0] ?? '');
    //             if (empty($nik)) continue;

    //             $jenisBansos = trim($row[3] ?? 'SEMBAKO');
    //             $tahapSalur  = trim($row[4] ?? 'Tahap 2 Tahun ' . date('Y'));

    //             // 🛡️ RADAR ANTI-DOUBLE: Cek apakah NIK + Bansos + Tahap ini sudah ada di database?
    //             $cekDouble = $this->db->table('dtsen_bansos_kks')
    //                 ->where('nik_kpm', $nik)
    //                 ->where('jenis_bansos', $jenisBansos)
    //                 ->where('tahap_salur', $tahapSalur)
    //                 ->countAllResults();

    //             if ($cekDouble > 0) {
    //                 $jumlahDouble++;
    //                 continue; // 🚀 SKIP baris ini, jangan dimasukkan ke array insert
    //             }

    //             // Bersihkan format titik, koma, atau "Rp" dari Excel
    //             $rawNominal = trim($row[5] ?? '0');
    //             $nominalCair = (int) preg_replace('/\D/', '', $rawNominal);

    //             $insertData[] = [
    //                 'nik_kpm'            => $nik,
    //                 'nama_kpm'           => trim($row[1] ?? ''),
    //                 'nomor_kks'          => trim($row[2] ?? ''),
    //                 'jenis_bansos'       => $jenisBansos,
    //                 'tahap_salur'        => $tahapSalur,
    //                 'nominal_cair'       => $nominalCair,
    //                 'status_kelengkapan' => 0,
    //                 'status_salur'       => null,
    //                 'created_by'         => session()->get('id'),
    //                 'created_at'         => date('Y-m-d H:i:s'),
    //                 'updated_at'         => date('Y-m-d H:i:s')
    //             ];
    //         }

    //         if (!empty($insertData)) {
    //             $this->db->table('dtsen_bansos_kks')->insertBatch($insertData);
    //         }

    //         // Pesan sukses yang informatif
    //         $pesanSukses = count($insertData) . ' Data Tugas Dokumentasi berhasil diimpor!';
    //         if ($jumlahDouble > 0) {
    //             $pesanSukses .= ' (Mengabaikan ' . $jumlahDouble . ' data duplikat/sudah ada).';
    //         }

    //         return redirect()->to('/bansos-kks')->with('success', $pesanSukses);
    //     } catch (\Exception $e) {
    //         return redirect()->to('/bansos-kks')->with('error', 'Gagal memproses file: ' . $e->getMessage());
    //     }
    // }
    // ========================================================
    // 📥 IMPORT EXCEL TUGAS DARI SIKS-NG (KHUSUS ADMIN)
    // ========================================================
    private function cleanCsvCell($val): string
    {
        $s = (string) ($val ?? '');
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
        $s = trim($s);
        if (preg_match('/^="(.*)"$/s', $s, $m)) {
            $s = $m[1];
        } elseif (preg_match('/^=\'(.*)\'$/s', $s, $m)) {
            $s = $m[1];
        }
        return trim($s);
    }

    public function importTugasExcel()
    {
        if (session()->get('role_id') > 3) {
            return redirect()->to('/bansos-kks')->with('error', 'Akses ditolak!');
        }

        $file = $this->request->getFile('file_excel');
        if (!$file || !$file->isValid()) {
            return redirect()->to('/bansos-kks')->with('error', 'Pilih file CSV / Excel yang valid!');
        }

        $importMode = trim((string) ($this->request->getPost('import_mode') ?? 'belum_verifikasi'));
        if (!in_array($importMode, ['belum_verifikasi', 'sudah_verifikasi'], true)) {
            $importMode = 'belum_verifikasi';
        }

        try {
            $ext = strtolower($file->getClientExtension() ?: pathinfo($file->getName(), PATHINFO_EXTENSION));
            $rows = [];
            if ($ext === 'csv') {
                $firstLine = (string) (@file($file->getTempName())[0] ?? '');
                $delimiter = ',';
                $counts = [
                    '|' => substr_count($firstLine, '|'),
                    ';' => substr_count($firstLine, ';'),
                    ',' => substr_count($firstLine, ','),
                ];
                arsort($counts);
                $bestDelim = array_key_first($counts);
                if ($bestDelim !== null && $counts[$bestDelim] > 0) {
                    $delimiter = $bestDelim;
                }
                $fp = @fopen($file->getTempName(), 'rb');
                if ($fp === false) {
                    throw new \RuntimeException('Tidak dapat membuka file CSV yang diunggah.');
                }
                while (($data = fgetcsv($fp, 0, $delimiter, '"', '')) !== false) {
                    $rows[] = $data;
                }
                fclose($fp);
            } else {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getTempName());
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, false, false, false);
            }

            $hasSyncCols = $this->ensureSiksSyncColumnsSafe();
            $insertData = [];
            $countPrBaru = 0;
            $countPrSudahAda = 0;
            $countSiapVerifikasi = 0;
            $countDikunciMassal = 0;
            $countSudahKunci = 0;
            $countTidakDitemukan = 0;

            foreach ($rows as $index => $row) {
                if ($index == 0) continue; // Skip header di Baris 1

                $periodeRaw = strtoupper($this->cleanCsvCell($row[0] ?? ''));
                $nik = preg_replace('/\D+/', '', $this->cleanCsvCell($row[1] ?? ''));

                if ($nik === '' || $periodeRaw === '') continue;

                // Konversi PERIODE SIKS-NG ke format SINDEN (Tahap X Tahun YYYY)
                preg_match('/\d{4}/', $periodeRaw, $matches);
                $tahun = $matches[0] ?? date('Y');

                $tahap = 'Tahap 1';
                if (preg_match('/TAHAP\s*(\d+)/', $periodeRaw, $matchTahap)) {
                    $tahap = 'Tahap ' . $matchTahap[1];
                } elseif (preg_match('/JAN|FEB|MAR/', $periodeRaw)) {
                    $tahap = 'Tahap 1';
                } elseif (preg_match('/APR|MEI|JUN/', $periodeRaw)) {
                    $tahap = 'Tahap 2';
                } elseif (preg_match('/JUL|AGS|AGU|SEP/', $periodeRaw)) {
                    $tahap = 'Tahap 3';
                } elseif (preg_match('/OKT|NOV|DES/', $periodeRaw)) {
                    $tahap = 'Tahap 4';
                }
                $tahapSalurFinal = $tahap . ' Tahun ' . $tahun;

                // Deteksi program dari kolom PKH (index 10) & SEMBAKO (index 11) bernilai Ya/Tidak
                $colPkh = strtolower($this->cleanCsvCell($row[10] ?? ''));
                $colSembako = strtolower($this->cleanCsvCell($row[11] ?? ''));
                $programs = [];
                if ($colPkh === 'ya') $programs[] = 'PKH';
                if ($colSembako === 'ya') $programs[] = 'SEMBAKO';

                // Fallback jika kolom 10/11 tidak terisi (format Excel lama)
                if (empty($programs)) {
                    if (strpos($periodeRaw, 'PKH') !== false) $programs[] = 'PKH';
                    if (strpos($periodeRaw, 'SEMBAKO') !== false || strpos($periodeRaw, 'BPNT') !== false) $programs[] = 'SEMBAKO';
                    if (empty($programs)) $programs[] = 'SEMBAKO';
                }

                // Nomor KKS (index 14), fallback ke Nomor Rekening (index 13)
                $noKks = $this->cleanCsvCell($row[14] ?? '');
                if ($noKks === '' || $noKks === '-') {
                    $noKks = $this->cleanCsvCell($row[13] ?? '');
                }
                if ($noKks === '') $noKks = '-';

                // Nominal (index 15 bila tersedia)
                $rawNominal = $this->cleanCsvCell($row[15] ?? '0');
                $nominalCair = (int) preg_replace('/\D/', '', $rawNominal);

                foreach ($programs as $jenisBansos) {
                    $existing = $this->db->table('dtsen_bansos_kks')
                        ->where('nik_kpm', $nik)
                        ->where('tahap_salur', $tahapSalurFinal)
                        ->whereIn('jenis_bansos', [$jenisBansos, 'PKH + SEMBAKO'])
                        ->orderBy('id', 'DESC')
                        ->get()
                        ->getRowArray();

                    if (!$existing) {
                        if ($importMode === 'sudah_verifikasi') {
                            $countTidakDitemukan++;
                            continue;
                        }

                        // Kelompok A: Belum ada di SINDEN -> PR baru untuk petugas entri
                        $newRow = [
                            'nik_kpm'            => $nik,
                            'nama_kpm'           => $this->cleanCsvCell($row[2] ?? ''),
                            'nomor_kks'          => $noKks,
                            'jenis_bansos'       => $jenisBansos,
                            'tahap_salur'        => $tahapSalurFinal,
                            'nominal_cair'       => $nominalCair,
                            'status_kelengkapan' => 0,
                            'status_salur'       => null,
                            'is_locked'          => 0,
                            'created_by'         => session()->get('id'),
                            'created_at'         => date('Y-m-d H:i:s'),
                            'updated_at'         => date('Y-m-d H:i:s'),
                        ];
                        if ($hasSyncCols) {
                            $newRow['siks_sync_status'] = 'pending';
                            $newRow['siks_sync_note']   = 'PR baru dari CSV Daftar Belum Verifikasi SIKS-NG.';
                        }
                        $insertData[] = $newRow;
                        $countPrBaru++;
                        continue;
                    }

                    $isLocked = (int) ($existing['is_locked'] ?? 0);
                    $isLengkap = (int) ($existing['status_kelengkapan'] ?? 0) === 1
                        || !empty($existing['status_salur'])
                        || !empty($existing['foto_kpm_kks']);

                    if ($isLocked === 1) {
                        $countSudahKunci++;
                        continue;
                    }

                    if ($isLengkap) {
                        if ($importMode === 'sudah_verifikasi') {
                            $updateData = [
                                'is_locked'  => 1,
                                'updated_at' => date('Y-m-d H:i:s'),
                            ];
                            if ($hasSyncCols) {
                                $updateData['siks_sync_status'] = 'synced';
                                $updateData['siks_synced_at']   = date('Y-m-d H:i:s');
                                $updateData['siks_sync_note']   = 'Dikunci massal dari CSV Daftar Sudah Verifikasi SIKS-NG.';
                            }
                            $this->db->table('dtsen_bansos_kks')->where('id', (int) $existing['id'])->update($updateData);
                            $countDikunciMassal++;
                        } else {
                            // Kelompok B: Sudah lengkap di SINDEN & cocok CSV -> Siap Verifikasi SIKS-NG
                            if ($hasSyncCols) {
                                $this->db->table('dtsen_bansos_kks')->where('id', (int) $existing['id'])->update([
                                    'siks_sync_status' => 'ready_siks',
                                    'siks_sync_note'   => 'Siap Verifikasi SIKS-NG (cocok CSV Daftar Belum Verifikasi).',
                                    'updated_at'       => date('Y-m-d H:i:s'),
                                ]);
                            }
                            $countSiapVerifikasi++;
                        }
                    } else {
                        $countPrSudahAda++;
                    }
                }
            }

            if (!empty($insertData)) {
                $this->db->table('dtsen_bansos_kks')->insertBatch($insertData);
            }

            if ($importMode === 'sudah_verifikasi') {
                $pesan = "Rekonsiliasi CSV Sudah Verifikasi selesai: {$countDikunciMassal} dikunci massal, {$countSudahKunci} sudah terkunci sebelumnya, {$countPrSudahAda} belum lengkap (PR), {$countTidakDitemukan} belum ada di SINDEN.";
            } else {
                $pesan = "Rekonsiliasi CSV Belum Verifikasi selesai: {$countPrBaru} PR baru (Kelompok A), {$countSiapVerifikasi} 🎯 Siap Verifikasi SIKS-NG (Kelompok B), {$countSudahKunci} sudah terkunci, {$countPrSudahAda} PR sudah ada.";
            }

            return redirect()->to('/bansos-kks')->with('success', $pesan);
        } catch (\Throwable $e) {
            return redirect()->to('/bansos-kks')->with('error', 'Gagal memproses file: ' . $e->getMessage());
        }
    }

    // ========================================================
    // 🟢 EXPORT EXCEL MENGIKUTI FILTER (FORMAT PREMIUM BANSOS)
    // ========================================================
    public function exportExcel()
    {
        try {
            // 1. Tangkap Request GET dari URL
            $filterPetugas = $this->request->getGet('petugas');
            $filterRw      = $this->request->getGet('rw');
            $filterRt      = $this->request->getGet('rt');
            $filterTahap   = $this->request->getGet('tahap');
            $filterLocked  = $this->request->getGet('locked');
            $filterJenis   = $this->request->getGet('jenis');

            $user = $this->authModel->getUserId();
            $roleId = session()->get('role_id') ?? 4;
            $kodeDesa = session()->get('kode_desa') ?? ($user['kode_desa'] ?? '');

            // 2. Build Query (Kompatibel penuh dengan MySQL ONLY_FULL_GROUP_BY di server produksi)
            $builder = $this->db->table('dtsen_bansos_kks b')
                ->select('b.*, 
                          COALESCE(NULLIF(MAX(m.alamat), \'\'), MAX(rt.alamat), MAX(k.alamat), \'-\') as alamat, 
                          COALESCE(NULLIF(MAX(m.rt), \'\'), MAX(rt.rt), \'\') as rt, 
                          COALESCE(NULLIF(MAX(m.rw), \'\'), MAX(rt.rw), \'\') as rw, 
                          MAX(k.no_kk) as no_kk, 
                          MAX(k.kepala_keluarga) as kepala_keluarga, 
                          MAX(a.tempat_lahir) as tempat_lahir, 
                          MAX(a.tanggal_lahir) as tanggal_lahir, 
                          MAX(a.jenis_kelamin) as jenis_kelamin', false)
                ->join('dtsen_master_kks m', 'm.nik = b.nik_kpm', 'left')
                ->join('dtsen_art a', 'a.nik = b.nik_kpm AND a.deleted_at IS NULL', 'left')
                ->join('dtsen_kk k', 'k.id_kk = a.id_kk AND k.deleted_at IS NULL', 'left')
                ->join('dtsen_rt rt', 'rt.id_rt = k.id_rt', 'left'); // Alias 'rt' untuk Trait

            // 3. 🔐 Filter Wilayah (Trait + Mode Penyamaran Petugas untuk Admin)
            $wilayahTugas = trim($user['wilayah_tugas'] ?? '');
            $roleTarget = $roleId;

            if ($roleId <= 3 && !empty($filterPetugas)) {
                $petugas = $this->db->table('dtks_users')->select('wilayah_tugas')->where('id', $filterPetugas)->get()->getRowArray();
                if ($petugas) {
                    $wilayahTugas = trim($petugas['wilayah_tugas'] ?? '');
                    $roleTarget = 4;
                }
            }

            $filterData = [
                'kode_desa'     => $kodeDesa,
                'wilayah_tugas' => $wilayahTugas
            ];
            $this->applyWilayahFilter($builder, $filterData, $roleTarget);

            // 4. Terapkan Dinamis Filter
            if (!empty($filterRw)) $builder->where('m.rw', str_pad($filterRw, 3, '0', STR_PAD_LEFT));
            if (!empty($filterRt)) $builder->where('m.rt', str_pad($filterRt, 3, '0', STR_PAD_LEFT));
            if (!empty($filterTahap)) $builder->where('b.tahap_salur', $filterTahap);

            // 🚀 Terapkan Filter Kunci & Status Kelengkapan (Sinkron dengan Datatable & Chart)
            if ($filterLocked !== '' && $filterLocked !== null) {
                if ($filterLocked === 'divalidasi' || $filterLocked === '1') {
                    $builder->where('b.is_locked', 1);
                } elseif ($filterLocked === 'terbuka' || $filterLocked === '0') {
                    $builder->where('b.is_locked', 0);
                } elseif ($filterLocked === 'menunggu') {
                    $builder->where('b.is_locked', 0);
                    $builder->where('b.status_kelengkapan', 1);
                } elseif ($filterLocked === 'pr') {
                    $builder->where('b.is_locked', 0);
                    $builder->where('b.status_kelengkapan', 0);
                }
            }

            // 🚀 Terapkan Filter Jenis Bansos (Logika Inklusi MIX)
            if (!empty($filterJenis)) {
                if ($filterJenis === 'PKH') {
                    $builder->whereIn('b.jenis_bansos', ['PKH', 'PKH + SEMBAKO']);
                } elseif ($filterJenis === 'SEMBAKO') {
                    $builder->whereIn('b.jenis_bansos', ['SEMBAKO', 'PKH + SEMBAKO']);
                } else {
                    $builder->where('b.jenis_bansos', $filterJenis);
                }
            }

            // Eksekusi Query dengan aman
            $builder->groupBy('b.id')
                ->orderBy('rw', 'ASC')
                ->orderBy('rt', 'ASC')
                ->orderBy('b.nama_kpm', 'ASC');

            $resQuery = $builder->get();
            $query = ($resQuery !== false) ? $resQuery->getResultArray() : [];

            // ==========================================
            // 🛠️ MULAI PROSES SPREADSHEET
            // ==========================================
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();

            // 🚀 FITUR BARU: NAMA SHEET MENGIKUTI FILTER JENIS BANSOS
            $namaSheet = !empty($filterJenis) ? $filterJenis : 'Semua Bansos';

            // Amankan nama sheet dari karakter ilegal Excel dan batasi maksimal 31 karakter
            $namaSheetAman = substr(str_replace(['*', ':', '/', '\\', '?', '[', ']'], '', $namaSheet), 0, 31);
            $sheet->setTitle($namaSheetAman ?: 'Data Bansos');

            // --- MERGE & SETUP HEADER SEPERTI GAMBAR ---
            $sheet->setCellValue('A1', 'NO');
            $sheet->mergeCells('A1:A2');

            $sheet->setCellValue('B1', 'NO KK');
            $sheet->mergeCells('B1:B2');

            $sheet->setCellValue('C1', 'KEPALA KELUARGA');
            $sheet->mergeCells('C1:C2');

            $sheet->setCellValue('D1', 'IDENTITAS DI KARTU PESERTA');
            $sheet->mergeCells('D1:I1'); // Membentang dari D ke I

            // Baris ke-2 di bawah "IDENTITAS DI KARTU PESERTA"
            $sheet->setCellValue('D2', 'NIK');
            $sheet->setCellValue('E2', 'NAMA');
            $sheet->setCellValue('F2', 'TEMPAT LAHIR');
            $sheet->setCellValue('G2', 'TANGGAL LAHIR');
            $sheet->setCellValue('H2', 'JENIS KELAMIN');
            $sheet->setCellValue('I2', 'ALAMAT');

            // --- STYLING HEADER ---
            $headerStyle = [
                'font' => ['bold' => true],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN],
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFF2F2F2'], // Warna abu-abu muda elegan (8-char ARGB)
                ],
            ];
            $sheet->getStyle('A1:I2')->applyFromArray($headerStyle);

            // --- MENGISI DATA ---
            $rowNum = 3;
            $no = 1;
            foreach ($query as $row) {
                // Merakit alamat lengkap
                $alamat = $row['alamat'] ?? '-';
                if (!empty($row['rt']) && !empty($row['rw'])) {
                    $alamat .= ' RT. ' . ltrim((string)$row['rt'], '0') . ' / RW. ' . ltrim((string)$row['rw'], '0');
                }

                // Merakit Tanggal Lahir
                $tglLahir = (!empty($row['tanggal_lahir']) && $row['tanggal_lahir'] !== '0000-00-00')
                    ? date('d-m-Y', strtotime($row['tanggal_lahir']))
                    : '-';

                $sheet->setCellValue('A' . $rowNum, $no++);
                $sheet->setCellValueExplicit('B' . $rowNum, (string)($row['no_kk'] ?? '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('C' . $rowNum, $row['kepala_keluarga'] ?? '-');
                $sheet->setCellValueExplicit('D' . $rowNum, (string)($row['nik_kpm'] ?? '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('E' . $rowNum, $row['nama_kpm'] ?? '-');
                $sheet->setCellValue('F' . $rowNum, $row['tempat_lahir'] ?? '-');
                $sheet->setCellValueExplicit('G' . $rowNum, $tglLahir, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('H' . $rowNum, $row['jenis_kelamin'] ?? '-');
                $sheet->setCellValue('I' . $rowNum, $alamat);

                $rowNum++;
            }

            // --- STYLING BORDER DATA ---
            $dataStyle = [
                'borders' => [
                    'allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN],
                ],
                'alignment' => [
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                ]
            ];
            // Hanya beri border jika ada data
            if ($rowNum > 3) {
                $sheet->getStyle('A3:I' . ($rowNum - 1))->applyFromArray($dataStyle);

                // Tengah-tengahkan kolom tertentu (Nomor, Tanggal Lahir, Jenis Kelamin)
                $sheet->getStyle('A3:A' . ($rowNum - 1))->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('G3:H' . ($rowNum - 1))->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            }

            // --- AUTO-SIZE COLUMN ---
            foreach (range('A', 'I') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            // Bersihkan seluruh output buffer sebelum mengirim binary stream Excel
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            // --- HEADER OUTPUT BROWSER (DOWNLOAD) ---
            $filename = 'Laporan_Bansos_KKS_' . date('Ymd_His') . '.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: max-age=0');
            header('Pragma: public');

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;
        } catch (\Throwable $e) {
            log_message('error', '[BansosKKS::exportExcel] ' . $e->getMessage());
            return redirect()->to('/bansos-kks')->with('error', 'Gagal mengekspor Excel: ' . $e->getMessage());
        }
    }

    // ========================================================
    // 📊 GET DATA DIAGRAM KINERJA PETUGAS (AJAX + FILTER + MAPPING)
    // ========================================================
    public function chartData()
    {
        try {
            $roleId = session()->get('role_id') ?? 4;
            $userId = session()->get('id') ?? session()->get('id_user') ?? session()->get('user_id') ?? 0;
            $kodeDesa = session()->get('kode_desa') ?? '';
            $wilayahTugasAkun = session()->get('wilayah_tugas') ?? '';

            $filterPetugas = $this->request->getPost('filter_petugas');
            $filterRw     = $this->request->getPost('filter_rw');
            $filterRt     = $this->request->getPost('filter_rt');
            $filterTahap  = $this->request->getPost('filter_tahap');
            $filterLocked = $this->request->getPost('filter_locked');
            $filterJenis  = $this->request->getPost('filter_jenis');

            $petugasList = $this->db->table('dtks_users')
                ->select('id, fullname, wilayah_tugas')
                ->where('kode_desa', $kodeDesa)
                ->where('role_id >=', 4)
                ->where('status', 1)
                ->get()->getResultArray();

            if ($roleId >= 4) {
                $petugasList = array_filter($petugasList, function ($p) use ($userId) {
                    return $p['id'] == $userId;
                });
            } elseif (!empty($filterPetugas)) {
                // 🚀 Jika Admin memfilter 1 Petugas, Diagram HANYA akan me-render 1 tiang Petugas tsb
                $petugasList = array_filter($petugasList, function ($p) use ($filterPetugas) {
                    return $p['id'] == $filterPetugas;
                });
            }

            // 🚀 PERBAIKAN: Masukkan b.status_kelengkapan dalam SELECT (Kompatibel ONLY_FULL_GROUP_BY)
            $builder = $this->db->table('dtsen_bansos_kks b')
                ->select('b.id, b.is_locked, b.status_kelengkapan, MAX(m.rw) as m_rw, MAX(m.rt) as m_rt, MAX(rt.rw) as rt_rw, MAX(rt.rt) as rt_rt', false)
                ->join('dtsen_master_kks m', 'm.nik = b.nik_kpm', 'left')
                ->join('dtsen_art a', 'a.nik = b.nik_kpm', 'left')
                ->join('dtsen_kk k', 'k.id_kk = a.id_kk', 'left')
                ->join('dtsen_rt rt', 'rt.id_rt = k.id_rt', 'left');

            $filterData = ['kode_desa' => $kodeDesa, 'wilayah_tugas' => trim($wilayahTugasAkun)];
            $this->applyWilayahFilter($builder, $filterData, $roleId);

            if (!empty($filterRw)) $builder->where('m.rw', str_pad($filterRw, 3, '0', STR_PAD_LEFT));
            if (!empty($filterRt)) $builder->where('m.rt', str_pad($filterRt, 3, '0', STR_PAD_LEFT));
            if (!empty($filterTahap)) $builder->where('b.tahap_salur', $filterTahap);
            if (!empty($filterJenis)) {
                if ($filterJenis === 'PKH') $builder->whereIn('b.jenis_bansos', ['PKH', 'PKH + SEMBAKO']);
                elseif ($filterJenis === 'SEMBAKO') $builder->whereIn('b.jenis_bansos', ['SEMBAKO', 'PKH + SEMBAKO']);
                else $builder->where('b.jenis_bansos', $filterJenis);
            }

            // 🚀 TERAPKAN FILTER DIAGRAM (Kecuali jika kosong)
            if ($filterLocked !== '' && $filterLocked !== null) {
                if ($filterLocked === 'divalidasi') {
                    $builder->where('b.is_locked', 1);
                } elseif ($filterLocked === 'terbuka') {
                    $builder->where('b.is_locked', 0);
                } elseif ($filterLocked === 'siap_siks') {
                    $builder->where('b.is_locked', 0)
                        ->where('b.siks_sync_status', 'ready_siks')
                        ->groupStart()
                            ->where('b.status_kelengkapan', 1)
                            ->orWhere("(b.status_salur IS NOT NULL AND b.status_salur != '')", null, false)
                            ->orWhere("(b.foto_kpm_kks IS NOT NULL AND b.foto_kpm_kks != '')", null, false)
                        ->groupEnd();
                } elseif ($filterLocked === 'menunggu') {
                    $builder->where('b.is_locked', 0);
                    $builder->where('b.status_kelengkapan', 1);
                } elseif ($filterLocked === 'pr') {
                    $builder->where('b.is_locked', 0);
                    $builder->where('b.status_kelengkapan', 0);
                }
            }

            $allBansos = $builder->groupBy('b.id')->get()->getResultArray();

            $categories  = [];
            $tervalidasi = [];
            $menunggu    = [];
            $pr          = [];

            foreach ($petugasList as $ptg) {
                $wilayahTugas = trim((string)($ptg['wilayah_tugas'] ?? ''));
                if (empty($wilayahTugas)) continue;

                $ptgWilayah = [];
                $blocks = explode('|', $wilayahTugas);
                foreach ($blocks as $block) {
                    $parts = explode(':', $block);
                    if (!isset($parts[0]) || trim($parts[0]) === '') continue;

                    $rwP = str_pad(trim($parts[0]), 3, '0', STR_PAD_LEFT);
                    $rtClean = [];
                    if (isset($parts[1]) && trim($parts[1]) !== '') {
                        $rtsP = explode(',', $parts[1]);
                        foreach ($rtsP as $rtP) {
                            if (trim($rtP) !== '') $rtClean[] = str_pad(trim($rtP), 3, '0', STR_PAD_LEFT);
                        }
                    }
                    $ptgWilayah[$rwP] = $rtClean;
                }

                $countTervalidasi = 0;
                $countMenunggu    = 0;
                $countPR          = 0;

                foreach ($allBansos as $b) {
                    $rwKpm = str_pad(trim((string)($b['m_rw'] ?? $b['rt_rw'] ?? '')), 3, '0', STR_PAD_LEFT);
                    $rtKpm = str_pad(trim((string)($b['m_rt'] ?? $b['rt_rt'] ?? '')), 3, '0', STR_PAD_LEFT);

                    if (isset($ptgWilayah[$rwKpm])) {
                        if (empty($ptgWilayah[$rwKpm]) || in_array($rtKpm, $ptgWilayah[$rwKpm])) {
                            // 🚀 PECAH MENJADI 3 STATUS
                            if ($b['is_locked'] == 1) {
                                $countTervalidasi++;
                            } else {
                                if ($b['status_kelengkapan'] == 1) {
                                    $countMenunggu++;
                                } else {
                                    $countPR++;
                                }
                            }
                        }
                    }
                }

                if ($countTervalidasi > 0 || $countMenunggu > 0 || $countPR > 0) {
                    $categories[]  = ucwords(strtolower($ptg['fullname']));
                    $tervalidasi[] = $countTervalidasi;
                    $menunggu[]    = $countMenunggu;
                    $pr[]          = $countPR;
                }
            }

            return $this->response->setJSON([
                'categories'  => array_values($categories),
                'tervalidasi' => array_values($tervalidasi),
                'menunggu'    => array_values($menunggu),
                'pr'          => array_values($pr)
            ]);
        } catch (\Throwable $e) {
            return $this->response->setJSON(['categories' => [], 'tervalidasi' => [], 'menunggu' => [], 'pr' => []]);
        }
    }

    // ========================================================
    // 🤖 LOCAL BRIDGE VERIFIKASI TRANSAKSI SALUR SIKS-NG
    // ========================================================
    private function ensureSiksSyncColumnsSafe(): bool
    {
        try {
            return $this->db->fieldExists('siks_sync_status', 'dtsen_bansos_kks')
                && $this->db->fieldExists('siks_synced_at', 'dtsen_bansos_kks')
                && $this->db->fieldExists('siks_sync_note', 'dtsen_bansos_kks');
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function getRequestDataAssoc(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && !empty($json)) {
            return $json;
        }
        $post = $this->request->getPost();
        return is_array($post) ? $post : [];
    }

    private function resolveBansosPrograms(string $jenisBansos): array
    {
        $upper = strtoupper(trim($jenisBansos));
        $progs = [];
        if (strpos($upper, 'PKH') !== false) $progs[] = 'PKH';
        if (strpos($upper, 'SEMBAKO') !== false || strpos($upper, 'BPNT') !== false) $progs[] = 'SEMBAKO';
        return $progs;
    }

    public function siksQueue()
    {
        $roleId = (int) (session()->get('role_id') ?? 99);
        if ($roleId <= 0 || $roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'forbidden',
                'success'   => false,
                'message'   => 'Akses jembatan SIKS-NG hanya untuk Superadmin/Admin/Operator (role <= 3).',
            ]);
        }

        if (!$this->ensureSiksSyncColumnsSafe()) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Kolom siks_sync_status belum tersedia. Jalankan php spark migrate terlebih dahulu.',
            ]);
        }

        try {
            $user = $this->authModel->getUserId();
            $user = is_array($user) ? $user : [];
            $kodeDesa = session()->get('kode_desa') ?? ($user['kode_desa'] ?? '');

            $filterPetugas = trim((string) ($this->request->getGet('petugas') ?? ''));
            $filterRw      = trim((string) ($this->request->getGet('rw') ?? ''));
            $filterRt      = trim((string) ($this->request->getGet('rt') ?? ''));
            $filterTahap   = trim((string) ($this->request->getGet('tahap') ?? ''));
            $filterJenis   = strtoupper(trim((string) ($this->request->getGet('jenis') ?? '')));
            $rawIds        = trim((string) ($this->request->getGet('ids') ?? ''));
            $includeHold   = ((string) ($this->request->getGet('include_hold') ?? '') === '1');
            $onlyReady     = ((string) ($this->request->getGet('only_ready') ?? '') === '1');
            $limit         = (int) ($this->request->getGet('limit') ?? 50);
            $limit         = max(1, min(200, $limit));

            $builder = $this->db->table('dtsen_bansos_kks b')
                ->select('b.*, MAX(m.alamat) as alamat, MAX(m.rt) as rt, MAX(m.rw) as rw', false)
                ->join('dtsen_master_kks m', 'm.nik = b.nik_kpm', 'left')
                ->join('dtsen_art a', 'a.nik = b.nik_kpm', 'left')
                ->join('dtsen_kk k', 'k.id_kk = a.id_kk', 'left')
                ->join('dtsen_rt rt', 'rt.id_rt = k.id_rt', 'left');

            $wilayahTugas = trim((string) ($user['wilayah_tugas'] ?? ''));
            $roleTarget = $roleId;
            if ($filterPetugas !== '') {
                $petugas = $this->db->table('dtks_users')->select('wilayah_tugas')->where('id', $filterPetugas)->get()->getRowArray();
                if ($petugas) {
                    $wilayahTugas = trim((string) ($petugas['wilayah_tugas'] ?? ''));
                    $roleTarget = 4;
                }
            }

            $this->applyWilayahFilter($builder, [
                'kode_desa'     => $kodeDesa,
                'wilayah_tugas' => $wilayahTugas,
            ], $roleTarget);

            // Hanya data lengkap (status_kelengkapan=1 atau sudah ada status_salur/foto) & belum dikunci
            $builder->where('b.is_locked', 0)
                ->groupStart()
                    ->where('b.status_kelengkapan', 1)
                    ->orWhere("(b.status_salur IS NOT NULL AND b.status_salur != '')", null, false)
                    ->orWhere("(b.foto_kpm_kks IS NOT NULL AND b.foto_kpm_kks != '')", null, false)
                ->groupEnd();

            $selectedIds = [];
            if ($rawIds !== '') {
                foreach (explode(',', $rawIds) as $part) {
                    $idNum = (int) trim($part);
                    if ($idNum > 0) $selectedIds[] = $idNum;
                    if (count($selectedIds) >= 200) break;
                }
                $selectedIds = array_values(array_unique($selectedIds));
            }

            if (!empty($selectedIds)) {
                $builder->whereIn('b.id', $selectedIds);
            } else {
                if ($filterRw !== '') $builder->where('m.rw', str_pad($filterRw, 3, '0', STR_PAD_LEFT));
                if ($filterRt !== '') $builder->where('m.rt', str_pad($filterRt, 3, '0', STR_PAD_LEFT));
                if ($filterTahap !== '') $builder->where('b.tahap_salur', $filterTahap);
                if ($filterJenis === 'PKH') {
                    $builder->whereIn('b.jenis_bansos', ['PKH', 'PKH + SEMBAKO']);
                } elseif ($filterJenis === 'SEMBAKO') {
                    $builder->whereIn('b.jenis_bansos', ['SEMBAKO', 'PKH + SEMBAKO']);
                }
                if ($onlyReady) {
                    $builder->where('b.siks_sync_status', 'ready_siks');
                } elseif (!$includeHold) {
                    $builder->groupStart()
                        ->where('b.siks_sync_status IS NULL', null, false)
                        ->orWhere('b.siks_sync_status', '')
                        ->orWhereIn('b.siks_sync_status', ['pending', 'ready_siks'])
                    ->groupEnd();
                }
            }

            $rows = $builder
                ->groupBy('b.id')
                ->orderBy("(b.siks_sync_status = 'ready_siks')", 'DESC', false)
                ->orderBy('b.updated_at', 'ASC')
                ->orderBy('b.id', 'ASC')
                ->limit(max($limit, count($selectedIds)))
                ->get()
                ->getResultArray();

            $items = [];
            foreach ($rows as $row) {
                $items[] = [
                    'id'               => (int) $row['id'],
                    'nik'              => preg_replace('/\D+/', '', (string) ($row['nik_kpm'] ?? '')),
                    'nama'             => trim((string) ($row['nama_kpm'] ?? '')),
                    'nomor_kks'        => trim((string) ($row['nomor_kks'] ?? '')),
                    'jenis_bansos'     => trim((string) ($row['jenis_bansos'] ?? '')),
                    'programs'         => $this->resolveBansosPrograms((string) ($row['jenis_bansos'] ?? '')),
                    'tahap_salur'      => trim((string) ($row['tahap_salur'] ?? '')),
                    'status_salur'     => trim((string) ($row['status_salur'] ?? '')),
                    'siks_sync_status' => trim((string) ($row['siks_sync_status'] ?? '')),
                    'alamat'           => trim((string) ($row['alamat'] ?? '')),
                    'rt'               => trim((string) ($row['rt'] ?? '')),
                    'rw'               => trim((string) ($row['rw'] ?? '')),
                ];
            }

            return $this->response->setJSON([
                'status'  => 'success',
                'success' => true,
                'total'   => count($items),
                'items'   => $items,
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function siksComplete()
    {
        $roleId = (int) (session()->get('role_id') ?? 99);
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

        $input  = $this->getRequestDataAssoc();
        $id     = (int) ($input['id'] ?? $input['usulan_id'] ?? 0);
        $source = trim((string) ($input['source'] ?? 'verified_form'));
        $note   = trim((string) ($input['note'] ?? 'Terverifikasi di SIKS-NG — otomatis dikunci.'));

        if ($id <= 0) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'ID dokumentasi tidak valid.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        $row = $this->db->table('dtsen_bansos_kks')->where('id', $id)->get()->getRowArray();
        if (!$row) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Data dokumentasi bansos tidak ditemukan.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        $this->db->table('dtsen_bansos_kks')->where('id', $id)->update([
            'is_locked'        => 1,
            'siks_sync_status' => 'synced',
            'siks_synced_at'   => date('Y-m-d H:i:s'),
            'siks_sync_note'   => mb_substr($note !== '' ? $note : 'Terverifikasi di SIKS-NG.', 0, 2000),
            'updated_at'       => date('Y-m-d H:i:s'),
        ]);

        return $this->response->setJSON([
            'status'    => 'success',
            'success'   => true,
            'id'        => $id,
            'is_locked' => 1,
            'source'    => $source,
            'message'   => 'Data berhasil ditandai tersinkron SIKS-NG dan dikunci.',
            'csrfToken' => csrf_hash(),
        ]);
    }

    public function siksStatus()
    {
        $roleId = (int) (session()->get('role_id') ?? 99);
        if ($roleId <= 0 || $roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'forbidden',
                'success'   => false,
                'message'   => 'Akses ditolak.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        if (!$this->ensureSiksSyncColumnsSafe()) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Kolom siks_sync_status belum tersedia.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        $input  = $this->getRequestDataAssoc();
        $id     = (int) ($input['id'] ?? $input['usulan_id'] ?? 0);
        $status = strtolower(trim((string) ($input['status'] ?? '')));
        $note   = trim((string) ($input['note'] ?? ''));

        if ($id <= 0 || !in_array($status, ['pending', 'ready_siks', 'hold_manual', 'error', 'synced'], true)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Parameter id atau status tidak valid.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        $update = [
            'siks_sync_status' => $status,
            'siks_sync_note'   => $status === 'pending' && $note === '' ? null : mb_substr($note, 0, 2000),
            'updated_at'       => date('Y-m-d H:i:s'),
        ];
        if ($status === 'synced') {
            $update['siks_synced_at'] = date('Y-m-d H:i:s');
        }

        $this->db->table('dtsen_bansos_kks')->where('id', $id)->update($update);

        return $this->response->setJSON([
            'status'    => 'success',
            'success'   => true,
            'id'        => $id,
            'message'   => 'Status SIKS-NG diperbarui.',
            'csrfToken' => csrf_hash(),
        ]);
    }

    public function siksStatusBulk()
    {
        $roleId = (int) (session()->get('role_id') ?? 99);
        if ($roleId <= 0 || $roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'forbidden',
                'success'   => false,
                'message'   => 'Akses ditolak.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        if (!$this->ensureSiksSyncColumnsSafe()) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Kolom siks_sync_status belum tersedia.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        $input  = $this->getRequestDataAssoc();
        $rawIds = $input['ids'] ?? $input['usulan_ids'] ?? [];
        $status = strtolower(trim((string) ($input['status'] ?? 'pending')));
        $note   = trim((string) ($input['note'] ?? ''));

        if (!is_array($rawIds) || empty($rawIds) || !in_array($status, ['pending', 'ready_siks', 'hold_manual', 'error'], true)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Parameter ids atau status tidak valid.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        $ids = [];
        foreach ($rawIds as $rawId) {
            $idNum = (int) $rawId;
            if ($idNum > 0) $ids[] = $idNum;
            if (count($ids) >= 200) break;
        }
        $ids = array_values(array_unique($ids));
        if (empty($ids)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'Daftar ID kosong.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        $this->db->table('dtsen_bansos_kks')
            ->whereIn('id', $ids)
            ->where('is_locked', 0)
            ->update([
                'siks_sync_status' => $status,
                'siks_sync_note'   => $status === 'pending' && $note === '' ? null : mb_substr($note, 0, 2000),
                'updated_at'       => date('Y-m-d H:i:s'),
            ]);

        return $this->response->setJSON([
            'status'    => 'success',
            'success'   => true,
            'updated'   => count($ids),
            'message'   => count($ids) . ' data direset ke Antre SIKS-NG.',
            'csrfToken' => csrf_hash(),
        ]);
    }

    public function siksDefer()
    {
        $roleId = (int) (session()->get('role_id') ?? 99);
        if ($roleId <= 0 || $roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'forbidden',
                'success'   => false,
                'message'   => 'Akses ditolak.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        $input = $this->getRequestDataAssoc();
        $id    = (int) ($input['id'] ?? $input['usulan_id'] ?? 0);
        $note  = trim((string) ($input['note'] ?? 'Belum ditemukan di SIKS-NG — antrean diturunkan by date.'));

        if ($id <= 0) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => 'ID dokumentasi tidak valid.',
                'csrfToken' => csrf_hash(),
            ]);
        }

        $update = [
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($this->ensureSiksSyncColumnsSafe()) {
            $update['siks_sync_status'] = 'pending';
            $update['siks_sync_note']   = mb_substr($note, 0, 2000);
        }

        $this->db->table('dtsen_bansos_kks')
            ->where('id', $id)
            ->where('is_locked', 0)
            ->update($update);

        return $this->response->setJSON([
            'status'    => 'success',
            'success'   => true,
            'id'        => $id,
            'message'   => 'Antrean diturunkan ke urutan bawah (by updated_at).',
            'csrfToken' => csrf_hash(),
        ]);
    }
}
