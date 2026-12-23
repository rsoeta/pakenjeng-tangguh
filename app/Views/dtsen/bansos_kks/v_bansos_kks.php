<?= $this->extend('templates/index'); ?>

<?= $this->section('content'); ?>

<!-- 🚀 CSS RESPONSIVE KHUSUS UPLOAD FOTO (BERDASARKAN CONTAINER) -->
<style>
    /* 1. Default (HP/Mobile) - Ringkas & Padat */
    .preview-foto-kpm {
        width: 100%;
        height: 150px;
        object-fit: cover;
    }

    .upload-btn-responsive {
        height: 25px;
    }

    .upload-btn-responsive .custom-file-input,
    .upload-btn-responsive .custom-file-label {
        height: 25px;
        /* padding: 8px 10px; */
        line-height: 20px;
        font-size: 0.75rem;
    }

    #tableDokumentasi th.dt-col-kks-chk,
    #tableDokumentasi td.dt-col-kks-chk {
        width: 38px !important;
        min-width: 38px !important;
        max-width: 38px !important;
        text-align: center !important;
        vertical-align: middle !important;
    }

    #tableDokumentasi .form-check-input.kks-chk {
        float: none !important;
        margin: 0 !important;
        width: 1.1rem;
        height: 1.1rem;
        cursor: pointer;
    }

    #tableDokumentasi .form-check-input.kks-chk:disabled {
        cursor: not-allowed;
        opacity: 0.45;
    }

    #kksBulkBar {
        position: sticky;
        top: 0.5rem;
        z-index: 1030;
        background: #212529;
        color: #ffffff;
        border-radius: 0.65rem;
        box-shadow: 0 0.5rem 1.25rem rgba(0, 0, 0, 0.22);
    }

    /* 2. Layar Lebar (Tablet/Laptop) - Card Gagah & Proporsional */
    @media (min-width: 768px) {
        .foto-card-container {
            max-height: 400px;
            min-height: 200px;
            /* 🚀 PENAMPUNG DIPAKSA TINGGI DI LAPTOP */
            display: flex;
            flex-direction: column;
        }

        .foto-card-body {
            display: flex;
            flex-direction: column;
            flex-grow: 1;
        }

        .preview-foto-kpm {
            flex-grow: 1;
            /* 🚀 Foto melar otomatis mengisi sisa ruang Card */
            /* height: auto; */
            height: 100%;
            min-height: 200px;
        }

        .upload-btn-responsive {
            height: 25px;
            /* margin-top: 15px; */
            /* Jarak antara foto dan tombol */
        }

        .upload-btn-responsive .custom-file-input,
        .upload-btn-responsive .custom-file-label {
            height: 25px;
            /* padding: 10px 15px; */
            line-height: 23px;
            font-size: 0.9rem;
        }
    }
</style>


<div class="content-wrapper mt-1">
    <div class="content-header">
        <div class="container-fluid">
            <!-- 🚀 Gunakan d-flex dan justify-content-between agar judul dan breadcrumb selalu bersebelahan Kiri - Kanan -->
            <div class="row mb-2 d-flex justify-content-between align-items-center">

                <div class="col-auto">
                    <h4 class="m-0 fw-bold fs-5"><i class="fas fa-camera-retro text-primary mr-2"></i> <?= $title; ?></h4>
                    <!-- 🚀 Sembunyikan sub-judul di layar HP (d-none d-sm-block) agar tidak terlalu sesak -->
                    <p class="text-muted small mb-0 d-none d-sm-block">Kelola penyaluran bansos melalui KKS secara efisien</p>
                </div>

                <div class="col-auto">
                    <!-- 🚀 Hapus float-sm-right, ganti dengan p-0 m-0 agar marginnya bersih -->
                    <ol class="breadcrumb bg-transparent p-0 m-0">
                        <li class="breadcrumb-item"><a href="<?= base_url('dashboard'); ?>">Home</a></li>
                        <li class="breadcrumb-item active">Bansos KKS</li>
                    </ol>
                </div>

            </div>
        </div>
    </div>

    <section class="content">

        <div class="container-fluid">
            <!-- 🚀 DIAGRAM PROGRES KINERJA 3D -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card shadow-sm border-top-primary h-100">
                        <div class="card-header bg-white border-bottom">
                            <h6 class="m-0 fw-bold text-primary"><i class="fas fa-chart-bar mr-2"></i> Progres Kinerja Petugas Entri</h6>
                        </div>
                        <div class="card-body p-2">
                            <div id="chartProgresPetugas" style="height: 300px; width: 100%;"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card filter-box mb-4 shadow-none border">
                <div class="card-body p-3">

                    <!-- BARIS 1: AREA FILTER DROPDOWN -->
                    <div class="row align-items-end g-2">
                        <!-- 🚀 Filter Petugas Entri (BARU) -->
                        <div class="col-6 col-md-2">
                            <label class="filter-label small fw-bold text-muted mb-1">Petugas Entri</label>
                            <?php
                            $isPentri = session()->get('role_id') > 3;
                            $myId = session()->get('id') ?? session()->get('id_user') ?? session()->get('user_id');
                            ?>
                            <select id="filter_petugas" class="form-control form-control-sm border bg-light rounded-pill px-3" <?= $isPentri ? 'disabled' : '' ?>>
                                <option value="">Semua Petugas</option>
                                <?php if (isset($petugas_list)): ?>
                                    <?php foreach ($petugas_list as $p): ?>
                                        <option value="<?= $p['id'] ?>" <?= ($isPentri && $myId == $p['id']) ? 'selected' : '' ?>>
                                            <?= esc(ucwords(strtolower($p['fullname']))) ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>

                        <!-- Filter RW -->
                        <div class="col-6 col-md-2">
                            <label class="filter-label small fw-bold text-muted mb-1">Wilayah RW</label>
                            <select id="filter_rw" class="form-control form-control-sm border bg-light rounded-pill px-3">
                                <option value="">Semua RW</option>
                            </select>
                        </div>

                        <!-- Filter RT -->
                        <div class="col-6 col-md-2">
                            <label class="filter-label small fw-bold text-muted mb-1">Wilayah RT</label>
                            <select id="filter_rt" class="form-control form-control-sm border bg-light rounded-pill px-3">
                                <option value="">Semua RT</option>
                            </select>
                        </div>

                        <!-- Filter Tahap Salur (Diubah ke col-md-2) -->
                        <div class="col-6 col-md-2">
                            <label class="filter-label small fw-bold text-muted mb-1">Tahap Salur</label>
                            <select id="filter_tahap" class="form-control form-control-sm border bg-light rounded-pill px-3">
                                <option value="">Semua Tahap</option>
                                <?php
                                $currentYear = date('Y');
                                $currentTahapNum = ceil(date('n') / 3);
                                $defaultTahap = "Tahap {$currentTahapNum} Tahun {$currentYear}";

                                foreach ([$currentYear, $currentYear - 1] as $y) {
                                    $maxTahap = ($y == $currentYear) ? $currentTahapNum : 4;
                                    for ($t = $maxTahap; $t >= 1; $t--) {
                                        $val = "Tahap $t Tahun $y";
                                        $isSelected = ($val === $defaultTahap) ? 'selected' : '';
                                        echo "<option value=\"$val\" $isSelected>$val</option>";
                                    }
                                }
                                ?>
                            </select>
                        </div>

                        <!-- Filter Jenis Bansos (Diubah ke col-md-2) -->
                        <div class="col-6 col-md-2">
                            <label class="filter-label small fw-bold text-muted mb-1">Jenis Bansos</label>
                            <select id="filter_jenis" class="form-control form-control-sm border bg-light rounded-pill px-3">
                                <option value="">Semua Bansos</option>
                                <option value="PKH">PKH</option>
                                <option value="SEMBAKO">SEMBAKO</option>
                            </select>
                        </div>

                        <!-- Filter Status Kunci & Kelengkapan -->
                        <div class="col-6 col-md-2">
                            <label class="filter-label small fw-bold text-muted mb-1">Status Data</label>
                            <select id="filter_locked" class="form-control form-control-sm border bg-light rounded-pill px-3">
                                <option value="">Semua Status</option>
                                <option value="divalidasi">🔒 Tervalidasi</option>
                                <option value="terbuka" selected>🔓 Semua Terbuka</option>
                                <option value="siap_siks">🎯 Siap Verifikasi SIKS-NG (Cocok CSV)</option>
                                <option value="menunggu">⏳ Menunggu Validasi</option>
                                <option value="pr">📝 Belum Dikerjakan</option>
                            </select>
                        </div>
                    </div>

                    <!-- BARIS 2: AREA TOMBOL AKSI (RATA KANAN) -->
                    <div class="row mt-3">
                        <div class="col-12 d-flex justify-content-end align-items-center" style="gap: 8px;">
                            <button id="btn_filter" class="btn btn-sm btn-dark rounded-pill px-4 shadow-sm">
                                <i class="fas fa-filter mr-1"></i> Filter
                            </button>

                            <?php if (session()->get('role_id') < 4): ?>
                                <button id="btn_export_excel" class="btn btn-sm btn-success rounded-pill px-4 shadow-sm">
                                    <i class="fas fa-file-excel mr-1"></i> Export
                                </button>

                                <button type="button" class="btn btn-primary btn-sm shadow-sm rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#modalImportTugas">
                                    <i class="fas fa-upload mr-1"></i> Impor (SIKS-NG)
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <?php $isKksBridgeOperator = ((int) (session()->get('role_id') ?? 99) <= 3); ?>
        <div class="card card-bansos shadow-sm">
            <div class="card-body p-3">
                <?php if ($isKksBridgeOperator): ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2" style="gap: 8px;" id="kksBridgeToolbar">
                        <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                            <span id="kksBridgeBadge" class="badge bg-secondary">⚪ Bridge Lokal: Memeriksa...</span>
                            <button type="button" id="btnKksBridgeToken" class="btn btn-outline-dark btn-sm" title="Atur Token Local Bridge Agent">
                                <i class="fas fa-key"></i> Token
                            </button>
                            <button type="button" id="btnKksBridgeOpenBrowser" class="btn btn-outline-info btn-sm" title="Buka Browser Debug (Port 9222)">
                                <i class="fas fa-window-restore"></i> Buka Browser
                            </button>
                            <div class="input-group input-group-sm" style="width: auto;" title="Jumlah maksimal data lengkap yang diproses per batch (1-200)">
                                <div class="input-group-prepend">
                                    <span class="input-group-text">Batch</span>
                                </div>
                                <input type="number" id="kksBridgeLimit" class="form-control text-center" value="50" min="1" max="200" step="1" style="width: 68px;" aria-label="Jumlah maksimal verifikasi per batch">
                            </div>
                            <div class="input-group input-group-sm" style="width: auto;" title="Mode pencarian di SIKS-NG">
                                <select id="kksSearchMode" class="form-control form-control-sm" style="width: auto;" aria-label="Mode pencarian SIKS-NG">
                                    <option value="hybrid" selected>⚡ Hybrid Cerdas (Nama + NIK)</option>
                                    <option value="nik">🎯 Cari per NIK (1 per 1)</option>
                                </select>
                            </div>
                            <div class="form-check form-check-inline mb-0 ml-1" title="Hanya memproses Kelompok B (sudah lengkap &amp; cocok CSV Daftar Belum Verifikasi SIKS-NG)">
                                <input class="form-check-input" type="checkbox" id="kksOnlyReadyCsv" checked>
                                <label class="form-check-label small fw-bold text-primary" for="kksOnlyReadyCsv" style="cursor:pointer;">🎯 Hanya Siap SIKS-NG (Hasil CSV)</label>
                            </div>
                            <button type="button" id="btnKksDryRunBatch" class="btn btn-outline-primary btn-sm" disabled title="Uji coba pencocokan &amp; modal di SIKS-NG tanpa menekan Ya, lanjutkan">
                                <i class="fas fa-vial"></i> Dry-Run (<span class="kks-limit-label">50</span>)
                            </button>
                            <button type="button" id="btnKksAutoBatch" class="btn btn-success btn-sm" disabled title="Verifikasi otomatis di SIKS-NG (Human-in-the-Loop Captcha) &amp; Kunci Data di SINDEN">
                                <i class="fas fa-paper-plane"></i> Verifikasi SIKS-NG (<span class="kks-limit-label">50</span>)
                            </button>
                            <button type="button" id="btnKksBridgeStop" class="btn btn-danger btn-sm d-none">
                                <i class="fas fa-stop"></i> Hentikan
                            </button>
                        </div>
                        <small class="text-muted"><i class="fas fa-shield-alt mr-1"></i>Captcha diselesaikan manual 1x oleh operator di jendela Edge.</small>
                    </div>

                    <div id="kksBridgeProgressCard" class="card border-primary mb-2 d-none">
                        <div class="card-body py-2 px-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center mb-1" style="gap: 8px;">
                                <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                                    <span id="kksBridgeProgressMode" class="badge bg-primary">Batch</span>
                                    <span id="kksBridgeProgressRemaining" class="badge bg-warning text-dark">Sisa: 0</span>
                                    <span id="kksBridgeProgressCurrent" class="small fw-bold text-dark">Memuat antrean...</span>
                                </div>
                                <div class="d-flex align-items-center" style="gap: 8px;">
                                    <small id="kksBridgeProgressCounts" class="text-muted">Selesai: 0/0</small>
                                    <button type="button" id="btnCloseKksProgress" class="btn btn-sm btn-link text-muted p-0">&times;</button>
                                </div>
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div id="kksBridgeProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%;"></div>
                            </div>
                        </div>
                    </div>

                    <div id="kksBridgeLogPanel" class="card bg-dark text-light mb-2 d-none">
                        <div class="card-header py-1 px-3 d-flex justify-content-between align-items-center">
                            <small class="fw-bold"><i class="fas fa-terminal mr-1"></i> Log Otomasi Verifikasi Transaksi Salur SIKS-NG</small>
                            <button type="button" id="btnCloseKksLog" class="btn btn-sm btn-link text-light p-0">&times;</button>
                        </div>
                        <pre id="kksBridgeLogBox" class="mb-0 p-2 small text-light" style="max-height: 170px; overflow-y: auto; white-space: pre-wrap; font-size: 0.78rem;"></pre>
                    </div>

                    <div id="kksBulkBar" class="p-3 mb-3 d-none">
                        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center" style="gap: 8px;">
                            <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                                <span class="badge bg-primary p-2"><i class="fas fa-check-double"></i></span>
                                <span class="fw-bold"><span id="kksSelectedCount">0</span> Data Dipilih</span>
                            </div>
                            <div class="d-flex flex-wrap align-items-center" style="gap: 8px;">
                                <button type="button" class="btn btn-sm btn-outline-light" id="btnClearKksSelection">
                                    <i class="fas fa-times mr-1"></i> Batal Pilih
                                </button>
                                <button type="button" class="btn btn-sm btn-warning text-dark fw-bold" id="btnBulkResetKks">
                                    <i class="fas fa-redo mr-1"></i> Reset ke Antre (<span class="kks-selected-badge">0</span>)
                                </button>
                                <button type="button" class="btn btn-sm btn-info text-dark fw-bold" id="btnBulkDryRunKks" disabled>
                                    <i class="fas fa-vial mr-1"></i> Dry-Run Terpilih (<span class="kks-selected-badge">0</span>)
                                </button>
                                <button type="button" class="btn btn-sm btn-success fw-bold" id="btnBulkAutoKks" disabled>
                                    <i class="fas fa-paper-plane mr-1"></i> Verifikasi SIKS-NG (<span class="kks-selected-badge">0</span>)
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <table class="table table-hover align-middle w-100" id="tableDokumentasi">
                    <thead>
                        <tr>
                            <?php if ($isKksBridgeOperator): ?>
                                <th class="text-center dt-col-kks-chk">
                                    <input type="checkbox" id="checkAllKks" class="form-check-input kks-chk" title="Pilih semua data lengkap yang belum dikunci di halaman ini">
                                </th>
                            <?php endif; ?>
                            <th class="text-center">No</th>
                            <th class="text-center">Foto KPM</th>
                            <th>Detail KPM & Bantuan</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>
