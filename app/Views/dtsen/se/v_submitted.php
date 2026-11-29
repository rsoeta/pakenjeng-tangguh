<?= $this->extend('templates/index'); ?>
<?= $this->section('content'); ?>

<div class="content-wrapper mt-0">
    <?= $this->include('dtsen/se/layout_nav') ?>

    <section class="content">
        <div class="card shadow-sm border-danger">
            <div class="card-body">
                <div class="d-flex justify-content-end mb-2">
                    <button id="btnReloadSubmitted" class="btn btn-outline-warning btn-sm">
                        <i class="fas fa-sync-alt"></i> Muat Ulang
                    </button>
                </div>

                <table id="tableSubmitted" class="table table-striped table-hover nowrap w-100">
                    <thead class="text-center bg-info text-dark">
                        <tr>
                            <th></th>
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

        // ========================= 🟢 TABLE SUBMITTED =========================
        const tableSubmitted = $('#tableSubmitted').DataTable({
            ajax: {
                url: '/pembaruan-keluarga/data?submitted=1',
                type: 'GET',
                dataType: 'json',
                dataSrc: json => json.data || []
            },
            fixedHeader: {
                header: true,
                headerOffset: 0
            },
            order: [], // 🚀 Jangan paksa sort di kolom No
            // 🚀 KUNCI NOMOR URUT AGAR TIDAK TERPENGARUH SORTING KOLOM LAIN
            drawCallback: function(settings) {
                var api = this.api();
                var info = api.page.info();
                api.column(1, { search: 'applied', order: 'applied' }).nodes().each(function(cell, i) {
                    cell.innerHTML = formatRibuanID(info.start + i + 1);
                });
            },
            columns: [{
                    data: null,
                    defaultContent: '',
                    className: 'control text-center',
                    orderable: false
                },
                {
                    data: null,
                    defaultContent: '',
                    className: 'text-center',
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
                        const note = escapeHtmlAttr(row.siks_sync_note || '');
                        const desilInfo = row.siks_desil_last ? `<div class="small text-muted mt-1">SIKS D${parseInt(row.siks_desil_last, 10)}</div>` : '';

                        if (st === 'hold_manual') {
                            return `
                                <span class="badge bg-warning text-dark" title="${note || 'Perlu cek manual sebelum Kirim'}">Hold Manual</span>
                                <button type="button" class="btn btn-outline-secondary btn-xs ms-1 btnResetSiks" data-id="${row.id}" title="Reset ke antrean SIKS-NG">
                                    <i class="fas fa-redo"></i>
                                </button>
                                ${desilInfo}
                            `;
                        }

                        if (st === 'error') {
                            return `
                                <span class="badge bg-danger" title="${note || 'Terjadi kegagalan sinkronisasi'}">Error</span>
                                <button type="button" class="btn btn-outline-secondary btn-xs ms-1 btnResetSiks" data-id="${row.id}" title="Reset ke antrean SIKS-NG">
                                    <i class="fas fa-redo"></i>
                                </button>
                                ${desilInfo}
                            `;
                        }

                        return `<span class="badge bg-info text-dark">Antre</span>${desilInfo}`;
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
            ],
            responsive: true,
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

        // ========================= 🤖 RESET ANTREAN SIKS-NG =========================
        $(document).on('click', '.btnResetSiks', function() {
            const btn = $(this);
            const idUsulan = btn.data('id');
            if (!idUsulan) return;

            btn.prop('disabled', true);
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
                        btn.prop('disabled', false);
                        Swal.fire('Gagal', (res && res.message) || 'Tidak dapat mereset status SIKS-NG.', 'error');
                    }
                },
                error: function() {
                    btn.prop('disabled', false);
                    Swal.fire('Error', 'Gagal menghubungi server.', 'error');
                }
            });
        });

    });
</script>

<?= $this->endSection(); ?>