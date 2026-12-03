<?= $this->extend('templates/index'); ?>
<?= $this->section('content'); ?>
<?php
$roleId = (int) (session()->get('role_id') ?? 99);
$isSiksOperator = $roleId <= 3;
$canBulkSubmitted = $roleId <= 4;
?>

<style>
    #submittedBulkBar {
        position: sticky;
        top: 0;
        z-index: 1020;
        border-radius: 10px;
        background: linear-gradient(90deg, #1e293b 0%, #0f172a 100%);
        color: #fff;
        border: 1px solid rgba(255, 255, 255, 0.12);
        box-shadow: 0 6px 20px rgba(15, 23, 42, 0.22);
    }

    #tableSubmitted th.dt-col-checkbox,
    #tableSubmitted td.dt-col-checkbox {
        width: 38px !important;
        min-width: 38px;
        max-width: 38px;
        text-align: center !important;
        vertical-align: middle !important;
        padding: 0.45rem 0.25rem !important;
        cursor: pointer;
    }

    #tableSubmitted .submitted-chk-wrap {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        min-height: 24px;
    }

    #tableSubmitted .form-check-input.submitted-chk {
        float: none !important;
        margin: 0 !important;
        width: 1.12rem;
        height: 1.12rem;
        cursor: pointer;
        vertical-align: middle;
        flex-shrink: 0;
    }

    #tableSubmitted tbody tr.row-submitted-selected {
        background-color: rgba(13, 110, 253, 0.08) !important;
    }

    #tableSubmitted tbody tr.row-submitted-selected > td:nth-child(2) {
        box-shadow: inset 3px 0 0 #0d6efd;
    }
</style>

<div class="content-wrapper mt-0">
    <?= $this->include('dtsen/se/layout_nav') ?>

    <section class="content">
        <div class="card shadow-sm border-danger">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <?php if ($isSiksOperator): ?>
                        <div class="d-flex flex-wrap align-items-center gap-2" id="siksBridgeToolbar">
                            <span id="bridgeAgentStatus" class="badge bg-secondary">⚪ Bridge Lokal: Memeriksa...</span>
                            <button type="button" id="btnBridgeToken" class="btn btn-outline-dark btn-sm" title="Atur Token Local Bridge Agent">
                                <i class="fas fa-key"></i> Token
                            </button>
                            <button type="button" id="btnBridgeOpenBrowser" class="btn btn-outline-info btn-sm" title="Buka Browser Debug (Port 9222)">
                                <i class="fas fa-window-restore"></i> Buka Browser
                            </button>
                            <div class="input-group input-group-sm" style="width: auto;" title="Jumlah maksimal KK yang diproses saat Dry-Run atau Kirim Batch (1-200)">
                                <span class="input-group-text">Batch KK</span>
                                <input type="number" id="bridgeBatchLimit" class="form-control text-center" value="5" min="1" max="200" step="1" style="width: 72px;" aria-label="Jumlah KK untuk Dry-Run dan Kirim Batch">
                            </div>
                            <button type="button" id="btnBridgeDryRunBatch" class="btn btn-outline-primary btn-sm" disabled>
                                <i class="fas fa-vial"></i> Dry-Run (<span class="bridge-limit-label">5</span>)
                            </button>
                            <button type="button" id="btnBridgeAutoBatch" class="btn btn-success btn-sm" disabled>
                                <i class="fas fa-paper-plane"></i> Kirim Batch (<span class="bridge-limit-label">5</span>)
                            </button>
                            <button type="button" id="btnBridgeStop" class="btn btn-danger btn-sm d-none">
                                <i class="fas fa-stop"></i> Hentikan
                            </button>
                        </div>
                    <?php else: ?>
                        <div></div>
                    <?php endif; ?>

                    <button id="btnReloadSubmitted" class="btn btn-outline-warning btn-sm">
                        <i class="fas fa-sync-alt"></i> Muat Ulang
                    </button>
                </div>

                <?php if ($isSiksOperator): ?>
                    <div id="bridgeProgressCard" class="card border-primary mb-3 d-none">
                        <div class="card-body py-2 px-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span id="bridgeProgressMode" class="badge bg-primary">Batch</span>
                                    <span id="bridgeProgressRemainingBadge" class="badge bg-warning text-dark">Sisa Antrean: 0 KK</span>
                                    <span id="bridgeProgressCurrent" class="small fw-semibold text-dark">Memuat antrean...</span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <small id="bridgeProgressCounts" class="text-muted">Selesai: 0/0</small>
                                    <button type="button" id="btnCloseBridgeProgress" class="btn btn-sm btn-link text-muted p-0 text-decoration-none" title="Tutup ringkasan progres">&times;</button>
                                </div>
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div id="bridgeProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>
                    </div>
                    <div id="bridgeLogPanel" class="card bg-dark text-light mb-3 d-none">
                        <div class="card-header py-1 px-3 d-flex justify-content-between align-items-center">
                            <small class="fw-bold"><i class="fas fa-terminal me-1"></i> Log Eksekusi Bridge Lokal</small>
                            <button type="button" id="btnCloseBridgeLog" class="btn btn-sm btn-link text-light p-0 text-decoration-none">&times;</button>
                        </div>
                        <pre id="bridgeLogContent" class="mb-0 p-2 small" style="max-height: 180px; overflow-y: auto; white-space: pre-wrap; font-size: 0.78rem;"></pre>
                    </div>
                <?php endif; ?>

                <?php if ($canBulkSubmitted): ?>
                    <div id="submittedBulkBar" class="p-3 mb-3 d-none">
                        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2">
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <span class="badge bg-primary p-2 rounded-circle">
                                    <i class="fas fa-check-double"></i>
                                </span>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="fw-bold"><span id="submittedSelectedCount">0</span> Data Dipilih</span>
                                    <span id="submittedSelectedPendingBadge" class="badge bg-info text-dark">0 Antre</span>
                                    <span id="submittedSelectedIssueBadge" class="badge bg-warning text-dark">0 Error/Hold</span>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-outline-light" id="btnClearSubmittedSelection">
                                    <i class="fas fa-times me-1"></i> Batal Pilih
                                </button>
                                <button type="button" class="btn btn-sm btn-warning text-dark fw-semibold" id="btnBulkResetSiks">
                                    <i class="fas fa-redo me-1"></i> Reset ke Antre (<span class="submitted-selected-badge">0</span>)
                                </button>
                                <?php if ($isSiksOperator): ?>
                                    <button type="button" class="btn btn-sm btn-info text-dark fw-semibold" id="btnBulkDryRun" disabled>
                                        <i class="fas fa-vial me-1"></i> Dry-Run Terpilih (<span class="submitted-selected-badge">0</span>)
                                    </button>
                                    <button type="button" class="btn btn-sm btn-success fw-semibold" id="btnBulkAutoSend" disabled>
                                        <i class="fas fa-paper-plane me-1"></i> Kirim Terpilih (<span class="submitted-selected-badge">0</span>)
                                    </button>
                                <?php endif; ?>
                                <button type="button" class="btn btn-sm btn-danger fw-semibold" id="btnBulkDeleteUsulan">
                                    <i class="fas fa-trash-alt me-1"></i> Hapus Terpilih (<span class="submitted-selected-badge">0</span>)
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <table id="tableSubmitted" class="table table-striped table-hover nowrap w-100">
                    <thead class="text-center bg-info text-dark">
                        <tr>
                            <th></th>
                            <?php if ($canBulkSubmitted): ?>
                                <th class="dt-col-checkbox text-center">
                                    <span class="submitted-chk-wrap">
                                        <input type="checkbox" id="checkAllSubmitted" class="form-check-input submitted-chk" title="Pilih semua baris di halaman ini" aria-label="Pilih semua baris di halaman ini">
                                    </span>
                                </th>
                            <?php endif; ?>
                            <th>No.</th>
                            <th>Kepala Keluarga</th>
                            <th>No KK</th>
                            <th>Desil</th>
                            <th>Tanggal Dibuat</th>
                            <th>Petugas</th>
                            <th>SIKS-NG</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
    </section>
</div>

...