</div>


<button class="btn btn-primary shadow btn-floating rounded-pill px-4 py-2" type="button"
    data-bs-toggle="offcanvas" data-bs-target="#offcanvasMaster">
    <i class="fas fa-plus-circle mr-1"></i> Tambah Baru
</button>

<div class="offcanvas offcanvas-end shadow" tabindex="-1" id="offcanvasMaster" style="width: 600px; max-width: 90vw;">
    <div class="offcanvas-header bg-primary text-white">
        <h5 class="offcanvas-title"><i class="fas fa-edit mr-2"></i> Form Dokumentasi Penyaluran</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <!-- 🚀 KUNCI 1: Tambahkan overflow-hidden agar layar utama tidak ikut tembus scroll -->
    <div class="offcanvas-body bg-light p-0 overflow-hidden">

        <!-- 🚀 KUNCI 2: Jadikan form sebagai Flex container dengan tinggi 100% -->
        <form id="formBansosKKS" enctype="multipart/form-data" class="d-flex flex-column h-100">
            <?= csrf_field(); ?>

            <input type="hidden" name="id" id="id_dokumentasi">

            <!-- 🚀 KUNCI 3: flex-grow-1 overflow-auto (Area ini yang bisa di-scroll) -->
            <div class="p-2 p-md-4 flex-grow-1 overflow-auto">

                <div class="card card-primary card-outline shadow-sm mb-3">
                    <div class="card-body p-3">
                        <div class="form-group row align-items-center mb-3">
                            <label for="nik_search" class="col-4 col-form-label fw-bold">Cari NIK/KKS</label>
                            <div class="col-8">
                                <!-- 🚀 Hapus form-control-sm -->
                                <select class="form-control" id="nik_search" name="nik_search" style="width: 100%;"></select>
                            </div>
                        </div>
                        <hr class="my-3">
                        <div class="form-group row mb-3">
                            <label class="col-4 col-form-label text-muted">Nama KPM</label>
                            <div class="col-8">
                                <input type="text" class="form-control bg-light" id="nama_kpm" name="nama_kpm" readonly placeholder="Otomatis...">
                                <input type="hidden" id="nik_kpm_hidden" name="nik_kpm">
                            </div>
                        </div>
                        <div class="form-group row mb-0">
                            <label class="col-4 col-form-label text-muted">Nomor KKS</label>
                            <div class="col-8">
                                <input type="text" class="form-control bg-light text-primary fw-bold" id="no_kks" name="no_kks" readonly placeholder="Otomatis...">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm mb-3">
                    <div class="card-body p-3">
                        <div class="form-group row mb-3">
                            <label class="col-4 col-form-label">Jenis Bansos <span class="text-danger">*</span></label>
                            <div class="col-8">
                                <div class="btn-group btn-group-toggle btn-group-bansos d-flex w-100" data-toggle="buttons">
                                    <!-- 🚀 Hapus btn-sm -->
                                    <label class="btn btn-outline-primary flex-fill">
                                        <input type="radio" name="jenis_bansos" value="PKH" required> PKH
                                    </label>
                                    <label class="btn btn-outline-primary flex-fill">
                                        <input type="radio" name="jenis_bansos" value="SEMBAKO"> SEMBAKO
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="form-group row mb-3">
                            <label class="col-4 col-form-label">Tahap & Thn <span class="text-danger">*</span></label>
                            <div class="col-8">
                                <div class="row g-2">
                                    <div class="col-5">
                                        <select class="form-control" name="tahun_salur" required>
                                            <option value="<?= date('Y') ?>"><?= date('Y') ?></option>
                                            <option value="<?= date('Y') - 1 ?>"><?= date('Y') - 1 ?></option>
                                        </select>
                                    </div>
                                    <div class="col-7">
                                        <?php $tahapSekarang = ceil(date('n') / 3); ?>
                                        <div class="btn-group btn-group-toggle d-flex w-100" data-toggle="buttons">
                                            <label class="btn btn-outline-info flex-fill px-1 <?= ($tahapSekarang == 1) ? 'active' : '' ?>">
                                                <input type="radio" name="tahap_salur" value="Tahap 1" <?= ($tahapSekarang == 1) ? 'checked' : '' ?> required> T.1
                                            </label>
                                            <label class="btn btn-outline-info flex-fill px-1 <?= ($tahapSekarang == 2) ? 'active' : '' ?>">
                                                <input type="radio" name="tahap_salur" value="Tahap 2" <?= ($tahapSekarang == 2) ? 'checked' : '' ?> required> T.2
                                            </label>
                                            <label class="btn btn-outline-info flex-fill px-1 <?= ($tahapSekarang == 3) ? 'active' : '' ?>">
                                                <input type="radio" name="tahap_salur" value="Tahap 3" <?= ($tahapSekarang == 3) ? 'checked' : '' ?> required> T.3
                                            </label>
                                            <label class="btn btn-outline-info flex-fill px-1 <?= ($tahapSekarang == 4) ? 'active' : '' ?>">
                                                <input type="radio" name="tahap_salur" value="Tahap 4" <?= ($tahapSekarang == 4) ? 'checked' : '' ?> required> T.4
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-group row mb-3">
                            <label class="col-4 col-form-label">Nominal (Rp) <span class="text-danger">*</span></label>
                            <div class="col-8">
                                <div class="input-group">
                                    <input type="text" class="form-control font-weight-bold text-success" id="nominal_cair" name="nominal_cair" placeholder="0" required>
                                    <div class="input-group-append">
                                        <!-- 🚀 Hapus btn-sm -->
                                        <button class="btn btn-outline-secondary px-3" type="button" id="add_thousands"><strong>+000</strong></button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-group row mb-0">
                            <label class="col-4 col-form-label">Status Salur <span class="text-danger">*</span></label>
                            <div class="col-8">
                                <select class="form-control" name="status_salur" id="status_salur" required>
                                    <option value="">-- Pilih --</option>

                                    <!-- Opsi PM Sudah Transaksi -->
                                    <option value="Sukses Salur">✅ Transaksi (Sukses Salur)</option>

                                    <!-- Opsi PM Tidak Transaksi (Sesuai SIKS-NG) -->
                                    <optgroup label="Tidak Transaksi / Gagal">
                                        <option value="Tidak Transaksi (Meninggal Dunia)">Tidak Transaksi (Meninggal Dunia)</option>
                                        <option value="Tidak Transaksi (Pindah)">Tidak Transaksi (Pindah)</option>
                                        <option value="Tidak Transaksi (Tidak Ditemukan)">Tidak Transaksi (Tidak Ditemukan)</option>
                                        <option value="Tidak Transaksi (Tidak Layak/Menolak Bantuan)">Tidak Transaksi (Tidak Layak/Menolak Bantuan)</option>
                                        <option value="Tidak Transaksi (Tidak Mengetahui Sebagai Penerima Bansos)">Tidak Transaksi (Tidak Mengetahui Sebagai Penerima Bansos)</option>
                                        <option value="Tidak Transaksi (KKS Rusak/Hilang)">Tidak Transaksi (KKS Rusak/Hilang)</option>
                                        <option value="Tidak Transaksi (KKS Lupa Pin/Terblokir)">Tidak Transaksi (KKS Lupa Pin/Terblokir)</option>
                                        <option value="Tidak Transaksi (Belum Memiliki Kartu)">Tidak Transaksi (Belum Memiliki Kartu)</option>
                                        <option value="Tidak Transaksi (KPM Graduasi PKH/PENA)">Tidak Transaksi (KPM Graduasi PKH/PENA)</option>
                                        <option value="Tidak Transaksi (Warga Binaan Pemasyarakatan)">Tidak Transaksi (Warga Binaan Pemasyarakatan)</option>
                                        <option value="Tidak Transaksi (KKS tidak dalam penguasaan sendiri)">Tidak Transaksi (KKS tidak dalam penguasaan sendiri)</option>
                                        <option value="Saldo Terblokir">Saldo Terblokir</option>
                                        <option value="KPM bedridden/tidak mampu mencairkan">KPM bedridden/tidak mampu mencairkan</option>
                                    </optgroup>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>


                <div class="row g-3">
                    <div class="col-6">
                        <!-- 🚀 Tambahkan class foto-card-container di sini -->
                        <div class="card card-outline card-success mb-0 h-100 foto-card-container">
                            <!-- 🚀 Tambahkan class foto-card-body di sini -->
                            <div class="card-body p-3 text-center foto-card-body">
                                <label class="d-block mb-2 fw-bold text-muted">Foto KPM+KKS <span class="text-danger">*</span></label>
                                <img id="prev_kpm" src="<?= base_url('assets/img/no-image.svg'); ?>" class="img-fluid border rounded mb-3 preview-foto-kpm">

                                <div class="custom-file upload-btn-responsive">
                                    <input type="file" class="custom-file-input" name="foto_kpm_kks" id="foto_kpm_kks" accept="image/*">
                                    <label class="custom-file-label text-left text-truncate" for="foto_kpm_kks">Pilih foto...</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <!-- 🚀 Tambahkan class foto-card-container di sini -->
                        <div class="card card-outline card-success mb-0 h-100 foto-card-container">
                            <!-- 🚀 Tambahkan class foto-card-body di sini -->
                            <div class="card-body p-3 text-center foto-card-body">
                                <label class="d-block mb-2 fw-bold text-muted">Foto Bukti/Uang <span class="text-danger">*</span></label>
                                <img id="prev_bukti" src="<?= base_url('assets/img/no-image.svg'); ?>" class="img-fluid border rounded mb-3 preview-foto-kpm">

                                <div class="custom-file upload-btn-responsive">
                                    <input type="file" class="custom-file-input" name="foto_bukti_transaksi" id="foto_bukti_transaksi" accept="image/*">
                                    <label class="custom-file-label text-left text-truncate" for="foto_bukti_transaksi">Pilih foto...</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <input type="hidden" id="lat" name="latitude">
                <input type="hidden" id="lng" name="longitude">

            </div> <!-- Akhir Area Scrollable -->

            <!-- 🚀 KUNCI 4: Tombol Footer di luar area scroll, lepas atribut sticky-bottom -->
            <div class="p-3 bg-white border-top">
                <button type="submit" id="btnSimpan" class="btn btn-primary btn-block py-2 rounded-pill shadow">
                    <i class="fas fa-save mr-1"></i> Simpan Dokumentasi
                </button>
            </div>

        </form>
    </div>
