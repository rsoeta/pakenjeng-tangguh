<?= $this->extend('templates/index'); ?>

<?= $this->section('content'); ?>

<style>
    .card-header::after {
        display: none !important;
    }
    .stat-card-widget {
        border-radius: 12px;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        border: 1px solid rgba(0, 0, 0, 0.06);
    }
    .stat-card-widget:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08) !important;
    }
    .stat-icon-circle {
        width: 46px;
        height: 46px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        flex-shrink: 0;
    }
    .ttd-canvas-wrap {
        position: relative;
        width: 100%;
        border: 2px dashed #0d6efd;
        border-radius: 10px;
        background-color: #fcfcfc;
        overflow: hidden;
    }
    .ttd-canvas {
        width: 100%;
        height: 210px;
        display: block;
        touch-action: none;
        cursor: crosshair;
    }
    .ttd-preview-thumb {
        max-height: 46px;
        max-width: 120px;
        border: 1px solid #dee2e6;
        border-radius: 6px;
        background: #fff;
        padding: 2px;
        cursor: pointer;
    }
    .metode-option-card {
        border: 2px solid #dee2e6;
        border-radius: 10px;
        padding: 10px 12px;
        cursor: pointer;
        transition: all 0.15s ease;
        background: #fff;
        height: 100%;
    }
    .metode-option-card:hover {
        border-color: #0d6efd;
        background: #f0f7ff;
    }
    .metode-option-input:checked + .metode-option-card {
        border-color: #0d6efd;
        background: #e7f1ff;
        box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.18);
    }
    .komp-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
        border-radius: 999px;
        padding: 4px 12px;
        font-size: 0.8rem;
        font-weight: 600;
        color: #1e293b;
    }
    #tableMonitoringHonor th {
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        vertical-align: middle !important;
        white-space: nowrap;
        background-color: #f8f9fa;
    }
    #tableMonitoringHonor td {
        font-size: 0.83rem;
        vertical-align: middle !important;
    }
    .eligible-table td, .eligible-table th {
        vertical-align: middle !important;
        font-size: 0.83rem;
    }
    #modalEligibleUsers .modal-body {
        overflow: hidden;
        max-height: 75vh;
    }
    .eligible-scroll-wrap {
        flex: 1 1 auto;
        overflow: auto;
        border: 1px solid #dee2e6;
        border-radius: 6px;
    }
    .eligible-table thead th {
        position: sticky;
        top: 0;
        z-index: 5;
        background-color: #f8f9fa;
        box-shadow: inset 0 -1px 0 #dee2e6;
    }
    .eligible-table .cb-eligible-user {
        position: static !important;
        margin: 0 !important;
        float: none !important;
        width: 1.15rem;
        height: 1.15rem;
        cursor: pointer;
        vertical-align: middle;
    }
    #modalEligibleUsers .eligible-switch-input {
        position: static !important;
        margin: 0 !important;
        float: none !important;
        cursor: pointer;
    }
    .bulan-grid-input {
        min-width: 110px;
    }
</style>

<?php
$csrfName = csrf_token();
$csrfHash = csrf_hash();
$isAdmin  = !empty($is_admin);
$hasMyHonor = !empty($has_my_honor);
$roleId = (int)($user_ctx['role_id'] ?? 99);
?>

