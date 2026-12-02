<?php
$roleId = session()->get('role_id') ?? ($user['role_id'] ?? 99);
$editable = ($roleId <= 4); // Operator & Pendata bisa edit
$disabled = $editable ? '' : 'disabled';
$readonly = $editable ? '' : 'readonly';

$perumahan = $payload['perumahan'] ?? [];
$kond = $perumahan['kondisi'] ?? [];
$san  = $perumahan['sanitasi'] ?? [];
$se   = $payload['sosial_ekonomi'] ?? [];
?>

<style>
    .card .card-header {
        font-size: .95rem;
        background-color: #f8f9fa;
    }

    .form-label {
        font-size: .85rem;
        font-weight: 600;
        color: #495057;
    }

    .badge {
        font-size: .85rem;
        padding: .45em .6em;
    }

    .card {
        border-radius: 10px;
        border: 1px solid #e9ecef;
    }

    /* Penyesuaian agar radio button rapi */
    .form-check-label {
        font-size: 0.85rem;
    }

    .radio-group-box {
        background: #fdfdfd;
        border: 1px solid #eee;
        border-radius: 6px;
        padding: 10px;
    }
</style>

<div class="p-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0 fw-bold">🏡 Keterangan Perumahan & Finansial</h5>
        <div>
            <span id="badgeRumah" class="badge <?= empty($perumahan) ? 'bg-secondary' : 'bg-danger' ?>">
                <?= empty($perumahan) ? 'Kosong' : 'Belum Lengkap' ?>
            </span>
        </div>
    </div>

    <form id="formRumahFull" enctype="multipart/form-data">
        <input type="hidden" name="dtsen_usulan_id" value="<?= esc($usulan['id'] ?? '') ?>">
        <input type="hidden" name="no_kk" value="<?= esc($perumahan['no_kk'] ?? $perumahan['no_kk'] ?? '') ?>">
        <input type="hidden" name="sumber" value="<?= esc($sumber ?? 'master') ?>">

        <!-- ========================================== -->
        <!-- 1. KONDISI BANGUNAN & FISIK -->
        <!-- ========================================== -->
        <div class="card shadow-sm mb-4">
            <div class="card-header"><strong>1. Kondisi Bangunan & Fasilitas Fisik</strong></div>
            <div class="card-body">

                <div class="row g-3 mb-3 border-bottom pb-3">
                    <!-- 🚀 RADIO (5): Jenis Bangunan -->
                    <div class="col-md-6">
                        <label class="form-label text-primary">Jenis Bangunan</label>
                        <div class="radio-group-box">
                            <?php $opsiBangunan = ['Rumah Tunggal', 'Apartemen', 'Rumah Susun', 'Rumah Deret', 'Lainnya'];
                            $sel = $kond['jenis_bangunan'] ?? '';
                            foreach ($opsiBangunan as $i => $o): ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="jenis_bangunan" id="jb_<?= $i ?>" value="<?= $o ?>" <?= ($o == $sel ? 'checked' : '') ?> <?= $disabled ?>>
                                    <label class="form-check-label" for="jb_<?= $i ?>"><?= $o ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <!-- 🚀 RADIO (2): Tinggal Bersama Keluarga Lain? -->
                    <div class="col-md-6">
                        <!-- Perubahan Label -->
                        <label class="form-label text-primary">Apakah ada keluarga/KK LAIN di rumah ini?</label>
                        <div class="radio-group-box">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="is_tinggal_bersama" id="tb_tidak" value="Tidak" <?= ($kond['is_tinggal_bersama'] ?? '') == 'Tidak' ? 'checked' : '' ?> <?= $disabled ?>>
                                <label class="form-check-label" for="tb_tidak">Tidak (Hanya 1 KK)</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="is_tinggal_bersama" id="tb_ya" value="Ya" <?= ($kond['is_tinggal_bersama'] ?? '') == 'Ya' ? 'checked' : '' ?> <?= $disabled ?>>
                                <label class="form-check-label" for="tb_ya">Ya (Lebih dari 1 KK)</label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- BLOK JML KK & LIST INPUT KK LAINNYA -->
                <!-- ========================================== -->
                <div class="row g-3 mb-3 pb-3 border-bottom">
                    <div class="col-md-3" id="div_jumlah_kk" style="display: none;">
                        <!-- Perubahan Label & Tooltip -->
                        <label class="form-label text-primary mb-1">Berapa Jml KK Lainnya?</label>
                        <input type="number" name="jumlah_kk_dalam_rumah" id="jumlah_kk_dalam_rumah" class="form-control border-primary" value="<?= esc($kond['jumlah_kk_dalam_rumah'] ?? '') ?>" <?= $readonly ?> placeholder="Cth: 1" min="1">
                        <small class="text-black fw-bold d-block mt-1" style="font-size: 0.7rem;">*Jangan hitung KK yang sedang didata!</small>
                    </div>

                    <!-- 🚀 ELEMEN DINAMIS: List Input Nomor KK -->
                    <div class="col-md-12 mt-2" id="div_list_kk_lainnya" style="display: none;">
                        <div class="p-3 bg-light border border-black border-opacity-50 rounded">
                            <label class="form-label text-black mb-3">
                                <i class="fas fa-exclamation-triangle me-1"></i> Masukkan 16-Digit No. KK keluarga <b>TAMBAHAN</b> tersebut. <br>
                                <span class="text-muted small fw-normal ms-4">Dilarang memasukkan No. KK utama yang sedang didata saat ini!</span>
                            </label>
                            <!-- Di dalam div ini inputannya akan beranak-pinak -->
                            <div id="container_kk_lainnya" class="row g-2"></div>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- BLOK ORANG, KEPEMILIKAN, SEWA, & LUAS LANTAI -->
                <!-- ========================================== -->
                <div class="row g-3 mb-3 pb-3 border-bottom">

                    <!-- 1. Jml Orang dlm Rumah -->
                    <div class="col-md-2">
                        <label class="form-label text-primary">Jml Orang dlm Rumah</label>
                        <div class="input-group">
                            <!-- 🚀 PERBAIKAN: Gunakan $perumahan['kondisi'] yang sudah di-Smart Merge dari Controller -->
                            <input type="number" min="1" name="jumlah_orang_dalam_rumah" id="jumlah_orang_dalam_rumah" class="form-control border-primary" value="<?= esc($perumahan['kondisi']['jumlah_orang_dalam_rumah'] ?? '') ?>" <?= $readonly ?> placeholder="Misal: 4">
                            <button class="btn btn-outline-primary btn-copy-input" type="button" data-target="#jumlah_orang_dalam_rumah" title="Salin Jml Orang"><i class="fas fa-copy"></i></button>
                        </div>
                        <div id="feedback_jumlah_orang_dalam_rumah" class="invalid-feedback small fw-bold"></div>
                        <small class="text-muted" style="font-size: 0.7rem;">*Total seluruh penghuni atap</small>
                    </div>

                    <!-- 2. Status Kepemilikan & Bukti -->
                    <div class="col-md-12">
                        <label class="form-label">Status Kepemilikan Rumah</label>
                        <div class="radio-group-box">
                            <?php $opsiPemilik = ['Milik Sendiri', 'Sewa', 'Kontrak', 'Bebas Sewa', 'Lainnya'];
                            $selpem = $kond['status_kepemilikan'] ?? $perumahan['status_kepemilikan'] ?? '';
                            foreach ($opsiPemilik as $i => $o): ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input input-status-kepemilikan" type="radio" name="status_kepemilikan" id="sk_<?= $i ?>" value="<?= $o ?>" <?= ($o === $selpem ? 'checked' : '') ?> <?= $disabled ?>>
                                    <label class="form-check-label" for="sk_<?= $i ?>"><?= $o ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- 🚀 ELEMEN DINAMIS: Bukti Kepemilikan -->
                    <div class="col-md-12 mt-2" id="div_bukti_kepemilikan" style="display: none;">
                        <label class="form-label text-info">Apa bukti kepemilikan tanah bangunan tempat tinggal yang Anda tempati? <span class="text-danger">*</span></label>
                        <div class="radio-group-box p-2">
                            <?php $opsiBukti = ['SHM', 'Sertifikat selain SHM (SHGB, SHSRS)', 'Surat bukti lainnya (Girik, Letter C, dll)', 'Tidak Punya'];
                            $selBukti = $kond['bukti_kepemilikan'] ?? '';
                            foreach ($opsiBukti as $i => $o): ?>
                                <div class="form-check">
                                    <input class="form-check-input input-bukti-kepemilikan" type="radio" name="bukti_kepemilikan" id="bk_<?= $i ?>" value="<?= $o ?>" <?= ($o == $selBukti ? 'checked' : '') ?> <?= $disabled ?>>
                                    <label class="form-check-label" for="bk_<?= $i ?>"><?= $o ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- 3. Perkiraan Sewa/Bulan -->
                    <div class="col-md-4">
                        <label class="form-label text-primary">Perkiraan Sewa/Bulan</label>
                        <div class="input-group has-validation">
                            <!-- 🚀 TAMBAHKAN 'required' DI UJUNG INPUT INI -->
                            <input type="text" name="perkiraan_harga_sewa" id="perkiraan_harga_sewa" class="form-control rupiah border-primary" value="<?= esc($kond['perkiraan_harga_sewa'] ?? '') ?>" <?= $readonly ?> placeholder="Rp..." required>

                            <button class="btn btn-outline-primary btn-copy-input" type="button" data-target="#perkiraan_harga_sewa" title="Salin Harga Sewa"><i class="fas fa-copy"></i></button>

                            <!-- 🚀 ELEMEN PESAN ERROR REAL-TIME -->
                            <div class="invalid-feedback small fw-bold">
                                <i class="fas fa-exclamation-circle"></i> Harga sewa minimal Rp 50.000
                            </div>
                        </div>
                    </div>

                    <!-- 4. Luas Lantai -->
                    <div class="col-md-4">
                        <label class="form-label">Luas Lantai (m²)</label>
                        <div class="input-group has-validation">
                            <input type="number" step="0.01" min="0" name="luas_lantai" id="luas_lantai" class="form-control" value="<?= esc($kond['luas_lantai'] ?? '') ?>" <?= $readonly ?>>
                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#luas_lantai" title="Salin Luas Lantai"><i class="fas fa-copy"></i></button>
                            <!-- 🚀 ELEMEN PESAN ERROR REAL-TIME -->
                            <div class="invalid-feedback small fw-bold">
                                <i class="fas fa-exclamation-circle"></i> Luas lantai minimal 4 m²
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Jenis Lantai</label>
                        <select name="jenis_lantai" id="jenis_lantai" class="form-select" <?= $disabled ?>>
                            <?php $opsiLantai = ['Marmer/granit', 'Keramik', 'Parket/vinil/karpet', 'Ubin/tegal/teraso', 'Kayu', 'Semen', 'Bambu', 'Tanah', 'Lainnya'];
                            $sel = $kond['jenis_lantai'] ?? '';
                            echo '<option value="">[Pilih]</option>';
                            foreach ($opsiLantai as $o) echo "<option value=\"$o\" " . ($o == $sel ? 'selected' : '') . ">$o</option>"; ?>
                        </select>

                        <!-- 🚀 ELEMEN DINAMIS: Kondisi Lantai -->
                        <div id="div_kondisi_lantai" class="mt-2" style="display: none;">
                            <label class="form-label text-info">Kondisi Lantai <span class="text-danger">*</span></label>
                            <div class="radio-group-box p-2">
                                <?php $opsiKondisiLantai = ['Baik', 'Rusak Ringan', 'Rusak Sedang', 'Rusak Berat'];
                                $selKondisi = $kond['kondisi_lantai'] ?? '';
                                foreach ($opsiKondisiLantai as $i => $o): ?>
                                    <div class="form-check mb-1">
                                        <input class="form-check-input input-kondisi-lantai" type="radio" name="kondisi_lantai" id="kl_<?= $i ?>" value="<?= $o ?>" <?= ($o == $selKondisi ? 'checked' : '') ?> <?= $disabled ?>>
                                        <label class="form-check-label" for="kl_<?= $i ?>"><?= $o ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <!-- JENIS & KONDISI DINDING -->
                    <div class="col-md-4">
                        <label class="form-label">Jenis Dinding</label>
                        <select name="jenis_dinding" id="jenis_dinding" class="form-select" <?= $disabled ?>>
                            <?php $opsiDinding = ['Tembok', 'Plesteran anyaman bambu/kawat', 'Kayu/papan/gypsum/GRC/calciboard', 'Anyaman bambu', 'Batang kayu', 'Bambu', 'Lainnya'];
                            $sel = $kond['jenis_dinding'] ?? '';
                            echo '<option value="">[Pilih]</option>';
                            foreach ($opsiDinding as $o) echo "<option value=\"$o\" " . ($o == $sel ? 'selected' : '') . ">$o</option>"; ?>
                        </select>

                        <!-- 🚀 ELEMEN DINAMIS: Kondisi Dinding -->
                        <div id="div_kondisi_dinding" class="mt-2" style="display: none;">
                            <label class="form-label text-info">Kondisi Dinding <span class="text-danger">*</span></label>
                            <div class="radio-group-box p-2">
                                <?php $opsiKondisiDinding = ['Baik', 'Rusak Ringan', 'Rusak Sedang', 'Rusak Berat'];
                                $selKondisiDinding = $kond['kondisi_dinding'] ?? '';
                                foreach ($opsiKondisiDinding as $i => $o): ?>
                                    <div class="form-check mb-1">
                                        <input class="form-check-input input-kondisi-dinding" type="radio" name="kondisi_dinding" id="kd_<?= $i ?>" value="<?= $o ?>" <?= ($o == $selKondisiDinding ? 'checked' : '') ?> <?= $disabled ?>>
                                        <label class="form-check-label" for="kd_<?= $i ?>"><?= $o ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- JENIS & KONDISI ATAP -->
                    <div class="col-md-4">
                        <label class="form-label">Jenis Atap</label>
                        <select name="jenis_atap" id="jenis_atap" class="form-select" <?= $disabled ?>>
                            <?php $opsiAtap = ['Beton', 'Genteng', 'Seng', 'Asbes', 'Bambu', 'Kayu/sirap', 'Rumbia', 'Lainnya'];
                            $sel = $kond['jenis_atap'] ?? '';
                            echo '<option value="">[Pilih]</option>';
                            foreach ($opsiAtap as $o) echo "<option value=\"$o\" " . ($o == $sel ? 'selected' : '') . ">$o</option>"; ?>
                        </select>

                        <!-- 🚀 ELEMEN DINAMIS: Kondisi Atap -->
                        <div id="div_kondisi_atap" class="mt-2" style="display: none;">
                            <label class="form-label text-info">Kondisi Atap <span class="text-danger">*</span></label>
                            <div class="radio-group-box p-2">
                                <?php $opsiKondisiAtap = ['Baik', 'Rusak Ringan', 'Rusak Sedang', 'Rusak Berat'];
                                $selKondisiAtap = $kond['kondisi_atap'] ?? '';
                                foreach ($opsiKondisiAtap as $i => $o): ?>
                                    <div class="form-check mb-1">
                                        <input class="form-check-input input-kondisi-atap" type="radio" name="kondisi_atap" id="ka_<?= $i ?>" value="<?= $o ?>" <?= ($o == $selKondisiAtap ? 'checked' : '') ?> <?= $disabled ?>>
                                        <label class="form-check-label" for="ka_<?= $i ?>"><?= $o ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- 2. SARANA SANITASI -->
        <!-- ========================================== -->
        <div class="card shadow-sm mb-4">
            <div class="card-header"><strong>2. Sarana Sanitasi</strong></div>
            <div class="card-body">
                <div class="row g-3">

                    <!-- 🚀 RADIO (6): Fasilitas BAB -->
                    <div class="col-md-12">
                        <label class="form-label">Kepemilikan Fasilitas BAB</label>
                        <div class="radio-group-box">
                            <?php $opsiBab = ['Ada, digunakan hanya Anggota Keluarga sendiri', 'Ada, digunakan bersama Anggota Keluarga dari Keluarga tertentu', 'Ada, di MCK komunal', 'Ada, di MCK umum/siapapun menggunakan', 'Ada, Anggota Keluarga tidak menggunakan', 'Tidak ada fasilitas'];
                            $sel = $san['fasilitas_bab'] ?? '';
                            foreach ($opsiBab as $i => $o): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="fasilitas_bab" id="fb_<?= $i ?>" value="<?= $o ?>" <?= ($o == $sel ? 'checked' : '') ?> <?= $disabled ?>>
                                    <label class="form-check-label" for="fb_<?= $i ?>"><?= $o ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- 🚀 RADIO (4): Kloset -->
                    <div class="col-md-6">
                        <label class="form-label">Jenis Kloset</label>
                        <div class="radio-group-box">
                            <?php $opsiKloset = ['Leher angsa', 'Plengsengan dengan tutup', 'Plengsengan tanpa tutup', 'Cemplung'];
                            $sel = $san['jenis_kloset'] ?? '';
                            foreach ($opsiKloset as $i => $o): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="jenis_kloset" id="jk_<?= $i ?>" value="<?= $o ?>" <?= ($o == $sel ? 'checked' : '') ?> <?= $disabled ?>>
                                    <label class="form-check-label" for="jk_<?= $i ?>"><?= $o ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- 🚀 RADIO (6): Pembuangan Tinja -->
                    <div class="col-md-6">
                        <label class="form-label">Tempat Pembuangan Akhir Tinja</label>
                        <div class="radio-group-box">
                            <?php $opsiTinja = ['Tangki septik', 'IPAL', 'Kolam/sawah/sungai/danau/laut', 'Lubang tanah', 'Pantai/tanah lapang/kebun', 'Lainnya'];
                            $sel = $san['pembuangan_tinja'] ?? '';
                            foreach ($opsiTinja as $i => $o): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="pembuangan_tinja" id="pt_<?= $i ?>" value="<?= $o ?>" <?= ($o == $sel ? 'checked' : '') ?> <?= $disabled ?>>
                                    <label class="form-check-label" for="pt_<?= $i ?>"><?= $o ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- 🚀 RADIO (3): Jarak Limbah -->
                    <div class="col-md-12 mt-2">
                        <label class="form-label">Jarak Sumber Air ke Pembuangan Limbah</label>
                        <div class="radio-group-box">
                            <?php $opsiJarak = ['< 10 meter', '>= 10 meter', 'Tidak tahu'];
                            $sel = $san['jarak_air_ke_limbah'] ?? '';
                            foreach ($opsiJarak as $i => $o): ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="jarak_air_ke_limbah" id="ja_<?= $i ?>" value="<?= $o ?>" <?= ($o == $sel ? 'checked' : '') ?> <?= $disabled ?>>
                                    <label class="form-check-label" for="ja_<?= $i ?>"><?= $o ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- 3. SARANA ENERGI -->
        <!-- ========================================== -->
        <div class="card shadow-sm mb-4">
            <div class="card-header"><strong>3. Sarana Energi</strong></div>
            <div class="card-body">

                <div class="row g-3 mb-3 pb-3 border-bottom">

                    <div class="col-md-4">
                        <label class="form-label">Bahan Bakar Utama Memasak</label>
                        <select name="bahan_bakar" id="bahan_bakar" class="form-select" <?= $disabled ?>>
                            <?php $opsiBakar = ['Tidak memasak di rumah', 'Listrik', 'Gas elpiji 5,5kg/blue', 'Gas elpiji 12 kg', 'Gas elpiji 3 kg', 'Gas kota/meteran PGN', 'Biogas', 'Minyak tanah', 'Briket', 'Arang', 'Kayu bakar', 'Lainnya'];
                            $sel = $kond['bahan_bakar'] ?? '';
                            echo '<option value="">[Pilih]</option>';
                            foreach ($opsiBakar as $o) echo "<option value=\"$o\" " . ($o == $sel ? 'selected' : '') . ">$o</option>"; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Sumber Air Minum</label>
                        <select name="sumber_air" id="sumber_air" class="form-select" <?= $disabled ?>>
                            <?php $opsiAir = ['Air kemasan bermerk', 'Air isi ulang', 'Leding', 'Sumur bor/pompa', 'Sumur terlindung', 'Sumur tak terlindung', 'Mata air terlindung', 'Mata air tak terlindung', 'Air permukaan (sungai/danau/waduk/kolam/irigasi)', 'Air hujan', 'Lainnya'];
                            $sel = $kond['sumber_air'] ?? '';
                            echo '<option value="">[Pilih]</option>';
                            foreach ($opsiAir as $o) echo "<option value=\"$o\" " . ($o == $sel ? 'selected' : '') . ">$o</option>"; ?>
                        </select>
                    </div>
                </div>

                <!-- 🚀 RADIO (4): Sumber Listrik -->
                <div class="row g-3 mt-2">
                    <div class="col-md-12">
                        <label class="form-label">Sumber Penerangan Utama</label>
                        <div class="radio-group-box">
                            <?php $opsiListrik = ['Listrik PLN dengan meteran', 'Listrik PLN tanpa meteran', 'Listrik non-PLN', 'Bukan listrik'];
                            $sel = $kond['sumber_listrik'] ?? '';
                            foreach ($opsiListrik as $i => $o): ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input input-listrik" type="radio" name="sumber_listrik" id="sl_<?= $i ?>" value="<?= $o ?>" <?= ($o == $sel ? 'checked' : '') ?> <?= $disabled ?>>
                                    <label class="form-check-label" for="sl_<?= $i ?>"><?= $o ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Info Tambahan PLN -->
                <div id="div_info_listrik" class="mt-2 p-3 bg-light border rounded" style="display: none;">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label text-primary">Jumlah Meteran Listrik</label>
                            <div class="input-group">
                                <input type="number" name="jumlah_meteran_listrik" id="jumlah_meteran_listrik" class="form-control border-primary" value="<?= esc($kond['jumlah_meteran_listrik'] ?? '1') ?>" <?= $readonly ?> placeholder="Misal: 1" min="1" max="10">
                                <button class="btn btn-outline-primary btn-copy-input" type="button" data-target="#jumlah_meteran_listrik" title="Salin Jumlah Meteran"><i class="fas fa-copy"></i></button>
                            </div>
                        </div>
                    </div>

                    <!-- 🚀 ELEMEN DINAMIS: List Input Meteran -->
                    <div id="container_meteran_listrik" class="mt-3"></div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- 4. PENGELUARAN & PENDAPATAN -->
        <!-- ========================================== -->
        <div class="card shadow-sm mb-4">
            <div class="card-header"><strong>4. Pengeluaran & Pendapatan</strong></div>
            <div class="card-body">
                <h6 class="fw-bold text-secondary mb-3">A. Rincian Pengeluaran Rutin</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label">Listrik per Bulan (Rp) <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <input type="text" name="pengeluaran_listrik" id="pengeluaran_listrik" class="form-control rupiah" value="<?= esc($se['pengeluaran_listrik'] ?? '') ?>" <?= $readonly ?> placeholder="Cth: 10000" required>
                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#pengeluaran_listrik" title="Salin Listrik"><i class="fas fa-copy"></i></button>
                            <!-- 🚀 WADAH ERROR DIAKTIFKAN KEMBALI -->
                            <div id="feedback_listrik" class="invalid-feedback small fw-bold"><i class="fas fa-exclamation-circle"></i> Minimal Rp 1.000</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Pulsa per Bulan (Rp)</label>
                        <div class="input-group has-validation">
                            <input type="text" name="pengeluaran_pulsa" id="pengeluaran_pulsa" class="form-control rupiah" value="<?= esc($se['pengeluaran_pulsa'] ?? '') ?>" <?= $readonly ?> placeholder="Cth: 10000 atau 0">
                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#pengeluaran_pulsa" title="Salin Pulsa"><i class="fas fa-copy"></i></button>
                            <!-- <div class="invalid-feedback small fw-bold"><i class="fas fa-exclamation-circle"></i> Minimal Rp 1.000</div> -->
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Internet per Bulan (Rp) <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <input type="text" name="pengeluaran_internet" id="pengeluaran_internet" class="form-control rupiah" value="<?= esc($se['pengeluaran_internet'] ?? '') ?>" <?= $readonly ?> placeholder="Cth: 10000 atau 0" required>
                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#pengeluaran_internet" title="Salin Internet"><i class="fas fa-copy"></i></button>
                            <div id="feedback_internet" class="invalid-feedback small fw-bold"><i class="fas fa-exclamation-circle"></i> Wajib diisi (isi 0 jika tidak ada pengeluaran internet).</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Makan per <u>Minggu</u> (Rp) <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <input type="text" name="pengeluaran_makan_mingguan" id="pengeluaran_makan_mingguan" class="form-control rupiah" value="<?= esc($se['pengeluaran_makan_mingguan'] ?? '') ?>" <?= $readonly ?> placeholder="0">
                            <!-- 🚀 TOMBOL KALKULATOR MAKAN MINGGUAN -->
                            <button class="btn btn-outline-info btn-calc" type="button" data-target="#pengeluaran_makan_mingguan" data-title="Kalkulator Makan Mingguan" title="Hitung Makan Mingguan" <?= $readonly ?>><i class="fas fa-calculator"></i></button>
                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#pengeluaran_makan_mingguan" title="Salin Makan Mingguan"><i class="fas fa-copy"></i></button>
                            <div id="feedback_makan_mingguan" class="invalid-feedback small fw-bold"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Bukan Makanan Rutin per <u>Bulan</u> (Rp) <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <input type="text" name="pengeluaran_non_makan_bulanan" id="pengeluaran_non_makan_bulanan" class="form-control rupiah" value="<?= esc($se['pengeluaran_non_makan_bulanan'] ?? '') ?>" <?= $readonly ?> placeholder="Listrik + Pulsa + Internet">

                            <!-- 🚀 TOMBOL KALKULATOR -->
                            <button class="btn btn-outline-info btn-calc" type="button" data-target="#pengeluaran_non_makan_bulanan" data-title="Kalkulator Rutin Bulanan" title="Hitung Akumulasi Bulanan" <?= $readonly ?>><i class="fas fa-calculator"></i></button>

                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#pengeluaran_non_makan_bulanan" title="Salin Bukan Makanan Bulanan"><i class="fas fa-copy"></i></button>
                            <!-- 🚀 PESAN ERROR DINAMIS -->
                            <div id="feedback_non_makan" class="invalid-feedback small fw-bold"></div>
                        </div>
                        <small class="text-muted" style="font-size: 0.7rem;">(Min. Akumulasi Listrik, Pulsa & Internet)</small>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Bukan Makanan Rutin <u>Tahunan</u> (Rp) <span class="text-danger">*</span></label>
                        <!-- 🚀 TAMBAHKAN has-validation -->
                        <div class="input-group has-validation">
                            <input type="text" name="pengeluaran_non_makan_tahunan" id="pengeluaran_non_makan_tahunan" class="form-control rupiah" value="<?= esc($se['pengeluaran_non_makan_tahunan'] ?? '') ?>" <?= $readonly ?> placeholder="0">

                            <!-- 🚀 TOMBOL KALKULATOR -->
                            <button class="btn btn-outline-info btn-calc" type="button" data-target="#pengeluaran_non_makan_tahunan" data-title="Kalkulator Rutin Tahunan" title="Hitung Akumulasi Tahunan" <?= $readonly ?>><i class="fas fa-calculator"></i></button>

                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#pengeluaran_non_makan_tahunan" title="Salin Bukan Makanan Tahunan"><i class="fas fa-copy"></i></button>

                            <!-- 🚀 WADAH TEGURAN SATPAM -->
                            <div id="feedback_tahunan" class="invalid-feedback small fw-bold"></div>
                        </div>
                    </div>
                </div>

                <h6 class="fw-bold text-secondary mb-3 border-top pt-3">B. Rincian Pendapatan / Penghasilan Bulanan</h6>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold mb-0">Gaji / Upah Utama (Rp)</label>
                        <small class="text-muted d-block mb-2" style="font-size: 0.75rem; line-height: 1.2;">Gaji, tunjangan, uang makan, honor, lembur, dll</small>
                        <div class="input-group">
                            <input type="text" name="pendapatan_gaji" id="pendapatan_gaji" class="form-control rupiah" value="<?= esc($se['pendapatan_gaji'] ?? '') ?>" <?= $readonly ?> placeholder="0">
                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#pendapatan_gaji" title="Salin Gaji"><i class="fas fa-copy"></i></button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold mb-0">Hasil Usaha / Bisnis (Rp)</label>
                        <small class="text-muted d-block mb-2" style="font-size: 0.75rem; line-height: 1.2;">Offline: warung, kosan, dll. Online: affiliate, olshop, dll</small>
                        <div class="input-group">
                            <input type="text" name="pendapatan_usaha" id="pendapatan_usaha" class="form-control rupiah" value="<?= esc($se['pendapatan_usaha'] ?? '') ?>" <?= $readonly ?> placeholder="0">
                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#pendapatan_usaha" title="Salin Hasil Usaha"><i class="fas fa-copy"></i></button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold mb-0">Lainnya (Rp)</label>
                        <small class="text-muted d-block mb-2" style="font-size: 0.75rem; line-height: 1.2;">Misal: transfer, pemberian, passive income, pensiunan</small>
                        <div class="input-group">
                            <input type="text" name="pendapatan_lainnya" id="pendapatan_lainnya" class="form-control rupiah" value="<?= esc($se['pendapatan_lainnya'] ?? '') ?>" <?= $readonly ?> placeholder="0">
                            <button class="btn btn-outline-secondary btn-copy-input" type="button" data-target="#pendapatan_lainnya" title="Salin Lainnya"><i class="fas fa-copy"></i></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($editable): ?>
            <?php $isUsulanEditable = $isUsulanEditable ?? ($editable && in_array(strtolower(trim($usulan['status'] ?? '')), ['draft', 'submitted'])); ?>
            <div class="text-end mt-4">
                <!-- 🟢 Tombol Aktif -->
                <button type="button" id="btnSimpanRumah" class="btn btn-success rounded-pill px-4 shadow-sm <?= $isUsulanEditable ? '' : 'd-none' ?>">
                    <i class="fas fa-save me-1"></i> Simpan Data Rumah & SosEk
                </button>
                <!-- 🔴 Tombol Terkunci -->
                <button type="button" class="btn btn-secondary rounded-pill px-4 shadow-sm btn-terkunci <?= $isUsulanEditable ? 'd-none' : '' ?>">
                    <i class="fas fa-lock me-1"></i> Terkunci
                </button>
            </div>
        <?php endif; ?>

    </form>