</div>

<div class="modal fade" id="modalImportTugas" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-file-excel mr-2"></i> Impor PR / Tugas SIKS-NG</h5>
                <button type="button" class="close text-white" data-bs-dismiss="modal" aria-label="Close"><span>&times;</span></button>
            </div>
            <form action="<?= base_url('bansos-kks/importTugasExcel'); ?>" method="post" enctype="multipart/form-data">
                <?= csrf_field(); ?>
                <div class="modal-body bg-light">
                    <div class="alert alert-warning small py-2 border-warning shadow-sm">
                        <i class="fas fa-info-circle"></i> <b>Format Kolom CSV / Excel SIKS-NG (Mulai Baris 2):</b><br>
                        A. PERIODE | B. NIK (<code>="3205..."</code> otomatis dibersihkan) | C. NAMA | K. PKH (Ya/Tidak) | L. SEMBAKO (Ya/Tidak) | O. NOMOR KARTU (KKS)
                        <hr class="my-1 border-warning">
                        <i><b>Mode Belum Verifikasi</b> memisahkan otomatis: <b>Kelompok A</b> (belum ada di SINDEN → PR Petugas Entri) dan <b>Kelompok B</b> (sudah lengkap &amp; cocok CSV → status <b>🎯 Siap Verifikasi SIKS-NG</b> untuk dieksekusi Bridge).</i>
                    </div>
                    <div class="form-group mb-3">
                        <label class="fw-bold small">Mode Rekonsiliasi Impor</label>
                        <select name="import_mode" class="form-control">
                            <option value="belum_verifikasi" selected>Daftar Belum Verifikasi (Kelompok A: PR baru | Kelompok B: 🎯 Siap Verifikasi SIKS-NG)</option>
                            <option value="sudah_verifikasi">Daftar Sudah Verifikasi (Kunci massal data lengkap di SINDEN)</option>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label class="fw-bold small">Pilih File CSV / Excel (.csv / .xls / .xlsx)</label>
                        <input type="file" name="file_excel" class="form-control" accept=".csv, .xlsx, .xls" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-3 shadow-sm"><i class="fas fa-upload mr-1"></i> Mulai Impor</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 🚀 LIBRARY HIGHCHARTS 2D FLAT -->
<script src="https://code.highcharts.com/highcharts.js"></script>