<div class="content-wrapper mt-1">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 d-flex justify-content-between align-items-center">
                <div class="col-auto">
                    <h4 class="m-0 fw-bold fs-5 text-dark">
                        <i class="fas fa-file-signature text-primary mr-2"></i> <?= esc($title); ?>
                    </h4>
                    <p class="text-muted small mb-0 d-none d-sm-block">
                        <?= $isAdmin ? 'Manajemen FORM 900 KEU, hak akses penerima, tanda tangan digital zig-zag, dan bukti penyaluran honor' : 'Formulir verifikasi penerimaan dan tanda tangan digital operasional petugas'; ?>
                    </p>
                </div>
                <div class="col-auto">
                    <ol class="breadcrumb bg-transparent p-0 m-0">
                        <li class="breadcrumb-item"><a href="<?= base_url('dashboard'); ?>">Home</a></li>
                        <li class="breadcrumb-item active">Tanda Terima Honor</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <section class="content">
        <div class="container-fluid">

            <?php if (session()->getFlashdata('error')): ?>
                <div class="alert alert-danger alert-dismissible fade show shadow-sm">
                    <i class="fas fa-exclamation-circle mr-1"></i> <?= esc(session()->getFlashdata('error')); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
                <!-- Navigasi Tab jika Admin juga terdaftar sebagai penerima honor -->
                <?php if ($hasMyHonor): ?>
                    <ul class="nav nav-pills mb-3 bg-white p-2 rounded-3 shadow-sm border" id="honorMainTabs" role="tablist" style="gap: 6px;">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active rounded-pill px-4 fw-bold" id="tab-admin-btn" data-bs-toggle="pill" data-bs-target="#pane-admin" type="button" role="tab">
                                <i class="fas fa-users-cog mr-1"></i> Panel Admin & Monitoring SPJ
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link rounded-pill px-4 fw-bold" id="tab-saya-btn" data-bs-toggle="pill" data-bs-target="#pane-saya" type="button" role="tab">
                                <i class="fas fa-signature mr-1"></i> Tanda Terima Saya
                                <?php
                                $pendingMy = 0;
                                foreach ($my_honor_items as $mi) {
                                    if ((int)$mi['penerima']['status_ttd'] === 0 && $mi['periode']['status'] === 'dibuka') $pendingMy++;
                                }
                                if ($pendingMy > 0):
                                ?>
                                    <span class="badge bg-danger ms-1"><?= $pendingMy; ?></span>
                                <?php endif; ?>
                            </button>
                        </li>
                    </ul>
                <?php endif; ?>

                <div class="tab-content">
                    <!-- =================================================== -->
                    <!-- TAB 1: PANEL ADMIN & MONITORING SPJ (ROLE <= 3)     -->
                    <!-- =================================================== -->
                    <div class="tab-pane fade show active" id="pane-admin" role="tabpanel">

                        <!-- BAR PEMILIH PERIODE & AKSI UTAMA -->
                        <div class="card shadow-sm border mb-3 rounded-3">
                            <div class="card-body p-3">
                                <div class="row g-2 align-items-end">
                                    <div class="col-12 col-lg-5">
                                        <label class="small fw-bold text-muted text-uppercase mb-1">Pilih Periode Honor / Kegiatan</label>
                                        <div class="d-flex align-items-center" style="gap: 8px;">
                                            <select id="selectPeriode" class="form-select form-select-sm rounded-pill px-3 shadow-none border">
                                                <?php if (empty($periodes)): ?>
                                                    <option value="">-- Belum Ada Periode Honor --</option>
                                                <?php else: ?>
                                                    <?php foreach ($periodes as $pr): ?>
                                                        <option value="<?= (int)$pr['id']; ?>" data-status="<?= esc($pr['status']); ?>">
                                                            <?= esc($pr['nama_periode']); ?> (TA <?= (int)$pr['tahun_anggaran']; ?>) - <?= strtoupper($pr['status']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </select>
                                            <span id="badgeStatusPeriode" class="badge bg-secondary px-3 py-2 rounded-pill text-uppercase" style="display:none;">-</span>
                                        </div>
                                    </div>
                                    <div class="col-12 col-lg-7 d-flex flex-wrap justify-content-lg-end align-items-center" style="gap: 6px;">
                                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm" id="btnTambahPeriode">
                                            <i class="fas fa-plus mr-1"></i> Periode Baru
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 admin-need-periode" id="btnEditPeriode" style="display:none;">
                                            <i class="fas fa-cog mr-1"></i> Edit Periode
                                        </button>
                                        <div class="btn-group admin-need-periode" style="display:none;">
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 dropdown-toggle" data-bs-toggle="dropdown">
                                                <i class="fas fa-toggle-on mr-1"></i> Status
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                <li><a class="dropdown-item btn-set-status" href="#" data-status="dibuka"><i class="fas fa-lock-open text-success mr-2"></i> Buka Pengisian</a></li>
                                                <li><a class="dropdown-item btn-set-status" href="#" data-status="ditutup"><i class="fas fa-lock text-danger mr-2"></i> Tutup Pengisian</a></li>
                                                <li><a class="dropdown-item btn-set-status" href="#" data-status="draft"><i class="fas fa-pencil-alt text-warning mr-2"></i> Jadikan Draft</a></li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><a class="dropdown-item text-danger" href="#" id="btnHapusPeriode"><i class="fas fa-trash mr-2"></i> Hapus Periode</a></li>
                                            </ul>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 admin-need-periode" id="btnOpenImport" style="display:none;">
                                            <i class="fas fa-file-import mr-1"></i> Import Excel
                                        </button>
                                        <a href="#" id="btnExportExcel" class="btn btn-sm btn-success rounded-pill px-3 shadow-sm admin-need-periode" style="display:none;">
                                            <i class="fas fa-file-excel mr-1"></i> Export Excel
                                        </a>
                                        <a href="#" target="_blank" id="btnCetakSpj" class="btn btn-sm btn-dark rounded-pill px-3 shadow-sm admin-need-periode" style="display:none;">
                                            <i class="fas fa-print mr-1"></i> Cetak SPJ
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- EMPTY STATE jika belum ada periode -->
                        <div id="emptyStatePeriode" class="card shadow-sm border text-center py-5 rounded-3" <?= !empty($periodes) ? 'style="display:none;"' : ''; ?>>
                            <div class="card-body">
                                <i class="fas fa-file-signature fa-3x text-primary opacity-50 mb-3"></i>
                                <h5 class="fw-bold text-dark">Belum Ada Periode Tanda Terima Honor</h5>
                                <p class="text-muted small mb-3">Buat periode pertama Anda (otomatis dilengkapi 2 komponen default seperti FORM 900 KEU.2026) atau langsung impor dari file Excel lama.</p>
                                <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm" onclick="$('#btnTambahPeriode').click();">
                                    <i class="fas fa-plus mr-1"></i> Buat Periode Baru
                                </button>
                            </div>
                        </div>

                        <!-- KONTEN UTAMA ADMIN SAAT PERIODE DIPILIH -->
                        <div id="adminPeriodeContent" <?= empty($periodes) ? 'style="display:none;"' : ''; ?>>

                            <!-- 4 KARTU KPI RINGKASAN -->
                            <div class="row g-2 mb-3">
                                <div class="col-6 col-xl-3">
                                    <div class="card stat-card-widget shadow-sm p-3 bg-white h-100 border-left border-primary" style="border-left-width: 4px !important;">
                                        <div class="d-flex align-items-center">
                                            <div class="stat-icon-circle text-primary mr-3 d-none d-sm-flex" style="background: rgba(13,110,253,0.12);">
                                                <i class="fas fa-users"></i>
                                            </div>
                                            <div style="min-width:0;">
                                                <span class="text-muted text-uppercase d-block" style="font-size:0.7rem;font-weight:700;">Penerima Berhak</span>
                                                <h4 class="fw-bold mb-0 text-dark" id="kpiTotalPenerima">0</h4>
                                                <small class="text-muted" style="font-size:0.72rem;">Petugas terpilih</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-xl-3">
                                    <div class="card stat-card-widget shadow-sm p-3 bg-white h-100 border-left border-warning" style="border-left-width: 4px !important;">
                                        <div class="d-flex align-items-center">
                                            <div class="stat-icon-circle text-warning mr-3 d-none d-sm-flex" style="background: rgba(255,193,7,0.15);">
                                                <i class="fas fa-signature"></i>
                                            </div>
                                            <div style="min-width:0;">
                                                <span class="text-muted text-uppercase d-block" style="font-size:0.7rem;font-weight:700;">Sudah TTD</span>
                                                <div class="d-flex align-items-baseline flex-wrap" style="gap:4px;">
                                                    <h4 class="fw-bold mb-0 text-warning" id="kpiTotalTtd">0</h4>
                                                    <small class="text-muted fw-bold" id="kpiPersenTtd">(0%)</small>
                                                </div>
                                                <small class="text-muted" style="font-size:0.72rem;">Tanda tangan digital</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-xl-3">
                                    <div class="card stat-card-widget shadow-sm p-3 bg-white h-100 border-left border-success" style="border-left-width: 4px !important;">
                                        <div class="d-flex align-items-center">
                                            <div class="stat-icon-circle text-success mr-3 d-none d-sm-flex" style="background: rgba(25,135,84,0.12);">
                                                <i class="fas fa-check-double"></i>
                                            </div>
                                            <div style="min-width:0;">
                                                <span class="text-muted text-uppercase d-block" style="font-size:0.7rem;font-weight:700;">Sudah Disalurkan</span>
                                                <div class="d-flex align-items-baseline flex-wrap" style="gap:4px;">
                                                    <h4 class="fw-bold mb-0 text-success" id="kpiTotalDistribusi">0</h4>
                                                    <small class="text-muted fw-bold" id="kpiPersenDistribusi">(0%)</small>
                                                </div>
                                                <small class="text-muted" style="font-size:0.7rem;">
                                                    TF/EW: <b id="kpiTransferEwallet">0</b> | Tunai: <b id="kpiTunai">0</b>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-xl-3">
                                    <div class="card stat-card-widget shadow-sm p-3 bg-white h-100 border-left border-info" style="border-left-width: 4px !important;">
                                        <div class="d-flex align-items-center">
                                            <div class="stat-icon-circle text-info mr-3 d-none d-sm-flex" style="background: rgba(13,202,240,0.14);">
                                                <i class="fas fa-wallet"></i>
                                            </div>
                                            <div style="min-width:0;">
                                                <span class="text-muted text-uppercase d-block" style="font-size:0.7rem;font-weight:700;">Total Anggaran</span>
                                                <h5 class="fw-bold mb-0 text-primary" id="kpiTotalAnggaran">Rp 0</h5>
                                                <small class="text-muted" style="font-size:0.72rem;">Gabungan seluruh komponen</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- MANAJEMEN KOMPONEN & PENERIMA -->
                            <div class="card shadow-sm border mb-3 rounded-3">
                                <div class="card-body p-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center" style="gap: 10px;">
                                        <div>
                                            <span class="small fw-bold text-muted text-uppercase d-block mb-1">Komponen Honor Periode Ini:</span>
                                            <div id="containerKomponenPills" class="d-flex flex-wrap align-items-center" style="gap: 6px;"></div>
                                        </div>
                                        <div class="d-flex flex-wrap align-items-center" style="gap: 6px;">
                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" id="btnTambahKomponen">
                                                <i class="fas fa-layer-group mr-1"></i> Tambah Komponen
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3" id="btnNominalMassal">
                                                <i class="fas fa-coins mr-1"></i> Isi Nominal Massal
                                            </button>
                                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm fw-bold" id="btnAturPenerima">
                                                <i class="fas fa-user-check mr-1"></i> Atur Penerima Berhak
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- TABEL MONITORING & PENYALURAN -->
                            <div class="card shadow-sm border mb-4 rounded-3">
                                <div class="card-header bg-white py-3 border-bottom">
                                    <div class="d-flex justify-content-between align-items-center w-100">
                                        <div>
                                            <h6 class="m-0 fw-bold text-dark"><i class="fas fa-table text-primary mr-2"></i> Monitoring Penerima, Tanda Tangan & Penyaluran</h6>
                                            <small class="text-muted">Unggah bukti transfer / foto serah terima tunai setelah petugas menandatangani form</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-body p-3">
                                    <div class="table-responsive">
                                        <table id="tableMonitoringHonor" class="table table-hover table-bordered table-striped w-100">
                                            <thead>
                                                <tr>
                                                    <th class="text-center" style="width: 45px;">No</th>
                                                    <th>Nama Petugas & Jabatan</th>
                                                    <th>Rincian & Total Honor</th>
                                                    <th class="text-center">Status & Preview TTD</th>
                                                    <th>Metode & Rekening</th>
                                                    <th class="text-center">Distribusi & Bukti</th>
                                                    <th class="text-center" style="width: 150px;">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                        </div> <!-- /adminPeriodeContent -->
                    </div> <!-- /pane-admin -->

                    <?php if ($hasMyHonor): ?>
                        <!-- TAB 2: TANDA TERIMA SAYA (UNTUK ADMIN YANG JUGA PENERIMA) -->
                        <div class="tab-pane fade" id="pane-saya" role="tabpanel">
                            <div id="myHonorContainer"></div>
                        </div>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                <!-- =================================================== -->
                <!-- TAMPILAN PETUGAS / PENTRI (ROLE == 4)               -->
                <!-- =================================================== -->
                <div id="myHonorContainer"></div>
            <?php endif; ?>

        </div>
    </section>
</div>

<!-- ======================================================= -->
<!-- MODAL-MODAL ADMIN                                       -->
<!-- ======================================================= -->
<?php if ($isAdmin): ?>

<!-- Modal Buat / Edit Periode -->
<div class="modal fade" id="modalPeriode" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fs-6 fw-bold" id="modalPeriodeTitle"><i class="fas fa-calendar-plus mr-2"></i> Periode Honor Baru</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="formPeriode">
                <input type="hidden" name="id" id="periode_id" value="">
                <div class="modal-body p-3 p-md-4">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Nama Periode / Tahap <span class="text-danger">*</span></label>
                            <input type="text" name="nama_periode" id="periode_nama" class="form-control form-control-sm" placeholder="Contoh: Operasional Pentri Tahap 2 (Mei-Ags 2026)" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold">Tahun</label>
                            <input type="number" name="tahun_anggaran" id="periode_tahun" class="form-control form-control-sm" value="<?= date('Y'); ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold">Status</label>
                            <select name="status" id="periode_status" class="form-select form-select-sm">
                                <option value="dibuka">Dibuka</option>
                                <option value="draft">Draft</option>
                                <option value="ditutup">Ditutup</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Judul Form SPJ</label>
                            <input type="text" name="judul_form" id="periode_judul" class="form-control form-control-sm" value="FORM PENYALURAN OPERASIONAL BAGI PETUGAS PENTRI DESA <?= esc(strtoupper($nama_desa ?? 'PASIRLANGU')); ?>">
                        </div>

                        <div class="col-12"><hr class="my-1"><small class="fw-bold text-primary text-uppercase">Metadata Header SPJ (FORM 900 KEU)</small></div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Bidang</label>
                            <input type="text" name="bidang" id="periode_bidang" class="form-control form-control-sm" value="1. BIDANG PENYELENGGARAAN PEMERINTAHAN DESA">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Sub. Bidang</label>
                            <input type="text" name="sub_bidang" id="periode_sub_bidang" class="form-control form-control-sm" value="1.4. Penyelenggaraan Tata Praja Pemerintahan, Perencanaan, Keuangan dan Pelaporan">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Kegiatan</label>
                            <input type="text" name="kegiatan" id="periode_kegiatan" class="form-control form-control-sm" value="1.4.08. Pengembangan Sistem Informasi Desa">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Waktu Pelaksanaan</label>
                            <input type="text" name="waktu_pelaksanaan" id="periode_waktu" class="form-control form-control-sm" value="12 Bulan">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Tempat & Tanggal Cetak</label>
                            <input type="text" name="tempat_tanggal_cetak" id="periode_tgl_cetak" class="form-control form-control-sm" placeholder="Pasirlangu, Agustus 2026">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Output / Keluaran</label>
                            <input type="text" name="output_keluaran" id="periode_output" class="form-control form-control-sm" value="Implementasi peningkatan pelayanan berbasis digital">
                        </div>

                        <div class="col-12"><hr class="my-1"><small class="fw-bold text-primary text-uppercase">Pejabat Penandatangan Pengesahan</small></div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Mengetahui (Jabatan / Nama)</label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="ttd_kades_jabatan" id="periode_kades_jab" class="form-control" value="Kepala Desa/PKPKD">
                                <input type="text" name="ttd_kades_nama" id="periode_kades_nama" class="form-control" value="Tata Rustandi">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Diverifikasi Oleh (Jabatan / Nama)</label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="ttd_ppkd_jabatan" id="periode_ppkd_jab" class="form-control" value="PPKD-Pasirlangu">
                                <input type="text" name="ttd_ppkd_nama" id="periode_ppkd_nama" class="form-control" value="Ajat Sudrajat">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Dibayarkan Oleh (Jabatan / Nama)</label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="ttd_kaur_jabatan" id="periode_kaur_jab" class="form-control" value="Kaur Keuangan">
                                <input type="text" name="ttd_kaur_nama" id="periode_kaur_nama" class="form-control" value="Rian Sutarsa">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Pelaksana Kegiatan (Jabatan / Nama)</label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="ttd_pelaksana_jabatan" id="periode_pelaksana_jab" class="form-control" value="Kasi Kesejahteraan">
                                <input type="text" name="ttd_pelaksana_nama" id="periode_pelaksana_nama" class="form-control" value="Yudi Wahyudi">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold">
                        <i class="fas fa-save mr-1"></i> Simpan Periode
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Atur Penerima Berhak (User SINDEN) -->
<div class="modal fade" id="modalEligibleUsers" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fs-6 fw-bold"><i class="fas fa-user-check mr-2"></i> Atur Penerima Honor yang Berhak (Akun SINDEN)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body d-flex flex-column p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 flex-shrink-0" style="gap: 8px;">
                    <div class="d-flex flex-wrap align-items-center" style="gap: 10px;">
                        <input type="text" id="searchEligibleUser" class="form-control form-control-sm rounded-pill px-3" placeholder="Cari nama / NIK / email..." style="min-width: 240px;">
                        <div class="form-check form-switch d-inline-flex align-items-center mb-0 ps-0" style="gap: 6px;">
                            <input class="form-check-input eligible-switch-input" type="checkbox" id="toggleIncludeRole3" checked>
                            <label class="form-check-label small fw-bold mb-0" for="toggleIncludeRole3">Sertakan Admin/Perangkat (Role 3)</label>
                        </div>
                    </div>
                    <div class="d-flex align-items-center" style="gap: 6px;">
                        <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-3" id="btnCheckAllRole4">Centang Semua Role 4</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-3" id="btnUncheckAllUsers">Kosongkan</button>
                        <button type="button" class="btn btn-xs btn-outline-info rounded-pill px-3" id="btnAutoNumberUsers">Urutkan Otomatis</button>
                    </div>
                </div>
                <div class="alert alert-light border small py-2 mb-2 flex-shrink-0">
                    <i class="fas fa-info-circle text-primary mr-1"></i> Hanya pengguna yang <b>dicentang</b> yang akan melihat dan dapat menandatangani form honor pada periode ini. Nomor urut menentukan posisi <b>zig-zag tanda tangan</b> (ganjil di kiri, genap di kanan).
                </div>
                <div class="table-responsive eligible-scroll-wrap">
                    <table class="table table-sm table-bordered table-hover eligible-table mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="text-center" style="width: 45px;">Pilih</th>
                                <th class="text-center" style="width: 80px;">No Urut</th>
                                <th>Nama Lengkap</th>
                                <th>Peran</th>
                                <th>NIK / Email</th>
                                <th style="width: 190px;">Jabatan di SPJ</th>
                                <th class="text-center" style="width: 100px;">Status TTD</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyEligibleUsers"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 d-flex justify-content-between">
                <span class="small text-muted fw-bold" id="lblCountSelectedUsers">0 petugas dipilih</span>
                <div style="gap: 6px;" class="d-flex">
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold" id="btnSaveEligibleUsers">
                        <i class="fas fa-save mr-1"></i> Simpan Penerima Berhak
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Edit Nominal 1 Penerima (12 Bulan per Komponen) -->
<div class="modal fade" id="modalNominal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title fs-6 fw-bold"><i class="fas fa-money-check-alt mr-2"></i> Atur Rincian Nominal — <span id="nomNamaPetugas"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <input type="hidden" id="nom_penerima_id">
                <div class="row g-2 mb-3">
                    <div class="col-4 col-md-2">
                        <label class="small fw-bold">No Urut</label>
                        <input type="number" id="nom_no_urut" class="form-control form-control-sm">
                    </div>
                    <div class="col-8 col-md-6">
                        <label class="small fw-bold">Jabatan</label>
                        <input type="text" id="nom_jabatan" class="form-control form-control-sm">
                    </div>
                    <div class="col-12 col-md-4 text-md-end align-self-end">
                        <span class="small text-muted d-block">Total Gabungan:</span>
                        <span class="fw-bold text-success fs-6" id="nomGrandTotal">Rp 0</span>
                    </div>
                </div>

                <ul class="nav nav-tabs mb-3" id="nomKompTabs" role="tablist"></ul>
                <div class="tab-content" id="nomKompTabContent"></div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-info text-white btn-sm rounded-pill px-4 fw-bold" id="btnSaveNominal">
                    <i class="fas fa-save mr-1"></i> Simpan Nominal
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Isi Nominal Massal -->
<div class="modal fade" id="modalNominalMassal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fs-6 fw-bold"><i class="fas fa-coins mr-2"></i> Isi Nominal Massal (Semua Penerima)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Pilih Komponen Honor</label>
                    <select id="bulkKomponenId" class="form-select form-select-sm"></select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Nominal per Bulan (Rp)</label>
                    <input type="number" id="bulkNominal" class="form-control form-control-sm" placeholder="Contoh: 35000" min="0">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold d-block">Pilih Bulan yang Diisi:</label>
                    <div class="row g-2">
                        <?php foreach ($bulan_labels as $mKey => $mName): ?>
                            <div class="col-4">
                                <div class="form-check">
                                    <input class="form-check-input bulk-month-cb" type="checkbox" value="<?= $mKey; ?>" id="bulk_m_<?= $mKey; ?>">
                                    <label class="form-check-label small" for="bulk_m_<?= $mKey; ?>"><?= $mName; ?></label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-dark btn-sm rounded-pill px-4 fw-bold" id="btnApplyBulkNominal">
                    <i class="fas fa-check mr-1"></i> Terapkan ke Semua
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Import Excel FORM 900 KEU -->
<div class="modal fade" id="modalImportExcel" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fs-6 fw-bold"><i class="fas fa-file-import mr-2"></i> Import Excel FORM 900 KEU</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="formImportExcel" enctype="multipart/form-data">
                <div class="modal-body p-3">
                    <div class="alert alert-light border small">
                        <i class="fas fa-info-circle text-success mr-1"></i>
                        Mendukung file Excel <b>FORM 900 KEU</b> (1 atau lebih blok tabel komponen dalam 1 sheet). Sistem akan otomatis:
                        <ul class="mb-0 mt-1 ps-3">
                            <li>Membaca semua komponen honor & rincian nominal Jan–Des.</li>
                            <li>Mencocokkan penerima ke akun SINDEN berdasarkan NIK, Email, atau Nama.</li>
                        </ul>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Pilih File Excel (.xlsx / .xls) <span class="text-danger">*</span></label>
                        <input type="file" name="file_excel" id="inputFileImportHonor" class="form-control form-control-sm" accept=".xlsx,.xls" required>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="import_bank_info" value="1" id="cbImportBankInfo" checked>
                        <label class="form-check-label small" for="cbImportBankInfo">
                            Salin data Bank / No. Rekening dari Excel (sebagai data awal sebelum petugas tanda tangan)
                        </label>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold" id="btnSubmitImportExcel">
                        <i class="fas fa-upload mr-1"></i> Mulai Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Upload / Lihat Bukti Penyaluran (Transfer / E-Wallet / Tunai) -->
<div class="modal fade" id="modalDistribusi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fs-6 fw-bold"><i class="fas fa-receipt mr-2"></i> Bukti Penyaluran Honor</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="formDistribusi" enctype="multipart/form-data">
                <input type="hidden" name="penerima_id" id="dist_penerima_id">
                <div class="modal-body p-3">
                    <div class="bg-light border rounded-3 p-3 mb-3 small">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Penerima:</span>
                            <b id="dist_nama">-</b>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Metode:</span>
                            <span id="dist_metode" class="badge bg-primary">-</span>
                        </div>
                        <div id="dist_rekening_info">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Bank / E-Wallet:</span>
                                <b id="dist_bank">-</b>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-muted">No. Rekening / HP:</span>
                                <span class="d-inline-flex align-items-center">
                                    <b class="font-monospace" id="dist_norek">-</b>
                                    <button type="button" class="btn btn-outline-secondary btn-xs py-0 px-1 ms-1 btn-copy-rek" id="btnCopyDistNorek" data-value="" title="Salin No. Rekening / E-Wallet" style="display:none;">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </span>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Atas Nama:</span>
                                <b id="dist_atas_nama">-</b>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center border-top pt-1 mt-1">
                            <span class="text-muted fw-bold">Total Disalurkan:</span>
                            <span class="d-inline-flex align-items-center">
                                <b class="text-success fs-6" id="dist_total">Rp 0</b>
                                <button type="button" class="btn btn-outline-secondary btn-xs py-0 px-1 ms-1 btn-copy-nominal" id="btnCopyDistTotal" data-value="" title="Salin Nominal (Angka Bersih)" style="display:none;">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </span>
                        </div>
                    </div>

                    <div id="dist_existing_preview" class="text-center mb-3" style="display:none;">
                        <label class="small fw-bold text-muted d-block mb-1">Bukti Terunggah Saat Ini:</label>
                        <div id="dist_preview_content"></div>
                        <small class="text-muted d-block mt-1" id="dist_waktu_info"></small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold" id="dist_file_label">Upload Bukti Penyaluran (JPG/PNG/WEBP/PDF, maks. 5MB) <span class="text-danger">*</span></label>
                        <input type="file" name="bukti_distribusi" id="dist_file_input" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <small class="text-muted d-block mt-1" id="dist_file_hint"></small>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Catatan Penyaluran (Opsional)</label>
                        <textarea name="catatan_distribusi" id="dist_catatan" class="form-control form-control-sm" rows="2" placeholder="Contoh: Ditransfer via BRI / Diserahkan tunai di kantor desa..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" id="btnRollbackDistribusi" style="display:none;">
                        <i class="fas fa-undo mr-1"></i> Hapus Bukti
                    </button>
                    <div class="ms-auto d-flex" style="gap:6px;">
                        <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
                        <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold" id="btnSubmitDistribusi">
                            <i class="fas fa-check-circle mr-1"></i> Simpan Bukti Salur
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Preview Gambar (TTD / Bukti) -->
<div class="modal fade" id="modalPreviewImage" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header py-2 bg-dark text-white">
                <h6 class="modal-title fw-bold mb-0" id="previewImageTitle">Pratinjau Gambar</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center bg-light p-3">
                <img id="previewImageEl" src="" class="img-fluid rounded border bg-white" style="max-height: 70vh;" alt="Preview">
            </div>
            <div class="modal-footer py-2">
                <a id="previewImageOpenTab" href="#" target="_blank" class="btn btn-sm btn-primary rounded-pill px-3"><i class="fas fa-external-link-alt mr-1"></i> Buka Ukuran Penuh</a>
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>

<!-- ======================================================= -->
<!-- SCRIPTS: SIGNATURE PAD & LOGIKA INTERAKTIF              -->
<!-- ======================================================= -->
<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js"></script>

<script>
$(document).ready(function() {
    const BASE_URL  = "<?= base_url('tanda-terima-honor'); ?>";
    const CSRF_NAME = "<?= $csrfName; ?>";
    const CSRF_HASH = "<?= $csrfHash; ?>";
    const IS_ADMIN  = <?= $isAdmin ? 'true' : 'false'; ?>;
    const BULAN_MAP = <?= json_encode($bulan_labels); ?>;
    const BULAN_KEYS = Object.keys(BULAN_MAP);

    let initialMyHonor = <?= json_encode(['items' => $my_honor_items ?? [], 'last_profile' => $last_profile ?? null]); ?>;
    let signaturePads = {};

    function formatRupiah(num) {
        return 'Rp ' + Number(num || 0).toLocaleString('id-ID');
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function csrfObj(extra) {
        const o = extra ? Object.assign({}, extra) : {};
        o[CSRF_NAME] = CSRF_HASH;
        return o;
    }

    // =================================================================
    // BAGIAN A: RENDER FORM & KARTU "TANDA TERIMA SAYA" (ROLE <= 4)
    // =================================================================
    function initSignaturePadFor(periodeId) {
        const canvas = document.getElementById('sig-canvas-' + periodeId);
        if (!canvas) return;

        function resizeCanvas() {
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            const rect = canvas.getBoundingClientRect();
            if (rect.width === 0) return;
            canvas.width = rect.width * ratio;
            canvas.height = rect.height * ratio;
            const ctx = canvas.getContext('2d');
            ctx.scale(ratio, ratio);
            if (signaturePads[periodeId]) {
                signaturePads[periodeId].clear();
            }
        }

        const pad = new SignaturePad(canvas, {
            backgroundColor: 'rgba(255, 255, 255, 0)',
            penColor: '#111827',
            minWidth: 1.2,
            maxWidth: 2.8,
        });
        signaturePads[periodeId] = pad;
        setTimeout(resizeCanvas, 80);
    }

    function renderMyHonorView(payload) {
        const container = $('#myHonorContainer');
        if (!container.length) return;

        const items = (payload && payload.items) ? payload.items : [];
        const lastProf = (payload && payload.last_profile) ? payload.last_profile : null;

        if (!items.length) {
            container.html(`
                <div class="card shadow-sm border rounded-3 text-center py-5">
                    <div class="card-body">
                        <i class="fas fa-user-clock fa-3x text-muted mb-3"></i>
                        <h5 class="fw-bold text-dark">Belum Ada Daftar Honor Aktif</h5>
                        <p class="text-muted small mb-0">Akun Anda saat ini belum terdaftar sebagai penerima honor pada periode yang dibuka. Silakan hubungi Admin/Kaur Keuangan jika ada kekeliruan.</p>
                    </div>
                </div>
            `);
            return;
        }

        let html = '';
        items.forEach(function(entry) {
            const pr = entry.periode;
            const p  = entry.penerima;
            const rincian = entry.rincian_komponen || [];
            const total = entry.total_diterima || 0;
            const isOpen = (pr.status === 'dibuka');
            const isSigned = (p.status_ttd === 1);
            const isDistributed = (p.status_distribusi === 1);

            // Tabel rincian komponen
            let rowsKomp = '';
            rincian.forEach(function(rk, idx) {
                const bulanText = (rk.bulan_aktif && rk.bulan_aktif.length)
                    ? rk.bulan_aktif.map(b => `<span class="badge bg-light text-dark border me-1 mb-1">${escapeHtml(b.bulan)}: ${formatRupiah(b.nilai)}</span>`).join('')
                    : '<span class="text-muted small">- Belum ada rincian nominal -</span>';
                rowsKomp += `
                    <tr>
                        <td class="text-center fw-bold">${idx + 1}</td>
                        <td>
                            <div class="fw-bold text-dark">${escapeHtml(rk.nama_komponen)}</div>
                            <div class="mt-1">${bulanText}</div>
                        </td>
                        <td class="text-end fw-bold text-success text-nowrap">${formatRupiah(rk.subtotal)}</td>
                    </tr>
                `;
            });

            // Status Badge header
            let statusBadge = '';
            if (isDistributed) {
                statusBadge = '<span class="badge bg-success rounded-pill px-3 py-2"><i class="fas fa-check-double mr-1"></i> Sudah Disalurkan</span>';
            } else if (isSigned) {
                statusBadge = '<span class="badge bg-info text-white rounded-pill px-3 py-2"><i class="fas fa-signature mr-1"></i> Sudah TTD (Menunggu Salur)</span>';
            } else if (isOpen) {
                statusBadge = '<span class="badge bg-warning text-dark rounded-pill px-3 py-2"><i class="fas fa-pen-nib mr-1"></i> Menunggu Tanda Tangan</span>';
            } else {
                statusBadge = '<span class="badge bg-secondary rounded-pill px-3 py-2"><i class="fas fa-lock mr-1"></i> Periode Ditutup</span>';
            }

            // Default nilai prefill (prioritas data tersimpan baris ini, lalu profil terakhir)
            const defMetode = p.metode_pembayaran || (lastProf ? lastProf.metode_pembayaran : 'Transfer Bank');
            const defBank   = p.nama_bank || (lastProf ? lastProf.nama_bank : '');
            const defNoRek  = p.no_rekening || (lastProf ? lastProf.no_rekening : '');
            const defAN     = p.atas_nama || (lastProf ? lastProf.atas_nama : p.nama_petugas);
            const hideRek   = (defMetode === 'Tunai / Cash');

            let bodyContent = '';
            if (isSigned) {
                let metodeDetail = '';
                if (p.metode_pembayaran === 'Tunai / Cash') {
                    metodeDetail = `<div class="alert alert-light border py-2 small mb-2"><i class="fas fa-money-bill-wave text-success mr-1"></i> Penerimaan melalui <b>Tunai / Cash</b> (serah terima didokumentasikan oleh Admin/Bendahara).</div>`;
                } else {
                    metodeDetail = `
                        <div class="small mb-2">
                            <div><b>Metode:</b> ${escapeHtml(p.metode_pembayaran || '-')}</div>
                            <div><b>Bank / E-Wallet:</b> ${escapeHtml(p.nama_bank || '-')}</div>
                            <div><b>No. Rekening / HP:</b> <span class="font-monospace fw-bold">${escapeHtml(p.no_rekening || '-')}</span>${p.no_rekening ? ` <button type="button" class="btn btn-outline-secondary btn-xs py-0 px-1 ms-1 btn-copy-rek" data-value="${escapeHtml(p.no_rekening)}" title="Salin No. Rekening / E-Wallet"><i class="fas fa-copy"></i></button>` : ''}</div>
                            <div><b>Atas Nama:</b> ${escapeHtml(p.atas_nama || '-')}</div>
                        </div>
                    `;
                }

                let distBox = '';
                if (isDistributed) {
                    const buktiBtn = p.bukti_url
                        ? `<a href="${p.bukti_url}" target="_blank" class="btn btn-sm btn-success rounded-pill px-3 mt-2"><i class="fas fa-file-image mr-1"></i> Lihat Bukti Penyaluran</a>`
                        : '';
                    distBox = `
                        <div class="alert alert-success mb-0">
                            <div class="fw-bold"><i class="fas fa-check-double mr-1"></i> Honor Sudah Disalurkan</div>
                            <div class="small mt-1">Waktu: ${escapeHtml(p.waktu_distribusi || '-')}</div>
                            ${p.catatan_distribusi ? `<div class="small">Catatan: ${escapeHtml(p.catatan_distribusi)}</div>` : ''}
                            ${buktiBtn}
                        </div>
                    `;
                } else {
                    distBox = `
                        <div class="alert alert-warning text-dark mb-0 small">
                            <i class="fas fa-hourglass-half mr-1"></i> <b>Menunggu Penyaluran Dana</b> oleh Kaur Keuangan / Admin Desa. Bukti transfer atau foto serah terima tunai akan tampil di sini setelah dana disalurkan.
                        </div>
                    `;
                }

                bodyContent = `
                    <div class="row g-3 align-items-center mt-2">
                        <div class="col-md-7">
                            <div class="p-3 bg-light rounded-3 border">
                                <h6 class="fw-bold text-dark mb-2"><i class="fas fa-check-circle text-success mr-1"></i> Data Penerimaan Terkunci</h6>
                                ${metodeDetail}
                                <div class="small text-muted">Waktu TTD: ${escapeHtml(p.waktu_submit || '-')}</div>
                            </div>
                        </div>
                        <div class="col-md-5 text-center">
                            <div class="p-3 bg-white rounded-3 border">
                                <span class="small fw-bold text-muted d-block mb-1">Tanda Tangan Tersimpan</span>
                                ${p.ttd_url ? `<img src="${p.ttd_url}" alt="TTD" class="img-fluid border rounded p-1" style="max-height:110px;background:#fff;">` : '<span class="text-muted">-</span>'}
                            </div>
                        </div>
                        <div class="col-12">${distBox}</div>
                    </div>
                `;
            } else if (!isOpen) {
                bodyContent = `
                    <div class="alert alert-secondary mb-0 mt-2">
                        <i class="fas fa-lock mr-1"></i> Pengisian tanda terima pada periode ini sedang ditutup.
                    </div>
                `;
            } else {
                bodyContent = `
                    <form class="form-submit-ttd mt-3" data-periode-id="${pr.id}">
                        <h6 class="fw-bold text-dark mb-2"><i class="fas fa-wallet text-primary mr-1"></i> 1. Pilih Metode Penerimaan</h6>
                        <div class="row g-2 mb-3">
                            <div class="col-4">
                                <input type="radio" class="btn-check metode-option-input" name="metode_${pr.id}" id="metode_tf_${pr.id}" value="Transfer Bank" ${defMetode === 'Transfer Bank' ? 'checked' : ''}>
                                <label class="metode-option-card d-block text-center" for="metode_tf_${pr.id}">
                                    <i class="fas fa-university text-primary fs-5 d-block mb-1"></i>
                                    <span class="small fw-bold d-block">Transfer Bank</span>
                                </label>
                            </div>
                            <div class="col-4">
                                <input type="radio" class="btn-check metode-option-input" name="metode_${pr.id}" id="metode_ew_${pr.id}" value="E-Wallet" ${defMetode === 'E-Wallet' ? 'checked' : ''}>
                                <label class="metode-option-card d-block text-center" for="metode_ew_${pr.id}">
                                    <i class="fas fa-mobile-alt text-info fs-5 d-block mb-1"></i>
                                    <span class="small fw-bold d-block">E-Wallet</span>
                                </label>
                            </div>
                            <div class="col-4">
                                <input type="radio" class="btn-check metode-option-input" name="metode_${pr.id}" id="metode_tn_${pr.id}" value="Tunai / Cash" ${defMetode === 'Tunai / Cash' ? 'checked' : ''}>
                                <label class="metode-option-card d-block text-center" for="metode_tn_${pr.id}">
                                    <i class="fas fa-money-bill-wave text-success fs-5 d-block mb-1"></i>
                                    <span class="small fw-bold d-block">Tunai / Cash</span>
                                </label>
                            </div>
                        </div>

                        <div id="box-rekening-${pr.id}" style="${hideRek ? 'display:none;' : ''}">
                            <div class="row g-2 mb-3">
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Nama Bank / E-Wallet <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm" id="bank_${pr.id}" value="${escapeHtml(defBank)}" placeholder="BRI, BCA, BJB, Dana, Seabank">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Nomor Rekening / HP <span class="text-danger">*</span></label>
                                    <input type="text" inputmode="numeric" class="form-control form-control-sm" id="norek_${pr.id}" value="${escapeHtml(defNoRek)}" placeholder="08xxxx / No. Rekening">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Atas Nama Pemilik <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm" id="an_${pr.id}" value="${escapeHtml(defAN)}" placeholder="Sesuai buku tabungan / e-wallet">
                                </div>
                            </div>
                        </div>

                        <div id="box-tunai-info-${pr.id}" class="alert alert-light border small mb-3" style="${hideRek ? '' : 'display:none;'}">
                            <i class="fas fa-info-circle text-success mr-1"></i> Anda memilih penerimaan <b>Tunai / Cash</b>. Nomor rekening tidak wajib diisi. Dana akan diserahkan secara langsung dengan dokumentasi bukti serah terima oleh Admin/Kaur Keuangan.
                        </div>

                        <h6 class="fw-bold text-dark mb-2"><i class="fas fa-signature text-primary mr-1"></i> 2. Bubuhkan Tanda Tangan Digital</h6>
                        <div class="ttd-canvas-wrap mb-2">
                            <canvas id="sig-canvas-${pr.id}" class="ttd-canvas"></canvas>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <small class="text-muted"><i class="fas fa-hand-pointer mr-1"></i> Goreskan tanda tangan di dalam kotak biru</small>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 btn-clear-pad" data-periode-id="${pr.id}">
                                <i class="fas fa-eraser mr-1"></i> Kosongkan
                            </button>
                        </div>

                        <button type="submit" class="btn btn-success w-100 rounded-pill py-2 fw-bold shadow-sm">
                            <i class="fas fa-paper-plane mr-1"></i> Kirim Data & Tanda Tangan
                        </button>
                    </form>
                `;
            }

            html += `
                <div class="card shadow-sm border mb-4 rounded-3">
                    <div class="card-header bg-white py-3 border-bottom">
                        <div class="d-flex flex-wrap justify-content-between align-items-center w-100" style="gap: 8px;">
                            <div>
                                <h6 class="m-0 fw-bold text-dark">${escapeHtml(pr.nama_periode)} <span class="badge bg-light text-muted border ms-1">TA ${pr.tahun_anggaran}</span></h6>
                                <small class="text-muted">No. Urut SPJ: <b>#${p.no_urut}</b> &bull; ${escapeHtml(p.nama_petugas)} (${escapeHtml(p.jabatan)}${entry.is_multi_peran ? ' - Multi-Peran' : ''})</small>
                            </div>
                            ${statusBadge}
                        </div>
                    </div>
                    <div class="card-body p-3 p-md-4">
                        <div class="table-responsive mb-2">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="text-center" style="width:45px;">No</th>
                                        <th>Komponen Operasional / Honor</th>
                                        <th class="text-end" style="width:150px;">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>${rowsKomp}</tbody>
                                <tfoot>
                                    <tr class="table-success">
                                        <th colspan="2" class="text-end">TOTAL DITERIMA</th>
                                        <th class="text-end fs-6 text-success text-nowrap">${formatRupiah(total)}${total > 0 ? ` <button type="button" class="btn btn-outline-success btn-xs py-0 px-1 ms-1 btn-copy-nominal" data-value="${Number(total || 0)}" title="Salin Nominal (Angka Bersih)"><i class="fas fa-copy"></i></button>` : ''}</th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        ${bodyContent}
                    </div>
                </div>
            `;
        });

        container.html(html);

        // Inisialisasi setiap signature pad yang belum TTD & periode buka
        items.forEach(function(entry) {
            if (entry.penerima.status_ttd === 0 && entry.periode.status === 'dibuka') {
                initSignaturePadFor(entry.periode.id);
            }
        });
    }

    // Event radio metode pembayaran
    $(document).on('change', '.metode-option-input', function() {
        const name = $(this).attr('name');
        const pid = name.replace('metode_', '');
        const val = $(this).val();
        if (val === 'Tunai / Cash') {
            $('#box-rekening-' + pid).slideUp(150);
            $('#box-tunai-info-' + pid).slideDown(150);
        } else {
            $('#box-rekening-' + pid).slideDown(150);
            $('#box-tunai-info-' + pid).slideUp(150);
        }
    });

    // Clear signature pad
    $(document).on('click', '.btn-clear-pad', function() {
        const pid = $(this).data('periode-id');
        if (signaturePads[pid]) signaturePads[pid].clear();
    });

    // Submit form TTD petugas
    $(document).on('submit', '.form-submit-ttd', function(e) {
        e.preventDefault();
        const pid = $(this).data('periode-id');
        const pad = signaturePads[pid];
        const metode = $(`input[name="metode_${pid}"]:checked`).val();

        if (!metode) {
            Swal.fire('Perhatian', 'Pilih metode penerimaan terlebih dahulu.', 'warning');
            return;
        }
        const namaBank = ($('#bank_' + pid).val() || '').trim();
        const noRek = ($('#norek_' + pid).val() || '').trim();
        const atasNama = ($('#an_' + pid).val() || '').trim();

        if (metode !== 'Tunai / Cash' && (!namaBank || !noRek || !atasNama)) {
            Swal.fire('Data Belum Lengkap', 'Nama Bank/E-Wallet, No. Rekening/HP, dan Atas Nama wajib diisi untuk metode ' + metode + '.', 'warning');
            return;
        }
        if (!pad || pad.isEmpty()) {
            Swal.fire('Tanda Tangan Kosong', 'Silakan bubuhkan tanda tangan Anda terlebih dahulu.', 'warning');
            return;
        }

        const sigData = pad.toDataURL('image/png');

        Swal.fire({
            title: 'Kirim Data & Tanda Tangan?',
            text: 'Setelah dikirim, data akan terkunci dan menunggu penyaluran dari Bendahara/Admin.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Kirim Sekarang',
            cancelButtonText: 'Periksa Lagi',
            confirmButtonColor: '#198754',
        }).then(result => {
            if (!result.isConfirmed) return;

            Swal.fire({ title: 'Menyimpan...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

            $.post(BASE_URL + '/submit-ttd', csrfObj({
                periode_id: pid,
                metode_pembayaran: metode,
                nama_bank: namaBank,
                no_rekening: noRek,
                atas_nama: atasNama,
                signature: sigData,
            }), function(res) {
                if (res.status) {
                    Swal.fire('Berhasil!', res.message, 'success');
                    $.getJSON(BASE_URL + '/my-data', function(r2) {
                        if (r2.status) {
                            initialMyHonor = r2.data;
                            renderMyHonorView(r2.data);
                        }
                    });
                    if (IS_ADMIN) loadAdminMonitoring();
                } else {
                    Swal.fire('Gagal', res.message || 'Terjadi kesalahan.', 'error');
                }
            }, 'json').fail(function() {
                Swal.fire('Error', 'Gagal terhubung ke server.', 'error');
            });
        });
    });

    // Re-init canvas size saat admin berpindah ke Tab "Tanda Terima Saya"
    $('#tab-saya-btn').on('shown.bs.tab', function() {
        renderMyHonorView(initialMyHonor);
    });

    // Render awal untuk non-admin
    if (!IS_ADMIN) {
        renderMyHonorView(initialMyHonor);
        return;
    }

    // =================================================================
    // BAGIAN B: LOGIKA PANEL ADMIN & MONITORING SPJ
    // =================================================================
    let currentPeriode = null;
    let currentKomponens = [];
    let currentItems = [];
    let dtMonitoring = null;
    let eligibleUsersCache = [];

    function updatePeriodeButtons() {
        const pid = $('#selectPeriode').val();
        if (!pid) {
            $('.admin-need-periode').hide();
            $('#badgeStatusPeriode').hide();
            $('#emptyStatePeriode').show();
            $('#adminPeriodeContent').hide();
            return;
        }
        $('.admin-need-periode').show();
        $('#emptyStatePeriode').hide();
        $('#adminPeriodeContent').show();
        $('#btnExportExcel').attr('href', BASE_URL + '/export-excel/' + pid);
        $('#btnCetakSpj').attr('href', BASE_URL + '/cetak-spj/' + pid);
    }

    function loadAdminMonitoring() {
        const pid = $('#selectPeriode').val();
        updatePeriodeButtons();
        if (!pid) return;

        $.getJSON(BASE_URL + '/penerima/list/' + pid, function(res) {
            if (!res.status) return;
            currentPeriode = res.periode;
            currentKomponens = res.komponens || [];
            currentItems = res.items || [];
            const kpi = res.kpi || {};

            // Status Badge
            const st = (currentPeriode.status || 'draft').toLowerCase();
            const stCls = st === 'dibuka' ? 'bg-success' : (st === 'ditutup' ? 'bg-danger' : 'bg-warning text-dark');
            $('#badgeStatusPeriode').attr('class', 'badge px-3 py-2 rounded-pill text-uppercase ' + stCls).text(st).show();
            $('#selectPeriode option:selected').data('status', st).text(`${currentPeriode.nama_periode} (TA ${currentPeriode.tahun_anggaran}) - ${st.toUpperCase()}`);

            // KPI
            $('#kpiTotalPenerima').text(kpi.total_penerima || 0);
            $('#kpiTotalTtd').text(kpi.total_ttd || 0);
            $('#kpiPersenTtd').text(`(${kpi.persen_ttd || 0}%)`);
            $('#kpiTotalDistribusi').text(kpi.total_distribusi || 0);
            $('#kpiPersenDistribusi').text(`(${kpi.persen_distribusi || 0}%)`);
            $('#kpiTransferEwallet').text(kpi.total_transfer_ewallet || 0);
            $('#kpiTunai').text(kpi.total_tunai || 0);
            $('#kpiTotalAnggaran').text(formatRupiah(kpi.total_anggaran || 0));

            // Pills Komponen
            let pillsHtml = '';
            currentKomponens.forEach(function(k, idx) {
                pillsHtml += `
                    <span class="komp-pill">
                        <span>${idx + 1}. ${escapeHtml(k.nama_komponen)}</span>
                        <button type="button" class="btn btn-link btn-xs text-primary p-0 btn-edit-komponen" data-id="${k.id}" data-nama="${escapeHtml(k.nama_komponen)}" data-urutan="${k.urutan}" title="Ubah nama"><i class="fas fa-edit"></i></button>
                        <button type="button" class="btn btn-link btn-xs text-danger p-0 btn-delete-komponen" data-id="${k.id}" data-nama="${escapeHtml(k.nama_komponen)}" title="Hapus"><i class="fas fa-times"></i></button>
                    </span>
                `;
            });
            $('#containerKomponenPills').html(pillsHtml || '<span class="text-muted small">Belum ada komponen</span>');

            // Tabel Monitoring
            if (dtMonitoring) {
                dtMonitoring.destroy();
                dtMonitoring = null;
            }

            let tbody = '';
            currentItems.forEach(function(it) {
                // Rincian komponen ringkas
                const rawTotal = Number(it.total_nominal || 0);
                const copyBtnNom = rawTotal > 0
                    ? `<button type="button" class="btn btn-outline-success btn-xs py-0 px-1 ms-1 btn-copy-nominal" data-value="${rawTotal}" title="Salin Nominal (Angka Bersih)"><i class="fas fa-copy"></i></button>`
                    : '';
                let rincianHtml = it.komponen_nominal.map(k =>
                    `<div class="small text-muted d-flex justify-content-between" style="gap:8px;"><span>${escapeHtml(k.nama_komponen)}:</span><b class="text-dark text-nowrap">${formatRupiah(k.subtotal)}</b></div>`
                ).join('');
                rincianHtml += `<div class="border-top mt-1 pt-1 d-flex justify-content-between align-items-center"><span class="small fw-bold">TOTAL:</span><span class="d-inline-flex align-items-center"><b class="text-success text-nowrap">${formatRupiah(rawTotal)}</b>${copyBtnNom}</span></div>`;

                // Status & Preview TTD
                let ttdHtml = '';
                if (it.status_ttd === 1) {
                    const imgTag = it.ttd_url
                        ? `<img src="${it.ttd_url}" class="ttd-preview-thumb d-block mx-auto mb-1 btn-preview-img" data-url="${it.ttd_url}" data-title="TTD: ${escapeHtml(it.nama_petugas)}" alt="TTD">`
                        : '';
                    ttdHtml = `${imgTag}<span class="badge bg-success"><i class="fas fa-check mr-1"></i> Sudah TTD</span><div class="text-muted" style="font-size:0.68rem;">${escapeHtml(it.waktu_submit || '')}</div>`;
                } else {
                    ttdHtml = `<span class="badge bg-warning text-dark"><i class="fas fa-clock mr-1"></i> Belum TTD</span>`;
                }

                // Metode & Rekening
                let rekHtml = '<span class="text-muted small">-</span>';
                if (it.metode_pembayaran) {
                    if (it.metode_pembayaran === 'Tunai / Cash') {
                        rekHtml = `<span class="badge bg-success mb-1"><i class="fas fa-money-bill-wave mr-1"></i> Tunai / Cash</span><div class="small text-muted">Penyerahan langsung</div>`;
                    } else {
                        const mBadge = it.metode_pembayaran === 'E-Wallet' ? 'bg-info text-white' : 'bg-primary';
                        const copyBtnRek = it.no_rekening
                            ? `<button type="button" class="btn btn-outline-secondary btn-xs py-0 px-1 ms-1 btn-copy-rek" data-value="${escapeHtml(it.no_rekening)}" title="Salin No. Rekening / E-Wallet"><i class="fas fa-copy"></i></button>`
                            : '';
                        rekHtml = `<span class="badge ${mBadge} mb-1">${escapeHtml(it.metode_pembayaran)}</span>
                            <div class="small d-flex align-items-center flex-wrap" style="gap:2px;"><b>${escapeHtml(it.nama_bank || '-')}</b> &bull; <span class="font-monospace">${escapeHtml(it.no_rekening || '-')}</span>${copyBtnRek}</div>
                            <div class="small text-muted">a.n. ${escapeHtml(it.atas_nama || '-')}</div>`;
                    }
                }

                // Status & Bukti Distribusi
                let distHtml = '';
                if (it.status_distribusi === 1) {
                    const viewBtn = it.bukti_url
                        ? (it.bukti_ext === 'pdf'
                            ? `<a href="${it.bukti_url}" target="_blank" class="btn btn-xs btn-outline-danger rounded-pill px-2 mt-1"><i class="fas fa-file-pdf mr-1"></i> Lihat PDF</a>`
                            : `<button type="button" class="btn btn-xs btn-outline-success rounded-pill px-2 mt-1 btn-preview-img" data-url="${it.bukti_url}" data-title="Bukti Salur: ${escapeHtml(it.nama_petugas)}"><i class="fas fa-image mr-1"></i> Lihat Bukti</button>`)
                        : '';
                    distHtml = `<span class="badge bg-success"><i class="fas fa-check-double mr-1"></i> Disalurkan</span><div class="text-muted" style="font-size:0.68rem;">${escapeHtml(it.waktu_distribusi || '')}</div>${viewBtn}`;
                } else if (it.status_ttd === 1) {
                    distHtml = `<span class="badge bg-secondary">Menunggu Bukti</span>`;
                } else {
                    distHtml = `<span class="text-muted small">-</span>`;
                }

                // Link badge user
                const linkBadge = it.is_linked_user
                    ? `<span class="badge bg-light text-success border" style="font-size:0.65rem;" title="Terhubung ke akun SINDEN"><i class="fas fa-link"></i> Akun Aktif</span>`
                    : `<span class="badge bg-light text-danger border" style="font-size:0.65rem;" title="Belum terhubung ke akun SINDEN"><i class="fas fa-unlink"></i> Belum Tertaut</span>`;

                // Tombol Aksi
                const btnNom = `<button type="button" class="btn btn-xs btn-outline-info rounded-pill px-2 btn-open-nominal" data-id="${it.id}" title="Edit Nominal 12 Bulan"><i class="fas fa-edit mr-1"></i> Nominal</button>`;
                const btnDist = (it.status_ttd === 1)
                    ? `<button type="button" class="btn btn-xs ${it.status_distribusi === 1 ? 'btn-outline-success' : 'btn-success'} rounded-pill px-2 btn-open-distribusi" data-id="${it.id}" title="${it.status_distribusi === 1 ? 'Lihat / Ganti Bukti Salur' : 'Upload Bukti Penyaluran'}"><i class="fas fa-upload mr-1"></i> ${it.status_distribusi === 1 ? 'Bukti' : 'Salurkan'}</button>`
                    : '';
                const btnRollback = (it.status_ttd === 1 && it.status_distribusi === 0)
                    ? `<button type="button" class="btn btn-xs btn-outline-danger rounded-pill px-2 btn-rollback-ttd" data-id="${it.id}" data-nama="${escapeHtml(it.nama_petugas)}" title="Reset Tanda Tangan"><i class="fas fa-undo"></i></button>`
                    : '';

                tbody += `
                    <tr>
                        <td class="text-center fw-bold">${it.no_urut}</td>
                        <td>
                            <div class="fw-bold text-dark">${escapeHtml(it.nama_petugas)}</div>
                            <div class="small text-muted">${escapeHtml(it.jabatan)}</div>
                            <div class="small fw-bold text-success d-sm-none mt-1 d-flex align-items-center flex-wrap">
                                <span>${formatRupiah(rawTotal)}</span>${copyBtnNom}
                            </div>
                            <div class="mt-1">${linkBadge}</div>
                        </td>
                        <td>${rincianHtml}</td>
                        <td class="text-center">${ttdHtml}</td>
                        <td>${rekHtml}</td>
                        <td class="text-center">${distHtml}</td>
                        <td class="text-center">
                            <div class="d-flex flex-wrap justify-content-center" style="gap:4px;">
                                ${btnNom} ${btnDist} ${btnRollback}
                            </div>
                        </td>
                    </tr>
                `;
            });

            $('#tableMonitoringHonor tbody').html(tbody);
            dtMonitoring = $('#tableMonitoringHonor').DataTable({
                responsive: true,
                autoWidth: false,
                pageLength: 25,
                order: [[0, 'asc']],
                columnDefs: [
                    { responsivePriority: 1, targets: 1 }, // Nama Petugas & Jabatan
                    { responsivePriority: 2, targets: 6, orderable: false }, // Aksi
                    { responsivePriority: 3, targets: 0 }, // No
                    { responsivePriority: 4, targets: 2 }, // Rincian & Total Honor (tampil di HP landscape >= 576px)
                    { responsivePriority: 5, targets: 3 }, // Status & Preview TTD
                    { responsivePriority: 6, targets: 5 }, // Distribusi & Bukti
                    { responsivePriority: 7, targets: 4 }  // Metode & Rekening
                ],
                language: {
                    search: 'Cari Petugas:',
                    lengthMenu: 'Tampilkan _MENU_ data',
                    info: 'Menampilkan _START_ s/d _END_ dari _TOTAL_ penerima',
                    infoEmpty: 'Belum ada penerima berhak dipilih',
                    zeroRecords: 'Tidak ada data yang cocok',
                    paginate: { first: 'Awal', last: 'Akhir', next: '»', previous: '«' }
                }
            });
        });
    }

    $('#selectPeriode').on('change', loadAdminMonitoring);

    // Tombol Salin Nominal (Angka bersih siap tempel di m-banking / e-wallet)
    $(document).on('click', '.btn-copy-nominal', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const raw = String($(this).attr('data-value') || '').replace(/[^\d]/g, '');
        if (!raw) return;

        const showToast = () => {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Nominal disalin!',
                text: `${formatRupiah(raw)} (${raw})`,
                timer: 1500,
                showConfirmButton: false
            });
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(raw).then(showToast).catch(() => {
                fallbackCopyText(raw, showToast);
            });
        } else {
            fallbackCopyText(raw, showToast);
        }
    });

    // Tombol Salin No. Rekening / E-Wallet (dengan fallback kompatibel mobile)
    $(document).on('click', '.btn-copy-rek', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const val = String($(this).attr('data-value') || '').trim();
        if (!val || val === '-') return;

        const showToast = () => {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'No. Rekening / E-Wallet disalin!',
                text: val,
                timer: 1500,
                showConfirmButton: false
            });
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(val).then(showToast).catch(() => {
                fallbackCopyText(val, showToast);
            });
        } else {
            fallbackCopyText(val, showToast);
        }
    });

    function fallbackCopyText(text, onSuccess) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.top = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
            if (typeof onSuccess === 'function') onSuccess();
        } finally {
            document.body.removeChild(ta);
        }
    }

    // Preview Gambar Modal
    $(document).on('click', '.btn-preview-img', function() {
        const url = $(this).data('url');
        const title = $(this).data('title') || 'Pratinjau Gambar';
        $('#previewImageTitle').text(title);
        $('#previewImageEl').attr('src', url);
        $('#previewImageOpenTab').attr('href', url);
        $('#modalPreviewImage').modal('show');
    });

    // CRUD Periode
    $('#btnTambahPeriode').on('click', function() {
        $('#formPeriode')[0].reset();
        $('#periode_id').val('');
        $('#modalPeriodeTitle').html('<i class="fas fa-calendar-plus mr-2"></i> Buat Periode Honor Baru');
        $('#modalPeriode').modal('show');
    });

    $('#btnEditPeriode').on('click', function() {
        if (!currentPeriode) return;
        $('#periode_id').val(currentPeriode.id);
        $('#periode_nama').val(currentPeriode.nama_periode);
        $('#periode_tahun').val(currentPeriode.tahun_anggaran);
        $('#periode_status').val(currentPeriode.status);
        $('#periode_judul').val(currentPeriode.judul_form);
        $('#periode_bidang').val(currentPeriode.bidang);
        $('#periode_sub_bidang').val(currentPeriode.sub_bidang);
        $('#periode_kegiatan').val(currentPeriode.kegiatan);
        $('#periode_waktu').val(currentPeriode.waktu_pelaksanaan);
        $('#periode_tgl_cetak').val(currentPeriode.tempat_tanggal_cetak);
        $('#periode_output').val(currentPeriode.output_keluaran);
        $('#periode_kades_jab').val(currentPeriode.ttd_kades_jabatan);
        $('#periode_kades_nama').val(currentPeriode.ttd_kades_nama);
        $('#periode_ppkd_jab').val(currentPeriode.ttd_ppkd_jabatan);
        $('#periode_ppkd_nama').val(currentPeriode.ttd_ppkd_nama);
        $('#periode_kaur_jab').val(currentPeriode.ttd_kaur_jabatan);
        $('#periode_kaur_nama').val(currentPeriode.ttd_kaur_nama);
        $('#periode_pelaksana_jab').val(currentPeriode.ttd_pelaksana_jabatan);
        $('#periode_pelaksana_nama').val(currentPeriode.ttd_pelaksana_nama);
        $('#modalPeriodeTitle').html('<i class="fas fa-cog mr-2"></i> Edit Periode Honor');
        $('#modalPeriode').modal('show');
    });

    $('#formPeriode').on('submit', function(e) {
        e.preventDefault();
        const data = $(this).serialize() + '&' + CSRF_NAME + '=' + encodeURIComponent(CSRF_HASH);
        $.post(BASE_URL + '/periode/save', data, function(res) {
            if (res.status) {
                $('#modalPeriode').modal('hide');
                Swal.fire('Berhasil', res.message, 'success').then(() => {
                    window.location.reload();
                });
            } else {
                Swal.fire('Gagal', res.message, 'error');
            }
        }, 'json');
    });

    $('.btn-set-status').on('click', function(e) {
        e.preventDefault();
        const pid = $('#selectPeriode').val();
        const st = $(this).data('status');
        $.post(BASE_URL + '/periode/status', csrfObj({ id: pid, status: st }), function(res) {
            if (res.status) {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: res.message, timer: 2000, showConfirmButton: false });
                loadAdminMonitoring();
            } else {
                Swal.fire('Gagal', res.message, 'error');
            }
        }, 'json');
    });

    $('#btnHapusPeriode').on('click', function(e) {
        e.preventDefault();
        const pid = $('#selectPeriode').val();
        if (!pid) return;
        Swal.fire({
            title: 'Hapus Periode Ini?',
            text: 'Seluruh data komponen, penerima, nominal, file TTD, dan bukti penyaluran akan dihapus permanen!',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Ya, Hapus Permanen',
            cancelButtonText: 'Batal'
        }).then(r => {
            if (!r.isConfirmed) return;
            $.post(BASE_URL + '/periode/delete', csrfObj({ id: pid }), function(res) {
                if (res.status) {
                    Swal.fire('Terhapus', res.message, 'success').then(() => window.location.reload());
                } else {
                    Swal.fire('Gagal', res.message, 'error');
                }
            }, 'json');
        });
    });

    // CRUD Komponen
    $('#btnTambahKomponen').on('click', function() {
        const pid = $('#selectPeriode').val();
        Swal.fire({
            title: 'Tambah Komponen Honor',
            input: 'text',
            inputPlaceholder: 'Contoh: Insentif Pendampingan DTSEN',
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal'
        }).then(r => {
            if (!r.isConfirmed || !r.value.trim()) return;
            $.post(BASE_URL + '/komponen/save', csrfObj({ periode_id: pid, nama_komponen: r.value.trim() }), function(res) {
                if (res.status) {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: res.message, timer: 1800, showConfirmButton: false });
                    loadAdminMonitoring();
                } else {
                    Swal.fire('Gagal', res.message, 'error');
                }
            }, 'json');
        });
    });

    $(document).on('click', '.btn-edit-komponen', function() {
        const pid = $('#selectPeriode').val();
        const id = $(this).data('id');
        const oldName = $(this).data('nama');
        const urutan = $(this).data('urutan');
        Swal.fire({
            title: 'Ubah Nama Komponen',
            input: 'text',
            inputValue: oldName,
            showCancelButton: true,
            confirmButtonText: 'Simpan',
        }).then(r => {
            if (!r.isConfirmed || !r.value.trim()) return;
            $.post(BASE_URL + '/komponen/save', csrfObj({ id: id, periode_id: pid, nama_komponen: r.value.trim(), urutan: urutan }), function(res) {
                if (res.status) loadAdminMonitoring();
                else Swal.fire('Gagal', res.message, 'error');
            }, 'json');
        });
    });

    $(document).on('click', '.btn-delete-komponen', function() {
        const pid = $('#selectPeriode').val();
        const id = $(this).data('id');
        const nama = $(this).data('nama');
        Swal.fire({
            title: 'Hapus Komponen?',
            text: `Komponen "${nama}" beserta seluruh nominalnya akan dihapus.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Hapus'
        }).then(r => {
            if (!r.isConfirmed) return;
            $.post(BASE_URL + '/komponen/delete', csrfObj({ id: id, periode_id: pid }), function(res) {
                if (res.status) loadAdminMonitoring();
                else Swal.fire('Gagal', res.message, 'error');
            }, 'json');
        });
    });

    // Atur Penerima Berhak (User SINDEN)
    function updateEligibleCount() {
        const cnt = $('.cb-eligible-user:checked').length;
        $('#lblCountSelectedUsers').text(cnt + ' petugas dipilih');
    }

    function renderEligibleUsersTable() {
        const q = ($('#searchEligibleUser').val() || '').trim().toLowerCase();
        const includeRole3 = $('#toggleIncludeRole3').is(':checked');

        let html = '';
        eligibleUsersCache.forEach(function(u, idx) {
            if (!includeRole3 && u.role_id === 3) return;
            const hay = `${u.fullname} ${u.nik} ${u.email}`.toLowerCase();
            if (q && hay.indexOf(q) === -1) return;

            const roleBadge = u.role_id === 4
                ? '<span class="badge bg-info text-white">Pentri (4)</span>'
                : '<span class="badge bg-secondary">Admin/Perangkat (3)</span>';
            const stBadge = u.status_ttd === 1
                ? '<span class="badge bg-success">Sudah TTD</span>'
                : '<span class="badge bg-light text-muted border">Belum</span>';

            html += `
                <tr data-uid="${u.user_id}">
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input cb-eligible-user" data-idx="${idx}" ${u.is_berhak ? 'checked' : ''}>
                    </td>
                    <td>
                        <input type="number" class="form-control form-control-sm text-center inp-eligible-no" data-idx="${idx}" value="${u.no_urut || ''}" min="0" placeholder="-">
                    </td>
                    <td class="fw-bold">${escapeHtml(u.fullname)}</td>
                    <td>${roleBadge}</td>
                    <td class="small">
                        <div class="font-monospace">${escapeHtml(u.nik || '-')}</div>
                        <div class="text-muted">${escapeHtml(u.email || '-')}</div>
                    </td>
                    <td>
                        <input type="text" class="form-control form-control-sm inp-eligible-jab" data-idx="${idx}" value="${escapeHtml(u.jabatan || '')}">
                    </td>
                    <td class="text-center">${stBadge}</td>
                </tr>
            `;
        });
        $('#tbodyEligibleUsers').html(html || '<tr><td colspan="7" class="text-center text-muted py-3">Tidak ada akun yang cocok.</td></tr>');
        updateEligibleCount();
    }

    $('#btnAturPenerima').on('click', function() {
        const pid = $('#selectPeriode').val();
        if (!pid) return;
        Swal.fire({ title: 'Memuat daftar pengguna...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        $.getJSON(BASE_URL + '/penerima/users/' + pid, function(res) {
            Swal.close();
            if (!res.status) {
                Swal.fire('Gagal', res.message, 'error');
                return;
            }
            eligibleUsersCache = res.users || [];
            renderEligibleUsersTable();
            $('#modalEligibleUsers').modal('show');
        });
    });

    $(document).on('change', '.cb-eligible-user', function() {
        const idx = $(this).data('idx');
        eligibleUsersCache[idx].is_berhak = $(this).is(':checked') ? 1 : 0;
        updateEligibleCount();
    });
    $(document).on('input', '.inp-eligible-no', function() {
        const idx = $(this).data('idx');
        eligibleUsersCache[idx].no_urut = parseInt($(this).val(), 10) || 0;
    });
    $(document).on('input', '.inp-eligible-jab', function() {
        const idx = $(this).data('idx');
        eligibleUsersCache[idx].jabatan = $(this).val();
    });
    $('#searchEligibleUser').on('input', renderEligibleUsersTable);
    $('#toggleIncludeRole3').on('change', renderEligibleUsersTable);

    $('#btnCheckAllRole4').on('click', function() {
        eligibleUsersCache.forEach(u => { if (u.role_id === 4) u.is_berhak = 1; });
        renderEligibleUsersTable();
    });
    $('#btnUncheckAllUsers').on('click', function() {
        eligibleUsersCache.forEach(u => { u.is_berhak = 0; });
        renderEligibleUsersTable();
    });
    $('#btnAutoNumberUsers').on('click', function() {
        let n = 1;
        eligibleUsersCache.forEach(u => {
            if (u.is_berhak) {
                u.no_urut = n++;
            }
        });
        renderEligibleUsersTable();
    });

    $('#btnSaveEligibleUsers').on('click', function() {
        const pid = $('#selectPeriode').val();
        Swal.fire({ title: 'Menyimpan...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        $.post(BASE_URL + '/penerima/save-eligible', csrfObj({
            periode_id: pid,
            selections: JSON.stringify(eligibleUsersCache)
        }), function(res) {
            if (res.status) {
                $('#modalEligibleUsers').modal('hide');
                Swal.fire('Berhasil', res.message, 'success');
                loadAdminMonitoring();
            } else {
                Swal.fire('Gagal', res.message, 'error');
            }
        }, 'json');
    });

    // Edit Nominal 1 Penerima
    function recalcNomModalTotals() {
        let grand = 0;
        $('.nom-komp-pane').each(function() {
            let sub = 0;
            $(this).find('.nom-bulan-input').each(function() {
                sub += parseInt($(this).val(), 10) || 0;
            });
            $(this).find('.nom-komp-subtotal').text(formatRupiah(sub));
            grand += sub;
        });
        $('#nomGrandTotal').text(formatRupiah(grand));
    }

    $(document).on('click', '.btn-open-nominal', function() {
        const id = $(this).data('id');
        const it = currentItems.find(x => x.id === id);
        if (!it) return;

        $('#nom_penerima_id').val(it.id);
        $('#nomNamaPetugas').text(it.nama_petugas);
        $('#nom_no_urut').val(it.no_urut);
        $('#nom_jabatan').val(it.jabatan);

        let tabsHtml = '';
        let panesHtml = '';
        it.komponen_nominal.forEach(function(kn, idx) {
            const active = idx === 0 ? 'active' : '';
            const showActive = idx === 0 ? 'show active' : '';
            tabsHtml += `
                <li class="nav-item" role="presentation">
                    <button class="nav-link ${active} small fw-bold" data-bs-toggle="tab" data-bs-target="#nomPane_${kn.komponen_id}" type="button">${escapeHtml(kn.nama_komponen)}</button>
                </li>
            `;
            let inputsHtml = '';
            BULAN_KEYS.forEach(function(mKey) {
                inputsHtml += `
                    <div class="col-6 col-sm-4 col-md-3">
                        <label class="small text-muted mb-0">${BULAN_MAP[mKey]}</label>
                        <input type="number" class="form-control form-control-sm nom-bulan-input" data-komp="${kn.komponen_id}" data-bulan="${mKey}" value="${kn.months[mKey] || 0}" min="0">
                    </div>
                `;
            });
            panesHtml += `
                <div class="tab-pane fade ${showActive} nom-komp-pane" id="nomPane_${kn.komponen_id}" data-komp-id="${kn.komponen_id}">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-primary">${escapeHtml(kn.nama_komponen)}</span>
                        <span class="small">Subtotal: <b class="text-success nom-komp-subtotal">${formatRupiah(kn.subtotal)}</b></span>
                    </div>
                    <div class="row g-2">${inputsHtml}</div>
                </div>
            `;
        });

        $('#nomKompTabs').html(tabsHtml);
        $('#nomKompTabContent').html(panesHtml);
        recalcNomModalTotals();
        $('#modalNominal').modal('show');
    });

    $(document).on('input', '.nom-bulan-input', recalcNomModalTotals);

    $('#btnSaveNominal').on('click', function() {
        const pid = $('#selectPeriode').val();
        const penerimaId = $('#nom_penerima_id').val();
        const items = [];

        $('.nom-komp-pane').each(function() {
            const kid = $(this).data('komp-id');
            const months = {};
            $(this).find('.nom-bulan-input').each(function() {
                months[$(this).data('bulan')] = parseInt($(this).val(), 10) || 0;
            });
            items.push({ komponen_id: kid, months: months });
        });

        $.post(BASE_URL + '/penerima/save-nominal', csrfObj({
            mode: 'single',
            periode_id: pid,
            penerima_id: penerimaId,
            no_urut: $('#nom_no_urut').val(),
            jabatan: $('#nom_jabatan').val(),
            items: JSON.stringify(items),
        }), function(res) {
            if (res.status) {
                $('#modalNominal').modal('hide');
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: res.message, timer: 1800, showConfirmButton: false });
                loadAdminMonitoring();
            } else {
                Swal.fire('Gagal', res.message, 'error');
            }
        }, 'json');
    });

    // Isi Nominal Massal
    $('#btnNominalMassal').on('click', function() {
        let opts = '';
        currentKomponens.forEach(k => {
            opts += `<option value="${k.id}">${escapeHtml(k.nama_komponen)}</option>`;
        });
        $('#bulkKomponenId').html(opts);
        $('#bulkNominal').val('');
        $('.bulk-month-cb').prop('checked', false);
        $('#modalNominalMassal').modal('show');
    });

    $('#btnApplyBulkNominal').on('click', function() {
        const pid = $('#selectPeriode').val();
        const months = $('.bulk-month-cb:checked').map(function() { return $(this).val(); }).get();
        if (!months.length) {
            Swal.fire('Perhatian', 'Pilih minimal 1 bulan.', 'warning');
            return;
        }
        $.post(BASE_URL + '/penerima/save-nominal', csrfObj({
            mode: 'bulk',
            periode_id: pid,
            komponen_id: $('#bulkKomponenId').val(),
            nominal: $('#bulkNominal').val() || 0,
            months: months,
        }), function(res) {
            if (res.status) {
                $('#modalNominalMassal').modal('hide');
                Swal.fire('Berhasil', res.message, 'success');
                loadAdminMonitoring();
            } else {
                Swal.fire('Gagal', res.message, 'error');
            }
        }, 'json');
    });

    // Import Excel
    $('#btnOpenImport').on('click', function() {
        $('#formImportExcel')[0].reset();
        $('#modalImportExcel').modal('show');
    });

    $('#formImportExcel').on('submit', function(e) {
        e.preventDefault();
        const pid = $('#selectPeriode').val();
        const fd = new FormData(this);
        fd.append('periode_id', pid);
        fd.append(CSRF_NAME, CSRF_HASH);

        Swal.fire({ title: 'Mengimpor Excel...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        $.ajax({
            url: BASE_URL + '/penerima/import-excel',
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(res) {
                if (res.status) {
                    $('#modalImportExcel').modal('hide');
                    let extra = '';
                    if (res.unmatched_names && res.unmatched_names.length) {
                        extra = `<div class="small text-start mt-2 p-2 bg-light border rounded"><b>Belum cocok akun SINDEN (${res.unmatched_names.length}):</b><br>${escapeHtml(res.unmatched_names.join(', '))}</div>`;
                    }
                    Swal.fire({ icon: 'success', title: 'Impor Selesai!', html: escapeHtml(res.message) + extra });
                    loadAdminMonitoring();
                } else {
                    Swal.fire('Gagal Impor', res.message, 'error');
                }
            },
            error: function() {
                Swal.fire('Error', 'Gagal mengunggah file Excel.', 'error');
            }
        });
    });

    // Upload / Lihat Bukti Distribusi
    $(document).on('click', '.btn-open-distribusi', function() {
        const id = $(this).data('id');
        const it = currentItems.find(x => x.id === id);
        if (!it) return;

        $('#formDistribusi')[0].reset();
        $('#dist_penerima_id').val(it.id);
        $('#dist_nama').text(it.nama_petugas);
        $('#dist_metode').text(it.metode_pembayaran || '-');
        $('#dist_total').text(formatRupiah(it.total_nominal));
        if (Number(it.total_nominal || 0) > 0) {
            $('#btnCopyDistTotal').attr('data-value', Number(it.total_nominal)).show();
        } else {
            $('#btnCopyDistTotal').attr('data-value', '').hide();
        }
        $('#dist_catatan').val(it.catatan_distribusi || '');

        if (it.metode_pembayaran === 'Tunai / Cash') {
            $('#dist_rekening_info').hide();
            $('#btnCopyDistNorek').hide().attr('data-value', '');
            $('#dist_file_hint').html('<i class="fas fa-camera text-success mr-1"></i> Untuk metode <b>Tunai / Cash</b>, wajib unggah foto bukti serah terima / kuitansi.');
        } else {
            $('#dist_rekening_info').show();
            $('#dist_bank').text(it.nama_bank || '-');
            $('#dist_norek').text(it.no_rekening || '-');
            if (it.no_rekening) {
                $('#btnCopyDistNorek').attr('data-value', it.no_rekening).show();
            } else {
                $('#btnCopyDistNorek').attr('data-value', '').hide();
            }
            $('#dist_atas_nama').text(it.atas_nama || '-');
            $('#dist_file_hint').html('<i class="fas fa-receipt text-primary mr-1"></i> Unggah tangkapan layar / resi bukti transfer.');
        }

        if (it.status_distribusi === 1 && it.bukti_url) {
            $('#dist_existing_preview').show();
            $('#dist_waktu_info').text('Diunggah: ' + (it.waktu_distribusi || '-') + (it.distributor_nama ? ' oleh ' + it.distributor_nama : ''));
            if (it.bukti_ext === 'pdf') {
                $('#dist_preview_content').html(`<a href="${it.bukti_url}" target="_blank" class="btn btn-sm btn-outline-danger rounded-pill px-3"><i class="fas fa-file-pdf mr-1"></i> Buka File PDF Bukti</a>`);
            } else {
                $('#dist_preview_content').html(`<a href="${it.bukti_url}" target="_blank"><img src="${it.bukti_url}" class="img-fluid rounded border" style="max-height:180px;"></a>`);
            }
            $('#dist_file_label').html('Ganti File Bukti (Opsional, JPG/PNG/WEBP/PDF)');
            $('#dist_file_input').prop('required', false);
            $('#btnRollbackDistribusi').show();
        } else {
            $('#dist_existing_preview').hide();
            $('#dist_file_label').html('Upload Bukti Penyaluran (JPG/PNG/WEBP/PDF, maks. 5MB) <span class="text-danger">*</span>');
            $('#dist_file_input').prop('required', true);
            $('#btnRollbackDistribusi').hide();
        }

        $('#modalDistribusi').modal('show');
    });

    $('#formDistribusi').on('submit', function(e) {
        e.preventDefault();
        const fd = new FormData(this);
        fd.append(CSRF_NAME, CSRF_HASH);

        Swal.fire({ title: 'Mengunggah bukti...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        $.ajax({
            url: BASE_URL + '/penerima/distribusi',
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(res) {
                if (res.status) {
                    $('#modalDistribusi').modal('hide');
                    Swal.fire('Berhasil!', res.message, 'success');
                    loadAdminMonitoring();
                } else {
                    Swal.fire('Gagal', res.message, 'error');
                }
            },
            error: function() {
                Swal.fire('Error', 'Gagal mengunggah bukti penyaluran.', 'error');
            }
        });
    });

    $('#btnRollbackDistribusi').on('click', function() {
        const id = $('#dist_penerima_id').val();
        Swal.fire({
            title: 'Hapus Bukti Penyaluran?',
            text: 'Status akan dikembalikan menjadi Belum Disalurkan.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Ya, Hapus'
        }).then(r => {
            if (!r.isConfirmed) return;
            $.post(BASE_URL + '/penerima/rollback-distribusi', csrfObj({ penerima_id: id }), function(res) {
                if (res.status) {
                    $('#modalDistribusi').modal('hide');
                    Swal.fire('Berhasil', res.message, 'success');
                    loadAdminMonitoring();
                } else {
                    Swal.fire('Gagal', res.message, 'error');
                }
            }, 'json');
        });
    });

    // Rollback TTD
    $(document).on('click', '.btn-rollback-ttd', function() {
        const id = $(this).data('id');
        const nama = $(this).data('nama');
        Swal.fire({
            title: 'Reset Tanda Tangan?',
            text: `Tanda tangan milik ${nama} akan dihapus sehingga petugas dapat mengisi dan menandatangani ulang.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Ya, Reset TTD'
        }).then(r => {
            if (!r.isConfirmed) return;
            $.post(BASE_URL + '/penerima/rollback-ttd', csrfObj({ penerima_id: id }), function(res) {
                if (res.status) {
                    Swal.fire('Berhasil', res.message, 'success');
                    loadAdminMonitoring();
                } else {
                    Swal.fire('Gagal', res.message, 'error');
                }
            }, 'json');
        });
    });

    // Initial Load Admin
    if ($('#selectPeriode').val()) {
        loadAdminMonitoring();
    } else {
        updatePeriodeButtons();
    }
});
</script>

<?= $this->endSection(); ?>