<script>
    $(document).ready(function() {

        function escapeHtmlAttr(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }

        // ==========================================
        // 🛡️ FUNGSI BANTUAN: SENSOR DATA SENSITIF (JS)
        // ==========================================
        function maskNumberJS(number) {
            if (!number || number === '-' || number === 'NOKKS') return number || '-';

            let numStr = number.toString().trim();
            if (numStr.length <= 8) return numStr;

            let masked = numStr.substring(0, 8) + '*'.repeat(numStr.length - 8);

            return `<span class="fw-bold text-primary" style="cursor:pointer;" 
                      onmouseenter="this.innerText='${numStr}'" 
                      onmouseleave="this.innerText='${masked}'" 
                      ontouchstart="this.innerText='${numStr}'" 
                      ontouchend="this.innerText='${masked}'" 
                      title="Tahan/Arahkan kursor untuk melihat utuh">${masked}</span>`;
        }

        const CAN_BULK_SUBMITTED = <?= $canBulkSubmitted ? 'true' : 'false' ?>;
        const IS_SIKS_OPERATOR = <?= $isSiksOperator ? 'true' : 'false' ?>;
        const NO_COL_IDX = CAN_BULK_SUBMITTED ? 2 : 1;
        const selectedSubmittedRows = new Map();
        let lastCheckedRowPos = null;
        let tableSubmitted = null;

        function getBulkBarHeight() {
            const bar = document.getElementById('submittedBulkBar');
            return (bar && !bar.classList.contains('d-none')) ? bar.offsetHeight : 0;
        }

        function syncSubmittedHeaderCheckbox() {
            if (!CAN_BULK_SUBMITTED) return;
            const $visibleChecks = $('#tableSubmitted tbody .row-submitted-checkbox');
            const totalVisible = $visibleChecks.length;
            const checkedVisible = $visibleChecks.filter(':checked').length;
            const $checkAll = $('#checkAllSubmitted');
            if (!$checkAll.length) return;

            if (totalVisible > 0 && checkedVisible === totalVisible) {
                $checkAll.prop('checked', true).prop('indeterminate', false);
            } else if (checkedVisible > 0) {
                $checkAll.prop('checked', false).prop('indeterminate', true);
            } else {
                $checkAll.prop('checked', false).prop('indeterminate', false);
            }
        }

        function updateSubmittedBulkUi(dtApi = null) {
            if (!CAN_BULK_SUBMITTED) return;
            const count = selectedSubmittedRows.size;
            let pendingCount = 0;
            let issueCount = 0;

            selectedSubmittedRows.forEach((meta) => {
                const st = String(meta?.siks_sync_status || 'pending').toLowerCase();
                if (st === 'hold_manual' || st === 'error') issueCount++;
                else pendingCount++;
            });

            $('#submittedSelectedCount').text(count);
            $('.submitted-selected-badge').text(count);
            $('#submittedSelectedPendingBadge').text(`${pendingCount} Antre`).toggleClass('d-none', pendingCount === 0);
            $('#submittedSelectedIssueBadge').text(`${issueCount} Error/Hold`).toggleClass('d-none', issueCount === 0);

            const $bar = $('#submittedBulkBar');
            if (count > 0) {
                $bar.removeClass('d-none');
            } else {
                $bar.addClass('d-none');
            }

            const dt = dtApi || tableSubmitted;
            if (dt && dt.fixedHeader) {
                dt.fixedHeader.headerOffset(getBulkBarHeight());
            }
            syncSubmittedHeaderCheckbox();
        }

        const submittedColumns = [{
                data: null,
                defaultContent: '',
                className: 'control text-center',
                width: '24px',
                orderable: false,
                searchable: false,
                responsivePriority: 1
            },
            ...(CAN_BULK_SUBMITTED ? [{
                data: 'id',
                className: 'dt-col-checkbox text-center',
                width: '38px',
                orderable: false,
                searchable: false,
                responsivePriority: 1,
                render: function(id, type, row) {
                    if (type !== 'display') return id;
                    const uid = String(id || '');
                    const checked = selectedSubmittedRows.has(uid) ? 'checked' : '';
                    return `<span class="submitted-chk-wrap"><input type="checkbox" class="form-check-input submitted-chk row-submitted-checkbox" value="${escapeHtmlAttr(uid)}" aria-label="Pilih usulan ${escapeHtmlAttr(row?.nama_kepala || uid)}" ${checked}></span>`;
                }
            }] : []),
            {
                data: null,
                defaultContent: '',
                className: 'text-center',
                width: '44px',
                orderable: false,
                searchable: false
            },
            {
                data: 'nama_kepala'
            },

            {
                data: 'no_kk_target',
                className: 'text-nowrap',
                render: function(noKK, type, row) {
                    if (!noKK) return '-';

                    // 🚀 KUNCI SAKTINYA DITARUH DI SINI MBAH!
                    // Kembalikan No KK asli khusus untuk mesin pencari (filter) dan pengurut (sort) DataTables
                    if (type === 'filter' || type === 'sort') {
                        return noKK;
                    }

                    // 🚀 Panggil fungsi penyensoran untuk tampilan (display)
                    let maskedKK = maskNumberJS(noKK);

                    return `
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-semibold">${maskedKK}</span>
                                <button 
                                    type="button"
                                    class="btn btn-outline-secondary btn-xs btnCopyNoKK"
                                    data-value="${noKK}"
                                    title="Salin No KK">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                        `;
                }
            },

            {
                data: 'kategori_desil',
                className: 'text-center',
                render: function(data) {
                    if (!data || data === '0' || data === '') {
                        return `<span class="badge bg-secondary px-2 py-1">-</span>`;
                    }

                    // Warnai badge sesuai tingkat prioritas (1-3 hijau, 4-5 kuning, >5 merah)
                    let bgClass = 'bg-danger';
                    if (data <= 3) bgClass = 'bg-success';
                    else if (data <= 5) bgClass = 'bg-warning text-dark';

                    return `<span class="badge ${bgClass} px-2 py-1 shadow-sm">Desil ${data}</span>`;
                }
            },
            {
                data: 'updated_at',
                visible: false,
                render: d => d ? new Date(d).toLocaleString('id-ID') : '-'
            },
            {
                data: 'created_by_name',
                render: function(name, type, row) {

                    const nope = row.created_by_nope || '';

                    // Jika tidak ada nomor → tampilkan nama biasa
                    if (!nope) return name || '-';

                    // Normalisasi nomor → ubah ke 62xxx
                    let phone = nope.replace(/\D/g, ""); // buang spasi / tanda
                    if (phone.startsWith("0")) phone = "62" + phone.substring(1);
                    else if (!phone.startsWith("62")) phone = "62" + phone;

                    return `
                            <a href="https://wa.me/${phone}" 
                            class="text-success fw-bold" 
                            target="_blank">
                                <i class="fab fa-whatsapp"></i> ${name}
                            </a>
                        `;
                }
            },

            {
                data: 'siks_sync_status',
                defaultContent: '',
                className: 'text-center text-nowrap',
                render: function(status, type, row) {
                    const st = (status || 'pending').toString();
                    const rawNote = (row.siks_sync_note || '').toString();
                    const note = escapeHtmlAttr(rawNote);
                    const namaKepala = escapeHtmlAttr(row.nama_kepala || '-');
                    const desilInfo = row.siks_desil_last ? `<div class="small text-muted mt-1">SIKS D${parseInt(row.siks_desil_last, 10)}</div>` : '';
                    const noKkSafe = escapeHtmlAttr(row.no_kk_target || '');
                    const rowTriggerBtns = `
                            <?php if ($isSiksOperator): ?>
                            <button type="button" class="btn btn-outline-primary btn-xs ms-1 btnRunSiksRow" data-id="${row.id}" data-kk="${noKkSafe}" data-mode="dry-run" title="Dry-Run KK ini di PC lokal">
                                <i class="fas fa-vial"></i>
                            </button>
                            <button type="button" class="btn btn-outline-success btn-xs ms-1 btnRunSiksRow" data-id="${row.id}" data-kk="${noKkSafe}" data-mode="auto" title="Kirim otomatis KK ini ke SIKS-NG & BPS">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                            <?php endif; ?>
                        `;

                    if (st === 'hold_manual') {
                        return `
                                <button type="button"
                                    class="badge bg-warning text-dark border-0 btnShowSiksNote"
                                    style="cursor: pointer;"
                                    data-id="${row.id}"
                                    data-status="hold_manual"
                                    data-kk="${noKkSafe}"
                                    data-nama="${namaKepala}"
                                    data-note="${note || 'Perlu cek manual sebelum Kirim'}"
                                    title="Klik untuk melihat detail kendala Form BPS">
                                    Hold Manual <i class="fas fa-info-circle ms-1"></i>
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-xs ms-1 btnResetSiks" data-id="${row.id}" title="Reset ke antrean SIKS-NG">
                                    <i class="fas fa-redo"></i>
                                </button>
                                ${rowTriggerBtns}
                                ${desilInfo}
                            `;
                    }

                    if (st === 'error') {
                        return `
                                <button type="button"
                                    class="badge bg-danger border-0 btnShowSiksNote"
                                    style="cursor: pointer;"
                                    data-id="${row.id}"
                                    data-status="error"
                                    data-kk="${noKkSafe}"
                                    data-nama="${namaKepala}"
                                    data-note="${note || 'Terjadi kegagalan sinkronisasi'}"
                                    title="Klik untuk melihat detail error">
                                    Error <i class="fas fa-info-circle ms-1"></i>
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-xs ms-1 btnResetSiks" data-id="${row.id}" title="Reset ke antrean SIKS-NG">
                                    <i class="fas fa-redo"></i>
                                </button>
                                ${rowTriggerBtns}
                                ${desilInfo}
                            `;
                    }

                    if (rawNote) {
                        return `
                                <button type="button"
                                    class="badge bg-info text-dark border-0 btnShowSiksNote"
                                    style="cursor: pointer;"
                                    data-id="${row.id}"
                                    data-status="pending"
                                    data-kk="${noKkSafe}"
                                    data-nama="${namaKepala}"
                                    data-note="${note}"
                                    title="Klik untuk melihat catatan SIKS-NG">
                                    Antre <i class="fas fa-info-circle ms-1"></i>
                                </button>
                                ${rowTriggerBtns}${desilInfo}
                            `;
                    }

                    return `<span class="badge bg-info text-dark">Antre</span>${rowTriggerBtns}${desilInfo}`;
                }
            },

            // PERBAIKAN DI SINI
            {
                data: 'id',
                render: function(id, type, row, meta) {
                    return `
                    <a href="/pembaruan-keluarga/lanjutkan/${id}" 
                       class="btn btn-success btn-sm">
                        <i class="fas fa-eye"></i> Lihat
                    </a>
                    <button class="btn btn-danger btn-sm btnDeleteUsulan" data-id="${row.id}">
                        <i class="fas fa-trash-alt"></i>
                    </button>
                `;
                }
            }
        ];

        // ========================= 🟢 TABLE SUBMITTED =========================
        tableSubmitted = $('#tableSubmitted').DataTable({
            ajax: {
                url: '/pembaruan-keluarga/data?submitted=1',
                type: 'GET',
                dataType: 'json',
                dataSrc: json => json.data || []
            },
            fixedHeader: {
                header: true,
                headerOffset: getBulkBarHeight()
            },
            order: [], // 🚀 Jangan paksa sort di kolom No
            // 🚀 KUNCI NOMOR URUT AGAR TIDAK TERPENGARUH SORTING KOLOM LAIN
            drawCallback: function(settings) {
                var api = this.api();
                var info = api.page.info();
                api.column(NO_COL_IDX, { page: 'current', search: 'applied', order: 'applied' }).nodes().each(function(cell, i) {
                    cell.innerHTML = formatRibuanID(info.start + i + 1);
                });

                if (CAN_BULK_SUBMITTED) {
                    api.rows({ page: 'current' }).every(function() {
                        const rowData = this.data() || {};
                        const uid = String(rowData.id || '');
                        const isSelected = uid !== '' && selectedSubmittedRows.has(uid);
                        if (isSelected) {
                            selectedSubmittedRows.set(uid, rowData);
                        }
                        const $tr = $(this.node());
                        $tr.toggleClass('row-submitted-selected', isSelected);
                        $tr.find('.row-submitted-checkbox').prop('checked', isSelected);
                    });
                    syncSubmittedHeaderCheckbox();
                    updateSubmittedBulkUi(api);
                }
            },
            columns: submittedColumns,
            responsive: {
                details: {
                    type: 'column',
                    target: 0
                }
            },
            pageLength: 10
        });

        // ========================= 📋 COPY NO KK =========================
        $(document).on('click', '.btnCopyNoKK', function() {
            const value = $(this).data('value');

            if (!value) return;

            navigator.clipboard.writeText(value).then(() => {
                Swal.fire({
                    icon: 'success',
                    title: 'Tersalin',
                    text: 'No. KK ' + value + ' berhasil disalin ke clipboard',
                    timer: 1500,
                    showConfirmButton: false,
                    toast: true,
                    position: 'top'
                });
            }).catch(() => {
                Swal.fire('Gagal', 'Tidak dapat menyalin No. KK', 'error');
            });
        });

        // ========================= 🔄 AUTO-SYNC TABEL SUBMITTED TANPA RELOAD HALAMAN =========================
        let lastSubmittedSignature = '';
        let submittedSyncInFlight = false;
        let lastSubmittedSyncAt = 0;

        function buildSubmittedSignature(rows) {
            if (!Array.isArray(rows) || rows.length === 0) return 'empty';
            return rows.map((r) => [
                r?.id ?? '',
                r?.status ?? '',
                r?.updated_at ?? '',
                r?.siks_sync_status ?? '',
                r?.siks_sync_note ?? '',
                r?.siks_desil_last ?? '',
                r?.kategori_desil ?? ''
            ].join('|')).join(';;');
        }

        function reconcileSubmittedSelection(rows) {
            if (!CAN_BULK_SUBMITTED || !Array.isArray(rows)) return;
            const freshById = new Map();
            rows.forEach((r) => {
                if (r && r.id !== undefined && r.id !== null) {
                    freshById.set(String(r.id), r);
                }
            });
            Array.from(selectedSubmittedRows.keys()).forEach((uid) => {
                if (freshById.has(uid)) {
                    selectedSubmittedRows.set(uid, freshById.get(uid));
                } else {
                    selectedSubmittedRows.delete(uid);
                }
            });
            updateSubmittedBulkUi();
        }

        tableSubmitted.on('xhr.dt', function(e, settings, json) {
            if (json && Array.isArray(json.data)) {
                lastSubmittedSignature = buildSubmittedSignature(json.data);
                lastSubmittedSyncAt = Date.now();
                reconcileSubmittedSelection(json.data);
            }
        });

        async function checkSubmittedUpdates(forceNow = false) {
            if (submittedSyncInFlight || document.hidden) return;
            if (!forceNow && typeof Swal !== 'undefined' && Swal.isVisible()) return;
            if (forceNow && (Date.now() - lastSubmittedSyncAt) < 1000) return;

            submittedSyncInFlight = true;
            try {
                const resp = await fetch(`/pembaruan-keluarga/data?submitted=1&_=${Date.now()}`, {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Accept': 'application/json' }
                });
                if (!resp.ok) return;
                const json = await resp.json().catch(() => null);
                if (!json || !Array.isArray(json.data)) return;

                const nextSignature = buildSubmittedSignature(json.data);
                if (nextSignature !== lastSubmittedSignature) {
                    lastSubmittedSignature = nextSignature;
                    reconcileSubmittedSelection(json.data);
                    tableSubmitted.clear();
                    tableSubmitted.rows.add(json.data);
                    tableSubmitted.draw(false);
                }
                lastSubmittedSyncAt = Date.now();
            } catch {
                // Abaikan error jaringan sementara saat polling latar belakang
            } finally {
                submittedSyncInFlight = false;
            }
        }

        setInterval(() => checkSubmittedUpdates(false), 5000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) checkSubmittedUpdates(false);
        });
        window.addEventListener('focus', () => checkSubmittedUpdates(false));

        // ========================= 🔄 RELOAD TABEL SUBMITTED =========================
        $('#btnReloadSubmitted').on('click', function() {
            tableSubmitted.ajax.reload(null, false);
            const btn = $(this);
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Memuat...');
            setTimeout(() => {
                btn.prop('disabled', false).html('<i class="fas fa-sync-alt"></i> Muat Ulang');
            }, 800);
        });

        // ========================= 🔥 HAPUS USULAN SUBMITTED =========================
        $(document).on('click', '.btnDeleteUsulan', function() {
            let idUsulan = $(this).data('id');

            Swal.fire({
                title: 'Hapus Data Submitted?',
                html: 'Tindakan ini akan menghapus data secara <b>permanen</b> dan tidak dapat dibatalkan.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="fas fa-trash-alt"></i> Ya, Hapus!',
                cancelButtonText: 'Batal',
                reverseButtons: true, // Tombol Ya di kanan
                width: '320px', // 📱 Mobile friendly
                customClass: {
                    title: 'fs-5',
                    htmlContainer: 'fs-6 text-muted'
                }
            }).then((result) => {
                if (result.isConfirmed) {

                    // 🚀 Munculkan loading agar tidak diklik ganda
                    Swal.fire({
                        title: 'Menghapus...',
                        text: 'Mohon tunggu sebentar',
                        allowOutsideClick: false,
                        width: '300px',
                        didOpen: () => Swal.showLoading()
                    });

                    // 🚀 Kirim request POST standar (bukan JSON murni)
                    $.ajax({
                        // 💡 PERBAIKAN: Hapus "baseUrl +" karena tidak terdefinisi di view ini
                        url: '/pembaruan-keluarga/delete-keluarga',
                        type: 'POST',
                        data: {
                            id: idUsulan
                        },
                        dataType: 'json',
                        success: function(res) {
                            if (res.status) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Terhapus!',
                                    text: res.message,
                                    timer: 1500,
                                    showConfirmButton: false,
                                    width: '300px'
                                });
                                // 💡 Sesuaikan dengan nama variabel tabel di file masing-masing:
                                // Gunakan tableDraft.ajax.reload(null, false); untuk v_draft.php
                                // Gunakan tableSubmitted.ajax.reload(null, false); untuk v_submitted.php
                                if (typeof tableDraft !== 'undefined') tableDraft.ajax.reload(null, false);
                                if (typeof tableSubmitted !== 'undefined') tableSubmitted.ajax.reload(null, false);
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Gagal',
                                    text: res.message,
                                    width: '320px'
                                });
                            }
                        },
                        error: function() {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error Server',
                                text: 'Terjadi kesalahan saat menghubungi server.',
                                width: '320px'
                            });
                        }
                    });
                }
            });
        });

        // ========================= 🤖 DETAIL CATATAN & RESET ANTREAN SIKS-NG =========================
        function resetSiksStatus(idUsulan, triggerBtn) {
            if (!idUsulan) return;
            if (triggerBtn) triggerBtn.prop('disabled', true);

            $.ajax({
                url: '/pembaruan-keluarga/siks-status',
                type: 'POST',
                data: {
                    usulan_id: idUsulan,
                    status: 'pending',
                    note: ''
                },
                dataType: 'json',
                success: function(res) {
                    if (res && res.status === 'success') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Diantrekan Ulang',
                            text: 'Status SIKS-NG direset ke Antre.',
                            timer: 1400,
                            showConfirmButton: false,
                            toast: true,
                            position: 'top'
                        });
                        tableSubmitted.ajax.reload(null, false);
                    } else {
                        if (triggerBtn) triggerBtn.prop('disabled', false);
                        Swal.fire('Gagal', (res && res.message) || 'Tidak dapat mereset status SIKS-NG.', 'error');
                    }
                },
                error: function(xhr) {
                    if (triggerBtn) triggerBtn.prop('disabled', false);
                    const serverMsg = (xhr && xhr.responseJSON && xhr.responseJSON.message)
                        ? xhr.responseJSON.message
                        : (xhr && xhr.status ? `Gagal menghubungi server (HTTP ${xhr.status}).` : 'Gagal menghubungi server.');
                    const title = (xhr && xhr.status === 403) ? 'Akses Ditolak' : 'Error';
                    Swal.fire(title, serverMsg, 'error');
                }
            });
        }

        function humanizeSiksNote(rawNote) {
            const raw = String(rawNote || '').trim();
            if (!raw) {
                return {
                    badge: '',
                    message: 'Belum ada rincian kendala untuk usulan ini.',
                    advice: '',
                    technical: ''
                };
            }

            const bpsMatch = raw.match(/^(.*?)\s+masih memiliki error validasi BPS:\s*(.+)$/is);
            if (bpsMatch) {
                return {
                    badge: bpsMatch[1].trim(),
                    sectionLabel: 'Pesan dari Form BPS:',
                    message: bpsMatch[2].trim(),
                    advice: 'Silakan perbaiki data keluarga di SINDEN terlebih dahulu, lalu klik "Reset ke Antre" untuk mencoba ulang.',
                    technical: ''
                };
            }

            if (/page\.waitForURL|waiting for navigation/i.test(raw)) {
                return {
                    badge: 'Koneksi / Halaman Lambat',
                    sectionLabel: 'Penjelasan:',
                    message: 'Halaman formulir BPS gagal berpindah atau terlalu lama dimuat.',
                    advice: 'Biasanya server Kemensos/BPS sedang sibuk atau koneksi internet melambat. Klik "Reset ke Antre" lalu coba kirim ulang beberapa saat lagi.',
                    technical: raw
                };
            }

            if (/waitForEvent.*page|waiting for event "page"/i.test(raw)) {
                return {
                    badge: 'Tab Form BPS Tidak Terbuka',
                    sectionLabel: 'Penjelasan:',
                    message: 'Tab formulir BPS tidak kunjung muncul setelah tombol Pemutakhiran Data diklik.',
                    advice: 'Pastikan sesi login SIKS-NG masih aktif dan pop-up browser diizinkan, lalu klik "Reset ke Antre" dan coba lagi.',
                    technical: raw
                };
            }

            if (/locator\.waitFor.*Selanjutnya|Tombol navigasi.*Selanjutnya.*nonaktif/i.test(raw)) {
                return {
                    badge: 'Isian Form Belum Lengkap',
                    sectionLabel: 'Penjelasan:',
                    message: 'Tombol "Selanjutnya" di formulir BPS belum muncul/aktif karena masih ada kolom wajib yang belum terisi.',
                    advice: 'Klik "Perbaiki Data SINDEN" untuk mengecek kelengkapan alamat, koordinat, rumah, atau anggota keluarga.',
                    technical: raw
                };
            }

            if (/Timeout\s+\d+ms\s+exceeded|waitForSelector|locator\.waitFor/i.test(raw)) {
                return {
                    badge: 'Batas Waktu Tunggu Habis',
                    sectionLabel: 'Penjelasan:',
                    message: 'Halaman SIKS-NG atau BPS membutuhkan waktu terlalu lama untuk merespons.',
                    advice: 'Klik "Reset ke Antre" dan jalankan ulang saat koneksi ke server Kemensos/BPS lebih stabil.',
                    technical: raw
                };
            }

            if (/Target page, context or browser has been closed|Target closed|Execution context was destroyed/i.test(raw)) {
                return {
                    badge: 'Jendela Browser Terputus',
                    sectionLabel: 'Penjelasan:',
                    message: 'Tab atau jendela browser tertutup sebelum pengisian selesai.',
                    advice: 'Pastikan jendela browser operator tetap terbuka selama proses berlangsung, lalu klik "Reset ke Antre".',
                    technical: raw
                };
            }

            if (/Failed to fetch|NetworkError|ERR_NETWORK|ERR_INTERNET_DISCONNECTED|ERR_CONNECTION_/i.test(raw)) {
                return {
                    badge: 'Koneksi ke SINDEN Terputus',
                    sectionLabel: 'Penjelasan:',
                    message: 'Browser gagal mengambil data atau foto dari server SINDEN karena koneksi internet sempat terputus atau tab sedang dimuat ulang.',
                    advice: 'Data warga tidak rusak. Pastikan koneksi internet stabil dan tab SINDEN tetap terbuka, lalu klik "Reset ke Antre" untuk mencoba ulang.',
                    technical: raw
                };
            }

            const optMatch = raw.match(/Opsi "([^"]+)" tidak ditemukan pada pertanyaan "([^"]+)"/i);
            if (optMatch) {
                return {
                    badge: 'Pilihan Tidak Cocok di Form BPS',
                    sectionLabel: 'Penjelasan:',
                    message: `Pilihan "${optMatch[1]}" di SINDEN tidak tersedia pada pertanyaan "${optMatch[2]}" di Form BPS.`,
                    advice: 'Klik "Perbaiki Data SINDEN" untuk menyesuaikan data agar cocok dengan pilihan pada Form BPS.',
                    technical: raw
                };
            }

            if (/SV-DTSENBE-|SIKS-NG menolak permintaan/i.test(raw)) {
                return {
                    badge: 'Server SIKS-NG Sedang Sibuk',
                    sectionLabel: 'Penjelasan:',
                    message: 'Server Kemensos (SIKS-NG) sedang membatasi atau menolak permintaan untuk data ini sementara waktu.',
                    advice: 'Tunggu beberapa saat lalu klik "Reset ke Antre" untuk mencoba kirim ulang.',
                    technical: raw
                };
            }

            if (/belum login|sesi.*(?:habis|berakhir)|redirect ke \/login/i.test(raw)) {
                return {
                    badge: 'Sesi Login Berakhir',
                    sectionLabel: 'Penjelasan:',
                    message: 'Akun SINDEN atau SIKS-NG di browser operator sudah keluar (logout otomatis).',
                    advice: 'Silakan login kembali di jendela browser khusus operator, lalu klik "Reset ke Antre".',
                    technical: raw
                };
            }

            const cleaned = raw.split(/\n=+\s*logs\s*=+/i)[0].trim();
            return {
                badge: '',
                sectionLabel: 'Keterangan:',
                message: cleaned || raw,
                advice: '',
                technical: cleaned !== raw ? raw : ''
            };
        }

        $(document).on('click', '.btnShowSiksNote', function() {
            const btn = $(this);
            const idUsulan = Number(btn.attr('data-id') || 0);
            const status = String(btn.attr('data-status') || 'hold_manual');
            const rawNote = String(btn.attr('data-note') || '').trim();
            const namaKepala = escapeHtmlAttr(btn.attr('data-nama') || '-');
            const rawKk = String(btn.attr('data-kk') || '').trim();
            const maskedKk = rawKk.length > 8 ? escapeHtmlAttr(rawKk.substring(0, 8) + '*'.repeat(rawKk.length - 8)) : escapeHtmlAttr(rawKk || '-');

            const statusMeta = status === 'error'
                ? { label: 'Kendala Pengiriman SIKS-NG', icon: 'error', boxClass: 'alert-danger' }
                : status === 'hold_manual'
                ? { label: 'Perlu Pengecekan Manual', icon: 'warning', boxClass: 'alert-warning text-dark' }
                : { label: 'Catatan Antrean SIKS-NG', icon: 'info', boxClass: 'alert-info text-dark' };

            const parsed = humanizeSiksNote(rawNote);
            const badgeHtml = parsed.badge
                ? `<div class="mb-2"><span class="badge bg-secondary">${escapeHtmlAttr(parsed.badge)}</span></div>`
                : '';
            const sectionLabelHtml = parsed.sectionLabel
                ? `<div class="fw-semibold small text-uppercase mb-1">${escapeHtmlAttr(parsed.sectionLabel)}</div>`
                : '';
            const adviceHtml = parsed.advice
                ? `<div class="mt-2 pt-2 border-top small"><i class="fas fa-lightbulb me-1"></i> <strong>Saran:</strong> ${escapeHtmlAttr(parsed.advice)}</div>`
                : '';
            const technicalHtml = parsed.technical
                ? `<details class="mt-2 text-start small text-muted">
                        <summary style="cursor: pointer;">Lihat detail teknis (untuk admin IT)</summary>
                        <pre class="bg-light border rounded p-2 mt-1 mb-0" style="white-space: pre-wrap; font-size: 0.75rem; user-select: text;">${escapeHtmlAttr(parsed.technical)}</pre>
                   </details>`
                : '';

            const detailHtml = `
                ${badgeHtml}
                <div class="alert ${statusMeta.boxClass} mb-0 text-start" style="user-select: text;">
                    ${sectionLabelHtml}
                    <div>${escapeHtmlAttr(parsed.message)}</div>
                    ${adviceHtml}
                </div>
                ${technicalHtml}
            `;

            Swal.fire({
                icon: statusMeta.icon,
                title: statusMeta.label,
                html: `
                    <div class="text-start small text-muted mb-2">
                        <strong>Kepala Keluarga:</strong> ${namaKepala}<br>
                        <strong>No. KK:</strong> <code>${maskedKk}</code>
                    </div>
                    ${detailHtml}
                `,
                width: '560px',
                showCancelButton: true,
                showDenyButton: idUsulan > 0 && status !== 'pending',
                confirmButtonText: '<i class="fas fa-edit me-1"></i> Perbaiki Data SINDEN',
                denyButtonText: '<i class="fas fa-redo me-1"></i> Reset ke Antre',
                cancelButtonText: 'Tutup',
                confirmButtonColor: '#198754',
                denyButtonColor: '#6c757d'
            }).then((result) => {
                if (result.isConfirmed && idUsulan > 0) {
                    window.location.href = `/pembaruan-keluarga/lanjutkan/${idUsulan}`;
                } else if (result.isDenied && idUsulan > 0) {
                    resetSiksStatus(idUsulan, null);
                }
            });
        });

        $(document).on('click', '.btnResetSiks', function() {
            const btn = $(this);
            const idUsulan = btn.data('id');
            resetSiksStatus(idUsulan, btn);
        });

        <?php if ($isSiksOperator): ?>
        // ========================= 🖥️ LOCAL BRIDGE AGENT CLIENT (127.0.0.1:47822) =========================
        const BRIDGE_URL = 'http://127.0.0.1:47822';
        const BRIDGE_TOKEN_KEY = 'sinden_siks_bridge_token';
        const BRIDGE_LIMIT_KEY = 'sinden_siks_batch_limit';
        let bridgePollTimer = null;
        let bridgeWasBusy = false;
        let lastBridgeLogCheckLen = 0;
        let bridgeProgressDismissed = false;
        let bridgeActiveRequestedLimit = 0;

        function clampBatchLimit(val) {
            const parsed = parseInt(val, 10);
            if (!Number.isFinite(parsed) || parsed < 1) return 5;
            return Math.min(200, parsed);
        }

        function syncBatchLimitUi(persist = false) {
            const $input = $('#bridgeBatchLimit');
            const raw = ($input.val() || '').toString().trim();
            const valid = clampBatchLimit(raw);
            if (persist || raw !== '') {
                $('.bridge-limit-label').text(valid);
            }
            if (persist) {
                $input.val(valid);
                localStorage.setItem(BRIDGE_LIMIT_KEY, String(valid));
            }
            return valid;
        }

        (function initBridgeBatchLimit() {
            const savedLimit = clampBatchLimit(localStorage.getItem(BRIDGE_LIMIT_KEY) || 5);
            $('#bridgeBatchLimit').val(savedLimit);
            $('.bridge-limit-label').text(savedLimit);
        })();

        function getBridgeToken() {
            return (localStorage.getItem(BRIDGE_TOKEN_KEY) || '').trim();
        }

        async function askBridgeToken() {
            const { value: token } = await Swal.fire({
                title: 'Token Local Bridge Agent',
                input: 'password',
                inputLabel: 'Masukkan token dari jendela start-agent.ps1 (tersimpan hanya di browser PC ini)',
                inputValue: getBridgeToken(),
                inputPlaceholder: 'Tempel 48-karakter token lokal...',
                showCancelButton: true,
                confirmButtonText: 'Simpan Token',
                cancelButtonText: 'Batal'
            });
            if (typeof token === 'string' && token.trim().length >= 16) {
                localStorage.setItem(BRIDGE_TOKEN_KEY, token.trim());
                Swal.fire({ icon: 'success', title: 'Token tersimpan lokal', timer: 1200, showConfirmButton: false, toast: true, position: 'top' });
                return token.trim();
            }
            return '';
        }

        function parseProgressFromLogs(logs) {
            const p = {
                requestedLimit: bridgeActiveRequestedLimit || 0,
                total: 0,
                currentIndex: 0,
                completed: 0,
                remaining: 0,
                succeeded: 0,
                holdManual: 0,
                errored: 0,
                currentKk: '',
                currentNama: '',
                currentStep: '',
            };
            if (!Array.isArray(logs)) return p;
            for (const rawLine of logs) {
                const text = String(rawLine || '').trim();
                if (!text) continue;
                const qm = text.match(/Antrean SINDEN ditemukan:\s*(\d+)\s*KK/i);
                if (qm) {
                    p.total = Number(qm[1]) || 0;
                    p.remaining = Math.max(0, p.total - p.completed);
                    continue;
                }
                const im = text.match(/---\s*\[(\d+)\/(\d+)\]\s*Usulan\s*#(\d+)\s*\|\s*KK\s*([^|]+)\|\s*(.+?)\s*---/);
                if (im) {
                    p.currentIndex = Number(im[1]) || 0;
                    p.total = Number(im[2]) || p.total;
                    p.currentKk = im[4].trim();
                    p.currentNama = im[5].trim();
                    p.currentStep = 'Menyiapkan data';
                    p.remaining = Math.max(0, p.total - p.completed);
                    continue;
                }
                const sm = text.match(/\[Step\s*([1-5])\]/i);
                if (sm) {
                    p.currentStep = `Step ${sm[1]}`;
                    continue;
                }
                if (/Foto sementara disiapkan/i.test(text)) {
                    p.currentStep = 'Membuka SIKS-NG';
                    continue;
                }
                if (/Selesai KK\s+.*status=synced|\[DRY-RUN\]\s*Selesai aman untuk KK|\[DRY-RUN\]\s*Melewati Apply SINDEN/i.test(text)) {
                    p.succeeded += 1;
                    p.completed += 1;
                    p.currentStep = 'Selesai';
                    p.remaining = Math.max(0, p.total - p.completed);
                    continue;
                }
                if (/ditandai\s+hold_manual\s*:/i.test(text)) {
                    p.holdManual += 1;
                    p.completed += 1;
                    p.currentStep = 'Hold Manual';
                    p.remaining = Math.max(0, p.total - p.completed);
                    continue;
                }
                if (/ditandai\s+error\s*:|Gagal menyelesaikan Apply\/Desil/i.test(text)) {
                    p.errored += 1;
                    p.completed += 1;
                    p.currentStep = 'Error';
                    p.remaining = Math.max(0, p.total - p.completed);
                }
            }
            return p;
        }

        function resolveBridgeProgress(data = {}) {
            const p = data && data.progress && typeof data.progress === 'object' ? data.progress : null;
            if (p && ((Number(p.total) || 0) > 0 || (Number(p.requestedLimit) || 0) > 0 || (Number(p.completed) || 0) > 0)) {
                const total = Number(p.total) || 0;
                const completed = Number(p.completed) || 0;
                return {
                    ...p,
                    total,
                    completed,
                    remaining: p.remaining !== undefined ? Math.max(0, Number(p.remaining) || 0) : Math.max(0, total - completed),
                    succeeded: Number(p.succeeded) || 0,
                    holdManual: Number(p.holdManual) || 0,
                    errored: Number(p.errored) || 0,
                    currentIndex: Number(p.currentIndex) || 0,
                };
            }
            return parseProgressFromLogs(data?.logs);
        }

        function renderBridgeProgress(online, data = {}) {
            const $card = $('#bridgeProgressCard');
            if (!$card.length) return;

            const busy = Boolean(online && data.busy);
            const prog = resolveBridgeProgress(data);
            const hasStats = prog.total > 0 || prog.completed > 0 || (busy && (prog.requestedLimit > 0 || bridgeActiveRequestedLimit > 0));

            if (!hasStats || bridgeProgressDismissed) {
                if (!busy && !hasStats) $card.addClass('d-none');
                if (bridgeProgressDismissed) $card.addClass('d-none');
                return;
            }

            $card.removeClass('d-none');
            const isDry = data.mode === 'dry-run';
            const modeLabel = isDry ? 'Dry-Run' : (data.mode === 'auto' ? 'Kirim Batch' : 'Batch');
            $('#bridgeProgressMode')
                .attr('class', `badge ${isDry ? 'bg-primary' : 'bg-success'}`)
                .text(modeLabel);

            const total = prog.total;
            const remaining = total > 0 ? prog.remaining : (busy ? (prog.requestedLimit || bridgeActiveRequestedLimit || 0) : 0);
            const pct = total > 0 ? Math.min(100, Math.round((prog.completed / total) * 100)) : (busy ? 5 : 100);

            $('#bridgeProgressRemainingBadge')
                .attr('class', `badge ${remaining > 0 ? 'bg-warning text-dark' : 'bg-success'}`)
                .text(remaining > 0 ? `Sisa Antrean: ${remaining} KK` : 'Sisa Antrean: 0 KK (Selesai)');

            let currentText = 'Memuat antrean dari SINDEN...';
            if (busy) {
                if (prog.currentIndex > 0 && total > 0) {
                    const who = [prog.currentNama, prog.currentKk ? `(${prog.currentKk})` : ''].filter(Boolean).join(' ');
                    const stepInfo = prog.currentStep ? ` • ${prog.currentStep}` : '';
                    currentText = `Memproses ${prog.currentIndex}/${total}: ${who}${stepInfo}`;
                } else if (total > 0) {
                    currentText = `Menyiapkan antrean (${total} KK)...`;
                }
            } else if (total > 0) {
                currentText = `Batch selesai (${prog.completed}/${total} KK diproses)`;
            }
            $('#bridgeProgressCurrent').text(currentText);

            const parts = [`Selesai: ${prog.completed}/${total || prog.completed}`, `Berhasil: ${prog.succeeded}`];
            if (prog.holdManual > 0) parts.push(`Hold: ${prog.holdManual}`);
            if (prog.errored > 0) parts.push(`Error: ${prog.errored}`);
            $('#bridgeProgressCounts').text(parts.join(' • '));

            const $bar = $('#bridgeProgressBar');
            $bar.css('width', `${pct}%`).attr('aria-valuenow', pct);
            if (busy) {
                $bar.attr('class', `progress-bar progress-bar-striped progress-bar-animated ${isDry ? 'bg-primary' : 'bg-success'}`);
            } else {
                const barTone = prog.errored > 0 ? 'bg-warning' : 'bg-success';
                $bar.attr('class', `progress-bar ${barTone}`);
            }
        }

        function setBridgeUiState(online, data = {}) {
            const $badge = $('#bridgeAgentStatus');
            const busy = Boolean(data.busy);
            if (!online) {
                $badge.attr('class', 'badge bg-secondary').text('⚪ Bridge Lokal: Offline');
                $('#btnBridgeDryRunBatch, #btnBridgeAutoBatch, #btnBulkDryRun, #btnBulkAutoSend').prop('disabled', true);
                $('#bridgeBatchLimit').prop('disabled', false);
                $('#btnBridgeStop').addClass('d-none');
                return;
            }
            if (busy) {
                const prog = resolveBridgeProgress(data);
                const progressText = prog.total > 0
                    ? `🟡 Berjalan (${prog.completed}/${prog.total} • Sisa ${prog.remaining} KK)`
                    : '🟡 Bridge Lokal: Berjalan...';
                $badge.attr('class', 'badge bg-warning text-dark').text(progressText);
                $('#btnBridgeDryRunBatch, #btnBridgeAutoBatch, #bridgeBatchLimit, #btnBulkDryRun, #btnBulkAutoSend').prop('disabled', true);
                $('#btnBridgeStop').removeClass('d-none');
            } else {
                const cdpText = data.browserReady ? 'Siap (Browser OK)' : 'Siap (Browser Belum Dibuka)';
                $badge.attr('class', data.browserReady ? 'badge bg-success' : 'badge bg-info text-dark').text(`🟢 Bridge Lokal: ${cdpText}`);
                $('#btnBridgeDryRunBatch, #btnBridgeAutoBatch, #bridgeBatchLimit, #btnBulkDryRun, #btnBulkAutoSend').prop('disabled', false);
                $('#btnBridgeStop').addClass('d-none');
            }
            renderBridgeProgress(online, data);
        }

        async function refreshBridgeHealth() {
            try {
                const resp = await fetch(`${BRIDGE_URL}/health`, { method: 'GET' });
                if (!resp.ok) throw new Error('offline');
                const data = await resp.json();
                setBridgeUiState(true, data);
                if (data.busy && !bridgePollTimer) {
                    startBridgeStatusPolling();
                }
                return data;
            } catch {
                setBridgeUiState(false);
                return null;
            }
        }

        async function fetchBridgeStatus() {
            const token = getBridgeToken();
            if (!token) return null;
            try {
                const resp = await fetch(`${BRIDGE_URL}/status`, {
                    headers: { 'X-Bridge-Token': token }
                });
                if (!resp.ok) return null;
                const data = await resp.json();
                setBridgeUiState(true, data);
                if (Array.isArray(data.logs) && data.logs.length > 0) {
                    $('#bridgeLogPanel').removeClass('d-none');
                    const el = document.getElementById('bridgeLogContent');
                    el.textContent = data.logs.join('\n');
                    el.scrollTop = el.scrollHeight;

                    if (data.logs.length < lastBridgeLogCheckLen) {
                        lastBridgeLogCheckLen = 0;
                    }
                    if (data.logs.length > lastBridgeLogCheckLen) {
                        const newLines = data.logs.slice(lastBridgeLogCheckLen);
                        lastBridgeLogCheckLen = data.logs.length;
                        const hasRowStateEvent = newLines.some((line) =>
                            /status=synced|diturunkan ke urutan bawah|ditandai hold_manual|ditandai error|Auto-Padan SINDEN|BPS konfirmasi sukses/i.test(line)
                        );
                        if (hasRowStateEvent) {
                            checkSubmittedUpdates(true);
                        }
                    }
                } else {
                    lastBridgeLogCheckLen = 0;
                }
                if (data.busy) {
                    bridgeWasBusy = true;
                } else if (bridgeWasBusy) {
                    bridgeWasBusy = false;
                    stopBridgeStatusPolling();
                    checkSubmittedUpdates(true);
                }
                return data;
            } catch {
                stopBridgeStatusPolling();
                setBridgeUiState(false);
                return null;
            }
        }

        function startBridgeStatusPolling() {
            if (bridgePollTimer) return;
            bridgeWasBusy = true;
            fetchBridgeStatus();
            bridgePollTimer = setInterval(fetchBridgeStatus, 1800);
        }

        function stopBridgeStatusPolling() {
            if (bridgePollTimer) {
                clearInterval(bridgePollTimer);
                bridgePollTimer = null;
            }
        }

        async function triggerLocalRunner(payload) {
            let token = getBridgeToken();
            if (!token) {
                token = await askBridgeToken();
                if (!token) return false;
            }

            const bulkCount = Array.isArray(payload.usulan_ids) ? payload.usulan_ids.length : 0;

            if (payload.mode === 'auto') {
                const confirmText = payload.kk
                    ? `KK ${payload.kk} akan diisi dan dikirim hingga BPS + Apply SINDEN.`
                    : bulkCount > 0
                        ? `${bulkCount} KK terpilih akan diisi dan dikirim hingga BPS + Apply SINDEN.`
                        : `Antrean (maks ${payload.limit || 5} KK) akan diproses otomatis.`;
                const confirm = await Swal.fire({
                    title: 'Kirim Otomatis ke SIKS-NG?',
                    text: confirmText,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Jalankan',
                    cancelButtonText: 'Batal'
                });
                if (!confirm.isConfirmed) return false;
            }

            try {
                const resp = await fetch(`${BRIDGE_URL}/run`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Bridge-Token': token
                    },
                    body: JSON.stringify({
                        ...payload,
                        sinden_url: window.location.origin
                    })
                });
                const res = await resp.json().catch(() => ({}));
                if (resp.status === 401) {
                    await askBridgeToken();
                    return false;
                }
                if (!resp.ok || !res.ok) {
                    Swal.fire('Gagal Memicu Bridge', res.message || `HTTP ${resp.status}`, 'warning');
                    return false;
                }
                bridgeProgressDismissed = false;
                bridgeActiveRequestedLimit = payload.kk
                    ? 1
                    : bulkCount > 0
                        ? Math.min(200, bulkCount)
                        : clampBatchLimit(payload.limit || 5);
                renderBridgeProgress(true, {
                    busy: true,
                    mode: payload.mode,
                    progress: {
                        requestedLimit: bridgeActiveRequestedLimit,
                        total: 0,
                        currentIndex: 0,
                        completed: 0,
                        remaining: bridgeActiveRequestedLimit,
                        succeeded: 0,
                        holdManual: 0,
                        errored: 0
                    }
                });
                $('#bridgeLogPanel').removeClass('d-none');
                startBridgeStatusPolling();
                return true;
            } catch {
                Swal.fire('Bridge Lokal Offline', 'Jalankan ".\\start-agent.ps1" di folder tools/siks-bridge pada PC Anda terlebih dahulu.', 'warning');
                return false;
            }
        }

        $('#btnBridgeToken').on('click', askBridgeToken);
        $('#btnCloseBridgeProgress').on('click', () => {
            bridgeProgressDismissed = true;
            $('#bridgeProgressCard').addClass('d-none');
        });
        $('#btnCloseBridgeLog').on('click', () => $('#bridgeLogPanel').addClass('d-none'));

        $('#btnBridgeOpenBrowser').on('click', async function() {
            let token = getBridgeToken();
            if (!token) token = await askBridgeToken();
            if (!token) return;
            try {
                const resp = await fetch(`${BRIDGE_URL}/open-browser`, {
                    method: 'POST',
                    headers: { 'X-Bridge-Token': token }
                });
                if (resp.status === 401) { await askBridgeToken(); return; }
                Swal.fire({ icon: 'info', title: 'Browser Debug Diluncurkan', text: 'Silakan login ke SINDEN & SIKS-NG bila belum login.', timer: 2500, showConfirmButton: false });
                setTimeout(refreshBridgeHealth, 2500);
            } catch {
                Swal.fire('Bridge Lokal Offline', 'Jalankan ".\\start-agent.ps1" di PC Anda terlebih dahulu.', 'warning');
            }
        });

        $('#bridgeBatchLimit').on('input', () => syncBatchLimitUi(false));
        $('#bridgeBatchLimit').on('change blur', () => syncBatchLimitUi(true));
        $('#btnBridgeDryRunBatch').on('click', () => triggerLocalRunner({ mode: 'dry-run', limit: syncBatchLimitUi(true) }));
        $('#btnBridgeAutoBatch').on('click', () => triggerLocalRunner({ mode: 'auto', limit: syncBatchLimitUi(true) }));

        $('#btnBridgeStop').on('click', async function() {
            const token = getBridgeToken();
            if (!token) return;
            await fetch(`${BRIDGE_URL}/stop`, {
                method: 'POST',
                headers: { 'X-Bridge-Token': token }
            }).catch(() => {});
        });

        $(document).on('click', '.btnRunSiksRow', function() {
            const btn = $(this);
            const kk = String(btn.data('kk') || '').replace(/\D+/g, '');
            const idUsulan = Number(btn.data('id') || 0);
            const mode = btn.data('mode') === 'auto' ? 'auto' : 'dry-run';
            triggerLocalRunner({ mode, kk, usulan_id: idUsulan });
        });

        refreshBridgeHealth();
        setInterval(refreshBridgeHealth, 12000);
        <?php endif; ?>

        <?php if ($canBulkSubmitted): ?>
        // ========================= ☑️ CHECKBOX PRESISI & AKSI BULK SUBMITTED =========================
        function setRowCheckboxSelection($chk, isChecked) {
            const $tr = $chk.closest('tr');
            const rowData = tableSubmitted.row($tr).data() || {};
            const uid = String($chk.val() || rowData.id || '');
            if (!uid) return;
            $chk.prop('checked', isChecked);
            $tr.toggleClass('row-submitted-selected', isChecked);
            if (isChecked) {
                selectedSubmittedRows.set(uid, rowData);
            } else {
                selectedSubmittedRows.delete(uid);
            }
        }

        let shiftKeyDown = false;
        $(document).on('click', '#tableSubmitted tbody .row-submitted-checkbox', function(e) {
            e.stopPropagation();
            shiftKeyDown = Boolean(e.shiftKey);
        });

        $(document).on('change', '#tableSubmitted tbody .row-submitted-checkbox', function() {
            const $chk = $(this);
            const isChecked = $chk.is(':checked');
            const $visibleChecks = $('#tableSubmitted tbody .row-submitted-checkbox');
            const currentPos = $visibleChecks.index($chk);

            if (shiftKeyDown && lastCheckedRowPos !== null && currentPos >= 0 && lastCheckedRowPos >= 0) {
                const start = Math.min(lastCheckedRowPos, currentPos);
                const end = Math.max(lastCheckedRowPos, currentPos);
                for (let idx = start; idx <= end; idx++) {
                    setRowCheckboxSelection($visibleChecks.eq(idx), isChecked);
                }
            } else {
                setRowCheckboxSelection($chk, isChecked);
            }

            if (currentPos >= 0) {
                lastCheckedRowPos = currentPos;
            }
            shiftKeyDown = false;
            updateSubmittedBulkUi();
        });

        $(document).on('click', '#tableSubmitted tbody td.dt-col-checkbox', function(e) {
            e.stopPropagation();
            if ($(e.target).is(':checkbox')) return;
            const $chk = $(this).find('.row-submitted-checkbox');
            if ($chk.length) {
                shiftKeyDown = Boolean(e.shiftKey);
                $chk.prop('checked', !$chk.is(':checked')).trigger('change');
            }
        });

        $('#checkAllSubmitted').on('change', function() {
            const checkAll = $(this).is(':checked');
            $('#tableSubmitted tbody .row-submitted-checkbox').each(function() {
                setRowCheckboxSelection($(this), checkAll);
            });
            lastCheckedRowPos = null;
            updateSubmittedBulkUi();
        });

        $('#btnClearSubmittedSelection').on('click', function() {
            selectedSubmittedRows.clear();
            lastCheckedRowPos = null;
            $('#tableSubmitted tbody tr').removeClass('row-submitted-selected');
            $('#tableSubmitted tbody .row-submitted-checkbox').prop('checked', false);
            updateSubmittedBulkUi();
        });

        function getSelectedSubmittedIds() {
            return Array.from(selectedSubmittedRows.keys())
                .map((id) => parseInt(id, 10))
                .filter((id) => Number.isInteger(id) && id > 0);
        }

        $('#btnBulkResetSiks').on('click', function() {
            const ids = getSelectedSubmittedIds();
            if (ids.length === 0) return;

            Swal.fire({
                title: `Reset ${ids.length} Data ke Antre?`,
                text: 'Semua baris terpilih (Error / Hold Manual / lainnya) akan direset ke status Antre SIKS-NG.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: '<i class="fas fa-redo me-1"></i> Ya, Reset ke Antre',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#ffc107'
            }).then((result) => {
                if (!result.isConfirmed) return;

                Swal.fire({
                    title: 'Mereset antrean...',
                    allowOutsideClick: false,
                    width: '320px',
                    didOpen: () => Swal.showLoading()
                });

                $.ajax({
                    url: '/pembaruan-keluarga/siks-status-bulk',
                    type: 'POST',
                    data: { usulan_ids: ids, status: 'pending' },
                    dataType: 'json',
                    success: function(res) {
                        if (res && res.status === 'success') {
                            selectedSubmittedRows.clear();
                            lastCheckedRowPos = null;
                            updateSubmittedBulkUi();
                            tableSubmitted.ajax.reload(null, false);
                            const skipNotes = [];
                            if (Number(res.skipped_synced) > 0) skipNotes.push(`${res.skipped_synced} sudah synced dilewati`);
                            if (Number(res.skipped_forbidden) > 0) skipNotes.push(`${res.skipped_forbidden} di luar kewenangan dilewati`);
                            const extraMsg = skipNotes.length ? ` (${skipNotes.join(', ')})` : '';
                            Swal.fire({
                                icon: 'success',
                                title: 'Antrean Direset',
                                text: `${res.updated || 0} usulan berhasil direset ke Antre${extraMsg}.`,
                                timer: 2200,
                                showConfirmButton: false
                            });
                        } else {
                            Swal.fire('Gagal', (res && res.message) || 'Tidak dapat mereset massal status SIKS-NG.', 'error');
                        }
                    },
                    error: function(xhr) {
                        const serverMsg = (xhr && xhr.responseJSON && xhr.responseJSON.message)
                            ? xhr.responseJSON.message
                            : (xhr && xhr.status ? `Gagal menghubungi server (HTTP ${xhr.status}).` : 'Gagal menghubungi server.');
                        Swal.fire(xhr && xhr.status === 403 ? 'Akses Ditolak' : 'Error', serverMsg, 'error');
                    }
                });
            });
        });

        $('#btnBulkDeleteUsulan').on('click', function() {
            const ids = getSelectedSubmittedIds();
            if (ids.length === 0) return;

            const sampleNames = Array.from(selectedSubmittedRows.values())
                .slice(0, 5)
                .map((r) => `<li><strong>${escapeHtmlAttr(r?.nama_kepala || '-')}</strong></li>`)
                .join('');
            const moreCount = Math.max(0, ids.length - 5);
            const moreHtml = moreCount > 0 ? `<li class="text-muted">...dan ${moreCount} keluarga lainnya</li>` : '';

            Swal.fire({
                title: `Hapus ${ids.length} Data Submitted?`,
                html: `Tindakan ini menghapus data secara <b>permanen</b> dan tidak dapat dibatalkan.<ul class="text-start small mt-2 mb-0">${sampleNames}${moreHtml}</ul>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: `<i class="fas fa-trash-alt me-1"></i> Ya, Hapus (${ids.length})!`,
                cancelButtonText: 'Batal',
                reverseButtons: true,
                width: '400px'
            }).then((result) => {
                if (!result.isConfirmed) return;

                Swal.fire({
                    title: 'Menghapus massal...',
                    text: 'Mohon tunggu sebentar',
                    allowOutsideClick: false,
                    width: '320px',
                    didOpen: () => Swal.showLoading()
                });

                $.ajax({
                    url: '/pembaruan-keluarga/delete-keluarga-bulk',
                    type: 'POST',
                    data: { ids: ids },
                    dataType: 'json',
                    success: function(res) {
                        if (res && res.status) {
                            selectedSubmittedRows.clear();
                            lastCheckedRowPos = null;
                            updateSubmittedBulkUi();
                            tableSubmitted.ajax.reload(null, false);
                            const skipMsg = Number(res.skipped_forbidden) > 0
                                ? ` (${res.skipped_forbidden} data di luar wilayah/wewenang dilewati)`
                                : '';
                            Swal.fire({
                                icon: 'success',
                                title: 'Terhapus!',
                                text: `${res.deleted || 0} usulan berhasil dihapus permanen${skipMsg}.`,
                                timer: 2000,
                                showConfirmButton: false
                            });
                        } else {
                            Swal.fire('Gagal', (res && res.message) || 'Tidak dapat menghapus massal.', 'error');
                        }
                    },
                    error: function(xhr) {
                        const serverMsg = (xhr && xhr.responseJSON && xhr.responseJSON.message)
                            ? xhr.responseJSON.message
                            : (xhr && xhr.status ? `Terjadi kesalahan (HTTP ${xhr.status}).` : 'Terjadi kesalahan saat menghubungi server.');
                        Swal.fire(xhr && xhr.status === 403 ? 'Akses Ditolak' : 'Error Server', serverMsg, 'error');
                    }
                });
            });
        });

        <?php if ($isSiksOperator): ?>
        $('#btnBulkDryRun').on('click', async function() {
            const ids = getSelectedSubmittedIds();
            if (ids.length === 0) return;
            const started = await triggerLocalRunner({ mode: 'dry-run', usulan_ids: ids, include_hold: true });
            if (started) {
                selectedSubmittedRows.clear();
                lastCheckedRowPos = null;
                updateSubmittedBulkUi();
                tableSubmitted.draw(false);
            }
        });

        $('#btnBulkAutoSend').on('click', async function() {
            const ids = getSelectedSubmittedIds();
            if (ids.length === 0) return;
            const started = await triggerLocalRunner({ mode: 'auto', usulan_ids: ids, include_hold: true });
            if (started) {
                selectedSubmittedRows.clear();
                lastCheckedRowPos = null;
                updateSubmittedBulkUi();
                tableSubmitted.draw(false);
            }
        });
        <?php endif; ?>
        <?php endif; ?>

    });
</script>

<?= $this->endSection(); ?>