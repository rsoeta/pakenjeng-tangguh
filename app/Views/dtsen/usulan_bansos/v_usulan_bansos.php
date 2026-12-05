<?= $this->extend('templates/index'); ?>
<?= $this->section('content'); ?>

<style>
    .fab-btn {
        position: fixed;
        bottom: 25px;
        right: 25px;
        background-color: #007bff;
        color: white;
        border: none;
        border-radius: 50%;
        width: 60px;
        height: 60px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
        font-size: 24px;
        cursor: pointer;
        z-index: 1045;
        transition: all 0.25s ease;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    /* Penyesuaian responsif khusus mobile agar tidak tertutup Tab Bar */
    @media (max-width: 767.98px) {
        .fab-btn {
            bottom: calc(80px + env(safe-area-inset-bottom, 0px)) !important;
            right: 18px !important;
            width: 52px;
            height: 52px;
            font-size: 20px;
        }
    }

    .fab-btn:hover {
        background-color: #0056b3;
        transform: scale(1.1);
    }

    #btnReloadDraft,
    #btnReloadVerified {
        padding: 4px 10px;
    }

    /* Countdown Digit Styles */
    /* Divider tipis */
    .countdown-divider {
        width: 1px;
        height: 36px;
        background: rgba(255, 255, 255, 0.35);
        margin: 0 14px;
    }

    .countdown-header {
        margin-left: auto;
        display: flex;
        flex-direction: column;
        /* tengah secara vertical */
        justify-content: center;
        /* sedikit turun */
        transform: translateY(3px);
        text-align: right;
        align-items: flex-end;
        line-height: 1;
    }

    .countdown-label {
        font-size: 13px;
        opacity: 0.9;
        margin-bottom: 1px;
    }

    /* Wrapper futuristik */
    .countdown-future {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    /* Digit futuristik */
    .countdown-future .digit {
        font-size: clamp(18px, 4vw, 26px);
        font-family: "Orbitron", sans-serif;
        font-weight: 700;
        color: #ffffff;
        text-shadow:
            0 0 6px rgba(255, 255, 255, .4),
            0 0 12px rgba(0, 0, 0, .3);
        padding: 0 2px;
        transition: transform .15s ease-out;
    }

    .countdown-future .digit.animate {
        transform: scale(1.20);
    }

    /* Desktop: rapikan spacing supaya tidak menjauh dari kanan */
    @media (min-width: 992px) {
        .countdown-header {
            padding-right: 8px;
            /* lebih precise di desktop */
            transform: translateY(2px);
        }

        .countdown-divider {
            height: 32px;
        }

        .countdown-future {
            gap: 10px;
        }

        .countdown-label {
            font-size: 14px;
        }
    }

    /* Mobile tetap responsive */
    @media (max-width: 576px) {
        .countdown-header {
            transform: translateY(1px);
        }

        .countdown-future {
            gap: 4px;
        }

        .countdown-divider {
            display: none;
        }

        .countdown-label {
            font-size: 11px;
        }
    }

    @media (max-width: 500px) {
        .countdown-label {
            font-size: 11px;
        }

        .countdown-future {
            gap: 4px;
        }
    }

    /* 🚀 Mobile-First Offcanvas & Fluid Flexbox Styling */
    .offcanvas-akses {
        width: 100% !important;
        max-width: 100%;
    }

    @media (min-width: 768px) {
        .offcanvas-akses {
            width: 580px !important;
        }
    }

    .btn-touch-target {
        min-height: 44px;
        min-width: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        border-radius: 0.5rem;
        font-weight: 600;
    }

    .deadline-flex-row {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        padding: 0.85rem;
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 0.6rem;
        margin-bottom: 0.75rem;
    }

    .deadline-flex-item {
        flex-grow: 1;
        flex-basis: 100%;
    }

    @media (min-width: 576px) {
        .deadline-flex-item {
            flex-basis: calc(33.333% - 0.75rem);
        }
    }

    /* =================================================================
       📱 MOBILE-FIRST STACKED CARD TABLE (SUPER COMPACT)
       ================================================================= */
    /* Pastikan di desktop text sejajar tengah (vertikal) */
    #tableUsulanBansosDraft td,
    #tableUsulanBansosVerified td,
    #tableUsulanBansosRejected td {
        vertical-align: middle !important;
    }

    .verified-summary-card {
        min-height: 132px;
        overflow: hidden;
        border: 0;
        border-radius: 1rem;
        color: #fff;
        box-shadow: 0 0.5rem 1.25rem rgba(31, 45, 61, 0.12);
    }

    .verified-summary-card .summary-icon {
        width: 44px;
        height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 0.85rem;
        background: rgba(255, 255, 255, 0.2);
        font-size: 1.15rem;
    }

    .verified-summary-card .summary-value {
        font-size: clamp(1.5rem, 3vw, 2rem);
        font-weight: 800;
        line-height: 1.1;
    }

    .verified-summary-card .summary-label {
        color: rgba(255, 255, 255, 0.85);
        font-size: 0.85rem;
        font-weight: 600;
    }

    .verified-summary-card .summary-detail {
        color: rgba(255, 255, 255, 0.82);
        font-size: 0.75rem;
        font-weight: 600;
        white-space: nowrap;
    }

    .verified-summary-total {
        background: linear-gradient(135deg, #146c43, #20a36a);
    }

    .verified-summary-program {
        background: linear-gradient(
            135deg,
            hsl(var(--program-hue) 48% 30%),
            hsl(var(--program-hue) 58% 48%)
        );
    }

    @media (max-width: 767.98px) {

        /* Sembunyikan header tabel */
        #tableUsulanBansosDraft thead,
        #tableUsulanBansosVerified thead,
        #tableUsulanBansosRejected thead {
            display: none !important;
        }

        /* Ubah baris (TR) menjadi Card padat */
        #tableUsulanBansosDraft tbody tr,
        #tableUsulanBansosVerified tbody tr,
        #tableUsulanBansosRejected tbody tr {
            display: block;
            background: #ffffff;
            border: 1px solid #e9ecef;
            border-left: 4px solid #0d6efd;
            border-radius: 0.5rem;
            margin-bottom: 0.6rem;
            padding: 0.6rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.04);
            position: relative;
        }

        #tableUsulanBansosVerified tbody tr {
            border-left-color: #198754;
        }

        #tableUsulanBansosRejected tbody tr {
            border-left-color: #dc3545;
        }

        /* Matikan display flex default pada sel agar bisa dikustomisasi */
        #tableUsulanBansosDraft tbody td,
        #tableUsulanBansosVerified tbody td,
        #tableUsulanBansosRejected tbody td {
            display: block;
            border: none !important;
            padding: 0 !important;
            width: 100% !important;
            text-align: left !important;
        }

        /* Sembunyikan label (data-label) palsu yang bikin tinggi */
        #tableUsulanBansosDraft tbody td::before,
        #tableUsulanBansosVerified tbody td::before,
        #tableUsulanBansosRejected tbody td::before {
            display: none !important;
        }

        /* 1. Baris Pertama (Atas): Nama & Badge Program */
        #tableUsulanBansosDraft:not(.has-bulk-select) tbody td:nth-child(3),
        #tableUsulanBansosVerified tbody td:nth-child(3),
        #tableUsulanBansosRejected tbody td:nth-child(3),
        #tableUsulanBansosDraft.has-bulk-select tbody td:nth-child(4) {
            margin-bottom: 0.4rem;
        }

        #tableUsulanBansosDraft.has-bulk-select tbody td:nth-child(4) {
            padding-left: 1.75rem !important;
            padding-right: 2.5rem !important;
        }

        /* 2. Baris Kedua (Tengah): Kotak NIK & KK */
        #tableUsulanBansosDraft:not(.has-bulk-select) tbody td:nth-child(2),
        #tableUsulanBansosVerified tbody td:nth-child(2),
        #tableUsulanBansosRejected tbody td:nth-child(2),
        #tableUsulanBansosDraft.has-bulk-select tbody td:nth-child(3) {
            background: #f8f9fa;
            border: 1px solid #e9ecef !important;
            border-radius: 0.4rem;

            /* 🚀 PERBAIKAN: Sisi kanan dilebarkan 2.5rem agar jadi area aman Nomor Urut */
            padding: 0.35rem 2.5rem 0.35rem 0.5rem !important;
            margin-bottom: 0.5rem;
        }

        /* 3. Baris Ketiga (Bawah): Status & Info Tambahan */
        #tableUsulanBansosDraft:not(.has-bulk-select) tbody td:nth-child(4),
        #tableUsulanBansosVerified tbody td:nth-child(4),
        #tableUsulanBansosRejected tbody td:nth-child(4),
        #tableUsulanBansosDraft:not(.has-bulk-select) tbody td:nth-child(5),
        #tableUsulanBansosVerified tbody td:nth-child(5),
        #tableUsulanBansosRejected tbody td:nth-child(5),
        #tableUsulanBansosDraft:not(.has-bulk-select) tbody td:nth-child(6),
        #tableUsulanBansosVerified tbody td:nth-child(6),
        #tableUsulanBansosRejected tbody td:nth-child(6),
        #tableUsulanBansosDraft:not(.has-bulk-select) tbody td:nth-child(7),
        #tableUsulanBansosVerified tbody td:nth-child(7),
        #tableUsulanBansosRejected tbody td:nth-child(7),
        #tableUsulanBansosDraft.has-bulk-select tbody td:nth-child(5),
        #tableUsulanBansosDraft.has-bulk-select tbody td:nth-child(6),
        #tableUsulanBansosDraft.has-bulk-select tbody td:nth-child(7) {
            display: inline-block;
            width: auto !important;
            font-size: 0.8rem;
            margin-right: 0.5rem;
            margin-bottom: 0.2rem;
        }

        /* 4. Baris Keempat (Paling Bawah): Tombol Aksi */
        #tableUsulanBansosDraft tbody td:last-child,
        #tableUsulanBansosVerified tbody td:last-child,
        #tableUsulanBansosRejected tbody td:last-child {
            display: block;
            border-top: 1px dashed #dee2e6 !important;
            padding-top: 0.5rem !important;
            margin-top: 0.3rem;
            text-align: right !important;
        }

        /* Checkbox (Kolom 1 saat .has-bulk-select) di pojok kiri atas mutlak */
        #tableUsulanBansosDraft.has-bulk-select tbody td:first-child {
            position: absolute;
            top: 0.62rem;
            left: 0.65rem;
            width: auto !important;
            z-index: 2;
        }

        /* Posisikan Nomor Urut di pojok kanan atas mutlak */
        #tableUsulanBansosDraft:not(.has-bulk-select) tbody td:first-child,
        #tableUsulanBansosVerified tbody td:first-child,
        #tableUsulanBansosRejected tbody td:first-child,
        #tableUsulanBansosDraft.has-bulk-select tbody td:nth-child(2) {
            position: absolute;
            top: 0.6rem;
            right: 0.6rem;
            width: auto !important;
        }
    }

    /* Presisi Checkbox Bulk Draft Usulan Bansos */
    #tableUsulanBansosDraft th.dt-col-checkbox,
    #tableUsulanBansosDraft td.dt-col-checkbox {
        width: 38px !important;
        min-width: 38px !important;
        max-width: 38px !important;
        text-align: center !important;
        vertical-align: middle !important;
        padding-left: 0.35rem !important;
        padding-right: 0.35rem !important;
    }

    .bansos-chk-wrap {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        min-height: 22px;
    }

    #tableUsulanBansosDraft .form-check-input.bansos-chk {
        float: none !important;
        margin: 0 !important;
        width: 1.1rem;
        height: 1.1rem;
        cursor: pointer;
        vertical-align: middle;
        flex-shrink: 0;
    }

    #tableUsulanBansosDraft .form-check-input.bansos-chk:disabled {
        cursor: not-allowed;
        opacity: 0.45;
    }

    #tableUsulanBansosDraft tbody tr.row-bansos-selected {
        background-color: rgba(13, 110, 253, 0.08) !important;
    }

    #draftBansosBulkBar {
        position: sticky;
        top: 0.5rem;
        z-index: 1030;
        background: #212529;
        color: #ffffff;
        border-radius: 0.65rem;
        box-shadow: 0 0.5rem 1.25rem rgba(0, 0, 0, 0.22);
    }
