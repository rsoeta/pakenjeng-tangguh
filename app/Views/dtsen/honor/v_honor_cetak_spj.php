<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title><?= esc($title); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @page {
            size: 330mm 215mm landscape;
            margin: 8mm 8mm 10mm 8mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9.5px;
            color: #000;
            margin: 0;
            padding: 0;
            background: #e9ecef;
        }
        .toolbar {
            background: #1e293b;
            color: #fff;
            padding: 10px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .toolbar button, .toolbar a {
            background: #0d6efd;
            color: #fff;
            border: none;
            border-radius: 20px;
            padding: 6px 14px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }
        .toolbar .btn-secondary {
            background: #64748b;
        }
        .toolbar .btn-success {
            background: #198754;
        }
        .sheet-page {
            background: #fff;
            width: 314mm;
            margin: 14px auto;
            padding: 8mm;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.15);
            page-break-after: always;
        }
        .sheet-page:last-child {
            page-break-after: auto;
        }
        .kop-title {
            text-align: center;
            font-weight: 700;
            font-size: 13px;
            margin: 0 0 2px 0;
            text-transform: uppercase;
        }
        .kop-sub {
            text-align: center;
            font-weight: 700;
            font-size: 11px;
            margin: 0 0 10px 0;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 8px;
            border-collapse: collapse;
        }
        .meta-table td {
            padding: 1px 4px;
            font-size: 9.5px;
            vertical-align: top;
        }
        .spj-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .spj-table th, .spj-table td {
            border: 1px solid #000;
            padding: 2px 3px;
            font-size: 8px;
            vertical-align: middle;
        }
        .spj-table th {
            background: #dce6f1;
            font-weight: 700;
            text-align: center;
        }
        .spj-table tr.data-row td {
            height: 28px;
        }
        .num-cell {
            text-align: right;
            white-space: nowrap;
        }
        .ttd-cell {
            position: relative;
            vertical-align: top !important;
            text-align: left;
            padding: 2px 3px !important;
        }
        .ttd-num {
            font-size: 7.5px;
            font-weight: 700;
            display: block;
            line-height: 1;
        }
        .ttd-img-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 44px;
        }
        .ttd-img-wrap img {
            max-height: 42px;
            max-width: 100%;
            object-fit: contain;
        }
        .sign-footer {
            width: 100%;
            margin-top: 14px;
            border-collapse: collapse;
            font-size: 9.5px;
            page-break-inside: avoid;
        }
        .sign-footer td {
            width: 25%;
            text-align: center;
            vertical-align: top;
            padding: 2px 6px;
        }
        .sign-space {
            height: 48px;
        }
        .sign-name {
            font-weight: 700;
            text-decoration: underline;
        }
        body.hide-bank .col-bank {
            display: none !important;
        }
        @media print {
            body {
                background: #fff;
            }
            .toolbar {
                display: none !important;
            }
            .sheet-page {
                width: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <div>
        <strong><i class="fas fa-print"></i> Cetak SPJ FORM 900 KEU.<?= (int)$periode['tahun_anggaran']; ?></strong>
        <span style="opacity:0.8; margin-left:8px; font-size:12px;"><?= esc($periode['nama_periode']); ?></span>
    </div>
    <div style="display:flex; align-items:center; gap:10px;">
        <label style="font-size:12px; cursor:pointer;">
            <input type="checkbox" id="toggleBankCols" checked> Tampilkan Kolom Bank / Rekening
        </label>
        <a href="<?= base_url('tanda-terima-honor/export-excel/' . $periode['id']); ?>" class="btn-success">
            <i class="fas fa-file-excel"></i> Export Excel
        </a>
        <button type="button" onclick="window.print()">
            <i class="fas fa-print"></i> Cetak / Simpan PDF
        </button>
        <button type="button" class="btn-secondary" onclick="window.close()">
            Tutup
        </button>
    </div>
</div>

<?php
$bulanKeys = array_keys($bulan_fields);
$bulanShort = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Ags','Sep','Okt','Nov','Des'];
$tglCetak = !empty($periode['tempat_tanggal_cetak']) ? $periode['tempat_tanggal_cetak'] : ('Pasirlangu, ' . date('F Y'));
$pCount = count($penerimas);
?>

<?php foreach ($komponens as $komp): ?>
    <?php
    $kid = (int)$komp['id'];
    $sumBulan = array_fill_keys($bulanKeys, 0);
    $grandTotal = 0;
    ?>
    <div class="sheet-page">
        <div class="kop-title"><?= esc(strtoupper($periode['judul_form'])); ?></div>
        <div class="kop-sub">TAHUN ANGGARAN <?= (int)$periode['tahun_anggaran']; ?></div>

        <table class="meta-table">
            <tr>
                <td style="width:120px;"><b>Bidang</b></td>
                <td>: <?= esc($periode['bidang']); ?></td>
            </tr>
            <tr>
                <td><b>Sub. Bidang</b></td>
                <td>: <?= esc($periode['sub_bidang']); ?></td>
            </tr>
            <tr>
                <td><b>Kegiatan</b></td>
                <td>: <?= esc($periode['kegiatan']); ?></td>
            </tr>
            <tr>
                <td><b>Waktu Pelaksanaan</b></td>
                <td>: <?= esc($periode['waktu_pelaksanaan']); ?></td>
            </tr>
            <tr>
                <td><b>Output / Keluaran</b></td>
                <td>: <?= esc($periode['output_keluaran']); ?></td>
            </tr>
        </table>

        <table class="spj-table">
            <thead>
                <tr>
                    <th rowspan="2" style="width:22px;">No</th>
                    <th rowspan="2" style="width:105px;">Nama Petugas</th>
                    <th rowspan="2" style="width:65px;">Jabatan</th>
                    <th colspan="13"><?= esc($komp['nama_komponen']); ?></th>
                    <th rowspan="2" class="col-bank" style="width:52px;">Metode</th>
                    <th rowspan="2" class="col-bank" style="width:50px;">Bank / EW</th>
                    <th rowspan="2" class="col-bank" style="width:72px;">No. Rek / HP</th>
                    <th rowspan="2" class="col-bank" style="width:70px;">Atas Nama</th>
                    <th colspan="2" style="width:155px;">Tanda Tangan</th>
                </tr>
                <tr>
                    <?php foreach ($bulanShort as $bs): ?>
                        <th style="width:42px;"><?= $bs; ?></th>
                    <?php endforeach; ?>
                    <th style="width:52px;">Jumlah</th>
                    <th style="width:77px;">Ganjil</th>
                    <th style="width:77px;">Genap</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($idx = 0; $idx < $pCount; $idx++): ?>
                    <?php
                    $p = $penerimas[$idx];
                    $pid = (int)$p['id'];
                    $nr = $nom_map[$pid][$kid] ?? [];
                    $rowSum = 0;
                    $isFirstOfPair = ($idx % 2 === 0);
                    $hasPartner = ($idx + 1 < $pCount);
                    $rowSpan = ($isFirstOfPair && $hasPartner) ? 2 : 1;
                    $partner = ($isFirstOfPair && $hasPartner) ? $penerimas[$idx + 1] : null;
                    ?>
                    <tr class="data-row">
                        <td style="text-align:center;"><?= (int)$p['no_urut']; ?></td>
                        <td style="word-wrap:break-word;"><?= esc($p['nama_petugas']); ?></td>
                        <td style="text-align:center;"><?= esc($p['jabatan']); ?></td>
                        <?php foreach ($bulanKeys as $bKey): ?>
                            <?php
                            $v = (int)($nr[$bKey] ?? 0);
                            $sumBulan[$bKey] += $v;
                            $rowSum += $v;
                            ?>
                            <td class="num-cell"><?= $v > 0 ? number_format($v, 0, ',', '.') : '-'; ?></td>
                        <?php endforeach; ?>
                        <?php $grandTotal += $rowSum; ?>
                        <td class="num-cell" style="font-weight:700;"><?= $rowSum > 0 ? number_format($rowSum, 0, ',', '.') : '-'; ?></td>
                        <td class="col-bank" style="text-align:center;"><?= esc($p['metode_pembayaran'] ?? '-'); ?></td>
                        <td class="col-bank" style="text-align:center;"><?= esc($p['nama_bank'] ?? '-'); ?></td>
                        <td class="col-bank" style="text-align:center; word-break:break-all;"><?= esc($p['no_rekening'] ?? '-'); ?></td>
                        <td class="col-bank" style="word-wrap:break-word;"><?= esc($p['atas_nama'] ?? '-'); ?></td>

                        <?php if ($isFirstOfPair): ?>
                            <!-- Sel Kiri (Ganjil) -->
                            <td class="ttd-cell" rowspan="<?= $rowSpan; ?>">
                                <span class="ttd-num"><?= (int)$p['no_urut']; ?>.</span>
                                <div class="ttd-img-wrap">
                                    <?php if (!empty($p['ttd_file'])): ?>
                                        <img src="<?= base_url('uploads/honor/ttd/' . $p['ttd_file']); ?>" alt="TTD <?= (int)$p['no_urut']; ?>">
                                    <?php endif; ?>
                                </div>
                            </td>
                            <!-- Sel Kanan (Genap) -->
                            <td class="ttd-cell" rowspan="<?= $rowSpan; ?>">
                                <?php if ($partner): ?>
                                    <span class="ttd-num"><?= (int)$partner['no_urut']; ?>.</span>
                                    <div class="ttd-img-wrap">
                                        <?php if (!empty($partner['ttd_file'])): ?>
                                            <img src="<?= base_url('uploads/honor/ttd/' . $partner['ttd_file']); ?>" alt="TTD <?= (int)$partner['no_urut']; ?>">
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endfor; ?>

                <tr style="background:#dce6f1; font-weight:700;">
                    <td colspan="3" style="text-align:center; height:22px;">JUMLAH</td>
                    <?php foreach ($bulanKeys as $bKey): ?>
                        <td class="num-cell"><?= $sumBulan[$bKey] > 0 ? number_format($sumBulan[$bKey], 0, ',', '.') : '-'; ?></td>
                    <?php endforeach; ?>
                    <td class="num-cell"><?= number_format($grandTotal, 0, ',', '.'); ?></td>
                    <td class="col-bank" colspan="4"></td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>

        <table class="sign-footer">
            <tr>
                <td></td>
                <td></td>
                <td></td>
                <td><?= esc($tglCetak); ?></td>
            </tr>
            <tr>
                <td>Mengetahui</td>
                <td>Diverifikasi Oleh</td>
                <td>Dibayarkan Oleh:</td>
                <td>Pelaksana Kegiatan</td>
            </tr>
            <tr>
                <td><?= esc($periode['ttd_kades_jabatan']); ?></td>
                <td><?= esc($periode['ttd_ppkd_jabatan']); ?></td>
                <td><?= esc($periode['ttd_kaur_jabatan']); ?></td>
                <td><?= esc($periode['ttd_pelaksana_jabatan']); ?></td>
            </tr>
            <tr>
                <td class="sign-space"></td>
                <td class="sign-space"></td>
                <td class="sign-space"></td>
                <td class="sign-space"></td>
            </tr>
            <tr>
                <td class="sign-name"><?= esc($periode['ttd_kades_nama']); ?></td>
                <td class="sign-name"><?= esc($periode['ttd_ppkd_nama']); ?></td>
                <td class="sign-name"><?= esc($periode['ttd_kaur_nama']); ?></td>
                <td class="sign-name"><?= esc($periode['ttd_pelaksana_nama']); ?></td>
            </tr>
        </table>
    </div>
<?php endforeach; ?>

<script>
    document.getElementById('toggleBankCols').addEventListener('change', function() {
        document.body.classList.toggle('hide-bank', !this.checked);
    });
</script>
</body>
</html>