</div>

<!-- 🚀 MODAL KALKULATOR AKUMULASI BPS -->
<div class="modal fade" id="modalKalkulator" tabindex="-1" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content shadow-lg border-info">
            <div class="modal-header bg-info text-white py-2">
                <h6 class="modal-title font-weight-bold" id="modalKalkulatorTitle"><i class="fas fa-calculator mr-1"></i> Kalkulator</h6>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div id="kalkulator_inputs">
                    <!-- Baris input akan di-generate oleh JS -->
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary w-100 mt-2 font-weight-bold border-dashed" id="btn_add_calc_row">
                    <i class="fas fa-plus mr-1"></i> Tambah Item Lainnya
                </button>
                <hr>
                <div class="d-flex justify-content-between align-items-center bg-white p-2 rounded border border-success">
                    <span class="font-weight-bold text-dark">Total:</span>
                    <span class="font-weight-bold text-success" id="kalkulator_total" style="font-size: 1.1rem;">Rp 0</span>
                </div>
            </div>
            <div class="modal-footer py-2">
                <input type="hidden" id="kalkulator_target_input">
                <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-sm btn-info font-weight-bold" id="btn_apply_kalkulator"><i class="fas fa-check mr-1"></i> Terapkan</button>
            </div>
        </div>
    </div>
