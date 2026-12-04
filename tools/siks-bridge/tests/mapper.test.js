import test from 'node:test';
import assert from 'node:assert/strict';
import {
  buildSlsRegex,
  computeAgeYears,
  decideDesilAction,
  extractDesilFromChartData,
  mapBuktiKepemilikan,
  mapDayaListrik,
  mapDisabilitasFlags,
  mapFasilitasBab,
  mapHubunganKeluarga,
  mapIjazahTertinggi,
  mapJenisAtap,
  mapJenisBangunan,
  mapJenisDinding,
  mapJenisKelamin,
  mapJenisKloset,
  mapJenisLantai,
  mapKondisiMaterial,
  mapLapanganUsaha,
  mapPartisipasiSekolah,
  mapPembuanganTinja,
  mapPenyakitKronis,
  mapRekeningAktif,
  mapStatusKawin,
  mapStatusKeberadaan,
  mapStatusKepemilikan,
  mapStatusPekerjaan,
  mapSumberAir,
  mapSumberListrik,
  parseAsetQty,
  parseDecimal,
  parseSiksPeriode,
} from '../src/mapper.js';

test('buildSlsRegex cocok dengan RT/RW meskipun nama dusun memiliki typo', () => {
  const re = buildSlsRegex('001', '002');
  assert.match('RT 001 RW 002 DUSUN CAMPAAK', re);
  assert.match('RT 1 RW 2 DUSUN CAMPAKA', re);
  assert.doesNotMatch('RT 003 RW 002 DUSUN CAMPAKA', re);
});

test('mapping perumahan SINDEN -> BPS menangani perbedaan ejaan dan kategori', () => {
  assert.equal(parseDecimal('45.5'), 45.5);
  assert.equal(parseDecimal('45,5'), 45.5);
  assert.equal(mapJenisBangunan('Rumah Tunggal'), 'Rumah Tunggal');
  assert.equal(mapStatusKepemilikan('Milik Sendiri'), 'Milik Sendiri');
  assert.equal(mapBuktiKepemilikan('SHM'), 'SHM');
  assert.equal(
    mapBuktiKepemilikan('Surat bukti lainnya (Girik, Letter C, dll)'),
    'Surat bukti lainnya (Girik, Letter C, dll)'
  );
  assert.equal(mapKondisiMaterial('Rusak Ringan'), 'Rusak Ringan');
  assert.equal(mapJenisLantai('Ubin/tegal/teraso'), 'Ubin/tegel/teraso');
  assert.equal(mapJenisLantai('Kayu'), 'Kayu/papan');
  assert.equal(mapJenisDinding('Kayu/papan/gypsum/GRC/calciboard'), 'Kayu/Papan/Gypsum/GRC/Calciboard');
  assert.equal(mapJenisAtap('Rumbia'), 'Jerami/ijuk/daun-daunan/rumbia');
  assert.equal(
    mapFasilitasBab('Ada, digunakan hanya Anggota Keluarga sendiri'),
    'Ada, digunakan oleh anggota keluarga dalam satu rumah'
  );
  assert.equal(
    mapFasilitasBab('Ada, digunakan bersama Anggota Keluarga dari Keluarga tertentu'),
    'Ada, digunakan bersama oleh anggota keluarga dari beberapa rumah'
  );
  assert.equal(mapJenisKloset('Cemplung'), 'Cemplung/cubluk');
  assert.equal(mapPembuanganTinja('Tangki septik'), 'Tangki septik');
  assert.equal(mapPembuanganTinja('IPAL'), 'IPAL');
  assert.equal(mapSumberAir('Air isi ulang'), 'Air isi ulang');
  assert.equal(mapSumberListrik('Listrik non-PLN'), 'Listrik Non-PLN');
  assert.equal(mapDayaListrik('1300'), '1.300 watt');
  assert.equal(mapDayaListrik('> 2200'), '> 2.200 watt');
});