<script>
    $(document).ready(function() {

        // ==========================================
        // 🚀 PENANGKAP FLASHDATA (NOTIFIKASI IMPORT/EXPORT)
        // ==========================================
        <?php if (session()->getFlashdata('success')) : ?>
            Swal.fire({
                icon: 'success',
                title: 'Impor Selesai!',
                text: '<?= session()->getFlashdata('success'); ?>',
                showConfirmButton: false,
                timer: 3500, // Dibuat agak lama (3.5 detik) agar teks rekap jumlah data terbaca
                timerProgressBar: true,
                customClass: {
                    popup: 'rounded-4 shadow-lg'
                }
            });
        <?php endif; ?>

        <?php if (session()->getFlashdata('error')) : ?>
            Swal.fire({
                icon: 'error',
                title: 'Oops! Terjadi Kesalahan',
                text: '<?= session()->getFlashdata('error'); ?>',
                customClass: {
                    popup: 'rounded-4 shadow-lg'
                }
            });
        <?php endif; ?>

        // --- DATA TABLES ---
        var tableDokumentasi = $('#tableDokumentasi').DataTable({
            "processing": true,
            "serverSide": false,
            "responsive": true,
            "ajax": {
                "url": "<?= base_url('bansos-kks/datatable') ?>",
                "type": "POST",
                "data": function(d) {
                    d['<?= csrf_token() ?>'] = '<?= csrf_hash() ?>';
                    // 🚀 Kirim parameter filter ke Controller
                    d.filter_petugas = $('#filter_petugas').val();
                    d.filter_rw = $('#filter_rw').val();
                    d.filter_rt = $('#filter_rt').val();
                    d.filter_tahap = $('#filter_tahap').val();
                    d.filter_locked = $('#filter_locked').val();
                    d.filter_jenis = $('#filter_jenis').val();
                }
            },
            "columnDefs": <?= (session()->get('role_id') <= 3) ? '[{"className":"text-center align-middle dt-col-kks-chk","targets":[0]},{"className":"text-center align-middle","targets":[1,2,4]},{"orderable":false,"targets":[0,2,4]}]' : '[{"className":"text-center align-middle","targets":[0,1,3]},{"orderable":false,"targets":[1,3]}]' ?>
        });

        // ==========================================
        // 🚀 FUNGSI RENDER DIAGRAM 2D STACKED AJAX (PERSENTASE)
        // ==========================================
        var chartPetugas;

        function loadChartData() {
            $.ajax({
                url: "<?= base_url('bansos-kks/chart-data') ?>",
                type: "POST",
                data: {
                    '<?= csrf_token() ?>': '<?= csrf_hash() ?>',
                    filter_petugas: $('#filter_petugas').val(),
                    filter_rw: $('#filter_rw').val(),
                    filter_rt: $('#filter_rt').val(),
                    filter_tahap: $('#filter_tahap').val(),
                    filter_jenis: $('#filter_jenis').val(),
                    filter_locked: '' // 🚀 KUNCI SAKTI: Khusus diagram, kita paksa selalu kosong agar bisa menumpuk 2 status!
                },
                dataType: "JSON",
                success: function(res) {
                    if (res.categories.length > 0) {
                        if (chartPetugas) {
                            chartPetugas.xAxis[0].setCategories(res.categories, false);
                            chartPetugas.series[0].setData(res.pr, false);
                            chartPetugas.series[1].setData(res.menunggu, false);
                            chartPetugas.series[2].setData(res.tervalidasi, false);
                            chartPetugas.redraw();
                        } else {
                            chartPetugas = Highcharts.chart('chartProgresPetugas', {
                                chart: {
                                    type: 'column',
                                    backgroundColor: 'transparent'
                                },
                                title: {
                                    text: null
                                },
                                xAxis: {
                                    categories: res.categories,
                                    labels: {
                                        style: {
                                            fontSize: '12px',
                                            fontWeight: 'bold'
                                        }
                                    }
                                },
                                yAxis: {
                                    min: 0,
                                    max: 100,
                                    title: {
                                        text: 'Persentase Progres (%)'
                                    },
                                    labels: {
                                        format: '{value}%'
                                    }
                                },
                                tooltip: {
                                    headerFormat: '<b>{point.key}</b><br>',
                                    pointFormat: '<span style="color:{series.color}">\u25CF</span> {series.name}: <b>{point.percentage:.1f}%</b> <span style="font-size:0.85em; color:#666;">({point.y} KPM)</span>'
                                },
                                plotOptions: {
                                    column: {
                                        stacking: 'percent',
                                        borderRadius: 4,
                                        borderWidth: 0,
                                        dataLabels: {
                                            enabled: true,
                                            format: '{point.percentage:.0f}%',
                                            style: {
                                                color: '#ffffff',
                                                textOutline: 'none',
                                                fontWeight: 'bold'
                                            },
                                            filter: {
                                                property: 'percentage',
                                                operator: '>',
                                                value: 5
                                            }
                                        }
                                    }
                                },
                                series: [{
                                        name: 'Belum Dikerjakan',
                                        data: res.pr,
                                        color: '#dc3545' // Merah (Danger)
                                    },
                                    {
                                        name: 'Menunggu Validasi',
                                        data: res.menunggu,
                                        color: '#ffc107' // Kuning (Warning)
                                    },
                                    {
                                        name: 'Tervalidasi',
                                        data: res.tervalidasi,
                                        color: '#198754' // Hijau (Success)
                                    }
                                ],
                                credits: {
                                    enabled: false
                                }
                            });
                        }
                    } else {
                        if (chartPetugas) {
                            chartPetugas.destroy();
                            chartPetugas = null;
                        }
                        $('#chartProgresPetugas').html('<div class="d-flex h-100 justify-content-center align-items-center text-muted fw-bold"><i class="fas fa-box-open mr-2"></i> Tidak ada data untuk filter ini.</div>');
                    }
                }
            });
        }

        // 🚀 TRIGGER AWAL SAAT HALAMAN DIBUKA
        loadChartData();

        // 🚀 TRIGGER SAAT TOMBOL FILTER MANUAL DIKLIK
        $('#btn_filter').click(function() {
            tableDokumentasi.ajax.reload();
            loadChartData();
        });

        // 🚀 TRIGGER SAAT DROPDOWN BERUBAH (AUTO-FILTER)
        $('#filter_petugas, #filter_rw, #filter_rt, #filter_tahap, #filter_jenis, #filter_locked').on('change', function() {
            tableDokumentasi.ajax.reload();
            loadChartData();
        });

        // 🚀 FUNGSI EXPORT EXCEL MENGIKUTI FILTER
        $('#btn_export_excel').click(function() {
            var petugas = $('#filter_petugas').val() || '';
            var rw = $('#filter_rw').val() || '';
            var rt = $('#filter_rt').val() || '';
            var tahap = $('#filter_tahap').val() || '';
            var locked = $('#filter_locked').val() || '';
            var jenis = $('#filter_jenis').val() || '';

            // Redirect ke function Controller dengan query parameter terenkode aman
            var exportUrl = "<?= base_url('bansos-kks/exportExcel') ?>?petugas=" + encodeURIComponent(petugas) + "&rw=" + encodeURIComponent(rw) + "&rt=" + encodeURIComponent(rt) + "&tahap=" + encodeURIComponent(tahap) + "&locked=" + encodeURIComponent(locked) + "&jenis=" + encodeURIComponent(jenis);
            window.open(exportUrl, '_blank');
        });

        // ==========================================
        // 🌍 DYNAMIC FILTER CASCADING (RW -> RT)
        // ==========================================

        // 1. Load data RW secara otomatis saat halaman dibuka
        $.ajax({
            url: "<?= base_url('bansos-kks/get-rw') ?>",
            type: "GET",
            cache: false, // 🚀 KUNCI: Cegah browser menggunakan ingatan lama!
            dataType: "JSON",
            success: function(data) {
                $('#filter_rw').empty().append('<option value="">Semua RW</option>');
                $.each(data, function(index, value) {
                    $('#filter_rw').append('<option value="' + value + '">' + value + '</option>');
                });
            }
        });

        // 2. Load data RT secara dinamis berdasarkan RW yang dipilih
        $('#filter_rw').change(function() {
            var rwSelected = $(this).val();
            $('#filter_rt').empty().append('<option value="">Semua RT</option>');

            if (rwSelected !== "") {
                $.ajax({
                    url: "<?= base_url('bansos-kks/get-rt') ?>",
                    type: "GET",
                    cache: false, // 🚀 KUNCI: Cegah browser menggunakan ingatan lama!
                    data: {
                        rw: rwSelected
                    },
                    dataType: "JSON",
                    success: function(data) {
                        $.each(data, function(index, value) {
                            $('#filter_rt').append('<option value="' + value + '">' + value + '</option>');
                        });
                    }
                });
            }
        });

        // --- SELECT2 (Dengan dropdownParent agar jalan di Offcanvas) ---
        $('#nik_search').select2({
            dropdownParent: $('#offcanvasMaster'), // 👈 KUNCI BIAR JALAN DI MODAL/OFFCANVAS
            ajax: {
                url: '<?= base_url('bansos-kks/cari-nik') ?>',
                type: 'POST',
                dataType: 'json',
                delay: 250,
                data: function(params) {
                    return {
                        searchTerm: params.term,
                        '<?= csrf_token() ?>': '<?= csrf_hash() ?>'
                    };
                },
                processResults: function(data) {
                    return {
                        results: data
                    };
                },
                cache: true
            }
        });

        $('#nik_search').on('select2:select', function(e) {
            var data = e.params.data;
            $('#nama_kpm').val(data.nama_kpm);
            $('#no_kks').val(data.no_kks);
            $('#nik_kpm_hidden').val(data.id);
        });

        // --- RUPIAH AUTO FORMAT ---
        $('#nominal_cair').on('keyup', function() {
            var val = $(this).val().replace(/[^0-9]/g, '');
            $(this).val(new Intl.NumberFormat('id-ID', {
                style: 'decimal'
            }).format(val));
        });

        $('#add_thousands').on('click', function() {
            let currentVal = $('#nominal_cair').val().replace(/[^0-9]/g, '');
            if (currentVal !== '') {
                let newVal = currentVal + '000';
                $('#nominal_cair').val(new Intl.NumberFormat('id-ID', {
                    style: 'decimal'
                }).format(newVal));
            } else {
                $('#nominal_cair').focus();
            }
        });

        // --- LIVE PREVIEW FOTO ---
        function readURL(input, targetID) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    $(targetID).attr('src', e.target.result);
                }
                reader.readAsDataURL(input.files[0]);
                $(input).next('.custom-file-label').html(input.files[0].name);
            }
        }
        $('#foto_kpm_kks').change(function() {
            readURL(this, '#prev_kpm');
        });
        $('#foto_bukti_transaksi').change(function() {
            readURL(this, '#prev_bukti');
        });

        // --- GEOTAGGING ---
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(function(position) {
                $('#lat').val(position.coords.latitude);
                $('#lng').val(position.coords.longitude);
            });
        }

        // ==========================================
        // 🚦 LOGIKA STATUS SALUR (SUKSES VS GAGAL)
        // ==========================================
        $('#status_salur').on('change', function() {
            var status = $(this).val();
            var isPentri = (roleId >= 4);

            if (status && status !== 'Sukses Salur') {
                // JIKA GAGAL SALUR / TIDAK TRANSAKSI
                $('#nominal_cair').val('0').prop('readonly', true);
                $('.foto-card-container').hide(); // Sembunyikan area foto

                if (isPentri) {
                    $('#foto_kpm_kks, #foto_bukti_transaksi').prop('required', false);
                }
            } else {
                // JIKA SUKSES SALUR ATAU BELUM MEMILIH
                $('#nominal_cair').prop('readonly', false);
                if (status === 'Sukses Salur' && $('#nominal_cair').val() === '0') {
                    $('#nominal_cair').val(''); // Kosongkan agar pentri mengisi
                }

                $('.foto-card-container').show(); // Tampilkan area foto

                if (isPentri) {
                    $('#foto_kpm_kks, #foto_bukti_transaksi').prop('required', true);
                }
            }
        });

        // Pastikan variabel roleId sudah dideklarasikan di awal script JS
        var roleId = <?= session()->get('role_id') ?>;

        // ========================================================
        // 1. LOGIKA KLIK TOMBOL EDIT / LENGKAPI / LIHAT
        // ========================================================
        $('#tableDokumentasi').on('click', '.btn-edit', function() {
            var id = $(this).data('id');
            var kelengkapan = $(this).data('kelengkapan');

            $.ajax({
                url: "<?= base_url('bansos-kks/edit-ajax') ?>/" + id,
                type: "GET",
                dataType: "JSON",
                success: function(res) {
                    if (res.status === 'success') {
                        var d = res.data;

                        $('#formBansosKKS')[0].reset();

                        if (roleId >= 4 && kelengkapan == 0) {
                            $('.offcanvas-title').html('<i class="fas fa-camera text-primary mr-2"></i> Lengkapi Dokumentasi');
                        } else if (roleId >= 4 && kelengkapan == 1) {
                            $('.offcanvas-title').html('<i class="fas fa-eye text-info mr-2"></i> Lihat Data (Read-Only)');
                        } else {
                            $('.offcanvas-title').html('<i class="fas fa-edit text-warning mr-2"></i> Edit Dokumentasi');
                        }

                        if ($('#id_dokumentasi').length == 0) {
                            $('#formBansosKKS').append('<input type="hidden" name="id" id="id_dokumentasi">');
                        }
                        $('#id_dokumentasi').val(d.id);

                        $('#nama_kpm').val(d.nama_kpm);
                        $('#no_kks').val(d.no_kks);
                        $('#nik_kpm_hidden').val(d.nik_kpm);
                        $('#lat').val(d.latitude);
                        $('#lng').val(d.longitude);

                        $('#nominal_cair').val(new Intl.NumberFormat('id-ID').format(d.nominal_cair));
                        $("select[name='status_salur']").val(d.status_salur).trigger('change'); // 🚀 Memicu logika sembunyikan foto

                        // 🚀 PERBAIKAN: Bersihkan & Set Tahap Salur
                        if (d.tahap_salur) {
                            var splitTahap = d.tahap_salur.split(' Tahun ');
                            var tahap = splitTahap[0];
                            var tahun = splitTahap[1];

                            $('input[name="tahap_salur"]').prop('checked', false);
                            $('.btn-group-toggle label.btn').removeClass('active');

                            var targetTahap = $("input[name='tahap_salur'][value='" + tahap + "']");
                            targetTahap.prop('checked', true);
                            targetTahap.parent('label').addClass('active');

                            if ($("select[name='tahun_salur'] option[value='" + tahun + "']").length === 0) {
                                $("select[name='tahun_salur']").append(new Option(tahun, tahun));
                            }
                            $("select[name='tahun_salur']").val(tahun);
                        }

                        // 🚀 PERBAIKAN: Bersihkan & Set Jenis Bansos
                        $('input[name="jenis_bansos"]').prop('checked', false);
                        $('.btn-group-bansos label.btn').removeClass('active');

                        if (d.jenis_bansos) {
                            var targetBansos = $("input[name='jenis_bansos'][value='" + d.jenis_bansos + "']");
                            targetBansos.prop('checked', true);
                            targetBansos.parent('label').addClass('active');
                        }

                        var prevKpmSrc = d.foto_kpm_kks ? "<?= base_url('uploads/bansos') ?>/" + d.foto_kpm_kks : "<?= base_url('assets/img/no-image.svg') ?>";
                        var prevBuktiSrc = d.foto_bukti_transaksi ? "<?= base_url('uploads/bansos') ?>/" + d.foto_bukti_transaksi : "<?= base_url('assets/img/no-image.svg') ?>";
                        $('#prev_kpm').attr('src', prevKpmSrc);
                        $('#prev_bukti').attr('src', prevBuktiSrc);

                        var newOption = new Option("NIK: " + d.nik_kpm + " - " + d.nama_kpm, d.nik_kpm, true, true);
                        $('#nik_search').append(newOption).trigger('change');

                        $('#formBansosKKS').find('input, select, textarea, button[type="submit"]').prop('disabled', false).prop('readonly', false).removeClass('bg-light');
                        $('#btnSimpan').show();

                        if (roleId >= 4) {
                            if (kelengkapan == 0) {
                                $('#nama_kpm, #no_kks').prop('readonly', true).addClass('bg-light');
                                $('input[name="jenis_bansos"], input[name="tahap_salur"]').prop('disabled', true);
                                $('select[name="tahun_salur"]').prop('disabled', true).addClass('bg-light');
                                $('#nik_search').prop('disabled', true);
                            } else {
                                $('#formBansosKKS').find('input, select, textarea').prop('disabled', true);
                                $('#btnSimpan').hide();
                            }
                        }

                        var offcanvasEl = document.getElementById('offcanvasMaster');
                        var myOffcanvas = window.BS5.Offcanvas.getInstance(offcanvasEl);
                        if (!myOffcanvas) {
                            myOffcanvas = new window.BS5.Offcanvas(offcanvasEl);
                        }
                        myOffcanvas.show();
                    }
                }
            });
        });

        // ========================================================
        // 🚀 2. LOGIKA KLIK TOMBOL TAMBAH BARU
        // ========================================================
        $('[data-bs-target="#offcanvasMaster"]').on('click', function() {
            $('#formBansosKKS')[0].reset();
            $('#status_salur').trigger('change'); // 🚀 Kembalikan form ke mode default
            $('#id_dokumentasi').val('');
            $('.offcanvas-title').html('<i class="fas fa-plus-circle text-primary mr-2"></i> Tambah Data Baru');

            if ($('#nik_search').hasClass('select2-hidden-accessible')) {
                $('#nik_search').val(null).trigger('change');
            }
            $('#prev_kpm, #prev_bukti').attr('src', '<?= base_url("assets/img/no-image.svg") ?>');

            $('#formBansosKKS').find('input, select, textarea, button[type="submit"]').prop('disabled', false).prop('readonly', false).removeClass('bg-light');
            $('#btnSimpan').show();

            if (roleId <= 3) {
                $('#foto_kpm_kks, #foto_bukti_transaksi').prop('required', false);
                $('#status_salur').prop('required', false);
            } else {
                $('#foto_kpm_kks, #foto_bukti_transaksi').prop('required', true);
                $('#status_salur').prop('required', true);
            }

            // 🚀 PERBAIKAN MUTLAK: Hapus centang dan hilangkan warna tombol aktif
            $('input[name="jenis_bansos"]').prop('checked', false);
            $('.btn-group-bansos label.btn').removeClass('active');

            $('input[name="tahap_salur"]').prop('checked', false);
            $('.btn-group-toggle label.btn').removeClass('active');

            // Set otomatis Tahap Salur berjalan
            var currentMonth = new Date().getMonth() + 1;
            var currentTahap = Math.ceil(currentMonth / 3);
            var targetTahapBaru = $("input[name='tahap_salur'][value='Tahap " + currentTahap + "']");
            targetTahapBaru.prop('checked', true);
            targetTahapBaru.parent('label').addClass('active');

            $("select[name='tahun_salur']").val(new Date().getFullYear());
        });

        // ========================================================
        // 🚀 3. LOGIKA AJAX SUBMIT (MODE SPA - TANPA RELOAD)
        // ========================================================
        $('#formBansosKKS').on('submit', function(e) {
            e.preventDefault();

            var statusSalur = $("select[name='status_salur']").val();
            var isDraftAdmin = (roleId <= 3 && !statusSalur);

            if ($('#nik_kpm_hidden').val() === '') {
                Swal.fire('Peringatan', 'Pilih NIK KPM dahulu!', 'warning');
                return false;
            }
            if (!$("input[name='jenis_bansos']:checked").val()) {
                Swal.fire('Peringatan', 'Pilih Jenis Bansos!', 'warning');
                return false;
            }

            if (!isDraftAdmin) {
                var isSuksesSalur = (statusSalur === 'Sukses Salur');

                // 🚀 JIKA SUKSES SALUR, WAJIB FOTO DAN NOMINAL
                if (isSuksesSalur) {
                    var isFotoKpmKosong = ($('#foto_kpm_kks').val() === '' && $('#prev_kpm').attr('src').includes('no-image.svg'));
                    var isFotoBuktiKosong = ($('#foto_bukti_transaksi').val() === '' && $('#prev_bukti').attr('src').includes('no-image.svg'));

                    if (isFotoKpmKosong || isFotoBuktiKosong) {
                        Swal.fire('Peringatan', 'Kedua foto wajib diunggah untuk kelengkapan dokumentasi sukses salur!', 'warning');
                        return false;
                    }

                    if ($('#nominal_cair').val() === '' || $('#nominal_cair').val() === '0') {
                        Swal.fire('Peringatan', 'Nominal Cair wajib diisi untuk Sukses Salur!', 'warning');
                        return false;
                    }
                }
            }

            $(this).find(':disabled').prop('disabled', false);

            var formData = new FormData(this);
            var rawNominal = $('#nominal_cair').val().replace(/\./g, '');
            formData.set('nominal_cair', rawNominal);

            $.ajax({
                url: '<?= base_url('bansos-kks/simpan') ?>',
                type: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                beforeSend: function() {
                    $('#btnSimpan').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Menyimpan...');
                },
                success: function(res) {
                    if (res.status === 'success') {

                        // 🚀 PERBAIKAN: Kembalikan form ke keadaan perawan SESUDAH disubmit
                        $('#formBansosKKS')[0].reset();
                        $('input[name="jenis_bansos"], input[name="tahap_salur"]').prop('checked', false);
                        $('.btn-group-bansos label.btn, .btn-group-toggle label.btn').removeClass('active');
                        if ($('#nik_search').hasClass('select2-hidden-accessible')) {
                            $('#nik_search').val(null).trigger('change');
                        }

                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil!',
                            text: res.message,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            var offcanvasEl = document.getElementById('offcanvasMaster');
                            var myOffcanvas = window.BS5.Offcanvas.getInstance(offcanvasEl);
                            if (myOffcanvas) {
                                myOffcanvas.hide();
                            }

                            $('#tableDokumentasi').DataTable().ajax.reload(null, false);
                            loadChartData();

                            $('#btnSimpan').prop('disabled', false).html('<i class="fas fa-save mr-1"></i> Simpan Dokumentasi');
                        });
                    } else {
                        Swal.fire('Gagal', res.message, 'error');
                        $('#btnSimpan').prop('disabled', false).html('<i class="fas fa-save mr-1"></i> Simpan Dokumentasi');
                    }
                },
                error: function() {
                    Swal.fire('Error Sistem', 'Terjadi kesalahan pada server!', 'error');
                    $('#btnSimpan').prop('disabled', false).html('<i class="fas fa-save mr-1"></i> Simpan Dokumentasi');
                }
            });
        });

        // ==========================================
        // 🗑️ LOGIKA KLIK TOMBOL HAPUS (DENGAN SWEETALERT)
        // ==========================================
        $('#tableDokumentasi').on('click', '.btn-delete', function() {
            var id = $(this).data('id');

            Swal.fire({
                title: 'Apakah Anda Yakin?',
                text: "Data dokumentasi beserta foto fisiknya akan dihapus permanen dan tidak dapat dikembalikan!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="fas fa-trash"></i> Ya, Hapus!',
                cancelButtonText: '<i class="fas fa-times"></i> Batal',
                reverseButtons: true // Supaya tombol batal ada di kiri, hapus di kanan
            }).then((result) => {
                if (result.isConfirmed) {

                    Swal.fire({
                        title: 'Menghapus...',
                        text: 'Sedang menyapu bersih data dan foto.',
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    $.ajax({
                        url: "<?= base_url('bansos-kks/hapus') ?>",
                        type: "POST",
                        data: {
                            id: id,
                            '<?= csrf_token() ?>': '<?= csrf_hash() ?>' // Proteksi CSRF
                        },
                        dataType: "JSON",
                        success: function(res) {
                            if (res.status === 'success') {
                                Swal.fire('Terhapus!', res.message, 'success');
                                // Reload tabel tanpa mereset halaman (tetap di page yang sama)
                                $('#tableDokumentasi').DataTable().ajax.reload(null, false);
                                loadChartData(); // 🚀 RELOAD DIAGRAM JUGA!
                            } else {
                                Swal.fire('Gagal!', res.message, 'error');
                            }
                        },
                        error: function(xhr) {
                            Swal.fire('Error Sistem', xhr.responseText, 'error');
                        }
                    });
                }
            });
        });

        // ==========================================
        // 🔒 LOGIKA KLIK TOMBOL KUNCI/GEMBOK (TOGGLE LOCK)
        // ==========================================
        $('#tableDokumentasi').on('click', '.btn-toggle-lock', function() {
            var id = $(this).data('id');
            var currentStatus = $(this).data('status'); // 1 = saat ini terkunci, 0 = saat ini terbuka

            // 🚀 PERBAIKAN LOGIKA: Jika sekarang 0 (terbuka), maka kita akan menguncinya (isLocking = true)
            var isLocking = (currentStatus == 0);
            var targetStatus = isLocking ? 1 : 0; // Status yang akan dikirim ke database

            var titleText = isLocking ? 'Kunci Data?' : 'Buka Kunci Data?';
            var htmlText = isLocking ?
                'Data ini akan ditandai sebagai <b>Valid</b> dan tidak dapat diedit/dihapus oleh Operator/Pentri.' :
                'Kunci data akan dibuka, Operator/Pentri akan bisa mengedit data ini kembali.';
            var iconType = isLocking ? 'question' : 'warning';
            var btnText = isLocking ? '<i class="fas fa-lock"></i> Ya, Kunci!' : '<i class="fas fa-unlock"></i> Ya, Buka!';
            var btnColor = isLocking ? '#d33' : '#3085d6';

            Swal.fire({
                title: titleText,
                html: htmlText,
                icon: iconType,
                showCancelButton: true,
                confirmButtonColor: btnColor,
                cancelButtonColor: '#6c757d',
                confirmButtonText: btnText,
                cancelButtonText: '<i class="fas fa-times"></i> Batal',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {

                    Swal.fire({
                        title: 'Memproses...',
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    $.ajax({
                        url: "<?= base_url('bansos-kks/toggle-lock') ?>",
                        type: "POST",
                        data: {
                            id: id,
                            status: targetStatus, // 🚀 Kirim TARGET statusnya ke backend
                            '<?= csrf_token() ?>': '<?= csrf_hash() ?>'
                        },
                        dataType: "JSON",
                        success: function(res) {
                            if (res.status === 'success') {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Berhasil!',
                                    text: res.message,
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                                $('#tableDokumentasi').DataTable().ajax.reload(null, false);
                                loadChartData(); // 🚀 RELOAD DIAGRAM JUGA!
                            } else {
                                Swal.fire('Gagal!', res.message, 'error');
                            }
                        },
                        error: function(xhr) {
                            Swal.fire('Error Sistem', 'Terjadi kesalahan jaringan atau server.', 'error');
                        }
                    });
                }
            });
        });

        // ==========================================
        // 📋 FUNGSI COPY NIK & NO KK
        // ==========================================

        // Tombol Salin NIK
        $(document).on('click', '.btnCopyNik', function() {
            // 🚀 Ambil dari data-value (sesuai setting DataTables kita tadi)
            // Tambahkan fallback || $(this).data('nik') untuk berjaga-jaga jika ada tombol versi lama
            const nik = $(this).data('value') || $(this).data('nik');

            navigator.clipboard.writeText(nik)
                .then(() => {
                    Swal.fire({
                        icon: 'success',
                        title: 'NIK Disalin!',
                        text: `NIK ${nik} berhasil disalin ke clipboard`,
                        timer: 1500,
                        showConfirmButton: false,
                        toast: true,
                        position: 'top-end' // 🚀 Pindah ke pojok kanan atas agar lebih estetik
                    });
                })
                .catch(err => {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal menyalin',
                        text: 'Clipboard tidak didukung oleh browser atau koneksi tidak aman (HTTPS/Localhost).',
                    });
                });
        });

        // Tombol Salin No. KK
        $(document).on('click', '.btnCopyNoKK', function() {
            // 🚀 Ambil dari data-value
            const noKK = $(this).data('value');

            navigator.clipboard.writeText(noKK)
                .then(() => {
                    Swal.fire({
                        icon: 'success',
                        title: 'No. KKS Disalin!', // 🚀 Teks disesuaikan
                        text: `No. KKS ${noKK} berhasil disalin ke clipboard`, // 🚀 Teks disesuaikan
                        timer: 1500,
                        showConfirmButton: false,
                        toast: true,
                        position: 'top-end'
                    });
                })
                .catch(err => {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal menyalin',
                        text: 'Clipboard tidak didukung oleh browser atau koneksi tidak aman (HTTPS/Localhost).',
                    });
                });
        });

        // ==========================================
        // 🤖 CHECKBOX BULK & LOCAL BRIDGE (VERIFIKASI SALUR SIKS-NG)
        // ==========================================
        <?php if ($isKksBridgeOperator): ?>
        (function initKksBridge() {
            const BRIDGE_URL = 'http://127.0.0.1:47822';
            const BRIDGE_TOKEN_KEY = 'sinden_siks_bridge_token';
            const KKS_LIMIT_KEY = 'sinden_bansos_kks_batch_limit';
            const selectedKksIds = new Set();
            let lastCheckedKksIdx = null;
            let kksBridgeOnline = false;
            let kksBridgeBusy = false;
            let kksPollTimer = null;
            let kksWasBusy = false;
            let lastKksLogTail = '';
            let lastKksProgressKey = '';
            let kksLastReloadAt = 0;
            let kksReloadTimer = null;
            let kksProgressDismissed = false;
            let kksActiveLimit = 0;

            function getToken() {
                return (localStorage.getItem(BRIDGE_TOKEN_KEY) || '').trim();
            }

            function clampLimit(val) {
                const n = parseInt(val, 10);
                if (!Number.isFinite(n) || n < 1) return 50;
                return Math.min(200, n);
            }

            function syncLimitUi(persist = false) {
                const $inp = $('#kksBridgeLimit');
                const valid = clampLimit($inp.val());
                $('.kks-limit-label').text(valid);
                if (persist) {
                    $inp.val(valid);
                    localStorage.setItem(KKS_LIMIT_KEY, String(valid));
                }
                return valid;
            }

            const savedLimit = clampLimit(localStorage.getItem(KKS_LIMIT_KEY) || 50);
            $('#kksBridgeLimit').val(savedLimit);
            $('.kks-limit-label').text(savedLimit);
            $('#kksBridgeLimit').on('input change', () => syncLimitUi(true));

            function updateKksBulkUi() {
                const total = selectedKksIds.size;
                $('#kksSelectedCount').text(total);
                $('.kks-selected-badge').text(total);
                if (total > 0) {
                    $('#kksBulkBar').removeClass('d-none');
                } else {
                    $('#kksBulkBar').addClass('d-none');
                }
                const allow = kksBridgeOnline && !kksBridgeBusy && total > 0;
                $('#btnBulkDryRunKks, #btnBulkAutoKks').prop('disabled', !allow);

                const $chks = $('#tableDokumentasi tbody input.kks-chk:not(:disabled)');
                const visCount = $chks.length;
                const chkCount = $chks.filter(':checked').length;
                const $all = $('#checkAllKks');
                if ($all.length) {
                    $all.prop('checked', visCount > 0 && chkCount === visCount);
                    $all.prop('indeterminate', chkCount > 0 && chkCount < visCount);
                }
            }

            function clearKksSelection() {
                selectedKksIds.clear();
                lastCheckedKksIdx = null;
                $('#tableDokumentasi tbody input.kks-chk').prop('checked', false);
                updateKksBulkUi();
            }

            tableDokumentasi.on('draw', function() {
                $('#tableDokumentasi tbody input.kks-chk').each(function() {
                    const id = Number($(this).data('id') || 0);
                    $(this).prop('checked', id > 0 && selectedKksIds.has(id));
                });
                updateKksBulkUi();
            });

            $(document).on('change', '#checkAllKks', function() {
                const isChecked = $(this).is(':checked');
                $('#tableDokumentasi tbody input.kks-chk:not(:disabled)').each(function() {
                    const id = Number($(this).data('id') || 0);
                    if (!id) return;
                    $(this).prop('checked', isChecked);
                    if (isChecked) selectedKksIds.add(id);
                    else selectedKksIds.delete(id);
                });
                updateKksBulkUi();
            });

            $(document).on('click', '#tableDokumentasi tbody input.kks-chk:not(:disabled)', function(e) {
                const $list = $('#tableDokumentasi tbody input.kks-chk:not(:disabled)');
                const idx = $list.index(this);
                const checked = $(this).is(':checked');
                if (e.shiftKey && lastCheckedKksIdx !== null && idx >= 0) {
                    const start = Math.min(lastCheckedKksIdx, idx);
                    const end = Math.max(lastCheckedKksIdx, idx);
                    for (let i = start; i <= end; i++) {
                        const el = $list.eq(i);
                        const id = Number(el.data('id') || 0);
                        el.prop('checked', checked);
                        if (id) {
                            if (checked) selectedKksIds.add(id);
                            else selectedKksIds.delete(id);
                        }
                    }
                } else {
                    const id = Number($(this).data('id') || 0);
                    if (id) {
                        if (checked) selectedKksIds.add(id);
                        else selectedKksIds.delete(id);
                    }
                }
                lastCheckedKksIdx = idx;
                updateKksBulkUi();
            });

            $('#btnClearKksSelection').on('click', clearKksSelection);

            async function askToken() {
                const { value: token } = await Swal.fire({
                    title: 'Token Local Bridge Agent',
                    input: 'text',
                    inputLabel: 'Tempel TOKEN BRIDGE LOKAL dari terminal .\\start-agent.ps1',
                    inputValue: getToken(),
                    showCancelButton: true,
                    confirmButtonText: 'Simpan Token',
                    cancelButtonText: 'Batal'
                });
                if (token && token.trim().length >= 16) {
                    localStorage.setItem(BRIDGE_TOKEN_KEY, token.trim());
                    Swal.fire({ icon: 'success', title: 'Token disimpan', timer: 1300, showConfirmButton: false });
                    return token.trim();
                }
                return '';
            }

            function reloadKksData() {
                const now = Date.now();
                const waitMs = Math.max(0, 1500 - (now - kksLastReloadAt));
                if (waitMs > 0) {
                    if (!kksReloadTimer) {
                        kksReloadTimer = setTimeout(() => {
                            kksReloadTimer = null;
                            kksLastReloadAt = Date.now();
                            tableDokumentasi.ajax.reload(null, false);
                            loadChartData();
                        }, waitMs);
                    }
                    return;
                }
                if (kksReloadTimer) {
                    clearTimeout(kksReloadTimer);
                    kksReloadTimer = null;
                }
                kksLastReloadAt = now;
                tableDokumentasi.ajax.reload(null, false);
                loadChartData();
            }

            function setUiState(online, data = {}) {
                kksBridgeOnline = Boolean(online);
                const isKksJob = !data.jobType || data.jobType === 'bansos_kks';
                const busy = Boolean(online && data.busy);
                kksBridgeBusy = busy;
                const $badge = $('#kksBridgeBadge');

                if (!online) {
                    $badge.attr('class', 'badge bg-secondary').text('⚪ Bridge Lokal: Offline');
                    $('#btnKksDryRunBatch, #btnKksAutoBatch, #btnBulkDryRunKks, #btnBulkAutoKks').prop('disabled', true);
                    $('#btnKksBridgeStop').addClass('d-none');
                } else if (busy) {
                    const p = data.progress || {};
                    const label = isKksJob ? (p.currentStep || 'Berjalan') : 'Job lain berjalan';
                    $badge.attr('class', 'badge bg-warning text-dark').text(`🟡 ${label}`);
                    $('#btnKksDryRunBatch, #btnKksAutoBatch, #btnBulkDryRunKks, #btnBulkAutoKks').prop('disabled', true);
                    $('#btnKksBridgeStop').removeClass('d-none');
                } else {
                    const browserOk = Boolean(data.browserReady);
                    $badge
                        .attr('class', `badge ${browserOk ? 'bg-success' : 'bg-info text-dark'}`)
                        .text(browserOk ? '🟢 Bridge Lokal: Siap (Browser OK)' : '🔵 Bridge Lokal: Online (Browser belum dibuka)');
                    $('#btnKksDryRunBatch, #btnKksAutoBatch').prop('disabled', !browserOk);
                    $('#btnKksBridgeStop').addClass('d-none');
                }
                updateKksBulkUi();
                renderProgress(online, data);
            }

            function renderProgress(online, data = {}) {
                const $card = $('#kksBridgeProgressCard');
                const isKksJob = !data.jobType || data.jobType === 'bansos_kks';
                const busy = Boolean(online && data.busy && isKksJob);
                const p = data.progress || {};
                const total = Number(p.total) || 0;
                const completed = Number(p.completed) || 0;
                const remaining = p.remaining !== undefined ? Math.max(0, Number(p.remaining) || 0) : Math.max(0, total - completed);
                const hasStats = isKksJob && (total > 0 || completed > 0 || (busy && kksActiveLimit > 0));
                if (!hasStats || kksProgressDismissed) {
                    $card.addClass('d-none');
                    return;
                }
                $card.removeClass('d-none');
                const isDry = data.mode === 'dry-run';
                $('#kksBridgeProgressMode')
                    .attr('class', `badge ${isDry ? 'bg-primary' : 'bg-success'}`)
                    .text(isDry ? 'Dry-Run' : 'Verifikasi SIKS-NG');
                $('#kksBridgeProgressRemaining')
                    .attr('class', `badge ${remaining > 0 ? 'bg-warning text-dark' : 'bg-success'}`)
                    .text(remaining > 0 ? `Sisa: ${remaining}` : 'Selesai (0 tersisa)');
                $('#kksBridgeProgressCurrent').text(p.currentStep || (busy ? 'Memproses...' : 'Selesai'));
                $('#kksBridgeProgressCounts').text(`Selesai: ${completed}/${total} • Berhasil: ${Number(p.succeeded) || 0}`);
                const pct = total > 0 ? Math.min(100, Math.round((completed / total) * 100)) : (busy ? 10 : 100);
                $('#kksBridgeProgressBar').css('width', `${pct}%`);
            }

            async function refreshHealth() {
                try {
                    const resp = await fetch(`${BRIDGE_URL}/health`);
                    if (!resp.ok) throw new Error('offline');
                    const data = await resp.json();
                    setUiState(true, data);
                    if (data.busy && (!data.jobType || data.jobType === 'bansos_kks')) {
                        startPolling();
                    }
                    return data;
                } catch {
                    setUiState(false);
                    return null;
                }
            }

            async function fetchStatus() {
                const token = getToken();
                if (!token) return null;
                try {
                    const resp = await fetch(`${BRIDGE_URL}/status`, {
                        headers: { 'X-Bridge-Token': token }
                    });
                    if (!resp.ok) return null;
                    const data = await resp.json();
                    setUiState(true, data);
                    const isKksJob = !data.jobType || data.jobType === 'bansos_kks';
                    let shouldReload = false;
                    if (isKksJob && data.progress) {
                        const p = data.progress;
                        const completed = Number(p.completed) || 0;
                        const progressKey = `${completed}|${Number(p.succeeded) || 0}|${Number(p.holdManual) || 0}|${Number(p.errored) || 0}`;
                        if (progressKey !== lastKksProgressKey) {
                            lastKksProgressKey = progressKey;
                            if (completed > 0) shouldReload = true;
                        }
                    }
                    if (isKksJob && Array.isArray(data.logs) && data.logs.length > 0) {
                        $('#kksBridgeLogPanel').removeClass('d-none');
                        const el = document.getElementById('kksBridgeLogBox');
                        if (el) {
                            el.textContent = data.logs.join('\n');
                            el.scrollTop = el.scrollHeight;
                        }
                        const tailIdx = lastKksLogTail ? data.logs.lastIndexOf(lastKksLogTail) : -1;
                        const fresh = tailIdx >= 0 ? data.logs.slice(tailIdx + 1) : data.logs;
                        lastKksLogTail = data.logs[data.logs.length - 1] || '';
                        if (fresh.some(ln => /status=synced|diturunkan ke urutan bawah|ditandai hold_manual|ditandai error/i.test(ln))) {
                            shouldReload = true;
                        }
                    }
                    if (shouldReload) {
                        reloadKksData();
                    }
                    if (data.busy && isKksJob) {
                        kksWasBusy = true;
                    } else if (kksWasBusy) {
                        kksWasBusy = false;
                        stopPolling();
                        reloadKksData();
                    }
                    return data;
                } catch {
                    stopPolling();
                    setUiState(false);
                    return null;
                }
            }

            function startPolling() {
                if (kksPollTimer) return;
                kksWasBusy = true;
                fetchStatus();
                kksPollTimer = setInterval(fetchStatus, 1800);
            }

            function stopPolling() {
                if (kksPollTimer) {
                    clearInterval(kksPollTimer);
                    kksPollTimer = null;
                }
            }

            async function triggerRunner(payload) {
                let token = getToken();
                if (!token) {
                    token = await askToken();
                    if (!token) return;
                }

                const hasSelectedIds = Array.isArray(payload.ids) && payload.ids.length > 0;
                const onlyReady = $('#kksOnlyReadyCsv').is(':checked') && !hasSelectedIds;
                const searchMode = $('#kksSearchMode').val() || 'hybrid';
                const modeDesc = searchMode === 'nik'
                    ? 'Mode Cari per NIK (1 per 1, hasil instan 1 baris).'
                    : 'Mode Hybrid Cerdas (kelompok Nama 2 huruf + sisa via NIK).';
                const body = {
                    job_type: 'bansos_kks',
                    mode: payload.mode,
                    sinden_url: window.location.origin,
                    limit: payload.limit || syncLimitUi(true),
                    tahap: $('#filter_tahap').val() || '',
                    jenis: $('#filter_jenis').val() || '',
                    rw: $('#filter_rw').val() || '',
                    rt: $('#filter_rt').val() || '',
                    petugas: $('#filter_petugas').val() || '',
                    only_ready: onlyReady,
                    search_mode: searchMode,
                };
                if (hasSelectedIds) {
                    body.usulan_ids = payload.ids;
                }

                if (payload.mode === 'auto') {
                    const msg = body.usulan_ids
                        ? `${body.usulan_ids.length} data terpilih akan diverifikasi di SIKS-NG lalu otomatis dikunci di SINDEN. ${modeDesc}`
                        : onlyReady
                            ? `Hanya Kelompok B (status 🎯 Siap Verifikasi SIKS-NG hasil impor CSV, maks ${body.limit}) yang akan diverifikasi di SIKS-NG lalu otomatis dikunci di SINDEN. ${modeDesc}`
                            : `Antrean lengkap belum dikunci (maks ${body.limit}) akan dicocokkan & diverifikasi di SIKS-NG lalu otomatis dikunci di SINDEN. ${modeDesc}`;
                    const ok = await Swal.fire({
                        title: 'Jalankan Verifikasi SIKS-NG?',
                        text: msg,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Jalankan',
                        cancelButtonText: 'Batal'
                    });
                    if (!ok.isConfirmed) return;
                }

                try {
                    const resp = await fetch(`${BRIDGE_URL}/run`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Bridge-Token': token
                        },
                        body: JSON.stringify(body)
                    });
                    const data = await resp.json().catch(() => ({}));
                    if (resp.status === 401) {
                        Swal.fire('Token Tidak Valid', 'Perbarui Token Local Bridge Agent Anda.', 'error');
                        return;
                    }
                    if (!resp.ok) {
                        Swal.fire('Gagal Memulai Bridge', data.message || `HTTP ${resp.status}`, 'error');
                        return;
                    }
                    kksProgressDismissed = false;
                    kksActiveLimit = body.usulan_ids ? body.usulan_ids.length : body.limit;
                    lastKksLogTail = '';
                    lastKksProgressKey = '';
                    $('#kksBridgeLogPanel').removeClass('d-none');
                    startPolling();
                } catch {
                    Swal.fire('Bridge Offline', 'Pastikan .\\start-agent.ps1 berjalan di PC Anda.', 'error');
                }
            }

            $('#btnKksBridgeToken').on('click', askToken);
            $('#btnKksBridgeOpenBrowser').on('click', async function() {
                let token = getToken();
                if (!token) token = await askToken();
                if (!token) return;
                const resp = await fetch(`${BRIDGE_URL}/open-browser`, {
                    method: 'POST',
                    headers: { 'X-Bridge-Token': token }
                }).catch(() => null);
                if (resp && resp.ok) {
                    Swal.fire({ icon: 'success', title: 'Membuka Edge Debug (9222)...', timer: 1800, showConfirmButton: false });
                    setTimeout(refreshHealth, 1800);
                }
            });
            $('#btnKksDryRunBatch').on('click', () => triggerRunner({ mode: 'dry-run', limit: syncLimitUi(true) }));
            $('#btnKksAutoBatch').on('click', () => triggerRunner({ mode: 'auto', limit: syncLimitUi(true) }));
            $('#btnBulkDryRunKks').on('click', () => triggerRunner({ mode: 'dry-run', ids: Array.from(selectedKksIds).slice(0, 200) }));
            $('#btnBulkAutoKks').on('click', () => triggerRunner({ mode: 'auto', ids: Array.from(selectedKksIds).slice(0, 200) }));
            $('#btnKksBridgeStop').on('click', async function() {
                const token = getToken();
                if (!token) return;
                await fetch(`${BRIDGE_URL}/stop`, {
                    method: 'POST',
                    headers: { 'X-Bridge-Token': token }
                }).catch(() => {});
            });
            $('#btnCloseKksProgress').on('click', () => {
                kksProgressDismissed = true;
                $('#kksBridgeProgressCard').addClass('d-none');
            });
            $('#btnCloseKksLog').on('click', () => $('#kksBridgeLogPanel').addClass('d-none'));

            $(document).on('click', '.btn-reset-siks-kks', function() {
                const id = Number($(this).data('id') || 0);
                if (!id) return;
                $.ajax({
                    url: "<?= base_url('bansos-kks/siks-status') ?>",
                    type: 'POST',
                    contentType: 'application/json',
                    dataType: 'json',
                    data: JSON.stringify({ id: id, status: 'pending', note: '' }),
                    success: res => {
                        if (res && res.success) {
                            Swal.fire({ icon: 'success', title: 'Direset ke Antre', timer: 1200, showConfirmButton: false });
                            reloadKksData();
                        } else {
                            Swal.fire('Gagal', (res && res.message) || 'Gagal mereset status.', 'error');
                        }
                    },
                    error: xhr => Swal.fire('Error', xhr?.responseJSON?.message || 'Gagal mereset status.', 'error')
                });
            });

            $('#btnBulkResetKks').on('click', function() {
                const ids = Array.from(selectedKksIds).slice(0, 200);
                if (!ids.length) return;
                $.ajax({
                    url: "<?= base_url('bansos-kks/siks-status-bulk') ?>",
                    type: 'POST',
                    contentType: 'application/json',
                    dataType: 'json',
                    data: JSON.stringify({ ids: ids, status: 'pending', note: '' }),
                    success: res => {
                        if (res && res.success) {
                            Swal.fire({ icon: 'success', title: 'Berhasil', text: res.message, timer: 1500, showConfirmButton: false });
                            clearKksSelection();
                            reloadKksData();
                        } else {
                            Swal.fire('Gagal', (res && res.message) || 'Gagal mereset antrean.', 'error');
                        }
                    },
                    error: xhr => Swal.fire('Error', xhr?.responseJSON?.message || 'Gagal mereset antrean.', 'error')
                });
            });

            document.addEventListener('visibilitychange', () => {
                if (!document.hidden && kksBridgeBusy) {
                    fetchStatus();
                }
            });

            refreshHealth();
            setInterval(refreshHealth, 10000);
        })();
        <?php endif; ?>

    });
</script>
<?= $this->endSection(); ?>