</div>

<!-- ============================== -->
<!-- DEPENDENCIES & SCRIPTS -->
<!-- ============================== -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const editable = <?= $editable ? 'true' : 'false' ?>;

        // ============ TINGGAL BERSAMA DYNAMIC ============
        function toggleJumlahKK() {
            const val = $('input[name="is_tinggal_bersama"]:checked').val();
            if (val === 'Ya') {
                $('#div_jumlah_kk').slideDown();
                renderKKLainnya();
            } else {
                $('#div_jumlah_kk').slideUp();
                $('#div_list_kk_lainnya').slideUp();
                $('#jumlah_kk_dalam_rumah').val('');
                $('#container_kk_lainnya').empty();
            }
        }
        $('input[name="is_tinggal_bersama"]').on('change', toggleJumlahKK);

        // ============ RENDER NOMOR KK DINAMIS ============
        // Tangkap data lama jika sudah pernah tersimpan di database (dipisah koma)
        const savedKKLainnya = <?= json_encode(!empty($kond['no_kk_lainnya']) ? explode(',', $kond['no_kk_lainnya']) : []) ?>;

        function renderKKLainnya() {
            const container = $('#container_kk_lainnya');
            const count = parseInt($('#jumlah_kk_dalam_rumah').val()) || 0;

            // Amankan nilai yang sedang diketik user agar tidak hilang saat kotak ber-render ulang
            let currentValues = [];
            $('.input-kk-lainnya').each(function(idx) {
                currentValues[idx] = $(this).val();
            });

            container.empty();

            if (count > 0) {
                $('#div_list_kk_lainnya').slideDown();
                for (let i = 0; i < count; i++) {
                    // Prioritaskan ketikan user, jika kosong baru ambil dari database
                    let val = currentValues[i] || savedKKLainnya[i] || '';

                    // 🚀 TAMBAHKAN TOMBOL SALIN BIAR MAKIN PREMIUM
                    container.append(`
                        <div class="col-md-4">
                            <label class="form-label small text-muted fw-bold">No. KK Keluarga ke-${i+1} <span class="text-danger">*</span></label>
                            <div class="input-group has-validation">
                                <input type="text" id="no_kk_lainnya_${i}" name="no_kk_lainnya[]" class="form-control form-control-sm border-primary input-kk-lainnya" value="${val}" maxlength="16" placeholder="16 Digit Nomor KK">
                                <button class="btn btn-outline-primary btn-sm btn-copy-input" type="button" data-target="#no_kk_lainnya_${i}" title="Salin KK"><i class="fas fa-copy"></i></button>
                                <!-- 🚀 WADAH TEGURAN HALUS -->
                                <div class="invalid-feedback small fw-bold"></div>
                            </div>
                        </div>
                    `);
                }
            } else {
                $('#div_list_kk_lainnya').slideUp();
            }
        }

        // 🚀 INI DIA KUNCI JAWABANNYA: Trigger fungsi render saat kotak angka diketik/diubah!
        $('#jumlah_kk_dalam_rumah').on('input change', renderKKLainnya);

        // Inisialisasi awal saat halaman diload
        toggleJumlahKK();
        validateJumlahOrangRumah();

        // Panggil fungsi render tiap kali angka jumlah KK diubah
        $('#jumlah_kk_dalam_rumah').on('input change', renderKKLainnya);

        // ==============================================================
        // 🚀 GATEKEEPER HALUS: Cek Digit & Cegah KK Utama Diinput Ulang
        // ==============================================================
        $(document).on('input blur change', '.input-kk-lainnya', function() {
            // 1. Sikat bersih selain angka
            this.value = this.value.replace(/\D/g, '');
            if (this.value.length > 16) this.value = this.value.slice(0, 16);

            let kkLainnya = $(this).val();
            let kkUtama = $('input[name="no_kk"]').val(); // Ambil No KK Utama
            let $feedback = $(this).siblings('.invalid-feedback'); // Bidik wadah pesan merah

            if (kkLainnya.length === 16 && kkLainnya === kkUtama) {
                // Jika isinya persis sama dengan KK Utama -> Nyalakan Lampu Merah!
                $(this).addClass('is-invalid border-danger');
                $feedback.text('No. KK ini sudah didata sebagai keluarga utama.');
            } else if (kkLainnya.length > 0 && kkLainnya.length < 16) {
                // Jika belum 16 digit -> Tegur dengan halus
                $(this).addClass('is-invalid border-danger');
                $feedback.text('Nomor KK harus genap 16 digit.');
            } else {
                // Lolos semua syarat -> Matikan lampu merah
                $(this).removeClass('is-invalid border-danger');
            }

            validateJumlahOrangRumah();
            checkKelengkapanRumah(); // Lapor ke Satpam Kelengkapan
        });

        // ============ KONDISI LANTAI DYNAMIC ============
        function toggleKondisiLantai() {
            const val = $('#jenis_lantai').val();
            if (val && val !== '') {
                $('#div_kondisi_lantai').slideDown();
            } else {
                $('#div_kondisi_lantai').slideUp();
                $('input[name="kondisi_lantai"]').prop('checked', false); // Hapus pilihan jika Jenis Lantai dikosongkan
            }
        }
        $('#jenis_lantai').on('change', toggleKondisiLantai);
        toggleKondisiLantai(); // Panggil saat halaman diload

        // ============ KONDISI DINDING & ATAP DYNAMIC ============
        function toggleKondisiDinding() {
            if ($('#jenis_dinding').val() && $('#jenis_dinding').val() !== '') {
                $('#div_kondisi_dinding').slideDown();
            } else {
                $('#div_kondisi_dinding').slideUp();
                $('input[name="kondisi_dinding"]').prop('checked', false); // Hapus pilihan jika dikosongkan
            }
        }
        $('#jenis_dinding').on('change', toggleKondisiDinding);
        toggleKondisiDinding();

        function toggleKondisiAtap() {
            if ($('#jenis_atap').val() && $('#jenis_atap').val() !== '') {
                $('#div_kondisi_atap').slideDown();
            } else {
                $('#div_kondisi_atap').slideUp();
                $('input[name="kondisi_atap"]').prop('checked', false); // Hapus pilihan jika dikosongkan
            }
        }
        $('#jenis_atap').on('change', toggleKondisiAtap);
        toggleKondisiAtap();

        // ============ BUKTI KEPEMILIKAN DYNAMIC ============
        function toggleBuktiKepemilikan() {
            const val = $('input[name="status_kepemilikan"]:checked').val();
            if (val === 'Milik Sendiri') {
                $('#div_bukti_kepemilikan').slideDown();
            } else {
                $('#div_bukti_kepemilikan').slideUp();
                $('input[name="bukti_kepemilikan"]').prop('checked', false); // Bersihkan isian jika disembunyikan
            }
        }
        $('.input-status-kepemilikan').on('change', toggleBuktiKepemilikan);
        toggleBuktiKepemilikan(); // Panggil saat halaman diload

        // ============ RENDER METERAN LISTRIK DINAMIS ============
        // Tangkap data lama dari database jika ada (dipisah koma)
        const savedNoPelanggan = <?= json_encode(!empty($kond['nomor_pelanggan']) ? explode(',', $kond['nomor_pelanggan']) : []) ?>;
        const savedNoMeter = <?= json_encode(!empty($kond['nomor_meter']) ? explode(',', $kond['nomor_meter']) : []) ?>;
        const savedDaya = <?= json_encode(!empty($kond['daya_listrik']) ? explode(',', $kond['daya_listrik']) : []) ?>;

        function renderMeteranListrik() {
            const container = $('#container_meteran_listrik');
            let count = parseInt($('#jumlah_meteran_listrik').val()) || 0;

            // 🚀 VALIDASI KETAT: Cegah angka negatif dan batasi maksimal 10
            if (count > 10) {
                count = 10;
                $('#jumlah_meteran_listrik').val(10);
            } else if (count < 0) {
                count = 0;
                $('#jumlah_meteran_listrik').val(0);
            }

            // Amankan nilai yang sedang diketik user agar tidak hilang saat re-render
            let currPelanggan = [];
            let currMeter = [];
            let currDaya = [];
            $('.input-pelanggan').each(function(i) {
                currPelanggan[i] = $(this).val();
            });
            $('.input-meter').each(function(i) {
                currMeter[i] = $(this).val();
            });
            $('.input-daya').each(function(i) {
                currDaya[i] = $(this).val();
            });

            container.empty();

            if (count > 0) {
                for (let i = 0; i < count; i++) {
                    let valPel = currPelanggan[i] || savedNoPelanggan[i] || '';
                    let valMet = currMeter[i] || savedNoMeter[i] || '';
                    let valDay = currDaya[i] || savedDaya[i] || '';

                    // Buat Opsi Dropdown Daya
                    let opsiDaya = ['TANPA METERAN', '450 WATT', '900 WATT', '1.300 WATT', '2.200 WATT', '> 2.200 WATT', '< = 900 WATT', '> 900 WATT'];
                    let optHtml = '<option value="">[Pilih Daya]</option>';
                    opsiDaya.forEach(o => {
                        optHtml += `<option value="${o}" ${o === valDay ? 'selected' : ''}>${o}</option>`;
                    });

                    // 🚀 PENYEMPURNAAN HTML: Toleransi PLN 10-13 Digit (Sesuai kondisi real di lapangan)
                    container.append(`
                        <div class="row g-2 mb-2 pb-2 ${i < count - 1 ? 'border-bottom' : ''}">
                            <div class="col-12"><label class="form-label small fw-bold text-secondary mb-0">Meteran ke-${i+1} <span class="text-danger">*</span></label></div>
                            <div class="col-md-4">
                                <div class="input-group has-validation">
                                    <input type="text" id="nomor_pelanggan_${i}" name="nomor_pelanggan[]" class="form-control form-control-sm onlynum-dynamic input-pelanggan" value="${valPel}" placeholder="ID Pelanggan (10-13 Digit)" minlength="10" maxlength="13" inputmode="numeric" pattern="[0-9]*" required>
                                    <button class="btn btn-outline-secondary btn-sm btn-copy-input" type="button" data-target="#nomor_pelanggan_${i}" title="Salin Nomor Pelanggan"><i class="fas fa-copy"></i></button>
                                    <div class="invalid-feedback small w-100">Wajib diisi 10-13 digit angka.</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="input-group has-validation">
                                    <input type="text" id="nomor_meter_${i}" name="nomor_meter[]" class="form-control form-control-sm onlynum-dynamic input-meter" value="${valMet}" placeholder="Nomor Meter (10-13 Digit)" minlength="10" maxlength="13" inputmode="numeric" pattern="[0-9]*">
                                    <button class="btn btn-outline-secondary btn-sm btn-copy-input" type="button" data-target="#nomor_meter_${i}" title="Salin Nomor Meter"><i class="fas fa-copy"></i></button>
                                    <div class="invalid-feedback small w-100">Wajib diisi 10-13 digit angka.</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <select name="daya_listrik[]" class="form-select form-select-sm input-daya" required>
                                    ${optHtml}
                                </select>
                            </div>
                        </div>
                    `);
                }
            }
        }

        $('#jumlah_meteran_listrik').on('input change', renderMeteranListrik);

        // 🚀 GATEKEEPER DELEGASI: Untuk elemen input dinamis (hanya angka) + ANTI SPAM ANGKA NOL
        $(document).on('input blur change', '.onlynum-dynamic', function(e) {
            let val = this.value.replace(/\D/g, '');
            this.value = val;

            // Jika isinya angka NOL SEMUA (contoh: 00000000000) -> Tembak mati!
            if (val.length > 0 && /^0+$/.test(val)) {
                $(this).addClass('is-invalid border-danger');
                $(this).siblings('.invalid-feedback').text('Tidak valid! Jangan diisi angka 0 semua.');
            }
            // Jika kurang dari 10 digit -> Tegur
            else if (val.length > 0 && val.length < 10) {
                $(this).addClass('is-invalid border-danger');
                $(this).siblings('.invalid-feedback').text('Wajib diisi 10-13 digit angka.');
            }
            // Aman -> Matikan alarm
            else {
                $(this).removeClass('is-invalid border-danger');
            }
        });

        // ============ LISTRIK DYNAMIC (RADIO VERSION) ============
        function toggleListrikFields() {
            const val = $('input[name="sumber_listrik"]:checked').val();
            if (val === 'Listrik PLN dengan meteran') {
                $('#div_info_listrik').slideDown();
                if (!$('#jumlah_meteran_listrik').val()) $('#jumlah_meteran_listrik').val(1);
                renderMeteranListrik(); // Panggil fungsi render
            } else {
                $('#div_info_listrik').slideUp();
                $('#jumlah_meteran_listrik').val('');
                $('#container_meteran_listrik').empty(); // Hapus anak-anaknya
            }
        }
        $('.input-listrik').on('change', toggleListrikFields);
        toggleListrikFields();

        // ============ HELPER ANGKA ============
        const getInt = (selector) => {
            let val = $(selector).val() || '0';
            return parseInt(val.replace(/\D/g, '')) || 0;
        };

        function validateJumlahOrangRumah() {
            const adaKKLain = $('input[name="is_tinggal_bersama"]:checked').val() === 'Ya' &&
                (parseInt($('#jumlah_kk_dalam_rumah').val(), 10) || 0) > 0 &&
                $('.input-kk-lainnya').toArray().some(input => input.value.trim() !== '');
            const jumlahAnggota = parseInt($('#auto_jumlah_anggota').val(), 10) || 0;
            const jumlahOrang = parseInt($('#jumlah_orang_dalam_rumah').val(), 10) || 0;
            const $input = $('#jumlah_orang_dalam_rumah');
            const $feedback = $('#feedback_jumlah_orang_dalam_rumah');

            if (adaKKLain && jumlahAnggota > 0 && jumlahOrang === jumlahAnggota) {
                $input.addClass('is-invalid border-danger');
                $feedback.text('Jumlah orang dalam rumah harus lebih banyak dari jumlah anggota pada Tab Anggota karena terdapat KK lain.').show();
                return false;
            }

            $input.removeClass('is-invalid border-danger');
            $feedback.text('').hide();
            return true;
        }

        $('#jumlah_orang_dalam_rumah, #jumlah_kk_dalam_rumah').on('input change', validateJumlahOrangRumah);
        $('input[name="is_tinggal_bersama"]').on('change', validateJumlahOrangRumah);

        // ==========================================
        // 🚀 VALIDASI REAL-TIME: PERKIRAAN HARGA SEWA
        // ==========================================
        $('#perkiraan_harga_sewa').on('input keyup change', function() {
            // 1. Bersihkan titik/koma agar menjadi angka murni
            let rawValue = $(this).val().replace(/[^0-9]/g, '');
            let numValue = parseInt(rawValue) || 0;

            // 2. Jika di bawah 50.000 atau kosong, tembakkan error!
            if (numValue < 50000) {
                $(this).addClass('is-invalid').removeClass('border-primary');
            } else {
                $(this).removeClass('is-invalid').addClass('border-primary');
            }
        });

        // 🚀 BLOKIR TOMBOL SIMPAN JIKA MASIH ERROR
        $('#formRumahFull').on('submit', function(e) {
            let rawValue = $('#perkiraan_harga_sewa').val().replace(/[^0-9]/g, '');
            let numValue = parseInt(rawValue) || 0;

            if (numValue < 50000) {
                e.preventDefault(); // Hentikan proses simpan
                $('#perkiraan_harga_sewa').addClass('is-invalid').focus();
                Swal.fire('Peringatan!', 'Perkiraan harga sewa tidak boleh kosong atau di bawah Rp 50.000', 'warning');
                return false;
            }

            const okListrik = validatePengeluaranListrik();
            const okInternet = validatePengeluaranInternet();
            const okMakan = validateMakanMingguan();
            const okBulanan = validateNonMakanBulanan();
            const okTahunan = validateNonMakanTahunan();

            if (!okListrik || !okInternet || !okMakan || !okBulanan || !okTahunan || $('#formRumahFull .is-invalid').length > 0) {
                e.preventDefault();
                $('#formRumahFull .is-invalid').first().focus();
                Swal.fire('Peringatan!', 'Nominal pengeluaran listrik, internet, makan mingguan, bukan makanan bulanan, atau bukan makanan tahunan belum lengkap/rasional. Mohon isi data riil keluarga.', 'warning');
                return false;
            }
        });

        // Panggil fungsi ini sekali saat halaman baru dibuka (berjaga-jaga jika data lamanya salah)
        $('#perkiraan_harga_sewa').trigger('input');

        // ============ VALIDASI REAL-TIME: ATURAN NASIONAL ============
        $('#luas_lantai').on('input change', function() {
            const luas = parseFloat($(this).val()) || 0;
            if (luas > 0 && luas < 4) $(this).addClass('is-invalid border-danger');
            else $(this).removeClass('is-invalid border-danger');
        });

        // 🚀 VALIDASI PENGELUARAN RUTIN BPS 
        function validateMakanMingguan() {
            const val = getInt('#pengeluaran_makan_mingguan');
            const $el = $('#pengeluaran_makan_mingguan');
            const $fb = $('#feedback_makan_mingguan');

            if (val === 0) {
                $el.addClass('is-invalid border-danger').removeClass('border-primary');
                $fb.html('<i class="fas fa-exclamation-circle"></i> Wajib diisi nominal pengeluaran makan keluarga per minggu.');
                return false;
            } else if (val <= 19999) {
                $el.addClass('is-invalid border-danger').removeClass('border-primary');
                $fb.html('<i class="fas fa-exclamation-circle"></i> Nominal tidak rasional untuk konsumsi makan keluarga selama 1 minggu.');
                return false;
            } else {
                $el.removeClass('is-invalid border-danger').addClass('border-primary');
                $fb.empty();
                return true;
            }
        }

        function validateNonMakanBulanan() {
            const val = getInt('#pengeluaran_non_makan_bulanan');
            const $el = $('#pengeluaran_non_makan_bulanan');
            const $fb = $('#feedback_non_makan');

            const listrik = getInt('#pengeluaran_listrik');
            const pulsa = getInt('#pengeluaran_pulsa');
            const internet = getInt('#pengeluaran_internet');
            const minAkumulasi = listrik + pulsa + internet;

            if (val === 0) {
                $el.addClass('is-invalid border-danger').removeClass('border-primary');
                $fb.html('<i class="fas fa-exclamation-circle"></i> Wajib diisi nominal pengeluaran rutin bukan makanan per bulan.');
                return false;
            } else if (val <= 19999) {
                $el.addClass('is-invalid border-danger').removeClass('border-primary');
                $fb.html('<i class="fas fa-exclamation-circle"></i> Nominal tidak rasional untuk pengeluaran rutin bukan makanan per bulan.');
                return false;
            } else if (val < minAkumulasi) {
                $el.addClass('is-invalid border-danger').removeClass('border-primary');
                $fb.html(`<i class="fas fa-exclamation-circle"></i> Minimal harus Rp ${new Intl.NumberFormat('id-ID').format(minAkumulasi)} (Listrik+Pulsa+Net)`);
                return false;
            } else {
                $el.removeClass('is-invalid border-danger').addClass('border-primary');
                $fb.empty();
                return true;
            }
        }

        function validateNonMakanTahunan() {
            const tahunan = getInt('#pengeluaran_non_makan_tahunan');
            const bulanan = getInt('#pengeluaran_non_makan_bulanan');
            const $inputTahunan = $('#pengeluaran_non_makan_tahunan');
            const $feedback = $('#feedback_tahunan');

            if (tahunan === 0) {
                $inputTahunan.addClass('is-invalid border-danger').removeClass('border-primary');
                $feedback.html('<i class="fas fa-exclamation-circle"></i> Wajib diisi nominal pengeluaran bukan makanan tahunan.');
                return false;
            } else if (tahunan <= 19999) {
                $inputTahunan.addClass('is-invalid border-danger').removeClass('border-primary');
                $feedback.html('<i class="fas fa-exclamation-circle"></i> Nominal tidak rasional untuk pengeluaran bukan makanan selama 1 tahun.');
                return false;
            } else if (bulanan > 0 && tahunan === bulanan) {
                // 🚀 ATURAN 1: Mencegah Copy-Paste Buta (Tahunan == Bulanan)
                $inputTahunan.addClass('is-invalid border-danger').removeClass('border-primary');
                $feedback.html('<i class="fas fa-exclamation-triangle"></i> Nominal sama persis dengan bulanan. Pengeluaran tahunan adalah item terpisah (Pakaian, PBB, STNK), BUKAN rekap bulanan!');
                return false;
            } else if (bulanan > 0 && tahunan === (bulanan * 12)) {
                // 🚀 ATURAN 2: Mencegah Asumsi "Bulanan x 12" (Salah Kaprah Konsep BPS)
                $inputTahunan.addClass('is-invalid border-danger').removeClass('border-primary');
                $feedback.html('<i class="fas fa-exclamation-triangle"></i> Terdeteksi pengisian instan (Bulanan x 12). Pengeluaran Tahunan BPS berisi komponen berbeda (Servis, Uang Gedung, Cat Rumah), BUKAN akumulasi 12 bulan pengeluaran harian!');
                return false;
            } else {
                $inputTahunan.removeClass('is-invalid border-danger').addClass('border-primary');
                $feedback.empty();
                return true;
            }
        }

        function validatePengeluaranListrik() {
            const $el = $('#pengeluaran_listrik');
            const $fb = $('#feedback_listrik');
            const raw = ($el.val() || '').replace(/\D/g, '');
            const val = raw === '' ? 0 : parseInt(raw, 10);

            if (raw === '') {
                $el.addClass('is-invalid border-danger').removeClass('border-primary');
                $fb.html('<i class="fas fa-exclamation-circle"></i> Wajib diisi nominal pengeluaran listrik per bulan.');
                return false;
            } else if (val < 1000) {
                $el.addClass('is-invalid border-danger').removeClass('border-primary');
                $fb.html('<i class="fas fa-exclamation-circle"></i> Minimal Rp 1.000');
                return false;
            } else {
                $el.removeClass('is-invalid border-danger').addClass('border-primary');
                $fb.empty();
                return true;
            }
        }

        function validatePengeluaranInternet() {
            const $el = $('#pengeluaran_internet');
            const $fb = $('#feedback_internet');
            const raw = ($el.val() || '').replace(/\D/g, '');

            if (raw === '') {
                $el.addClass('is-invalid border-danger').removeClass('border-primary');
                $fb.html('<i class="fas fa-exclamation-circle"></i> Wajib diisi (isi 0 jika tidak ada pengeluaran internet).');
                return false;
            } else {
                $el.removeClass('is-invalid border-danger').addClass('border-primary');
                $fb.empty();
                return true;
            }
        }

        $('#pengeluaran_listrik, #pengeluaran_pulsa, #pengeluaran_internet').on('input change', function(e) {
            const inputId = $(this).attr('id');

            // 1. 🚀 VALIDASI KHUSUS BPS: Listrik Wajib Minimal 1000, Internet Wajib Diisi (boleh 0), Pulsa Bebas
            if (inputId === 'pengeluaran_listrik') {
                validatePengeluaranListrik();
            } else if (inputId === 'pengeluaran_internet') {
                validatePengeluaranInternet();
            } else {
                $(this).removeClass('is-invalid border-danger').addClass('border-primary');
            }

            validateNonMakanBulanan();
            validateNonMakanTahunan();
            checkKelengkapanRumah();
        });

        $('#pengeluaran_makan_mingguan').on('input change', function() {
            validateMakanMingguan();
            checkKelengkapanRumah();
        });

        $('#pengeluaran_non_makan_bulanan').on('input change', function() {
            validateNonMakanBulanan();
            validateNonMakanTahunan();
            checkKelengkapanRumah();
        });

        $('#pengeluaran_non_makan_tahunan').on('input change', function() {
            validateNonMakanTahunan();
            checkKelengkapanRumah();
        });

        // ==========================================
        // 🚀 FUNGSI VALIDASI CERDAS (ATURAN NASIONAL)
        // ==========================================
        function validasiAturanNasional() {
            // Karena sekarang UI sudah real-time memberi class "is-invalid", 
            // Satpam di tombol Simpan hanya perlu mendeteksi keberadaan class tersebut.
            if ($('#formRumahFull .is-invalid').length > 0) {
                return 'Terdapat isian yang tidak memenuhi standar (kotak bergaris merah dan peringatan di bawahnya). Mohon perbaiki nominal tersebut sebelum menyimpan.';
            }
            return true;
        }

        // Panggil trigger awal untuk merender error jika ada data lama yang kurang tepat dari database
        setTimeout(() => {
            $('#luas_lantai, #pengeluaran_listrik, #pengeluaran_pulsa, #pengeluaran_internet, #pengeluaran_makan_mingguan, #pengeluaran_non_makan_bulanan, #pengeluaran_non_makan_tahunan').trigger('change');
            validatePengeluaranListrik();
            validatePengeluaranInternet();
            validateMakanMingguan();
            validateNonMakanBulanan();
            validateNonMakanTahunan();
            checkKelengkapanRumah();
        }, 500);

        // ============ KELENGKAPAN CHECK ============
        const requiredSelects = ['#luas_lantai', '#jenis_lantai', '#jenis_atap', '#bahan_bakar', '#sumber_air'];

        // 🚀 BUG FIX: Tambahkan 3 elemen Sanitasi yang tertinggal agar dicek ketat oleh Gatekeeper!
        const requiredRadios = [
            'jenis_bangunan',
            'is_tinggal_bersama',
            'status_kepemilikan',
            'sumber_listrik',
            'fasilitas_bab',
            'jenis_kloset',
            'pembuangan_tinja',
            'jarak_air_ke_limbah'
        ];

        function checkKelengkapanRumah() {
            let missing = [];

            // Cek Input / Select
            requiredSelects.forEach(sel => {
                const el = document.querySelector(sel);
                if (!el || el.value === null || el.value === '' || el.value === '0') missing.push(sel);
            });

            // Cek Radio Buttons Dasar
            requiredRadios.forEach(name => {
                // 🚀 PENGECUALIAN CERDAS SANITASI: Jika "Tidak ada fasilitas", JANGAN cari Kloset, Tinja & Jarak!
                if ($('input[name="fasilitas_bab"]:checked').val() === 'Tidak ada fasilitas') {
                    if (['jenis_kloset', 'pembuangan_tinja', 'jarak_air_ke_limbah'].includes(name)) {
                        return; // Lewati pengecekan untuk 3 elemen ini
                    }
                }

                if (!$(`input[name="${name}"]:checked`).val()) missing.push(name);
            });

            // Logika Khusus Kondisi Lantai, Dinding, Atap
            if ($('#jenis_lantai').val() !== '') {
                if (!$('input[name="kondisi_lantai"]:checked').val()) missing.push('kondisi_lantai');
            }
            if ($('#jenis_dinding').val() !== '') {
                if (!$('input[name="kondisi_dinding"]:checked').val()) missing.push('kondisi_dinding');
            }
            if ($('#jenis_atap').val() !== '') {
                if (!$('input[name="kondisi_atap"]:checked').val()) missing.push('kondisi_atap');
            }

            // Logika Khusus Bukti Kepemilikan
            if ($('input[name="status_kepemilikan"]:checked').val() === 'Milik Sendiri') {
                if (!$('input[name="bukti_kepemilikan"]:checked').val()) missing.push('bukti_kepemilikan');
            }

            // Logika Khusus Jumlah KK & Input KK Lainnya
            if ($('input[name="is_tinggal_bersama"]:checked').val() === 'Ya') {
                const jml = parseInt($('#jumlah_kk_dalam_rumah').val()) || 0;
                if (jml <= 0) missing.push('#jumlah_kk_dalam_rumah');

                // Cek apakah ada inputan KK yg digitnya kurang dari 16, kosong, atau kena invalid (sama dengan KK Utama)
                $('.input-kk-lainnya').each(function() {
                    if ($(this).val().length !== 16 || $(this).hasClass('is-invalid')) {
                        missing.push('no_kk_lainnya_tidak_valid');
                    }
                });
            }

            // 🚀 BUG FIX: Logika Khusus PLN (Versi Dinamis)
            if ($('input[name="sumber_listrik"]:checked').val() === 'Listrik PLN dengan meteran') {
                if (!$('#jumlah_meteran_listrik').val()) missing.push('#jumlah_meteran_listrik');

                // 1. Pastikan Daya Listrik Tiap Meteran Dipilih
                $('.input-daya').each(function() {
                    if (!$(this).val()) missing.push('daya_listrik_kosong');
                });

                // 2. 🚀 WAJIB: ID Pelanggan (Minimal 10 Digit) + ANTI SPAM NOL
                $('.input-pelanggan').each(function() {
                    let val = $(this).val();
                    if (!val || val.length < 10 || /^0+$/.test(val)) {
                        missing.push('id_pelanggan_tidak_valid');
                        $(this).addClass('is-invalid border-danger'); // 🚀 Nyalakan Merah
                    } else {
                        $(this).removeClass('is-invalid border-danger'); // 🚀 Matikan Merah
                    }
                });

                // 3. 🚀 WAJIB: Nomor Meter (Minimal 10 Digit) + ANTI SPAM NOL
                $('.input-meter').each(function() {
                    let val = $(this).val();
                    if (!val || val.length < 10 || /^0+$/.test(val)) {
                        missing.push('nomor_meter_tidak_valid');
                        $(this).addClass('is-invalid border-danger'); // 🚀 Nyalakan Merah
                    } else {
                        $(this).removeClass('is-invalid border-danger'); // 🚀 Matikan Merah
                    }
                });
            }

            // 🚀 VALIDASI WAJIB: PENGELUARAN SOSIAL EKONOMI (LISTRIK, INTERNET & PENGELUARAN RUTIN)
            const rawListrik = ($('#pengeluaran_listrik').val() || '').replace(/\D/g, '');
            if (rawListrik === '' || getInt('#pengeluaran_listrik') < 1000 || $('#pengeluaran_listrik').hasClass('is-invalid')) {
                missing.push('#pengeluaran_listrik');
            }
            const rawInternet = ($('#pengeluaran_internet').val() || '').replace(/\D/g, '');
            if (rawInternet === '' || $('#pengeluaran_internet').hasClass('is-invalid')) {
                missing.push('#pengeluaran_internet');
            }
            if (getInt('#pengeluaran_makan_mingguan') <= 19999 || $('#pengeluaran_makan_mingguan').hasClass('is-invalid')) {
                missing.push('#pengeluaran_makan_mingguan');
            }
            if (getInt('#pengeluaran_non_makan_bulanan') <= 19999 || $('#pengeluaran_non_makan_bulanan').hasClass('is-invalid')) {
                missing.push('#pengeluaran_non_makan_bulanan');
            }
            if (getInt('#pengeluaran_non_makan_tahunan') <= 19999 || $('#pengeluaran_non_makan_tahunan').hasClass('is-invalid')) {
                missing.push('#pengeluaran_non_makan_tahunan');
            }

            const badge = $('#badgeRumah');
            if (missing.length === 0) {
                badge.removeClass('bg-danger bg-secondary').addClass('bg-success').text('Lengkap');
            } else {
                badge.removeClass('bg-success bg-secondary').addClass('bg-danger').text('Belum Lengkap');
            }
            return missing;
        }

        // Jalankan pengecekan real-time
        requiredSelects.concat(['#jumlah_meteran_listrik', '#pengeluaran_listrik', '#pengeluaran_internet', '#pengeluaran_makan_mingguan', '#pengeluaran_non_makan_bulanan', '#pengeluaran_non_makan_tahunan']).forEach(s => {
            $(document).on('change input', s, checkKelengkapanRumah);
        });

        requiredRadios.forEach(s => {
            $(document).on('change', `input[name="${s}"]`, checkKelengkapanRumah);
        });

        // 🚀 Trigger untuk semua elemen radio dan input dinamis
        $(document).on('change input', '.input-kk-lainnya, .input-daya, .input-pelanggan, .input-meter', checkKelengkapanRumah);
        $('.input-kondisi-lantai, .input-kondisi-dinding, .input-kondisi-atap, .input-bukti-kepemilikan').on('change', checkKelengkapanRumah);

        setTimeout(checkKelengkapanRumah, 250);

        // Fallback kompatibilitas kalkulator jika dipanggil langsung
        window.bukaKalkulator = function(type, target) {
            $(`.btn-calc[data-target="${target}"]`).trigger('click');
        };

        // ============ SUBMIT HANDLER ============
        $(document).on('click', '#btnSimpanRumah', function() {
            validatePengeluaranListrik();
            validatePengeluaranInternet();
            validateMakanMingguan();
            validateNonMakanBulanan();
            validateNonMakanTahunan();

            if (!validateJumlahOrangRumah()) {
                $('#jumlah_orang_dalam_rumah').focus();
                return;
            }

            const missing = checkKelengkapanRumah();
            if (missing.length) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Isian Belum Lengkap',
                    text: 'Silakan isi kolom-kolom yang masih kosong atau belum memenuhi standar.',
                    confirmButtonText: 'OK'
                });
                return;
            }

            const cekAturan = validasiAturanNasional();
            if (cekAturan !== true) {
                Swal.fire({
                    icon: 'error',
                    title: 'Validasi Data Gagal',
                    html: cekAturan,
                    confirmButtonText: 'Perbaiki'
                });
                return;
            }

            const form = document.getElementById('formRumahFull');
            const formData = new FormData(form);

            document.querySelectorAll('#formRumahFull .rupiah').forEach(el => {
                let cleanVal = el.value.replace(/\D/g, '');
                formData.set(el.name, cleanVal);
            });

            if (!formData.get('luas_lantai')) formData.set('luas_lantai', '');

            Swal.fire({
                title: 'Menyimpan data...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            fetch('<?= base_url('pembaruan-keluarga/save-rumah') ?>', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            }).then(resp => resp.json()).then(res => {
                if (res.status === 'success') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: res.message,
                        timer: 1500,
                        showConfirmButton: false
                    });

                    // 🚀 Otomatis berpindah ke Tab Selanjutnya (Tab Foto) setelah alert sukses
                    setTimeout(() => {
                        if (typeof window.pindahTabSelanjutnya === 'function') {
                            window.pindahTabSelanjutnya('#tabRumah');
                        }
                    }, 1200);
                } else if (res.field === 'jumlah_orang_dalam_rumah') {
                    $('#jumlah_orang_dalam_rumah').addClass('is-invalid border-danger').focus();
                    $('#feedback_jumlah_orang_dalam_rumah').text(res.message).show();
                } else if (res.field === 'pengeluaran_listrik') {
                    $('#pengeluaran_listrik').addClass('is-invalid border-danger').removeClass('border-primary').focus();
                    $('#feedback_listrik').html(`<i class="fas fa-exclamation-circle"></i> ${res.message}`);
                    Swal.fire('Gagal', res.message, 'error');
                } else if (res.field === 'pengeluaran_internet') {
                    $('#pengeluaran_internet').addClass('is-invalid border-danger').removeClass('border-primary').focus();
                    $('#feedback_internet').html(`<i class="fas fa-exclamation-circle"></i> ${res.message}`);
                    Swal.fire('Gagal', res.message, 'error');
                } else {
                    Swal.fire('Gagal', res.message, 'error');
                }
            }).catch(err => Swal.fire('Error', 'Terjadi kesalahan jaringan', 'error'));
        });
    });

    // =======================================================
    // 📋 FUNGSI SALIN KE CLIPBOARD (VERSI DELEGASI JQUERY)
    // =======================================================
    $(document).on('click', '.btn-copy-input', function() {
        const targetSelector = $(this).attr('data-target');
        const inputEl = $(targetSelector);

        if (inputEl.length && inputEl.val().trim() !== '') {
            navigator.clipboard.writeText(inputEl.val().trim()).then(() => {
                Swal.fire({
                    toast: true,
                    position: 'bottom-end',
                    icon: 'success',
                    title: 'Teks disalin!',
                    showConfirmButton: false,
                    timer: 1500
                });
            });
        } else {
            Swal.fire({
                toast: true,
                position: 'bottom-end',
                icon: 'warning',
                title: 'Kolom masih kosong!',
                showConfirmButton: false,
                timer: 1500
            });
        }
    });
</script>