test('mapping anggota keluarga & pendidikan menormalisasi nilai SINDEN -> BPS', () => {
  assert.equal(mapStatusKeberadaan('5'), 'Sudah pisah kartu keluarga');
  assert.equal(mapJenisKelamin('L'), 'Laki-Laki');
  assert.equal(mapJenisKelamin('P'), 'Perempuan');
  assert.equal(mapHubunganKeluarga('Kepala Keluarga'), 'Kepala keluarga');
  assert.equal(mapHubunganKeluarga('1'), 'Kepala keluarga');
  assert.equal(mapHubunganKeluarga('3'), 'Istri/suami');
  assert.equal(mapHubunganKeluarga('4'), 'Anak');
  assert.equal(mapHubunganKeluarga('Famili lain'), 'Lainnya');
  assert.equal(mapHubunganKeluarga('FAMILI LAIN'), 'Lainnya');
  assert.equal(mapHubunganKeluarga('9'), 'Lainnya');
  assert.equal(mapHubunganKeluarga('Lainnya'), 'Lainnya');
  assert.equal(mapStatusKawin('Belum kawin'), 'Belum Kawin');
  assert.equal(mapStatusKawin('2'), 'Kawin/Nikah');
  assert.equal(mapRekeningAktif('Ya, untuk pribadi'), 'Ya untuk pribadi');
  assert.equal(mapPartisipasiSekolah('Belum Pernah Sekolah'), 'Tidak/belum pernah sekolah');
  assert.equal(mapIjazahTertinggi('MTS'), 'SMP/Sederajat');
  assert.equal(mapIjazahTertinggi('SMK'), 'SMA/Sederajat');
  assert.equal(mapIjazahTertinggi('DI/D2/D3'), 'Diploma (D1/D2/D3)');
  assert.equal(mapIjazahTertinggi('Tidak Punya Ijazah SD'), 'Tidak Punya Ijazah SD');
  assert.equal(mapLapanganUsaha('Buruh Pertanian/Perkebunan'), 'Buruh Pertanian/Kehutanan');
  assert.equal(mapStatusPekerjaan('Berusaha sendiri'), 'Berusaha sendiri');
  assert.equal(mapStatusPekerjaan('Berusaha dibantu buruh tidak tetap/tidak dibayar'), 'Berusaha dibantu buruh');
  assert.equal(mapStatusPekerjaan('Berusaha dibantu buruh tetap/dibayar'), 'Berusaha dibantu buruh');
  assert.equal(mapStatusPekerjaan('Buruh/karyawan/pegawai swasta'), 'Buruh/karyawan/pegawai swasta');
  assert.equal(mapStatusPekerjaan('BURUH/KARYAWAN SWASTA'), 'Buruh/karyawan/pegawai swasta');
  assert.equal(
    mapStatusPekerjaan('PNS/TNI/POLRI/BUMN/BUMD/Anggota Legislatif'),
    'ASN/TNI/Polri/BUMN/BUMD/pejabat negara/kades'
  );
  assert.equal(mapStatusPekerjaan('PNS/TNI/POLRI'), 'ASN/TNI/Polri/BUMN/BUMD/pejabat negara/kades');
  assert.equal(mapStatusPekerjaan('PPPK'), 'ASN/TNI/Polri/BUMN/BUMD/pejabat negara/kades');
  assert.equal(mapStatusPekerjaan('Kepala Desa'), 'ASN/TNI/Polri/BUMN/BUMD/pejabat negara/kades');
  assert.equal(mapStatusPekerjaan('Kades'), 'ASN/TNI/Polri/BUMN/BUMD/pejabat negara/kades');
  assert.equal(mapStatusPekerjaan('Pekerja bebas pertanian'), 'Pekerja bebas');
  assert.equal(mapStatusPekerjaan('Pekerja bebas non-pertanian'), 'Pekerja bebas');
  assert.equal(mapStatusPekerjaan('PEKERJA BEBAS'), 'Pekerja bebas');
  assert.equal(mapStatusPekerjaan('Pekerja keluarga/tidak dibayar'), 'Pekerja keluarga/tidak dibayar');
  assert.equal(mapStatusPekerjaan('Pekerja keluarga/tak dibayar'), 'Pekerja keluarga/tidak dibayar');
  assert.equal(mapStatusPekerjaan('1'), 'Berusaha sendiri');
  assert.equal(mapStatusPekerjaan('2'), 'Berusaha dibantu buruh');
  assert.equal(mapStatusPekerjaan('3'), 'Buruh/karyawan/pegawai swasta');
  assert.equal(mapStatusPekerjaan('4'), 'ASN/TNI/Polri/BUMN/BUMD/pejabat negara/kades');
  assert.equal(mapStatusPekerjaan('5'), 'Pekerja bebas');
  assert.equal(mapStatusPekerjaan('6'), 'Pekerja keluarga/tidak dibayar');
  assert.equal(mapStatusPekerjaan(''), '');
  assert.equal(mapStatusPekerjaan('Belum Ditentukan'), '');
  assert.equal(mapStatusPekerjaan('Lainnya'), '');
});

