/* ========================================================================
   📄 usulan_bansos.table.js
   Modul DataTable untuk Usulan Bansos
   ======================================================================== */

$(document).ready(function () {

    const userRole = window.userRole || 99;
    console.log("User Role:", userRole);

    let tableDraft = null;
    let tableVerified = null;
    let tableRejected = null;
    const canBansosBridge = Number(userRole) > 0 && Number(userRole) <= 3;
    const selectedDraftIds = new Set();
    const draftRowById = new Map();
    let lastCheckedDraftIdx = null;
    let bridgeOnlineState = false;
    let bridgeBusyState = false;

    // const now = new Date();
    // $('#filterBulan').val(String(now.getMonth() + 1).padStart(2, '0'));
    // $('#filterTahun').val(now.getFullYear());

    /* ============================================================
       🔧 UTILITIES
       ============================================================ */

    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatWaNumber(raw) {
        if (!raw) return null;
        const num = String(raw).replace(/\D/g, '');
        if (!num) return null;

        if (num.startsWith('0')) return '62' + num.slice(1);
        if (num.startsWith('62')) return num;
        if (num.startsWith('8')) return '62' + num;

        return num;
    }

    function formatTanggalLahir(value) {
        const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return match && match[0] !== '0000-00-00'
            ? `${match[3]}-${match[2]}-${match[1]}`
            : '-';
    }

    function renderCreatorWithWA(row) {
        const name = row.created_by_name || '-';
        const raw = row.created_by_nope || row.nope || '';
        const wa = formatWaNumber(raw);

        if (wa) {
            const text = encodeURIComponent(
                `Assalamualaikum...`
            );
            const waUrl = `https://wa.me/${wa}?text=${text}`;
            return `<a href="${waUrl}" target="_blank">${escapeHtml(name)}</a>`;
        }

        return escapeHtml(name);
    }


    function loadFilterOptions() {
        return $.ajax({
            url: '/usulan-bansos/filter-options',
            type: 'GET',
            dataType: 'json'
        }).done(function (res) {

            if (!res || res.error) {
                console.error("Filter options error:", res?.error);
                return;
            }

            // PROGRAM
            if (res.program) {
                res.program.forEach(p => {
                    $('#filterProgram').append(
                        `<option value="${p.dbj_id}">${p.dbj_nama_bansos}</option>`
                    );
                });
            }

            // CREATED BY
            if (res.created_by) {
                res.created_by.forEach(u => {
                    $('#filterCreatedBy').append(
                        `<option value="${u.created_by}">${u.fullname}</option>`
                    );
                });
            }

            // RW
            if (res.rw) {
                res.rw.forEach(r => {
                    $('#filterRW').append(
                        `<option value="${r.rw}">RW ${r.rw}</option>`
                    );
                });
            }

            // RT
            if (res.rt) {
                res.rt.forEach(r => {
                    $('#filterRT').append(
                        `<option value="${r.rt}">RT ${r.rt}</option>`
                    );
                });
            }

            // 👉 TAMBAHAN BULAN
            const namaBulan = [
                "Januari", "Februari", "Maret", "April",
                "Mei", "Juni", "Juli", "Agustus",
                "September", "Oktober", "November", "Desember"
            ];

            for (let i = 1; i <= 12; i++) {
                const val = i.toString().padStart(2, '0');
                const label = namaBulan[i - 1];

                $('#filterBulan').append(
                    `<option value="${val}">${label}</option>`
                );
            }

            // 👉 TAMBAHAN TAHUN
            const now = new Date();
            const currentYear = now.getFullYear();

            for (let y = currentYear - 2; y <= currentYear + 1; y++) {
                $('#filterTahun').append(`<option value="${y}">${y}</option>`);
            }

        }).fail(function (xhr) {
            console.error("AJAX error:", xhr.responseText);
        });
    }

    function setDefaultPeriode() {
        const now = new Date();

        const bulan = String(now.getMonth() + 1).padStart(2, '0');
        const tahun = now.getFullYear();

        $('#filterBulan').val(bulan);
        $('#filterTahun').val(tahun);
    }

    loadFilterOptions().then(() => {

        // 1. Set default dulu
        setDefaultPeriode();

        // 2. Baru init DataTable
        initDataTable();

    });

    // loadFilterOptions();

    function getFilterParams(status) {
        return {
            status: status,
            program: $('#filterProgram').val() || null,
            created_by: $('#filterCreatedBy').val() || null,
            rw: $('#filterRW').val() || null,
            rt: $('#filterRT').val() || null,
            bulan: $('#filterBulan').val() || null,
            tahun: $('#filterTahun').val() || null
        };
    }

    function renderVerifiedSummary(summary) {
        if (!summary || !Number.isFinite(Number(summary.total))) {
            return;
        }

        const numberFormat = new Intl.NumberFormat('id-ID');
        const total = Number(summary?.total || 0);
        $('#summaryVerifiedTotal').text(numberFormat.format(total));
        $('#summaryVerifiedDetail').text(
            `${numberFormat.format(Number(summary.jiwa || 0))} Jiwa · ${numberFormat.format(Number(summary.kk || 0))} KK`
        );

        const programCards = (summary?.programs || []).map((program, index) => `
            <div class="col-12 col-sm-6 col-xl-3 verified-program-card">
                <div class="card verified-summary-card verified-summary-program" style="--program-hue: ${(index * 137.508) % 360}">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="summary-icon"><i class="fas fa-hand-holding-heart"></i></span>
                        <div class="min-w-0">
                            <div class="summary-label text-truncate" title="${escapeHtml(program.name)}">${escapeHtml(program.name)}</div>
                            <div class="summary-value">${numberFormat.format(Number(program.count || 0))}</div>
                            <div class="summary-detail">${numberFormat.format(Number(program.jiwa || 0))} Jiwa · ${numberFormat.format(Number(program.kk || 0))} KK</div>
                        </div>
                    </div>
                </div>
            </div>
        `).join('');

        $('#verifiedSummary').children('.verified-program-card').remove();
        $('#verifiedSummary').append(programCards);
    }

    window.refreshVerifiedSummary = function () {
        if (tableVerified) {
            tableVerified.ajax.reload(null, false);
        }
    };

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

    function isEligibleSiksBansosProgram(row) {
        if (!row) return false;
        const progId = Number(row.program_bansos || 0);
        const upper = String(row.dbj_nama_bansos || '').toUpperCase().trim();
        if (progId === 5 || upper.includes('PBI')) return false;
        return upper.includes('PKH') || upper.includes('SEMBAKO') || upper.includes('BPNT') || progId === 1 || progId === 2;
    }

    function renderSiksSyncBadge(row) {
        const st = String(row?.siks_sync_status || '').trim().toLowerCase();
        const note = String(row?.siks_sync_note || '').trim();
        if (!st) return '';
        const shortNote = note.length > 75 ? `${note.slice(0, 72)}...` : note;
        const titleAttr = escapeHtml(note || st);
        if (st === 'hold_manual') {
            return `
                <div class="mt-1">
                    <span class="badge bg-warning text-dark" title="${titleAttr}"><i class="fas fa-exclamation-triangle me-1"></i>Hold Manual</span>
                    ${shortNote ? `<div class="small text-muted mt-1" style="max-width:220px;white-space:normal;line-height:1.2;" title="${titleAttr}">${escapeHtml(shortNote)}</div>` : ''}
                </div>
            `;
        }
        if (st === 'rejected') {
            return `
                <div class="mt-1">
                    <span class="badge bg-danger" title="${titleAttr}"><i class="fas fa-ban me-1"></i>Ditolak SIKS</span>
                </div>
            `;
        }
        if (st === 'error') {
            return `
                <div class="mt-1">
                    <span class="badge bg-danger" title="${titleAttr}"><i class="fas fa-times-circle me-1"></i>Error SIKS</span>
                    ${shortNote ? `<div class="small text-danger mt-1" style="max-width:220px;white-space:normal;line-height:1.2;" title="${titleAttr}">${escapeHtml(shortNote)}</div>` : ''}
                </div>
            `;
        }
        if (st === 'pending') {
            return `<div class="mt-1"><span class="badge bg-light text-secondary border">Antre SIKS</span></div>`;
        }
        return '';
    }

    function updateDraftBulkUi() {
        if (!canBansosBridge) return;
        const $bar = $('#draftBansosBulkBar');
        const $checkAll = $('#checkAllDraftBansos');
        const totalSelected = selectedDraftIds.size;

        let issueCount = 0;
        selectedDraftIds.forEach(id => {
            const r = draftRowById.get(id);
            const st = String(r?.siks_sync_status || '').toLowerCase();
            if (st === 'hold_manual' || st === 'error') issueCount++;
        });

        $('#draftBansosSelectedCount').text(totalSelected);
        $('.bansos-selected-badge').text(totalSelected);
        if (issueCount > 0) {
            $('#draftBansosSelectedIssueBadge').removeClass('d-none').text(`${issueCount} Error/Hold`);
        } else {
            $('#draftBansosSelectedIssueBadge').addClass('d-none');
        }

        if (totalSelected > 0) {
            $bar.removeClass('d-none');
        } else {
            $bar.addClass('d-none');
        }

        const allowBridgeActions = bridgeOnlineState && !bridgeBusyState && totalSelected > 0;
        $('#btnBulkDryRunBansos, #btnBulkAutoBansos').prop('disabled', !allowBridgeActions);

        const $pageChks = $('#tableUsulanBansosDraft tbody input.bansos-chk:not(:disabled)');
        const totalVisible = $pageChks.length;
        const checkedVisible = $pageChks.filter(':checked').length;
        if ($checkAll.length) {
            $checkAll.prop('checked', totalVisible > 0 && checkedVisible === totalVisible);
            $checkAll.prop('indeterminate', checkedVisible > 0 && checkedVisible < totalVisible);
        }
    }

    function clearDraftSelection() {
        selectedDraftIds.clear();
        lastCheckedDraftIdx = null;
        $('#tableUsulanBansosDraft tbody input.bansos-chk').prop('checked', false);
        $('#tableUsulanBansosDraft tbody tr').removeClass('row-bansos-selected');
        updateDraftBulkUi();
    }

    function initDataTable() {

        const labelsDraft = canBansosBridge
            ? ['Pilih', 'No', 'NIK / No. KK', 'Nama', 'Tanggal Lahir', 'Program', 'Alamat Lengkap', 'Aksi']
            : ['No', 'NIK / No. KK', 'Nama', 'Tanggal Lahir', 'Program', 'Alamat Lengkap', 'Aksi'];
        const labelsVerified = canBansosBridge
            ? ['No', 'NIK / No. KK', 'Nama', 'Tanggal Lahir', 'Program', 'Alamat Lengkap', 'Aksi']
            : ['No', 'NIK / No. KK', 'Nama', 'Tanggal Lahir', 'Program', 'Alamat Lengkap'];
        const labelsRejected = canBansosBridge
            ? ['No', 'NIK / No. KK', 'Nama', 'Tanggal Lahir', 'Program', 'Alasan Penolakan', 'Alamat Lengkap', 'Aksi']
            : ['No', 'NIK / No. KK', 'Nama', 'Tanggal Lahir', 'Program', 'Alasan Penolakan', 'Alamat Lengkap'];

        /* ============================================================
        📊 DATATABLE — DRAFT
        ============================================================ */

        const draftColumns = [];
        if (canBansosBridge) {
            draftColumns.push({
                data: 'id',
                title: '<span class="bansos-chk-wrap"><input type="checkbox" id="checkAllDraftBansos" class="form-check-input bansos-chk" title="Pilih semua baris PKH/Sembako di halaman ini" aria-label="Pilih semua baris di halaman ini"></span>',
                width: '38px',
                orderable: false,
                searchable: false,
                className: 'dt-col-checkbox text-center align-middle',
                render: function (id, type, row) {
                    if (type !== 'display') return '';
                    const uid = Number(id || 0);
                    const eligible = isEligibleSiksBansosProgram(row);
                    if (!eligible) {
                        return `<span class="bansos-chk-wrap" title="PBI-JK belum didukung otomasi SIKS-NG"><input type="checkbox" class="form-check-input bansos-chk" disabled aria-label="Tidak didukung SIKS-NG"></span>`;
                    }
                    const checkedAttr = selectedDraftIds.has(uid) ? 'checked' : '';
                    return `<span class="bansos-chk-wrap"><input type="checkbox" class="form-check-input bansos-chk" value="${uid}" data-id="${uid}" ${checkedAttr} aria-label="Pilih usulan #${uid}"></span>`;
                }
            });
        }

        draftColumns.push(
            {
                data: null,
                title: 'No',
                width: '40px',
                className: 'text-center align-middle',
                render: (d, t, r, m) => `<span class="badge bg-light text-dark border">${m.row + 1}</span>`
            },
            {
                data: null,
                title: 'NIK / No. KK',
                className: 'align-middle',
                render: function (data, type, row) {
                    let nik = row.nik ? row.nik : '-';
                    let noKk = row.no_kk ? row.no_kk : '-';

                    if (type === 'filter' || type === 'sort') return nik + ' ' + noKk;

                    let maskedNik = maskNumberJS(nik);
                    let maskedKk = maskNumberJS(noKk);

                    return `
                        <div class="d-flex flex-wrap align-items-center gap-3 w-100" style="font-size: 0.85rem;">
                            <div class="d-flex align-items-center">
                                <small class="text-muted me-1">NIK:</small>
                                <span class="fw-bold nik-text me-1">${maskedNik}</span>
                                <button type="button" class="btn btn-outline-primary btn-sm btnCopyNIK py-0 px-1" data-nik="${nik}" title="Salin NIK"><i class="fas fa-copy" style="font-size: 0.7rem;"></i></button>
                            </div>
                            <div class="d-flex align-items-center">
                                <small class="text-muted me-1">KK:</small>
                                <span class="fw-bold text-info nik-text me-1">${maskedKk}</span>
                                <button type="button" class="btn btn-outline-info btn-sm btnCopyNIK py-0 px-1" data-nik="${noKk}" title="Salin No. KK"><i class="fas fa-copy" style="font-size: 0.7rem;"></i></button>
                            </div>
                        </div>
                        `;
                }
            },
            {
                data: 'nama',
                title: 'Nama',
                className: 'text-md-nowrap align-middle',
                render: nama => `
                        <div class="d-flex align-items-center gap-2 w-100">
                            <span class="fw-bold text-dark nama-text text-start">${nama || '-'}</span>
                            <button type="button" class="btn btn-outline-primary btn-sm btnCopyNama py-0 px-1 flex-shrink-0" data-nama="${nama || ''}" title="Salin Nama">
                                <i class="fas fa-copy" style="font-size: 0.7rem;"></i>
                            </button>
                        </div>
                    `
            },
            {
                data: 'tanggal_lahir',
                title: 'Tanggal Lahir',
                className: 'text-center align-middle',
                render: function (tanggalLahir, type) {
                    return type === 'display' ? formatTanggalLahir(tanggalLahir) : (tanggalLahir || '');
                }
            },
            {
                data: 'dbj_nama_bansos',
                title: 'Program',
                className: 'align-middle',
                defaultContent: '-',
                render: (prog, type, row) => {
                    if (type !== 'display') return prog || '';
                    return `<span class="fw-semibold text-primary">${escapeHtml(prog || '-')}</span>${canBansosBridge ? renderSiksSyncBadge(row) : ''}`;
                }
            },
            {
                data: null,
                title: 'Alamat Lengkap',
                className: 'align-middle',
                render: function (data, type, row) {
                    let alamat = row.alamat ? row.alamat : '-';
                    let rt = row.rt ? String(row.rt).padStart(3, '0') : '000';
                    let rw = row.rw ? String(row.rw).padStart(3, '0') : '000';

                    if (type === 'filter' || type === 'sort') {
                        return `${alamat} RT ${rt} RW ${rw}`;
                    }

                    return `
                        <div class="d-flex flex-column" style="font-size: 0.85rem; line-height: 1.4;">
                            <span class="fw-semibold text-dark">${alamat}</span>
                            <span class="text-muted"><i class="fas fa-map-marker-alt me-1 text-danger"></i>RT ${rt} / RW ${rw}</span>
                        </div>
                        `;
                }
            },
            {
                data: 'id',
                title: 'Aksi',
                orderable: false,
                className: 'align-middle',
                render: function (id, type, row) {
                    let btn = `
                            <div class="d-flex flex-wrap gap-1 justify-content-md-center justify-content-end">
                                <button type="button" class="btn btn-danger btn-sm btnHapusUsulan" data-id="${id}">
                                    <i class="fas fa-trash-alt"></i> <span class="d-none d-md-inline">Hapus</span>
                                </button>
                        `;

                    if (userRole <= 3) {
                        const st = String(row?.siks_sync_status || '').toLowerCase();
                        if (st === 'hold_manual' || st === 'error') {
                            btn += `
                                <button type="button" class="btn btn-outline-secondary btn-sm btnResetSiksBansos" data-id="${id}" title="Reset status SIKS-NG ke Antre">
                                    <i class="fas fa-redo"></i> <span class="d-none d-md-inline">Reset Antre</span>
                                </button>
                            `;
                        }
                        btn += `
                                <button type="button" class="btn btn-success btn-sm btnVerifikasiUsulan" data-id="${id}">
                                    <i class="fas fa-check-circle"></i> <span class="d-none d-md-inline">Verify</span>
                                </button>
                                <button type="button" class="btn btn-warning btn-sm btnTolakUsulan" data-id="${id}">
                                    <i class="fas fa-times-circle"></i> <span class="d-none d-md-inline">Tolak</span>
                                </button>
                            `;
                    }
                    btn += `</div>`;
                    return btn;
                }
            }
        );

        tableDraft = $('#tableUsulanBansosDraft').DataTable({
            ajax: {
                url: '/usulan-bansos/data',
                type: 'GET',
                dataType: 'json',
                data: function (d) {
                    return Object.assign(d, getFilterParams('draft'));
                },
                dataSrc: json => {
                    const rows = json.data || [];
                    draftRowById.clear();
                    const activeIds = new Set();
                    rows.forEach(r => {
                        const uid = Number(r.id || 0);
                        if (uid > 0) {
                            draftRowById.set(uid, r);
                            if (isEligibleSiksBansosProgram(r)) activeIds.add(uid);
                        }
                    });
                    selectedDraftIds.forEach(uid => {
                        if (!activeIds.has(uid)) selectedDraftIds.delete(uid);
                    });
                    return rows;
                }
            },
            pageLength: 10,
            responsive: false, // Matikan collapse agar CSS Card bekerja di HP
            autoWidth: false,
            order: [[canBansosBridge ? 1 : 0, 'asc']],
            columnDefs: [], // Kunci mencegah error targets parameter

            columns: draftColumns,
            createdRow: function (row, data) {
                $(row).find('td').each(function (idx) {
                    $(this).attr('data-label', labelsDraft[idx] || '');
                });
                const uid = Number(data?.id || 0);
                if (canBansosBridge && uid > 0 && selectedDraftIds.has(uid)) {
                    $(row).addClass('row-bansos-selected');
                }
            },
            drawCallback: function () {
                updateDraftBulkUi();
            },
            headerCallback: thead => $(thead).find('th').css('text-align', 'center')
        });


        /* ============================================================
        📊 DATATABLE — VERIFIED
        ============================================================ */

        const verifiedColumns = [
            {
                data: null,
                title: 'No',
                width: '40px',
                className: 'text-center align-middle',
                render: (d, t, r, m) => `<span class="badge bg-light text-dark border">${m.row + 1}</span>`
            },
            {
                data: null,
                title: 'NIK / No. KK',
                className: 'align-middle',
                render: function (data, type, row) {
                    let nik = row.nik ? row.nik : '-';
                    let noKk = row.no_kk ? row.no_kk : '-';

                    if (type === 'filter' || type === 'sort') return nik + ' ' + noKk;

                    let maskedNik = maskNumberJS(nik);
                    let maskedKk = maskNumberJS(noKk);

                    return `
                    <div class="d-flex flex-wrap align-items-center gap-3 w-100" style="font-size: 0.85rem;">
                        <div class="d-flex align-items-center">
                            <small class="text-muted me-1">NIK:</small>
                            <span class="fw-bold nik-text me-1">${maskedNik}</span>
                            <button type="button" class="btn btn-outline-primary btn-sm btnCopyNIK py-0 px-1" data-nik="${nik}" title="Salin NIK"><i class="fas fa-copy" style="font-size: 0.7rem;"></i></button>
                        </div>
                        <div class="d-flex align-items-center">
                            <small class="text-muted me-1">KK:</small>
                            <span class="fw-bold text-info nik-text me-1">${maskedKk}</span>
                            <button type="button" class="btn btn-outline-info btn-sm btnCopyNIK py-0 px-1" data-nik="${noKk}" title="Salin No. KK"><i class="fas fa-copy" style="font-size: 0.7rem;"></i></button>
                        </div>
                    </div>
                    `;
                }
            },
            {
                data: 'nama',
                title: 'Nama',
                className: 'text-md-nowrap align-middle',
                render: nama => `
                    <div class="d-flex align-items-center gap-2 w-100">
                        <span class="fw-bold text-dark nama-text text-start">${nama || '-'}</span>
                        <button type="button" class="btn btn-outline-primary btn-sm btnCopyNama py-0 px-1 flex-shrink-0" data-nama="${nama || ''}" title="Salin Nama">
                            <i class="fas fa-copy" style="font-size: 0.7rem;"></i>
                        </button>
                    </div>
                `
            },
            {
                data: 'tanggal_lahir',
                title: 'Tanggal Lahir',
                className: 'text-center align-middle',
                render: function (tanggalLahir, type) {
                    return type === 'display' ? formatTanggalLahir(tanggalLahir) : (tanggalLahir || '');
                }
            },
            {
                data: 'dbj_nama_bansos',
                title: 'Program',
                className: 'align-middle',
                defaultContent: '-',
                render: prog => `<span class="fw-semibold text-success">${escapeHtml(prog || '-')}</span>`
            },
            // 🚀 KOLOM BARU: ALAMAT LENGKAP
            {
                data: null,
                title: 'Alamat Lengkap',
                className: 'align-middle',
                render: function (data, type, row) {
                    let alamat = row.alamat ? row.alamat : '-';
                    let rt = row.rt ? String(row.rt).padStart(3, '0') : '000';
                    let rw = row.rw ? String(row.rw).padStart(3, '0') : '000';

                    if (type === 'filter' || type === 'sort') {
                        return `${alamat} RT ${rt} RW ${rw}`;
                    }

                    return `
                    <div class="d-flex flex-column" style="font-size: 0.85rem; line-height: 1.4;">
                        <span class="fw-semibold text-dark">${alamat}</span>
                        <span class="text-muted"><i class="fas fa-map-marker-alt me-1 text-danger"></i>RT ${rt} / RW ${rw}</span>
                    </div>
                    `;
                }
            }
        ];

        if (canBansosBridge) {
            verifiedColumns.push({
                data: 'id',
                title: 'Aksi',
                orderable: false,
                className: 'text-center align-middle',
                render: function (id, type, row) {
                    if (type !== 'display') return '';
                    return `
                        <div class="d-flex flex-wrap gap-1 justify-content-md-center justify-content-end">
                            <button type="button" class="btn btn-outline-warning btn-sm btnRollbackUsulan" data-id="${id}" data-nama="${escapeHtml(row.nama || '')}" data-from="diverifikasi" title="Kembalikan ke Tab Draft">
                                <i class="fas fa-undo-alt"></i> <span class="d-none d-md-inline">Rollback</span>
                            </button>
                        </div>
                    `;
                }
            });
        }

        tableVerified = $('#tableUsulanBansosVerified').DataTable({
            ajax: {
                url: '/usulan-bansos/data',
                type: 'GET',
                dataType: 'json',
                data: function (d) {
                    return Object.assign(d, getFilterParams('diverifikasi'));
                },
                dataSrc: function (json) {
                    renderVerifiedSummary(json.summary);
                    return json.data || [];
                }
            },
            pageLength: 10,
            responsive: false,
            autoWidth: false,
            columnDefs: [],
            columns: verifiedColumns,
            createdRow: function (row) {
                $(row).find('td').each(function (idx) {
                    $(this).attr('data-label', labelsVerified[idx] || '');
                });
            },
            headerCallback: thead => $(thead).find('th').css('text-align', 'center')
        });

        /* ============================================================
        📊 DATATABLE — DITOLAK
        ============================================================ */

        const rejectedColumns = [
            {
                data: null,
                title: 'No',
                width: '40px',
                className: 'text-center align-middle',
                render: (d, t, r, m) => `<span class="badge bg-light text-dark border">${m.row + 1}</span>`
            },
            {
                data: null,
                title: 'NIK / No. KK',
                className: 'align-middle',
                render: function (data, type, row) {
                    let nik = row.nik ? row.nik : '-';
                    let noKk = row.no_kk ? row.no_kk : '-';

                    if (type === 'filter' || type === 'sort') return nik + ' ' + noKk;

                    let maskedNik = maskNumberJS(nik);
                    let maskedKk = maskNumberJS(noKk);

                    return `
                    <div class="d-flex flex-wrap align-items-center gap-3 w-100" style="font-size: 0.85rem;">
                        <div class="d-flex align-items-center">
                            <small class="text-muted me-1">NIK:</small>
                            <span class="fw-bold nik-text me-1">${maskedNik}</span>
                            <button type="button" class="btn btn-outline-primary btn-sm btnCopyNIK py-0 px-1" data-nik="${nik}" title="Salin NIK"><i class="fas fa-copy" style="font-size: 0.7rem;"></i></button>
                        </div>
                        <div class="d-flex align-items-center">
                            <small class="text-muted me-1">KK:</small>
                            <span class="fw-bold text-info nik-text me-1">${maskedKk}</span>
                            <button type="button" class="btn btn-outline-info btn-sm btnCopyNIK py-0 px-1" data-nik="${noKk}" title="Salin No. KK"><i class="fas fa-copy" style="font-size: 0.7rem;"></i></button>
                        </div>
                    </div>
                    `;
                }
            },
            {
                data: 'nama',
                title: 'Nama',
                className: 'text-md-nowrap align-middle',
                render: nama => `
                    <div class="d-flex align-items-center gap-2 w-100">
                        <span class="fw-bold text-dark nama-text text-start">${nama || '-'}</span>
                        <button type="button" class="btn btn-outline-primary btn-sm btnCopyNama py-0 px-1 flex-shrink-0" data-nama="${nama || ''}" title="Salin Nama">
                            <i class="fas fa-copy" style="font-size: 0.7rem;"></i>
                        </button>
                    </div>
                `
            },
            {
                data: 'tanggal_lahir',
                title: 'Tanggal Lahir',
                className: 'text-center align-middle',
                render: function (tanggalLahir, type) {
                    return type === 'display' ? formatTanggalLahir(tanggalLahir) : (tanggalLahir || '');
                }
            },
            {
                data: 'dbj_nama_bansos',
                title: 'Program',
                className: 'align-middle',
                defaultContent: '-',
                render: (prog, type, row) => {
                    if (type !== 'display') return prog || '';
                    return `<span class="fw-semibold text-danger">${escapeHtml(prog || '-')}</span>${canBansosBridge ? renderSiksSyncBadge(row) : ''}`;
                }
            },
            {
                data: null,
                title: 'Alasan Penolakan',
                className: 'align-middle',
                render: function (data, type, row) {
                    const reasonText = String(row.catatan || row.siks_sync_note || '-').trim();
                    if (type !== 'display') return reasonText;
                    return `<div class="small text-danger" style="white-space: normal; max-width: 280px; line-height: 1.35;">${escapeHtml(reasonText)}</div>`;
                }
            },
            {
                data: null,
                title: 'Alamat Lengkap',
                className: 'align-middle',
                render: function (data, type, row) {
                    let alamat = row.alamat ? row.alamat : '-';
                    let rt = row.rt ? String(row.rt).padStart(3, '0') : '000';
                    let rw = row.rw ? String(row.rw).padStart(3, '0') : '000';

                    if (type === 'filter' || type === 'sort') {
                        return `${alamat} RT ${rt} RW ${rw}`;
                    }

                    return `
                    <div class="d-flex flex-column" style="font-size: 0.85rem; line-height: 1.4;">
                        <span class="fw-semibold text-dark">${alamat}</span>
                        <span class="text-muted"><i class="fas fa-map-marker-alt me-1 text-danger"></i>RT ${rt} / RW ${rw}</span>
                    </div>
                    `;
                }
            }
        ];

        if (canBansosBridge) {
            rejectedColumns.push({
                data: 'id',
                title: 'Aksi',
                orderable: false,
                className: 'text-center align-middle',
                render: function (id, type, row) {
                    if (type !== 'display') return '';
                    return `
                        <div class="d-flex flex-wrap gap-1 justify-content-md-center justify-content-end">
                            <button type="button" class="btn btn-outline-warning btn-sm btnRollbackUsulan" data-id="${id}" data-nama="${escapeHtml(row.nama || '')}" data-from="ditolak" title="Kembalikan ke Tab Draft">
                                <i class="fas fa-undo-alt"></i> <span class="d-none d-md-inline">Rollback</span>
                            </button>
                        </div>
                    `;
                }
            });
        }

        tableRejected = $('#tableUsulanBansosRejected').DataTable({
            ajax: {
                url: '/usulan-bansos/data',
                type: 'GET',
                dataType: 'json',
                data: function (d) {
                    return Object.assign(d, getFilterParams('ditolak'));
                },
                dataSrc: function (json) {
                    return json.data || [];
                }
            },
            pageLength: 10,
            responsive: false,
            autoWidth: false,
            columnDefs: [],
            columns: rejectedColumns,
            createdRow: function (row) {
                $(row).find('td').each(function (idx) {
                    $(this).attr('data-label', labelsRejected[idx] || '');
                });
            },
            headerCallback: thead => $(thead).find('th').css('text-align', 'center')
        });

    }

    // Tombol Salin NIK
    $(document).on('click', '.btnCopyNIK', function () {
        const nik = $(this).data('nik');

        navigator.clipboard.writeText(nik)
            .then(() => {
                Swal.fire({
                    icon: 'success',
                    title: 'NIK disalin',
                    text: `NIK ${nik} berhasil disalin ke clipboard`,
                    timer: 1500,
                    showConfirmButton: false,
                    toast: true,
                    position: 'top'
                });
            })
            .catch(err => {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal menyalin',
                    text: 'Clipboard tidak didukung oleh browser.',
                });
            });
    });

    // Tombol Salin Nama
    $(document).on('click', '.btnCopyNama', function () {
        const nama = $(this).data('nama');

        navigator.clipboard.writeText(nama)
            .then(() => {
                Swal.fire({
                    icon: 'success',
                    title: 'Nama disalin',
                    text: `Nama "${nama}" berhasil disalin ke clipboard`,
                    timer: 1500,
                    showConfirmButton: false,
                    toast: true,
                    position: 'top'
                });
            })
            .catch(err => {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal menyalin',
                    text: 'Clipboard tidak didukung oleh browser.'
                });
            });
    });

    /* ============================================================
    📩 BUILD WHATSAPP MESSAGE — FORMAL PEMERINTAHAN
    ============================================================ */

    function buildWaResponseMessage(row, alasan) {
        if (!row) return '';

        const hariIndoList = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const bulanIndoList = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];

        const now = new Date();
        const hariIndo = hariIndoList[now.getDay()];
        const tgl = String(now.getDate()).padStart(2, '0');
        const bln = bulanIndoList[now.getMonth()];
        const thn = now.getFullYear();
        const jam = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')} WIB`;
        const tanggalLengkap = `${hariIndo}, ${tgl} ${bln} ${thn}, ${jam}`;

        // Format tanggal created_at → "Desember 2025" (aman lintas browser)
        let periode = '-';
        if (row.created_at) {
            const rawDate = String(row.created_at).trim().replace(' ', 'T');
            const created = new Date(rawDate);
            if (!Number.isNaN(created.getTime())) {
                periode = created.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
            }
        }

        const pengusul = row.created_by_name || '-';
        const bansos = row.dbj_nama_bansos || '-';
        const nama = row.nama || '-';
        const nik = row.nik || '-';
        const alasanQuoted = String(alasan || '').replace(/\r\n|\r|\n/g, '\n> ');

        const message = [
            '== SINDEN System ==',
            '⚠️ *Notifikasi Penolakan Usulan Bansos*',
            '',
            `Halo ${pengusul},`,
            '',
            'Usulan atas nama:',
            `> Nama   : *${nama}*`,
            `> NIK    : ${nik}`,
            `> Program: ${bansos}`,
            `> Periode: ${periode}`,
            '> Status : *Ditolak*',
            `> Alasan : *${alasanQuoted}*`,
            '',
            `*_Waktu: ${tanggalLengkap}_*`
        ].join('\n');

        return encodeURIComponent(message);
    }

    function openWaResponse(row, alasan) {
        const rawNumber = row ? (row.nope || row.created_by_nope || '') : '';
        const waNumber = formatWaNumber(rawNumber);
        if (!waNumber) {
            Swal.fire({
                icon: 'error',
                title: 'Nomor WA tidak valid',
                text: 'Nomor WhatsApp pemohon tidak ditemukan atau tidak valid.'
            });
            return false;
        }

        const encoded = buildWaResponseMessage(row, alasan);
        const url = `https://wa.me/${waNumber}?text=${encoded}`;
        window.open(url, '_blank');
        return true;
    }


    // ============================================================
    // === Tombol Tolak Usulan (Audit Trail + WA Service / Fallback) ===
    // ============================================================

    let cachedAlasanTolak = null;

    function fetchAlasanTolakSuggestions() {
        if (Array.isArray(cachedAlasanTolak)) {
            return Promise.resolve(cachedAlasanTolak);
        }

        return new Promise(resolve => {
            $.ajax({
                url: '/usulan-bansos/list-alasan-tolak',
                type: 'GET',
                dataType: 'json',
                success: function (res) {
                    if (res && res.success && Array.isArray(res.data)) {
                        cachedAlasanTolak = res.data;
                        resolve(cachedAlasanTolak);
                    } else {
                        resolve([]);
                    }
                },
                error: function () {
                    resolve([]);
                }
            });
        });
    }

    $(document).on('click', '.btnTolakUsulan', function () {
        const id = $(this).data('id');
        const row = tableDraft.row($(this).closest('tr')).data();

        fetchAlasanTolakSuggestions().then(suggestions => {
            const chipsHtml = (suggestions || []).map(item => {
                const countBadge = item.count > 1
                    ? ` <span class="badge bg-secondary ms-1">${item.count}</span>`
                    : '';
                return `<button type="button" class="btn btn-outline-secondary btn-sm btnPilihAlasanTolak text-start" style="font-size: 0.78rem; white-space: normal;" data-alasan="${escapeHtml(item.alasan)}">${escapeHtml(item.alasan)}${countBadge}</button>`;
            }).join('');

            const suggestionsSection = suggestions && suggestions.length > 0
                ? `<div id="alasanSuggestionsWrap" class="mt-2">
                       <div class="small text-muted mb-1">Saran dari riwayat penolakan:</div>
                       <div id="alasanSuggestionsBox" class="d-flex flex-wrap gap-1" style="max-height: 150px; overflow-y: auto;">${chipsHtml}</div>
                   </div>`
                : '';

            Swal.fire({
                title: 'Masukkan Alasan Penolakan',
                html: `<div class="text-start">
                           <textarea id="inputAlasanPenolakan" class="form-control" rows="3" placeholder="Tuliskan atau pilih alasan tidak dapat diverifikasi..."></textarea>
                           ${suggestionsSection}
                       </div>`,
                showCancelButton: true,
                confirmButtonText: 'Tolak Usulan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#d33',
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                didOpen: () => {
                    const $textarea = $('#inputAlasanPenolakan');
                    const $wrap = $('#alasanSuggestionsWrap');
                    const $chips = $('#alasanSuggestionsBox .btnPilihAlasanTolak');

                    $textarea.trigger('focus');

                    function syncActiveChip(currentVal) {
                        const normalized = String(currentVal || '').trim().toLowerCase();
                        $chips.each(function () {
                            const chipVal = String($(this).attr('data-alasan') || '').trim().toLowerCase();
                            const isMatch = normalized !== '' && chipVal === normalized;
                            $(this)
                                .toggleClass('btn-primary text-white', isMatch)
                                .toggleClass('btn-outline-secondary', !isMatch);
                        });
                    }

                    $chips.on('click', function () {
                        const picked = String($(this).attr('data-alasan') || '');
                        $textarea.val(picked).trigger('focus');
                        syncActiveChip(picked);
                        Swal.resetValidationMessage();
                    });

                    $textarea.on('input', function () {
                        const val = String($(this).val() || '');
                        const keyword = val.trim().toLowerCase();

                        if (!keyword) {
                            $chips.show();
                            $wrap.show();
                        } else {
                            let visibleCount = 0;
                            $chips.each(function () {
                                const text = String($(this).attr('data-alasan') || '').toLowerCase();
                                const match = text.includes(keyword);
                                $(this).toggle(match);
                                if (match) visibleCount++;
                            });
                            $wrap.toggle(visibleCount > 0);
                        }

                        syncActiveChip(val);
                    });
                },
                preConfirm: () => {
                    const alasan = String($('#inputAlasanPenolakan').val() || '').trim();
                    if (!alasan) {
                        Swal.showValidationMessage('Alasan wajib diisi.');
                        return false;
                    }

                    const csrfName = $('#csrfToken').attr('name');
                    const csrfHash = $('#csrfToken').val();
                    const payload = { alasan: alasan };

                    if (csrfName && csrfHash) {
                        payload[csrfName] = csrfHash;
                    }

                    return new Promise(resolve => {
                        $.ajax({
                            url: `/usulan-bansos/tolak/${id}`,
                            type: 'POST',
                            dataType: 'json',
                            data: payload,
                            success: function (res) {
                                if (res && res.csrfToken) {
                                    $('#csrfToken').val(res.csrfToken);
                                }

                                if (!res || res.success !== true) {
                                    Swal.showValidationMessage((res && res.message) || 'Gagal menolak usulan.');
                                    resolve(false);
                                    return;
                                }

                                cachedAlasanTolak = null;
                                resolve({ res: res, alasan: alasan });
                            },
                            error: function (xhr) {
                                const errJson = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                                if (errJson && errJson.csrfToken) {
                                    $('#csrfToken').val(errJson.csrfToken);
                                }
                                const errMsg = (errJson && errJson.message)
                                    ? errJson.message
                                    : `Status ${xhr.status || 500}: ${xhr.statusText || 'Terjadi kesalahan server'}`;
                                Swal.showValidationMessage(errMsg);
                                resolve(false);
                            }
                        });
                    });
                }
            }).then(result => {
                if (!result.isConfirmed || !result.value) return;

                const res = result.value.res || {};
                const alasan = result.value.alasan || '';

                tableDraft.ajax.reload(null, false);
                if (tableRejected) tableRejected.ajax.reload(null, false);

                if (res.wa_sent === true) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Usulan ditolak',
                        text: 'Status penolakan tersimpan dan notifikasi WA telah dikirim ke pengusul.',
                        timer: 2000,
                        showConfirmButton: false
                    });
                    return;
                }

                let fallbackUrl = res.wa_url || '';
                if (!fallbackUrl && row) {
                    const waNum = formatWaNumber(row.nope || row.created_by_nope || '');
                    if (waNum) {
                        fallbackUrl = `https://wa.me/${waNum}?text=${buildWaResponseMessage(row, alasan)}`;
                    }
                }

                if (fallbackUrl) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Usulan ditolak (WA Otomatis Gagal)',
                        text: res.wa_reason
                            ? `Status penolakan tersimpan, namun WA otomatis gagal (${res.wa_reason}). Klik "Kirim WA Manual" untuk mengirim lewat WhatsApp.`
                            : 'Status penolakan tersimpan, namun WA otomatis gagal. Klik "Kirim WA Manual" untuk mengirim lewat WhatsApp.',
                        showCancelButton: true,
                        confirmButtonText: 'Kirim WA Manual',
                        cancelButtonText: 'Tutup'
                    }).then(waPrompt => {
                        if (waPrompt.isConfirmed) {
                            window.open(fallbackUrl, '_blank');
                        }
                    });
                } else {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Usulan ditolak',
                        text: 'Status penolakan tersimpan, namun nomor WhatsApp pengusul tidak tersedia.'
                    });
                }
            });
        });
    });

    /* ============================================================
       🗑 DELETE HANDLER
       ============================================================ */

    $(document).on('click', '.btnHapusUsulan', function () {
        const id = $(this).data('id');

        Swal.fire({
            title: 'Yakin ingin menghapus?',
            text: 'Data ini akan dihapus permanen.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, hapus!',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#d33'
        }).then(result => {

            if (!result.isConfirmed) return;

            const csrfName = $('#csrfToken').attr('name');
            const csrfHash = $('#csrfToken').val();
            const payload = {};
            if (csrfName && csrfHash) {
                payload[csrfName] = csrfHash;
            }

            $.ajax({
                url: '/usulan-bansos/delete/' + id,
                type: 'POST',
                dataType: 'json',
                data: payload,
                success: res => {
                    if (res && res.csrfToken) {
                        $('#csrfToken').val(res.csrfToken);
                    }
                    if (res && res.success) {
                        // 🚀 Hilangkan tombol OK, gunakan timer otomatis
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: res.message,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        tableDraft.ajax.reload(null, false);
                    } else {
                        Swal.fire('Gagal', (res && res.message) || 'Gagal menghapus data.', 'error');
                    }
                },
                error: xhr => {
                    const errJson = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                    if (errJson && errJson.csrfToken) {
                        $('#csrfToken').val(errJson.csrfToken);
                    }
                    const msg = (errJson && errJson.message) || 'Gagal menghapus data.';
                    Swal.fire('Error', msg, 'error');
                }
            });

        });
    });

    /* ============================================================
       ✔ VERIFIKASI HANDLER
       ============================================================ */

    $(document).on('click', '.btnVerifikasiUsulan', function () {
        const id = $(this).data('id');

        Swal.fire({
            title: 'Verifikasi Usulan',
            text: 'Apakah usulan ini ingin ditandai diverifikasi?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Verifikasi',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#28a745'
        }).then(result => {

            if (!result.isConfirmed) return;

            $.ajax({
                url: '/usulan-bansos/verifikasi/' + id,
                type: 'POST',
                dataType: 'json',
                success: res => {
                    if (res.success) {
                        // 🚀 Hilangkan tombol OK, gunakan timer otomatis
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: res.message,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        tableDraft.ajax.reload(null, false);
                        tableVerified.ajax.reload(null, false);
                    } else {
                        Swal.fire('Gagal', res.message, 'error');
                    }
                },
                error: () => Swal.fire('Error', 'Tidak dapat memproses verifikasi.', 'error')
            });

        });
    });

    /* ============================================================
       ↩️ ROLLBACK KE DRAFT HANDLER (VERIFIED / DITOLAK -> DRAFT)
       ============================================================ */

    $(document).on('click', '.btnRollbackUsulan', function () {
        const id = $(this).data('id');
        const nama = $(this).data('nama') || 'warga ini';
        const fromLabel = $(this).data('from') === 'ditolak' ? 'Ditolak' : 'Diverifikasi';

        Swal.fire({
            title: 'Rollback ke Draft?',
            text: `Usulan atas nama ${nama} akan dikembalikan dari ${fromLabel} ke Tab Draft (tanpa mengirim WA).`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Kembalikan ke Draft',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#f0ad4e'
        }).then(result => {
            if (!result.isConfirmed) return;

            const csrfName = $('#csrfToken').attr('name');
            const csrfHash = $('#csrfToken').val();
            const payload = {};
            if (csrfName && csrfHash) {
                payload[csrfName] = csrfHash;
            }

            $.ajax({
                url: '/usulan-bansos/rollback/' + id,
                type: 'POST',
                dataType: 'json',
                data: payload,
                success: res => {
                    if (res && res.csrfToken) {
                        $('#csrfToken').val(res.csrfToken);
                    }
                    if (res && res.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil Rollback',
                            text: res.message || 'Usulan dikembalikan ke Tab Draft.',
                            timer: 1400,
                            showConfirmButton: false
                        });
                        if (tableDraft) tableDraft.ajax.reload(null, false);
                        if (tableVerified) tableVerified.ajax.reload(null, false);
                        if (tableRejected) tableRejected.ajax.reload(null, false);
                    } else {
                        Swal.fire('Gagal', (res && res.message) || 'Gagal melakukan rollback usulan.', 'error');
                    }
                },
                error: xhr => {
                    const errJson = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                    if (errJson && errJson.csrfToken) {
                        $('#csrfToken').val(errJson.csrfToken);
                    }
                    Swal.fire('Error', (errJson && errJson.message) || 'Tidak dapat memproses rollback usulan.', 'error');
                }
            });
        });
    });

    /* ============================================================
    🔄 RELOAD BUTTON HANDLER
    ============================================================ */

    $('#btnReloadDraft').on('click', function () {
        if ($.fn.DataTable.isDataTable('#tableUsulanBansosDraft')) {
            $('#tableUsulanBansosDraft').DataTable().ajax.reload(null, false);
            Swal.fire({
                icon: 'success',
                title: 'Data Draft Diperbarui',
                timer: 900,
                showConfirmButton: false
            });
        }
    });

    $('#btnReloadVerified').on('click', function () {
        if ($.fn.DataTable.isDataTable('#tableUsulanBansosVerified')) {
            $('#tableUsulanBansosVerified').DataTable().ajax.reload(null, false);
            Swal.fire({
                icon: 'success',
                title: 'Data Verified Diperbarui',
                timer: 900,
                showConfirmButton: false
            });
        }
    });

    $('#btnReloadRejected').on('click', function () {
        if ($.fn.DataTable.isDataTable('#tableUsulanBansosRejected')) {
            $('#tableUsulanBansosRejected').DataTable().ajax.reload(null, false);
            Swal.fire({
                icon: 'success',
                title: 'Data Ditolak Diperbarui',
                timer: 900,
                showConfirmButton: false
            });
        }
    });

    $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
        const target = $(e.target).attr('data-bs-target');
        if (target === '#tabDraft' && tableDraft) tableDraft.columns.adjust();
        if (target === '#tabVerified' && tableVerified) tableVerified.columns.adjust();
        if (target === '#tabRejected' && tableRejected) tableRejected.columns.adjust();
    });

    /* ============================================================
    🔍 FILTER HANDLER (AUTO-RELOAD)
    ============================================================ */
    // 🚀 EVENT LISTENER: Tabel otomatis reload setiap kali ada dropdown yang diganti
    $('#filterProgram, #filterCreatedBy, #filterRW, #filterRT, #filterBulan, #filterTahun').on('change', function () {
        if (tableDraft) tableDraft.ajax.reload(null, false);
        if (tableVerified) tableVerified.ajax.reload(null, false);
        if (tableRejected) tableRejected.ajax.reload(null, false);
    });

    // Tombol Apply (Opsional, dibiarkan jika masih ingin digunakan)
    $('#btnApplyFilter').on('click', function () {
        if (tableDraft) tableDraft.ajax.reload(null, false);
        if (tableVerified) tableVerified.ajax.reload(null, false);
        if (tableRejected) tableRejected.ajax.reload(null, false);
    });

    $('#btnResetFilter').on('click', function () {
        $('#filterProgram, #filterCreatedBy, #filterRW, #filterRT').val('');

        // 🚀 Kunci: Kembalikan ke bulan dan tahun saat ini, bukan dikosongkan
        setDefaultPeriode();

        if (tableDraft) tableDraft.ajax.reload(null, false);
        if (tableVerified) tableVerified.ajax.reload(null, false);
        if (tableRejected) tableRejected.ajax.reload(null, false);
    });

    $('#filterRW').on('change', function () {
        const rw = $(this).val();

        // Reset RT dulu
        $('#filterRT').html('<option value="">-- RT --</option>');

        if (!rw) return;

        $.get(`/usulan-bansos/rt-by-rw/${rw}`, function (res) {
            if (!res || res.error) return;

            res.rt.forEach(item => {
                $('#filterRT').append(
                    `<option value="${item.rt}">RT ${item.rt}</option>`
                );
            });
        });
    });

    /* ============================================================
       🤖 CHECKBOX BULK & LOCAL BRIDGE AGENT (USULAN BANSOS SIKS-NG)
       ============================================================ */
    if (canBansosBridge) {
        const BRIDGE_URL = 'http://127.0.0.1:47822';
        const BRIDGE_TOKEN_KEY = 'sinden_siks_bridge_token';
        const BANSOS_LIMIT_KEY = 'sinden_usulan_bansos_batch_limit';
        let bansosPollTimer = null;
        let bansosWasBusy = false;
        let lastBansosLogLen = 0;
        let bansosProgressDismissed = false;
        let bansosActiveLimit = 0;

        function clampBansosLimit(val) {
            const parsed = parseInt(val, 10);
            if (!Number.isFinite(parsed) || parsed < 1) return 10;
            return Math.min(200, parsed);
        }

        function syncBansosLimitUi(persist = false) {
            const $input = $('#bansosBridgeLimit');
            const raw = ($input.val() || '').toString().trim();
            const valid = clampBansosLimit(raw);
            if (persist || raw !== '') {
                $('.bansos-limit-label').text(valid);
            }
            if (persist) {
                $input.val(valid);
                localStorage.setItem(BANSOS_LIMIT_KEY, String(valid));
            }
            return valid;
        }

        (function initBansosLimit() {
            const saved = clampBansosLimit(localStorage.getItem(BANSOS_LIMIT_KEY) || 10);
            $('#bansosBridgeLimit').val(saved);
            $('.bansos-limit-label').text(saved);
        })();

        function getBridgeToken() {
            return (localStorage.getItem(BRIDGE_TOKEN_KEY) || '').trim();
        }

        async function askBridgeToken() {
            const { value: token } = await Swal.fire({
                title: 'Token Local Bridge Agent',
                input: 'text',
                inputLabel: 'Tempel TOKEN BRIDGE LOKAL dari terminal .\\start-agent.ps1',
                inputValue: getBridgeToken(),
                inputPlaceholder: '48 karakter hex token...',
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

        function reloadBansosTables() {
            if (tableDraft) tableDraft.ajax.reload(null, false);
            if (tableVerified) tableVerified.ajax.reload(null, false);
            if (tableRejected) tableRejected.ajax.reload(null, false);
        }

        function renderBansosProgress(online, data = {}) {
            const $card = $('#bansosBridgeProgressCard');
            if (!$card.length) return;
            const isBansosJob = !data.jobType || data.jobType === 'usulan_bansos';
            const busy = Boolean(online && data.busy && isBansosJob);
            const p = data?.progress && typeof data.progress === 'object' ? data.progress : {};
            const total = Number(p.total) || 0;
            const completed = Number(p.completed) || 0;
            const remaining = p.remaining !== undefined ? Math.max(0, Number(p.remaining) || 0) : Math.max(0, total - completed);
            const hasStats = isBansosJob && (total > 0 || completed > 0 || (busy && (Number(p.requestedLimit) || bansosActiveLimit > 0)));

            if (!hasStats || bansosProgressDismissed) {
                if (!busy && !hasStats) $card.addClass('d-none');
                if (bansosProgressDismissed) $card.addClass('d-none');
                return;
            }

            $card.removeClass('d-none');
            const isDry = data.mode === 'dry-run';
            $('#bansosBridgeProgressMode')
                .attr('class', `badge ${isDry ? 'bg-primary' : 'bg-success'}`)
                .text(isDry ? 'Dry-Run' : 'Kirim SIKS-NG');

            const effRemaining = total > 0 ? remaining : (busy ? (Number(p.requestedLimit) || bansosActiveLimit || 0) : 0);
            const pct = total > 0 ? Math.min(100, Math.round((completed / total) * 100)) : (busy ? 5 : 100);

            $('#bansosBridgeProgressRemaining')
                .attr('class', `badge ${effRemaining > 0 ? 'bg-warning text-dark' : 'bg-success'}`)
                .text(effRemaining > 0 ? `Sisa: ${effRemaining}` : 'Selesai (0 tersisa)');

            let curTxt = 'Memuat antrean Usulan Bansos...';
            if (busy) {
                if ((Number(p.currentIndex) || 0) > 0 && total > 0) {
                    const who = [p.currentNama, p.currentKk ? `(${p.currentKk})` : ''].filter(Boolean).join(' ');
                    const step = p.currentStep ? ` • ${p.currentStep}` : '';
                    curTxt = `Memproses ${p.currentIndex}/${total}: ${who}${step}`;
                } else if (total > 0) {
                    curTxt = `Menyiapkan antrean (${total} usulan)...`;
                }
            } else if (total > 0) {
                curTxt = `Batch selesai (${completed}/${total} usulan diproses)`;
            }
            $('#bansosBridgeProgressCurrent').text(curTxt);

            const parts = [`Selesai: ${completed}/${total || completed}`, `Berhasil: ${Number(p.succeeded) || 0}`];
            if ((Number(p.holdManual) || 0) > 0) parts.push(`Hold: ${p.holdManual}`);
            if ((Number(p.errored) || 0) > 0) parts.push(`Error: ${p.errored}`);
            $('#bansosBridgeProgressCounts').text(parts.join(' • '));

            const $bar = $('#bansosBridgeProgressBar');
            $bar.css('width', `${pct}%`).attr('aria-valuenow', pct);
            $bar.attr('class', busy
                ? `progress-bar progress-bar-striped progress-bar-animated ${isDry ? 'bg-primary' : 'bg-success'}`
                : `progress-bar ${(Number(p.errored) || 0) > 0 ? 'bg-warning' : 'bg-success'}`
            );
        }

        function setBansosBridgeUiState(online, data = {}) {
            bridgeOnlineState = Boolean(online);
            bridgeBusyState = Boolean(data.busy);
            const $badge = $('#bansosBridgeBadge');
            if (!online) {
                $badge.attr('class', 'badge bg-secondary').text('⚪ Bridge Lokal: Offline');
                $('#btnBansosDryRunBatch, #btnBansosAutoBatch').prop('disabled', true);
                $('#bansosBridgeLimit').prop('disabled', false);
                $('#btnBansosBridgeStop').addClass('d-none');
                updateDraftBulkUi();
                return;
            }
            if (data.busy) {
                const isOtherJob = data.jobType && data.jobType !== 'usulan_bansos';
                const p = data.progress || {};
                const txt = isOtherJob
                    ? '🟡 Bridge Lokal: Sibuk (Pembaruan Keluarga)'
                    : ((Number(p.total) || 0) > 0
                        ? `🟡 Berjalan (${Number(p.completed) || 0}/${p.total} • Sisa ${p.remaining ?? 0})`
                        : '🟡 Bridge Lokal: Berjalan...');
                $badge.attr('class', 'badge bg-warning text-dark').text(txt);
                $('#btnBansosDryRunBatch, #btnBansosAutoBatch, #bansosBridgeLimit').prop('disabled', true);
                $('#btnBansosBridgeStop').toggleClass('d-none', isOtherJob);
            } else {
                const cdpText = data.browserReady ? 'Siap (Browser OK)' : 'Siap (Browser Belum Dibuka)';
                $badge.attr('class', data.browserReady ? 'badge bg-success' : 'badge bg-info text-dark').text(`🟢 Bridge Lokal: ${cdpText}`);
                $('#btnBansosDryRunBatch, #btnBansosAutoBatch, #bansosBridgeLimit').prop('disabled', false);
                $('#btnBansosBridgeStop').addClass('d-none');
            }
            renderBansosProgress(online, data);
            updateDraftBulkUi();
        }

        async function refreshBansosBridgeHealth() {
            try {
                const resp = await fetch(`${BRIDGE_URL}/health`, { method: 'GET' });
                if (!resp.ok) throw new Error('offline');
                const data = await resp.json();
                setBansosBridgeUiState(true, data);
                if (data.busy && (!data.jobType || data.jobType === 'usulan_bansos') && !bansosPollTimer) {
                    startBansosPolling();
                }
                return data;
            } catch {
                setBansosBridgeUiState(false);
                return null;
            }
        }

        async function fetchBansosBridgeStatus() {
            const token = getBridgeToken();
            if (!token) return null;
            try {
                const resp = await fetch(`${BRIDGE_URL}/status`, {
                    headers: { 'X-Bridge-Token': token }
                });
                if (!resp.ok) return null;
                const data = await resp.json();
                setBansosBridgeUiState(true, data);
                const isBansosJob = !data.jobType || data.jobType === 'usulan_bansos';
                if (isBansosJob && Array.isArray(data.logs) && data.logs.length > 0) {
                    $('#bansosBridgeLogPanel').removeClass('d-none');
                    const el = document.getElementById('bansosBridgeLogBox');
                    if (el) {
                        el.textContent = data.logs.join('\n');
                        el.scrollTop = el.scrollHeight;
                    }
                    if (data.logs.length < lastBansosLogLen) lastBansosLogLen = 0;
                    if (data.logs.length > lastBansosLogLen) {
                        const fresh = data.logs.slice(lastBansosLogLen);
                        lastBansosLogLen = data.logs.length;
                        if (fresh.some(ln => /status=(?:synced|rejected)|ditandai hold_manual|ditandai error/i.test(ln))) {
                            reloadBansosTables();
                        }
                    }
                } else if (!Array.isArray(data.logs) || data.logs.length === 0) {
                    lastBansosLogLen = 0;
                }
                if (data.busy && isBansosJob) {
                    bansosWasBusy = true;
                } else if (bansosWasBusy) {
                    bansosWasBusy = false;
                    stopBansosPolling();
                    reloadBansosTables();
                }
                return data;
            } catch {
                stopBansosPolling();
                setBansosBridgeUiState(false);
                return null;
            }
        }

        function startBansosPolling() {
            if (bansosPollTimer) return;
            bansosWasBusy = true;
            fetchBansosBridgeStatus();
            bansosPollTimer = setInterval(fetchBansosBridgeStatus, 1800);
        }

        function stopBansosPolling() {
            if (bansosPollTimer) {
                clearInterval(bansosPollTimer);
                bansosPollTimer = null;
            }
        }

        async function triggerUsulanBansosRunner(payload) {
            let token = getBridgeToken();
            if (!token) {
                token = await askBridgeToken();
                if (!token) return false;
            }

            const bulkIds = Array.isArray(payload.usulan_ids) ? payload.usulan_ids : [];
            if (payload.mode === 'auto') {
                const text = bulkIds.length > 0
                    ? `${bulkIds.length} usulan terpilih (PKH/Sembako) akan diajukan otomatis ke SIKS-NG dan otomatis diverifikasi jika berhasil.`
                    : `Antrean Draft PKH/Sembako (maks ${payload.limit || 10} usulan) akan diajukan otomatis ke SIKS-NG dan diverifikasi jika berhasil.`;
                const res = await Swal.fire({
                    title: 'Kirim Otomatis ke SIKS-NG?',
                    text,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Jalankan',
                    cancelButtonText: 'Batal'
                });
                if (!res.isConfirmed) return false;
            }

            let includeHold = Boolean(payload.include_hold);
            if (!includeHold && bulkIds.length > 0) {
                includeHold = bulkIds.some(uid => {
                    const st = String(draftRowById.get(uid)?.siks_sync_status || '').toLowerCase();
                    return st === 'hold_manual' || st === 'error';
                });
            }

            try {
                const resp = await fetch(`${BRIDGE_URL}/run`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Bridge-Token': token
                    },
                    body: JSON.stringify({
                        job_type: 'usulan_bansos',
                        mode: payload.mode,
                        limit: payload.limit || syncBansosLimitUi(true),
                        bulan: $('#filterBulan').val() || '',
                        tahun: $('#filterTahun').val() || '',
                        ...(bulkIds.length > 0 ? { usulan_ids: bulkIds } : {}),
                        ...(includeHold ? { include_hold: true } : {}),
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
                bansosProgressDismissed = false;
                bansosActiveLimit = bulkIds.length > 0 ? Math.min(200, bulkIds.length) : clampBansosLimit(payload.limit || 10);
                renderBansosProgress(true, {
                    busy: true,
                    jobType: 'usulan_bansos',
                    mode: payload.mode,
                    progress: {
                        requestedLimit: bansosActiveLimit,
                        total: 0,
                        currentIndex: 0,
                        completed: 0,
                        remaining: bansosActiveLimit,
                        succeeded: 0,
                        holdManual: 0,
                        errored: 0
                    }
                });
                $('#bansosBridgeLogPanel').removeClass('d-none');
                startBansosPolling();
                return true;
            } catch {
                Swal.fire('Bridge Lokal Offline', 'Jalankan ".\\start-agent.ps1" di folder tools/siks-bridge pada PC Anda terlebih dahulu.', 'warning');
                return false;
            }
        }

        // Checkbox handlers
        $(document).on('click', '#tableUsulanBansosDraft tbody input.bansos-chk:not(:disabled)', function (e) {
            const $chks = $('#tableUsulanBansosDraft tbody input.bansos-chk:not(:disabled)');
            const curIdx = $chks.index(this);
            const checked = $(this).is(':checked');

            if (e.shiftKey && lastCheckedDraftIdx !== null && curIdx !== -1) {
                const start = Math.min(lastCheckedDraftIdx, curIdx);
                const end = Math.max(lastCheckedDraftIdx, curIdx);
                for (let i = start; i <= end; i++) {
                    const $el = $chks.eq(i);
                    const uid = Number($el.val() || 0);
                    $el.prop('checked', checked);
                    if (uid > 0) {
                        if (checked) selectedDraftIds.add(uid);
                        else selectedDraftIds.delete(uid);
                        $el.closest('tr').toggleClass('row-bansos-selected', checked);
                    }
                }
            } else {
                const uid = Number($(this).val() || 0);
                if (uid > 0) {
                    if (checked) selectedDraftIds.add(uid);
                    else selectedDraftIds.delete(uid);
                    $(this).closest('tr').toggleClass('row-bansos-selected', checked);
                }
            }
            if (curIdx !== -1) lastCheckedDraftIdx = curIdx;
            updateDraftBulkUi();
        });

        $(document).on('change', '#checkAllDraftBansos', function () {
            const checked = $(this).is(':checked');
            $('#tableUsulanBansosDraft tbody input.bansos-chk:not(:disabled)').each(function () {
                const uid = Number($(this).val() || 0);
                $(this).prop('checked', checked);
                if (uid > 0) {
                    if (checked) selectedDraftIds.add(uid);
                    else selectedDraftIds.delete(uid);
                    $(this).closest('tr').toggleClass('row-bansos-selected', checked);
                }
            });
            updateDraftBulkUi();
        });

        $('#btnClearDraftBansosSelection').on('click', clearDraftSelection);
        $('#btnBansosBridgeToken').on('click', askBridgeToken);
        $('#btnCloseBansosProgress').on('click', () => {
            bansosProgressDismissed = true;
            $('#bansosBridgeProgressCard').addClass('d-none');
        });
        $('#btnCloseBansosLog').on('click', () => $('#bansosBridgeLogPanel').addClass('d-none'));

        $('#btnBansosBridgeOpenBrowser').on('click', async function () {
            let token = getBridgeToken();
            if (!token) token = await askBridgeToken();
            if (!token) return;
            try {
                const resp = await fetch(`${BRIDGE_URL}/open-browser`, {
                    method: 'POST',
                    headers: { 'X-Bridge-Token': token }
                });
                if (resp.status === 401) {
                    await askBridgeToken();
                    return;
                }
                Swal.fire({ icon: 'info', title: 'Browser Debug Diluncurkan', text: 'Silakan login ke SINDEN & SIKS-NG bila belum login.', timer: 2500, showConfirmButton: false });
                setTimeout(refreshBansosBridgeHealth, 2500);
            } catch {
                Swal.fire('Bridge Lokal Offline', 'Jalankan ".\\start-agent.ps1" di PC Anda terlebih dahulu.', 'warning');
            }
        });

        $('#bansosBridgeLimit').on('input', () => syncBansosLimitUi(false));
        $('#bansosBridgeLimit').on('change blur', () => syncBansosLimitUi(true));
        $('#btnBansosDryRunBatch').on('click', () => triggerUsulanBansosRunner({ mode: 'dry-run', limit: syncBansosLimitUi(true) }));
        $('#btnBansosAutoBatch').on('click', () => triggerUsulanBansosRunner({ mode: 'auto', limit: syncBansosLimitUi(true) }));
        $('#btnBulkDryRunBansos').on('click', () => {
            const ids = Array.from(selectedDraftIds).slice(0, 200);
            if (!ids.length) return;
            triggerUsulanBansosRunner({ mode: 'dry-run', usulan_ids: ids });
        });
        $('#btnBulkAutoBansos').on('click', () => {
            const ids = Array.from(selectedDraftIds).slice(0, 200);
            if (!ids.length) return;
            triggerUsulanBansosRunner({ mode: 'auto', usulan_ids: ids });
        });

        $('#btnBansosBridgeStop').on('click', async function () {
            const token = getBridgeToken();
            if (!token) return;
            await fetch(`${BRIDGE_URL}/stop`, {
                method: 'POST',
                headers: { 'X-Bridge-Token': token }
            }).catch(() => {});
        });

        $(document).on('click', '.btnResetSiksBansos', function () {
            const uid = Number($(this).data('id') || 0);
            if (!uid) return;
            $.ajax({
                url: '/usulan-bansos/siks-status',
                type: 'POST',
                contentType: 'application/json',
                dataType: 'json',
                data: JSON.stringify({ usulan_id: uid, status: 'pending', note: '' }),
                success: res => {
                    if (res && res.success) {
                        Swal.fire({ icon: 'success', title: 'Direset ke Antre', timer: 1200, showConfirmButton: false });
                        if (tableDraft) tableDraft.ajax.reload(null, false);
                    } else {
                        Swal.fire('Gagal', (res && res.message) || 'Gagal mereset status.', 'error');
                    }
                },
                error: xhr => {
                    Swal.fire('Error', xhr?.responseJSON?.message || 'Gagal mereset status SIKS-NG.', 'error');
                }
            });
        });

        $('#btnBulkResetBansos').on('click', function () {
            const ids = Array.from(selectedDraftIds).slice(0, 200);
            if (!ids.length) return;
            $.ajax({
                url: '/usulan-bansos/siks-status-bulk',
                type: 'POST',
                contentType: 'application/json',
                dataType: 'json',
                data: JSON.stringify({ usulan_ids: ids, status: 'pending', note: '' }),
                success: res => {
                    if (res && res.success) {
                        Swal.fire({ icon: 'success', title: 'Berhasil', text: res.message || `${ids.length} usulan direset ke Antre.`, timer: 1500, showConfirmButton: false });
                        clearDraftSelection();
                        if (tableDraft) tableDraft.ajax.reload(null, false);
                    } else {
                        Swal.fire('Gagal', (res && res.message) || 'Gagal mereset antrean.', 'error');
                    }
                },
                error: xhr => {
                    Swal.fire('Error', xhr?.responseJSON?.message || 'Gagal mereset antrean SIKS-NG.', 'error');
                }
            });
        });

        refreshBansosBridgeHealth();
        setInterval(refreshBansosBridgeHealth, 10000);
    }

});
