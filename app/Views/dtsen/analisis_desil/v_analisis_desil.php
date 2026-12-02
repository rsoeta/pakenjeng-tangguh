<?= $this->extend('templates/index'); ?>
<?= $this->section('content'); ?>

<style>
    .card-metric {
        border-radius: 12px;
        transition: transform 0.2s, box-shadow 0.2s, opacity 0.2s;
        cursor: pointer;
        user-select: none;
    }

    .card-metric:hover {
        transform: translateY(-5px);
    }

    .card-metric.active-card {
        transform: translateY(-5px);
        box-shadow: 0 0.5rem 1.25rem rgba(0, 0, 0, 0.35) !important;
        outline: 3px solid rgba(255, 255, 255, 0.9);
        outline-offset: -3px;
    }

    .pivot-filtered .card-metric:not(.active-card) {
        opacity: 0.65;
    }

    .pulse-danger {
        animation: pulse-animation 2s infinite;
    }

    @keyframes pulse-animation {
        0% {
            box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.7);
        }

        70% {
            box-shadow: 0 0 0 10px rgba(220, 53, 69, 0);
        }

        100% {
            box-shadow: 0 0 0 0 rgba(220, 53, 69, 0);
        }
    }
</style>

<div class="content-wrapper mt-1">
    <div class="content-header">
        <div class="container-fluid">
            <h4 class="m-0 fw-bold"><i class="fas fa-chart-line text-primary mr-2"></i> <?= $title; ?></h4>
            <p class="text-muted">Analisis Pergerakan Desil SIKS-NG & Prediksi Kelayakan Bansos</p>
        </div>
    </div>

    <section class="content">
        <div class="container-fluid">

            <!-- 🎛️ FILTER PANEL DINAMIS -->
            <div class="card shadow-sm border-top-primary mb-4">
                <div class="card-body p-3">
                    <?php
                    // 🚀 KUNCI KEAMANAN: Cek Role User
                    $roleId = session()->get('role_id');
                    $userId = session()->get('id');
                    $isLocked = ($roleId > 3); // Jika Petugas/Operator, kunci filter!
                    ?>
                    <div class="row g-2">
                        <!-- 🚀 BARIS 1 DI MOBILE (Petugas, RW, RT = Total 12 Kolom) | GABUNG DI DESKTOP -->
                        <div class="col-6 col-md-4 col-lg-3">
                            <label class="small fw-bold text-primary"><i class="fas fa-user-tie"></i> Filter Petugas</label>
                            <!-- Tambahkan atribut disabled jika isLocked true -->
                            <select id="filter_petugas" class="form-select select2" <?= $isLocked ? 'disabled' : '' ?>>
                                <?php if (!$isLocked): ?>
                                    <option value="">-- Semua Petugas --</option>
                                <?php endif; ?>

                                <?php foreach ($petugas_list ?? [] as $ptg): ?>
                                    <?php
                                    // Paksa select nama dia sendiri jika dilock
                                    $selected = ($isLocked && $ptg['id'] == $userId) ? 'selected' : '';
                                    ?>
                                    <option value="<?= $ptg['id'] ?>" <?= $selected ?>><?= ucwords(strtolower($ptg['fullname'])) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-3 col-md-2 col-lg-2">
                            <label class="small fw-bold">RW</label>
                            <select id="filter_rw" class="form-control select2">
                                <option value="">-- Semua --</option>
                                <?php for ($i = 1; $i <= 15; $i++): ?>
                                    <option value="<?= $i ?>"><?= str_pad($i, 3, '0', STR_PAD_LEFT) ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-3 col-md-2 col-lg-2">
                            <label class="small fw-bold">RT</label>
                            <select id="filter_rt" class="form-control select2">
                                <option value="">-- Semua --</option>
                                <?php for ($i = 1; $i <= 10; $i++): ?>
                                    <option value="<?= $i ?>"><?= str_pad($i, 3, '0', STR_PAD_LEFT) ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <!-- 🚀 BARIS 2 DI MOBILE (Dari, Ke = Total 12 Kolom) | LANJUT BARIS 1 DI DESKTOP -->
                        <div class="col-6 col-md-2 col-lg-3">
                            <label class="small fw-bold">Bandingkan Dari <span class="text-danger">*</span></label>
                            <select id="periode_awal" class="form-control select2">
                                <?php foreach ($periodes as $key => $p): ?>
                                    <?php $isSelectedAwal = ($key == 1 || (count($periodes) == 1 && $key == 0)) ? 'selected' : ''; ?>
                                    <option value="<?= $p['periode_label'] ?>" <?= $isSelectedAwal ?>><?= $p['periode_label'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-2 col-lg-2">
                            <label class="small fw-bold">Bandingkan Ke <span class="text-danger">*</span></label>
                            <select id="periode_akhir" class="form-control select2">
                                <?php foreach ($periodes as $key => $p): ?>
                                    <option value="<?= $p['periode_label'] ?>" <?= ($key == 0) ? 'selected' : '' ?>><?= $p['periode_label'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 🃏 CARD SUMMARY PIVOT -->
            <div class="row mb-2" id="summaryPivotRow">
                <div class="col-md-3 col-6 mb-3">
                    <div class="card card-metric bg-primary text-white shadow active-card" data-filter="all" data-label="Semua KK" title="Klik untuk menampilkan seluruh KK">
                        <div class="card-body p-3">
                            <h6 class="fw-bold mb-1"><i class="fas fa-users mr-1"></i> Total KK</h6>
                            <h3 class="font-weight-bold mb-0" id="sum-total">0</h3>
                            <small>Populasi Wilayah</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6 mb-3">
                    <div class="card card-metric bg-danger text-white shadow" data-filter="naik" data-label="Naik Desil" title="Klik untuk memfilter KK yang Naik Desil">
                        <div class="card-body p-3">
                            <h6 class="fw-bold mb-1"><i class="fas fa-arrow-up mr-1"></i> Naik Desil</h6>
                            <h3 class="font-weight-bold mb-0"><span id="sum-naik">0</span> <span class="fs-6 fw-normal" id="pct-naik">(0%)</span></h3>
                            <small>Status Sejahtera Naik</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6 mb-3">
                    <div class="card card-metric bg-success text-white shadow" data-filter="turun" data-label="Turun Desil" title="Klik untuk memfilter KK yang Turun Desil">
                        <div class="card-body p-3">
                            <h6 class="fw-bold mb-1"><i class="fas fa-arrow-down mr-1"></i> Turun Desil</h6>
                            <h3 class="font-weight-bold mb-0"><span id="sum-turun">0</span> <span class="fs-6 fw-normal" id="pct-turun">(0%)</span></h3>
                            <small>Prioritas Usulan</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6 mb-3">
                    <div class="card card-metric bg-secondary text-white shadow" data-filter="tetap" data-label="Desil Tetap" title="Klik untuk memfilter KK yang Desilnya Tetap">
                        <div class="card-body p-3">
                            <h6 class="fw-bold mb-1"><i class="fas fa-equals mr-1"></i> Tetap</h6>
                            <h3 class="font-weight-bold mb-0"><span id="sum-tetap">0</span> <span class="fs-6 fw-normal" id="pct-tetap">(0%)</span></h3>
                            <small>Tidak Berubah</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-12 mb-3">
                    <div class="card card-metric bg-dark text-white shadow border border-danger" data-filter="coret" data-label="Potensi Coret" title="Klik untuk memfilter KK Potensi Coret">
                        <div class="card-body p-3">
                            <h6 class="fw-bold mb-1 text-danger"><i class="fas fa-radiation-alt mr-1"></i> POTENSI CORET</h6>
                            <h3 class="font-weight-bold mb-0 text-danger" id="sum-coret">0 <small class="fs-6 text-white">KK</small></h3>
                            <small>Penerima Aktif Melampaui Desil 4</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 📋 TABEL DETAIL BNBA -->
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h3 class="card-title fw-bold mb-0" style="font-size: 1rem;">
                        <i class="fas fa-table text-primary mr-1"></i> Detail BNBA Perubahan Desil
                        <span id="activeFilterBadge" class="badge bg-primary ms-2 d-none" style="cursor: pointer;" title="Klik untuk mereset filter kartu"></span>
                    </h3>
                    <div class="btn-group btn-group-sm shadow-sm ms-auto" role="group" aria-label="Aksi Tabel Analisis Desil">
                        <button type="button" id="btnExportDesil" class="btn btn-success text-white" title="Export data tabel ke Excel">
                            <i class="fas fa-file-excel me-1"></i> Export Excel
                        </button>
                        <button type="button" id="btnReloadDesil" class="btn btn-outline-primary" title="Muat ulang data tabel tanpa reload halaman">
                            <i class="fas fa-sync-alt me-1"></i> Muat Ulang
                        </button>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="tableDesil">
                            <thead class="bg-light text-center">
                                <tr>
                                    <th>No</th>
                                    <th>Kepala Keluarga</th>
                                    <th>Wilayah</th>
                                    <th>Desil Awal</th>
                                    <th>Desil Akhir</th>
                                    <th>Status</th>
                                    <th>Bansos Aktif</th>
                                    <th>Prediksi</th>
                                    <th>Status Pembaruan</th>
                                    <!-- 🚀 TAMBAHKAN KOLOM AKSI DI SINI -->
                                    <th width="10%">Aksi</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </section>
</div>

<script>
    $(document).ready(function() {
        $('.select2').select2({
            width: '100%'
        });

        // 🚀 Inisialisasi DataTable & AJAX Intercept
        var table = $('#tableDesil').DataTable({
            "processing": true,
            "serverSide": false,
            "responsive": true,

            // 🚀 TAMBAHKAN BARIS INI UNTUK DEFAULT SORTING KE KOLOM PREDIKSI (Indeks 7)
            "order": [
                [5, "asc"], // Urutkan berdasarkan kolom Status (indeks 5) secara ascending
                [7, "asc"] // Urutkan berdasarkan kolom Prediksi (indeks 7) secara descending
            ],

            // Tombol Export dipindahkan ke grup tombol di kanan header; pertahankan 'B' tersembunyi agar excelHtml5 tetap aktif
            "dom": '<"d-none"B><"row align-items-center mb-2"<"col-md-6"l><"col-md-6"f>>rt<"row"<"col-md-6"i><"col-md-6"p>>',
            "buttons": [{
                // ... (konfigurasi export excel tetap sama) ...
                extend: 'excelHtml5',
                text: '<i class="fas fa-file-excel"></i> Export Excel',
                className: 'btn btn-success btn-sm mb-3 shadow-sm text-white',
                exportOptions: {
                    format: {
                        body: function(data, row, column, node) {
                            // 🚀 Cek jika data mengandung tag HTML
                            if (typeof data === 'string') {
                                // 1. Ubah tag <br> menjadi karakter newline (\n) bawaan Excel
                                let cleanData = data.replace(/<br\s*[\/]?>/gi, "\n");
                                // 2. Sapu bersih sisa tag HTML lainnya (seperti <b>, <small>, <span>, dll)
                                cleanData = cleanData.replace(/<[^>]*>?/gm, '');
                                // 3. Decode HTML entities jika ada (seperti &amp; menjadi &)
                                let txt = document.createElement("textarea");
                                txt.innerHTML = cleanData;
                                return txt.value.trim();
                            }
                            return data;
                        }
                    }
                }
            }],
            "ajax": {
                "url": "<?= base_url('analisis-desil/datatable') ?>",
                "type": "POST",
                "data": function(d) {
                    d.rw = $('#filter_rw').val();
                    d.rt = $('#filter_rt').val();
                    d.periode_awal = $('#periode_awal').val();
                    d.periode_akhir = $('#periode_akhir').val();
                    d.petugas_id = $('#filter_petugas').val(); // 🚀 Tangkap filter petugas
                    d['<?= csrf_token() ?>'] = '<?= csrf_hash() ?>';
                },
                // 🚀 Tangkap Data Summary yang dikirim Controller
                "dataSrc": function(json) {
                    if (json.summary) {
                        $('#sum-total').text(json.summary.total);

                        $('#sum-naik').text(json.summary.val_naik);
                        $('#pct-naik').text('(' + json.summary.naik + '%)');

                        $('#sum-turun').text(json.summary.val_turun);
                        $('#pct-turun').text('(' + json.summary.turun + '%)');

                        $('#sum-tetap').text(json.summary.val_tetap);
                        $('#pct-tetap').text('(' + json.summary.tetap + '%)');

                        $('#sum-coret').html(json.summary.potensi_coret + ' <small class="fs-6 text-white">KK</small>');
                    }
                    return json.data || [];
                },
                "error": function() {
                    resetReloadBtn();
                    Swal.fire({
                        icon: 'error',
                        title: 'Error Server',
                        text: 'Gagal memuat data dari database!',
                        customClass: {
                            popup: 'swal-sm'
                        }
                    });
                }
            },
            "columnDefs": [{
                    "searchable": false,
                    "orderable": false,
                    "targets": 0
                },
                {
                    "className": "text-center text-nowrap",
                    "targets": [0, 3, 4, 8]
                }
            ]
        });

        // ... (penutup dari var table = $('#tableDesil').DataTable({...}); )

        // 🚀 FILTER INTERAKTIF CARD SUMMARY PIVOT
        var activeCardFilter = 'all';

        $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
            if (settings.nTable.id !== 'tableDesil') {
                return true;
            }

            if (!activeCardFilter || activeCardFilter === 'all') {
                return true;
            }

            var statusCol = (data[5] || '').toLowerCase();
            var prediksiCol = (data[7] || '').toLowerCase();

            if (activeCardFilter === 'naik') {
                return statusCol.indexOf('naik') !== -1;
            }
            if (activeCardFilter === 'turun') {
                return statusCol.indexOf('turun') !== -1;
            }
            if (activeCardFilter === 'tetap') {
                return statusCol.indexOf('tetap') !== -1;
            }
            if (activeCardFilter === 'coret') {
                return prediksiCol.indexOf('rawan coret') !== -1;
            }

            return true;
        });

        function applyCardPivotFilter(filterType, filterLabel) {
            activeCardFilter = filterType || 'all';

            var $row = $('#summaryPivotRow');
            var $cards = $row.find('.card-metric');
            $cards.removeClass('active-card');
            $row.find('.card-metric[data-filter="' + activeCardFilter + '"]').addClass('active-card');

            if (activeCardFilter === 'all') {
                $row.removeClass('pivot-filtered');
                $('#activeFilterBadge').addClass('d-none').empty();
            } else {
                $row.addClass('pivot-filtered');
                $('#activeFilterBadge')
                    .removeClass('d-none')
                    .html('<i class="fas fa-filter me-1"></i> ' + filterLabel + ' <i class="fas fa-times ms-1"></i>');
            }

            table.draw();
        }

        $('#summaryPivotRow').on('click', '.card-metric[data-filter]', function() {
            var clickedFilter = $(this).data('filter');
            var clickedLabel = $(this).data('label') || '';

            // Jika klik kartu yang sedang aktif (selain 'all'), kembalikan ke 'all'
            if (clickedFilter !== 'all' && activeCardFilter === clickedFilter) {
                applyCardPivotFilter('all', '');
            } else {
                applyCardPivotFilter(clickedFilter, clickedLabel);
            }
        });

        $('#activeFilterBadge').on('click', function() {
            applyCardPivotFilter('all', '');
        });

        // 🚀 KUNCI NOMOR URUT AGAR TETAP BERURUTAN DINAMIS
        table.on('order.dt search.dt', function() {
            table.column(0, {
                search: 'applied',
                order: 'applied'
            }).nodes().each(function(cell, i) {
                cell.innerHTML = i + 1;
            });
        });

        function resetReloadBtn() {
            $('#btnReloadDesil')
                .prop('disabled', false)
                .html('<i class="fas fa-sync-alt me-1"></i> Muat Ulang');
        }

        // 🚀 Trigger Auto-Reload saat Dropdown Berubah
        $('#filter_rw, #filter_rt, #filter_petugas, #periode_awal, #periode_akhir').on('change', function() {
            table.ajax.reload();
        });

        // 📊 Tombol Export Excel (memicu DataTables excelHtml5)
        $('#btnExportDesil').on('click', function() {
            table.button('.buttons-excel').trigger();
        });

        // 🔄 Tombol Reload Tabel Client-Side (tanpa reload halaman)
        $('#btnReloadDesil').on('click', function() {
            const $btn = $(this);
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Memuat...');
            table.ajax.reload(function() {
                resetReloadBtn();
            }, false);
        });
    });

    // 🚀 Fungsi Salin No. KK
    window.copyKK = function(nokk) {
        navigator.clipboard.writeText(nokk).then(function() {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'KK ' + nokk + ' disalin!',
                showConfirmButton: false,
                timer: 1500,
                customClass: {
                    popup: 'swal-sm'
                }
            });
        }).catch(function(err) {
            console.error('Gagal menyalin text: ', err);
        });
    };
</script>

<?= $this->endSection(); ?>