test('mapping penyakit kronis & disabilitas aman (flag unmapped)', () => {
  assert.deepEqual(mapPenyakitKronis([]), ['Tidak Ada']);
  assert.deepEqual(mapPenyakitKronis(['Tidak Ada']), ['Tidak Ada']);
  assert.deepEqual(
    mapPenyakitKronis([
      'Hipertensi (darah tinggi)',
      'Rematik',
      'Asma',
      'Masalah jantung',
      'Diabetes (kencing manis)',
      'Tuberculosis (TBC)',
      'Stroke',
      'Kanker atau tumor ganas',
      'Gagal ginjal',
      'Haemophilia',
      'HIV/AIDS',
      'Kolesterol',
      'Sirosis hati',
      'Thalasimia',
      'Leukimia',
      'Alzheimer',
      'Lainnya',
    ]),
    [
      'Hipertensi (tekanan darah tinggi)',
      'Rematik',
      'Asma',
      'Masalah jantung',
      'Diabetes (kencing manis)',
      'Tuberculosis (TBC)',
      'Stroke',
      'Kanker atau tumor ganas',
      'Gagal ginjal',
      'Haemophilia',
      'HIV/AIDS',
      'Kolesterol',
      'Sirosis Hati',
      'Thalasemia',
      'Leukimia',
      'Alzheimer',
      'Lainnya',
    ]
  );

  assert.deepEqual(mapPenyakitKronis('0'), ['Tidak Ada']);

  const noneZero = mapDisabilitasFlags('0');
  assert.equal(noneZero.fisik, false);
  assert.equal(noneZero.mental, false);
  assert.equal(noneZero.intelektual, false);
  assert.equal(noneZero.netra, false);
  assert.equal(noneZero.rungu, false);
  assert.equal(noneZero.wicara, false);
  assert.deepEqual(noneZero.unmapped, []);

  assert.deepEqual(mapDisabilitasFlags(0).unmapped, []);
  assert.deepEqual(mapDisabilitasFlags(['0', '-', 'Belum ditentukan', 'Tidak menyandang']).unmapped, []);

  const multi = mapDisabilitasFlags(['Fisik', 'Sensorik Ganda/Multi']);
  assert.equal(multi.fisik, true);
  assert.deepEqual(multi.unmapped, ['Sensorik Ganda/Multi']);
});

test('decideDesilAction mengikuti koreksi operator', () => {
  assert.equal(decideDesilAction(6, 6), 'sync_desil');
  assert.equal(decideDesilAction(4, 6), 'update_desil');
  assert.equal(decideDesilAction(4, null), 'update_desil');
  assert.equal(decideDesilAction(null, 6), 'manual_check_required');
});

test('parseAsetQty mengabaikan string rentang lama SINDEN (KURANG DARI 1000 M2, TIDAK MEMILIKI)', () => {
  assert.equal(parseAsetQty(null), 0);
  assert.equal(parseAsetQty(''), 0);
  assert.equal(parseAsetQty('TIDAK MEMILIKI'), 0);
  assert.equal(parseAsetQty('KURANG DARI 1000 M2'), 0);
  assert.equal(parseAsetQty('1000-5000 M2'), 0);
  assert.equal(parseAsetQty('5000-10000 M2'), 0);
  assert.equal(parseAsetQty('YA'), 0);
  assert.equal(parseAsetQty('0'), 0);
  assert.equal(parseAsetQty('2'), 2);
  assert.equal(parseAsetQty(3), 3);
});

test('extractDesilFromChartData membaca Desil terbaru dari React Chart.js canvas SIKS-NG', () => {
  const sample = {
    labels: ['Ver 1 2025', 'Ver 4 2025', 'Ver 3.2 2026', 'Ver 4 2026'],
    datasets: [
      {
        label: 'Desil',
        data: ['5', '4', '4', '4'],
      },
    ],
  };
  assert.deepEqual(extractDesilFromChartData(sample), { desil: 4, periode: 'Ver 4 2026' });

  const withTrailingNull = {
    labels: ['Ver 3 2026', 'Ver 4 2026'],
    datasets: [{ label: 'Desil', data: ['2', null] }],
  };
  assert.deepEqual(extractDesilFromChartData(withTrailingNull), { desil: 2, periode: 'Ver 3 2026' });
  assert.equal(extractDesilFromChartData({ labels: [], datasets: [{ label: 'Desil', data: ['0', ''] }] }), null);

  assert.deepEqual(parseSiksPeriode('Ver 4 2026'), { tahun: 2026, triwulan: 4 });
  assert.deepEqual(parseSiksPeriode('Ver 3.2 2026'), { tahun: 2026, triwulan: 3.2 });
  assert.deepEqual(parseSiksPeriode('TW4 2026'), { tahun: 2026, triwulan: 4 });
  assert.equal(parseSiksPeriode(''), null);
});

test('computeAgeYears menghitung usia lengkap dari YYYY-MM-DD dan DD-MM-YYYY', () => {
  const ref = new Date(2026, 11, 2); // 2026-12-02
  assert.equal(computeAgeYears('2026-01-10', ref), 0);
  assert.equal(computeAgeYears('2022-05-15', ref), 4);
  assert.equal(computeAgeYears('15-05-2022', ref), 4);
  assert.equal(computeAgeYears('2021-12-02', ref), 5);
  assert.equal(computeAgeYears('2020-12-03', ref), 5); // sehari sebelum ultah ke-6
  assert.equal(computeAgeYears('2020-12-02', ref), 6); // tepat ultah ke-6
  assert.equal(computeAgeYears('2027-01-01', ref), null); // masa depan
  assert.equal(computeAgeYears('2022-02-30', ref), null); // kalender invalid
  assert.equal(computeAgeYears(''), null);
});