</style>

<div class="content-wrapper mt-1">
    <section class="content-header">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <h1 class="mb-0"><i class="fas fa-hand-holding-heart"></i> <?= esc($title); ?></h1>
            <ol class="breadcrumb float-right mb-0">
                <li class="breadcrumb-item"><a href="<?= base_url('/pages'); ?>">Home</a></li>
                <li class="breadcrumb-item active"><?= esc($title); ?></li>
            </ol>
        </div>
    </section>

    <section class="content">
        <div class="card mt-2">
            <div class="card-header bg-primary text-white d-flex align-items-center flex-wrap gap-2 py-2">

                <h5 class="mb-0 fw-bold"><i class="fas fa-list-alt me-1"></i> Usulan Bantuan Sosial</h5>

                <div class="countdown-divider"></div>

                <div class="countdown-header text-end">
                    <div class="countdown-label">Sisa Waktu</div>
                    <div id="countdownWrap" class="countdown-future">
                        <span class="digit" id="cdDays">0</span>d
                        <span class="digit" id="cdHours">00</span>h
                        <span class="digit" id="cdMinutes">00</span>m
                        <span class="digit" id="cdSeconds">00</span>s
                    </div>
                </div>

                <?php if (($user_login['role_id'] ?? session()->get('role_id') ?? 99) <= 3): ?>
                    <div class="d-flex flex-wrap gap-2 ms-auto">
                        <button type="button"
                            class="btn btn-light btn-sm text-primary shadow-sm btn-touch-target px-3"
                            data-bs-toggle="offcanvas"
                            data-bs-target="#offcanvasGeneralAkses"
                            aria-controls="offcanvasGeneralAkses"
                            title="Pengaturan Jadwal & Batas Waktu Akses">
                            <i class="fas fa-cog"></i>
                            <span class="d-none d-sm-inline">Pengaturan Akses</span>
                        </button>
                        <button type="button" class="btn btn-success btn-sm shadow-sm ms-2 btn-touch-target px-3 fw-bold text-white" data-bs-toggle="modal" data-bs-target="#modalCetakBA">
                            <i class="fas fa-print"></i>
                            <span class="d-none d-sm-inline">Cetak BA</span>
                        </button>
                        <button type="button" class="btn btn-outline-light btn-sm shadow-sm btn-touch-target px-3" data-bs-toggle="modal" data-bs-target="#modalRiwayatBA">
                            <i class="fas fa-history"></i>
                            <span class="d-none d-sm-inline">Riwayat BA</span>
                        </button>
                    </div>
                <?php endif; ?>

            </div>

            <div class="card-body">
                <button id="btnTambahUsulan" class="fab-btn" data-toggle="tooltip" title="Tambah Usulan Bansos">
                    <i class="fas fa-hand-holding-heart"></i>
                </button>

                <div class="row mb-3">
                    <!-- CSRF Token untuk AJAX -->
                    <input type="hidden"
                        id="csrfToken"
                        name="<?= csrf_token() ?>"
                        value="<?= csrf_hash() ?>" />

                    <div class="col-md-2 col-6">
                        <select id="filterBulan" class="form-control">
                            <option value="">-- Bulan --</option>
                        </select>
                    </div>

                    <div class="col-md-2 col-6">
                        <select id="filterTahun" class="form-control">
                            <option value="">-- Tahun --</option>
                        </select>
                    </div>

                    <div class="col-md-2 col-6">
                        <select id="filterProgram" class="form-control">
                            <option value="">-- Semua Program --</option>
                        </select>
                    </div>

                    <div class="col-md-2 col-6">
                        <select id="filterCreatedBy" class="form-control">
                            <option value="">-- Semua Pengusul --</option>
                        </select>
                    </div>

                    <div class="col-md-1 col-6">
                        <select id="filterRW" class="form-control">
                            <option value="">-- RW --</option>
                        </select>
                    </div>

                    <div class="col-md-1 col-6">
                        <select id="filterRT" class="form-control">
                            <option value="">-- RT --</option>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex gap-2">
                        <!-- <button id="btnApplyFilter" class="btn btn-primary w-100">Filter</button> -->
                        <button id="btnResetFilter" class="btn btn-secondary w-100">Reset</button>
                    </div>

                </div>

                <!-- 🔹 Tab Navigation -->
                <ul class="nav nav-tabs" id="usulanTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active" id="tabDraft-tab" data-bs-toggle="tab" data-bs-target="#tabDraft" type="button" role="tab">
                            🟡 Draft
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="tabVerified-tab" data-bs-toggle="tab" data-bs-target="#tabVerified" type="button" role="tab">
                            ✅ Diverifikasi
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="tabRejected-tab" data-bs-toggle="tab" data-bs-target="#tabRejected" type="button" role="tab">
                            ❌ Ditolak
                        </button>
                    </li>
                </ul>

                <?php $isBansosBridgeOperator = ((int) ($user_login['role_id'] ?? session()->get('role_id') ?? 99) <= 3); ?>
                <div class="tab-content pt-3">
                    <!-- 🟡 Draft -->
                    <div class="tab-pane fade show active" id="tabDraft" role="tabpanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <?php if ($isBansosBridgeOperator): ?>
                                <div class="d-flex flex-wrap align-items-center gap-2" id="bansosBridgeToolbar">
                                    <span id="bansosBridgeBadge" class="badge bg-secondary">⚪ Bridge Lokal: Memeriksa...</span>
                                    <button type="button" id="btnBansosBridgeToken" class="btn btn-outline-dark btn-sm" title="Atur Token Local Bridge Agent">
                                        <i class="fas fa-key"></i> Token
                                    </button>
                                    <button type="button" id="btnBansosBridgeOpenBrowser" class="btn btn-outline-info btn-sm" title="Buka Browser Debug (Port 9222)">
                                        <i class="fas fa-window-restore"></i> Buka Browser
                                    </button>
                                    <div class="input-group input-group-sm" style="width: auto;" title="Jumlah maksimal usulan PKH/Sembako yang diproses per batch (1-200)">
                                        <span class="input-group-text">Batch</span>
                                        <input type="number" id="bansosBridgeLimit" class="form-control text-center" value="10" min="1" max="200" step="1" style="width: 68px;" aria-label="Jumlah maksimal usulan PKH/Sembako per batch">
                                    </div>
                                    <button type="button" id="btnBansosDryRunBatch" class="btn btn-outline-primary btn-sm" disabled title="Uji coba PKH/Sembako di SIKS-NG tanpa menekan Ya, lanjutkan">
                                        <i class="fas fa-vial"></i> Dry-Run (<span class="bansos-limit-label">10</span>)
                                    </button>
                                    <button type="button" id="btnBansosAutoBatch" class="btn btn-success btn-sm" disabled title="Kirim otomatis antrean Draft (PKH &amp; Sembako) ke SIKS-NG">
                                        <i class="fas fa-paper-plane"></i> Kirim SIKS-NG (<span class="bansos-limit-label">10</span>)
                                    </button>
                                    <button type="button" id="btnBansosBridgeStop" class="btn btn-danger btn-sm d-none">
                                        <i class="fas fa-stop"></i> Hentikan
                                    </button>
                                </div>
                            <?php else: ?>
                                <div></div>
                            <?php endif; ?>

                            <button id="btnReloadDraft" class="btn btn-outline-warning btn-sm">
                                <i class="fas fa-sync-alt"></i> Reload
                            </button>
                        </div>

                        <?php if ($isBansosBridgeOperator): ?>
                            <div id="bansosBridgeProgressCard" class="card border-primary mb-2 d-none">
                                <div class="card-body py-2 px-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span id="bansosBridgeProgressMode" class="badge bg-primary">Batch</span>
                                            <span id="bansosBridgeProgressRemaining" class="badge bg-warning text-dark">Sisa: 0</span>
                                            <span id="bansosBridgeProgressCurrent" class="small fw-semibold text-dark">Memuat antrean...</span>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <small id="bansosBridgeProgressCounts" class="text-muted">Selesai: 0/0</small>
                                            <button type="button" id="btnCloseBansosProgress" class="btn btn-sm btn-link text-muted p-0 text-decoration-none" title="Tutup ringkasan progres">&times;</button>
                                        </div>
                                    </div>
                                    <div class="progress" style="height: 8px;">
                                        <div id="bansosBridgeProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                </div>
                            </div>

                            <div id="bansosBridgeLogPanel" class="card bg-dark text-light mb-2 d-none">
                                <div class="card-header py-1 px-3 d-flex justify-content-between align-items-center">
                                    <small class="fw-bold"><i class="fas fa-terminal me-1"></i> Log Otomasi Usulan Bansos SIKS-NG</small>
                                    <button type="button" id="btnCloseBansosLog" class="btn btn-sm btn-link text-light p-0 text-decoration-none">&times;</button>
                                </div>
                                <pre id="bansosBridgeLogBox" class="mb-0 p-2 small" style="max-height: 170px; overflow-y: auto; white-space: pre-wrap; font-size: 0.78rem;"></pre>
                            </div>

                            <div id="draftBansosBulkBar" class="p-3 mb-3 d-none">
                                <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2">
                                    <div class="d-flex align-items-center flex-wrap gap-2">
                                        <span class="badge bg-primary p-2 rounded-circle">
                                            <i class="fas fa-check-double"></i>
                                        </span>
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="fw-bold"><span id="draftBansosSelectedCount">0</span> Usulan Dipilih</span>
                                            <span id="draftBansosSelectedIssueBadge" class="badge bg-warning text-dark d-none">0 Error/Hold</span>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-light" id="btnClearDraftBansosSelection">
                                            <i class="fas fa-times me-1"></i> Batal Pilih
                                        </button>
                                        <button type="button" class="btn btn-sm btn-warning text-dark fw-semibold" id="btnBulkResetBansos">
                                            <i class="fas fa-redo me-1"></i> Reset ke Antre (<span class="bansos-selected-badge">0</span>)
                                        </button>
                                        <button type="button" class="btn btn-sm btn-info text-dark fw-semibold" id="btnBulkDryRunBansos" disabled>
                                            <i class="fas fa-vial me-1"></i> Dry-Run Terpilih (<span class="bansos-selected-badge">0</span>)
                                        </button>
                                        <button type="button" class="btn btn-sm btn-success fw-semibold" id="btnBulkAutoBansos" disabled>
                                            <i class="fas fa-paper-plane me-1"></i> Kirim ke SIKS-NG (<span class="bansos-selected-badge">0</span>)
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <table id="tableUsulanBansosDraft" class="table table-striped table-bordered w-100<?= $isBansosBridgeOperator ? ' has-bulk-select' : '' ?>"></table>
                    </div>

                    <!-- ✅ Diverifikasi -->
                    <div class="tab-pane fade" id="tabVerified" role="tabpanel">
                        <div class="mb-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div>
                                    <h6 class="mb-0 fw-bold text-dark">Rekap Usulan Terverifikasi</h6>
                                    <small class="text-muted">Ringkasan mengikuti periode dan filter tabel.</small>
                                </div>
                            </div>
                            <div id="verifiedSummary" class="row g-3" aria-live="polite">
                                <div class="col-12 col-sm-6 col-xl-3">
                                    <div class="card verified-summary-card verified-summary-total">
                                        <div class="card-body d-flex align-items-center gap-3">
                                            <span class="summary-icon"><i class="fas fa-clipboard-check"></i></span>
                                            <div>
                                                <div class="summary-label">Total Usulan</div>
                                                <div class="summary-value" id="summaryVerifiedTotal">0</div>
                                                <div class="summary-detail" id="summaryVerifiedDetail">0 Jiwa · 0 KK</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end mb-2">
                            <button id="btnReloadVerified" class="btn btn-outline-success btn-sm">
                                <i class="fas fa-sync-alt"></i> Reload
                            </button>
                        </div>
                        <table id="tableUsulanBansosVerified" class="table table-striped table-bordered w-100"></table>
                    </div>

                    <!-- ❌ Ditolak -->
                    <div class="tab-pane fade" id="tabRejected" role="tabpanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div>
                                <h6 class="mb-0 fw-bold text-danger">Daftar Usulan Ditolak</h6>
                                <small class="text-muted">Menampilkan usulan yang ditolak manual maupun otomatis dari SIKS-NG.</small>
                            </div>
                            <button id="btnReloadRejected" class="btn btn-outline-danger btn-sm">
                                <i class="fas fa-sync-alt"></i> Reload
                            </button>
                        </div>
                        <table id="tableUsulanBansosRejected" class="table table-striped table-bordered w-100"></table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- 📚 RIWAYAT BERITA ACARA -->
