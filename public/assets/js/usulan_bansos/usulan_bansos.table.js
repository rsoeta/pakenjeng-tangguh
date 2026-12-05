/* ========================================================================
   📄 usulan_bansos.table.js
   Modul DataTable untuk Usulan Bansos
   ======================================================================== */

$(document).ready(function () {

    const userRole = window.userRole || 99;
    console.log("User Role:", userRole);

    let tableDraft;
    let tableVerified;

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

    function initDataTable() {

        const labelsDraft = ['No', 'NIK / No. KK', 'Nama', 'Tanggal Lahir', 'Program', 'Alamat Lengkap', 'Aksi'];
        const labelsVerified = ['No', 'NIK / No. KK', 'Nama', 'Tanggal Lahir', 'Program', 'Alamat Lengkap', 'Aksi'];

        /* ============================================================
        📊 DATATABLE — DRAFT
        ============================================================ */

        tableDraft = $('#tableUsulanBansosDraft').DataTable({
            ajax: {
                url: '/usulan-bansos/data',
                type: 'GET',
                dataType: 'json',
                data: function (d) {
                    return Object.assign(d, getFilterParams('draft'));
                },
                dataSrc: json => json.data || []
            },
            pageLength: 10,
            responsive: false, // Matikan collapse agar CSS Card bekerja di HP
            autoWidth: false,
            columnDefs: [], // Kunci mencegah error targets parameter

            columns: [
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
                    render: prog => `<span class="fw-semibold text-primary">${prog || '-'}</span>`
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
                },
                {
                    data: 'id',
                    title: 'Aksi',
                    orderable: false,
                    className: 'align-middle',
                    render: function (id) {
                        let btn = `
                            <div class="d-flex flex-wrap gap-1 justify-content-md-center justify-content-end">
                                <button type="button" class="btn btn-danger btn-sm btnHapusUsulan" data-id="${id}">
                                    <i class="fas fa-trash-alt"></i> <span class="d-none d-md-inline">Hapus</span>
                                </button>
                        `;

                        if (userRole <= 3) {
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
            ],
            createdRow: function (row) {
                $(row).find('td').each(function (idx) {
                    $(this).attr('data-label', labelsDraft[idx] || '');
                });
            },
            headerCallback: thead => $(thead).find('th').css('text-align', 'center')
        });


        /* ============================================================
        📊 DATATABLE — VERIFIED
        ============================================================ */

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

            columns: [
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
                    render: prog => `<span class="fw-semibold text-success">${prog || '-'}</span>`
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
            ],
            createdRow: function (row) {
                $(row).find('td').each(function (idx) {
                    $(this).attr('data-label', labelsVerified[idx] || '');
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

    /* ============================================================
    🔍 FILTER HANDLER (AUTO-RELOAD)
    ============================================================ */
    // 🚀 EVENT LISTENER: Tabel otomatis reload setiap kali ada dropdown yang diganti
    $('#filterProgram, #filterCreatedBy, #filterRW, #filterRT, #filterBulan, #filterTahun').on('change', function () {
        if (tableDraft) tableDraft.ajax.reload(null, false);
        if (tableVerified) tableVerified.ajax.reload(null, false);
    });

    // Tombol Apply (Opsional, dibiarkan jika masih ingin digunakan)
    $('#btnApplyFilter').on('click', function () {
        if (tableDraft) tableDraft.ajax.reload(null, false);
        if (tableVerified) tableVerified.ajax.reload(null, false);
    });

    $('#btnResetFilter').on('click', function () {
        $('#filterProgram, #filterCreatedBy, #filterRW, #filterRT').val('');

        // 🚀 Kunci: Kembalikan ke bulan dan tahun saat ini, bukan dikosongkan
        setDefaultPeriode();

        if (tableDraft) tableDraft.ajax.reload(null, false);
        if (tableVerified) tableVerified.ajax.reload(null, false);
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


});