<div class="modal fade" id="modalRiwayatBA" tabindex="-1" aria-labelledby="modalRiwayatBALabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-primary text-white border-0">
                <h5 class="modal-title fw-bold" id="modalRiwayatBALabel"><i class="fas fa-history me-2"></i>Riwayat Berita Acara</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <?php if (empty($riwayat_ba)): ?>
                    <div class="alert alert-info mb-0">Belum ada berita acara yang tersimpan.</div>
                <?php else: ?>
                    <?php $namaBulanBa = ['01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April', '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus', '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember']; ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Periode Usulan</th>
                                    <th>Nomor Surat</th>
                                    <th>Tanggal Musyawarah</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($riwayat_ba as $ba): ?>
                                    <tr>
                                        <td><?= esc(($namaBulanBa[$ba['bulan_data']] ?? $ba['bulan_data']) . ' ' . $ba['tahun_data']) ?></td>
                                        <td><?= esc($ba['nomor_surat']) ?></td>
                                        <td><?= esc($ba['tanggal_musyawarah']) ?></td>
                                        <td class="text-center">
                                            <form action="<?= base_url('usulan-bansos/cetak-ba') ?>" method="POST" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="ba_id" value="<?= esc($ba['id']) ?>">
                                                <button type="submit" class="btn btn-outline-primary btn-sm">
                                                    <i class="fas fa-print me-1"></i>Cetak Ulang
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?= $this->include('dtsen/usulan_bansos/form_usulan_bansos'); ?>
<!-- 🖨️ MODAL CETAK BERITA ACARA -->
<div class="modal fade" id="modalCetakBA" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-success text-white border-0">
                <h5 class="modal-title fw-bold"><i class="fas fa-file-word me-2"></i>Cetak Berita Acara (Musdes)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formCetakBA" action="<?= base_url('usulan-bansos/cetak-ba') ?>" method="POST">
                <div class="modal-body p-4 bg-light">

                    <div class="row g-3">
                        <!-- Pilih Bulan & Tahun Data -->
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-secondary small">Bulan Usulan <span class="text-danger">*</span></label>
                            <select name="bulan_data" class="form-select" required>
                                <?php
                                $bulanIndo = ['01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April', '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus', '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'];
                                foreach ($bulanIndo as $num => $nama):
                                ?>
                                    <option value="<?= $num ?>" <?= date('m') == $num ? 'selected' : '' ?>><?= $nama ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-secondary small">Tahun Usulan <span class="text-danger">*</span></label>
                            <input type="number" name="tahun_data" class="form-control" value="<?= date('Y') ?>" required>
                        </div>

                        <!-- Data Surat -->
                        <div class="col-12 mt-4">
                            <h6 class="fw-bold text-dark border-bottom pb-2">Informasi Surat</h6>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label fw-bold text-secondary small">Nomor Surat <span class="text-danger">*</span></label>
                            <input type="text" name="nomor_surat" class="form-control" placeholder="Contoh: 145 / 15 / PSL / X / 2026" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-secondary small">Tanggal Musyawarah <span class="text-danger">*</span></label>
                            <!-- 🚀 Ubah type="date" menjadi type="text" -->
                            <input type="text" id="tgl_musdes" name="tanggal_musyawarah" class="form-control" placeholder="Pilih Tanggal..." required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-secondary small">Tanggal Tanda Tangan <span class="text-danger">*</span></label>
                            <!-- 🚀 Tambahkan id="tgl_ttd" -->
                            <input type="text" id="tgl_ttd" name="tanggal_ttd" class="form-control" placeholder="Contoh: 6 Oktober 2026" required>
                        </div>

                    </div>
                </div>
                <div class="modal-footer bg-white border-0 justify-content-between">
                    <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm" id="btnProsesCetak">
                        <i class="fas fa-download me-1"></i> Unduh File Word
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (($user_login['role_id'] ?? session()->get('role_id') ?? 99) <= 3): ?>
    <!-- 🚀 OFFCANVAS PENGATURAN GENERAL & USULAN AKSES -->
    <div class="offcanvas offcanvas-end offcanvas-akses shadow-lg" tabindex="-1" id="offcanvasGeneralAkses" aria-labelledby="offcanvasGeneralAksesLabel">
        <div class="offcanvas-header bg-primary text-white">
            <h5 class="offcanvas-title fw-bold mb-0" id="offcanvasGeneralAksesLabel">
                <i class="fas fa-user-clock me-2"></i> Pengaturan Batas Waktu Akses
            </h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>

        <div class="offcanvas-body bg-white">
            <div class="alert alert-info small py-2 mb-3 border-info">
                <i class="fas fa-info-circle me-1"></i> Atur rentang waktu (<i>Start Date</i> & <i>End Date</i>) pembukaan akses penginputan untuk masing-masing tingkatan pengguna.
            </div>

            <!-- 1️⃣ CARD USULAN AKSES -->
            <div class="card shadow-sm border-primary mb-4">
                <form id="updateForm" method="post" action="">
                    <div class="card-header bg-light border-bottom py-2">
                        <h6 class="mb-0 fw-bold text-primary"><i class="fas fa-hand-holding-heart me-1"></i> 1. Usulan Akses (Bansos)</h6>
                    </div>
                    <div class="card-body p-3">
                        <?php if (!empty($deadline) && is_array($deadline)): ?>
                            <?php foreach ($deadline as $dl) : ?>
                                <div class="deadline-flex-row">
                                    <div class="deadline-flex-item">
                                        <label class="small fw-bold text-secondary mb-1 d-block"><i class="fa fa-user me-1"></i> Hak-Akses</label>
                                        <select class="form-control form-control-sm" name="dd_role[]">
                                            <?php foreach ($statusRole as $s) : ?>
                                                <option <?= $dl['dd_role'] == $s['id_role'] ? 'selected' : ''; ?> value="<?= esc($s['id_role']); ?>">
                                                    <?= esc($s['nm_role']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="deadline-flex-item">
                                        <input type="hidden" name="dd_id[]" value="<?= esc($dl['dd_id']); ?>">
                                        <label class="small fw-bold text-secondary mb-1 d-block"><i class="fa fa-calendar-alt me-1"></i> Start Date</label>
                                        <input type="datetime-local" name="dd_waktu_start[]" class="form-control form-control-sm" value="<?= esc($dl['dd_waktu_start']); ?>" required>
                                    </div>
                                    <div class="deadline-flex-item">
                                        <label class="small fw-bold text-secondary mb-1 d-block"><i class="fa fa-calendar-alt me-1"></i> End Date</label>
                                        <input type="datetime-local" name="dd_waktu_end[]" class="form-control form-control-sm" value="<?= esc($dl['dd_waktu_end']); ?>" required>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted small mb-0">Data jadwal usulan belum tersedia.</p>
                        <?php endif; ?>

                        <div class="text-end mt-2">
                            <button type="submit" class="btn btn-success btn-touch-target px-4 shadow-sm w-100 w-sm-auto">
                                <i class="fa fa-check-double"></i> Simpan Usulan Akses
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- 2️⃣ CARD GENERAL AKSES -->
            <div class="card shadow-sm border-warning mb-3">
                <form id="updateFormGen" method="post" action="">
                    <div class="card-header bg-light border-bottom py-2">
                        <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-sliders-h me-1 text-warning"></i> 2. General Akses (PPKS / Lainnya)</h6>
                    </div>
                    <div class="card-body p-3">
                        <?php if (!empty($deadline_general) && is_array($deadline_general)): ?>
                            <?php foreach ($deadline_general as $dlg) : ?>
                                <div class="deadline-flex-row">
                                    <div class="deadline-flex-item">
                                        <label class="small fw-bold text-secondary mb-1 d-block"><i class="fa fa-user me-1"></i> Hak-Akses</label>
                                        <select class="form-control form-control-sm" name="dd_role[]">
                                            <?php foreach ($statusRole as $s) : ?>
                                                <option <?= $dlg['dd_role'] == $s['id_role'] ? 'selected' : ''; ?> value="<?= esc($s['id_role']); ?>">
                                                    <?= esc($s['nm_role']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="deadline-flex-item">
                                        <input type="hidden" name="dd_id[]" value="<?= esc($dlg['dd_id']); ?>">
                                        <label class="small fw-bold text-secondary mb-1 d-block"><i class="fa fa-calendar-alt me-1"></i> Start Date</label>
                                        <input type="datetime-local" name="dd_waktu_start[]" class="form-control form-control-sm" value="<?= esc($dlg['dd_waktu_start']); ?>" required>
                                    </div>
                                    <div class="deadline-flex-item">
                                        <label class="small fw-bold text-secondary mb-1 d-block"><i class="fa fa-calendar-alt me-1"></i> End Date</label>
                                        <input type="datetime-local" name="dd_waktu_end[]" class="form-control form-control-sm" value="<?= esc($dlg['dd_waktu_end']); ?>" required>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted small mb-0">Data jadwal general belum tersedia.</p>
                        <?php endif; ?>

                        <div class="text-end mt-2">
                            <button type="submit" class="btn btn-warning text-dark btn-touch-target px-4 shadow-sm w-100 w-sm-auto">
                                <i class="fa fa-check-circle"></i> Simpan General Akses
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
    window.userRole = <?= session()->get('role_id') ?? 99 ?>;
    window.userNik = "<?= session()->get('nik') ?>";
    window.userName = "<?= session()->get('fullname') ?>";

    // =========================================================================
    // 🚀 KONFIGURASI MODULAR SWEETALERT2 & SUBMIT DEADLINE OFFCANVAS
    // =========================================================================
    const SwalAutoSuccess = Swal.mixin({
        icon: 'success',
        showConfirmButton: false,
        timer: 2000,
        timerProgressBar: true,
        width: '22rem',
        padding: '1.25rem',
        customClass: {
            popup: 'rounded-4 shadow',
            title: 'fs-5 fw-bold',
            htmlContainer: 'fs-6'
        }
    });

    function showSuccessDeadline(message) {
        SwalAutoSuccess.fire({
            title: 'Berhasil!',
            text: message
        });
    }

    // =========================================================================
    // 🚀 FLATPICKR: KALENDER HUMANIS & AUTO-FILL TANGGAL TTD
    // =========================================================================
    $('#tgl_musdes').flatpickr({
        locale: "id", // Bahasa Indonesia (Senin, Selasa, dll)
        altInput: true, // Aktifkan mode input bayangan
        altFormat: "d-m-Y", // 👁️ Tampilan untuk User (DD-MM-YYYY)
        dateFormat: "Y-m-d", // ⚙️ Tampilan untuk Backend (YYYY-MM-DD)
        defaultDate: "today", // Otomatis pilih hari ini
        onChange: function(selectedDates, dateStr, instance) {
            if (selectedDates.length > 0) {
                let d = selectedDates[0];
                let bulanIndo = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

                let tgl = d.getDate();
                let bln = bulanIndo[d.getMonth()];
                let thn = d.getFullYear();

                // Format output otomatis ke form TTD: "19 Oktober 2026"
                $('#tgl_ttd').val(tgl + ' ' + bln + ' ' + thn);
            }
        },
        onReady: function(selectedDates, dateStr, instance) {
            // Jalankan juga saat kalender pertama kali dirender
            if (selectedDates.length > 0) {
                let d = selectedDates[0];
                let bulanIndo = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                $('#tgl_ttd').val(d.getDate() + ' ' + bulanIndo[d.getMonth()] + ' ' + d.getFullYear());
            }
        }
    });

    $(document).ready(function() {
        // 1. Submit Form Usulan Akses
        $('#updateForm').on('submit', function(e) {
            e.preventDefault();
            const $btn = $(this).find('button[type="submit"]');
            const origHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Menyimpan...');

            $.ajax({
                url: '<?= base_url('updateBatch'); ?>',
                type: 'POST',
                data: $(this).serialize(),
                success: function() {
                    $btn.prop('disabled', false).html(origHtml);
                    showSuccessDeadline('Batas waktu Usulan Akses berhasil diperbarui!');

                    // Tutup offcanvas & muat ulang setelah 2 detik agar countdown langsung sinkron
                    setTimeout(() => {
                        location.reload();
                    }, 2000);
                },
                error: function(xhr) {
                    $btn.prop('disabled', false).html(origHtml);
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Menyimpan',
                        text: 'Terjadi kesalahan saat memperbarui jadwal usulan.',
                        width: '22rem'
                    });
                    console.error(xhr.responseText);
                }
            });
        });

        // 2. Submit Form General Akses
        $('#updateFormGen').on('submit', function(e) {
            e.preventDefault();
            const $btn = $(this).find('button[type="submit"]');
            const origHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Menyimpan...');

            $.ajax({
                url: '<?= base_url('updateBatchGen'); ?>',
                type: 'POST',
                data: $(this).serialize(),
                success: function() {
                    $btn.prop('disabled', false).html(origHtml);
                    showSuccessDeadline('Batas waktu General Akses berhasil diperbarui!');
                },
                error: function(xhr) {
                    $btn.prop('disabled', false).html(origHtml);
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Menyimpan',
                        text: 'Terjadi kesalahan saat memperbarui jadwal general.',
                        width: '22rem'
                    });
                    console.error(xhr.responseText);
                }
            });
        });
    });
</script>

<script src="<?= base_url('assets/js/usulan_bansos/usulan_bansos.deadline.js'); ?>?v=<?= @filemtime(FCPATH . 'assets/js/usulan_bansos/usulan_bansos.deadline.js') ?: '1'; ?>"></script>
<script src="<?= base_url('assets/js/usulan_bansos/usulan_bansos.table.js'); ?>?v=<?= @filemtime(FCPATH . 'assets/js/usulan_bansos/usulan_bansos.table.js') ?: '1'; ?>"></script>
<script src="<?= base_url('assets/js/usulan_bansos/usulan_bansos.form.js'); ?>?v=<?= @filemtime(FCPATH . 'assets/js/usulan_bansos/usulan_bansos.form.js') ?: '1'; ?>"></script>

<?= $this->endSection(); ?>