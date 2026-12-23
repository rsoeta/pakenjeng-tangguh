export function normalizeText(str) {
  return String(str ?? '')
    .toLowerCase()
    .replace(/\s+/g, ' ')
    .trim();
}

export function parseNumber(val) {
  if (val === null || val === undefined || val === '') return 0;
  if (typeof val === 'number') return Number.isFinite(val) ? val : 0;
  const cleaned = String(val).replace(/[^\d]/g, '');
  return cleaned ? Number(cleaned) : 0;
}

/**
 * Mengurai jumlah unit aset (bilangan bulat murni).
 * String rentang lama SINDEN seperti "KURANG DARI 1000 M2", "1000-5000 M2", atau "TIDAK MEMILIKI"
 * tampil sebagai kosong/NULL pada <input type="number"> SINDEN dan harus dianggap 0 (Tidak).
 */
export function parseAsetQty(val) {
  if (val === null || val === undefined || val === '') return 0;
  if (typeof val === 'number') {
    return Number.isFinite(val) && val > 0 ? Math.trunc(val) : 0;
  }
  const s = String(val).trim();
  if (!/^\d+$/.test(s)) return 0;
  return Number(s);
}

export function parseDecimal(val) {
  if (val === null || val === undefined || val === '') return 0;
  if (typeof val === 'number') return Number.isFinite(val) ? val : 0;
  const normalized = String(val).trim().replace(',', '.').replace(/[^\d.]/g, '');
  const num = Number(normalized);
  return Number.isFinite(num) ? num : 0;
}

export function mapJenisBangunan(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('rumah tunggal')) return 'Rumah Tunggal';
  if (norm.includes('apartemen')) return 'Apartemen';
  if (norm.includes('rumah susun')) return 'Rumah Susun';
  if (norm.includes('rumah deret')) return 'Rumah Deret';
  if (norm.includes('lain')) return 'Lainnya';
  return String(val).trim();
}

export function splitMultiList(val) {
  if (Array.isArray(val)) {
    return val.map((v) => String(v).trim()).filter(Boolean);
  }
  const s = String(val ?? '').trim();
  if (!s) return [];
  return s
    .split(/[,;]+/)
    .map((v) => v.trim())
    .filter(Boolean);
}

export function buildSlsRegex(rt, rw) {
  const rtDigits = String(rt ?? '').replace(/\D+/g, '');
  const rwDigits = String(rw ?? '').replace(/\D+/g, '');
  const rtNum = rtDigits ? Number(rtDigits) : 0;
  const rwNum = rwDigits ? Number(rwDigits) : 0;

  if (!rtNum || !rwNum) {
    throw new Error(`RT/RW tidak valid untuk pencocokan SLS (RT="${rt}", RW="${rw}")`);
  }

  return new RegExp(`^RT\\s*0*${rtNum}\\s+RW\\s*0*${rwNum}\\b`, 'i');
}

export function mapStatusKepemilikan(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('milik sendiri')) return 'Milik Sendiri';
  if (norm.includes('kontrak') || norm.includes('sewa')) {
    if (norm.includes('bebas')) return 'Bebas Sewa';
    return 'Kontrak/Sewa';
  }
  if (norm.includes('bebas sewa') || norm.includes('menumpang')) return 'Bebas Sewa';
  if (norm.includes('dinas')) return 'Dinas';
  if (norm.includes('lain')) return 'Lainnya';
  return String(val).trim();
}

export function mapBuktiKepemilikan(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm === 'shm' || (norm.includes('shm') && !norm.includes('selain') && !norm.includes('bukan'))) {
    return 'SHM';
  }
  if (norm.includes('selain shm') || norm.includes('shgb') || norm.includes('shsrs') || norm.includes('bukan shm')) {
    return 'Sertifikat selain SHM (SHGB, SHSRS)';
  }
  if (norm.includes('surat') || norm.includes('girik') || norm.includes('letter c') || norm.includes('akta') || norm.includes('petok')) {
    return 'Surat bukti lainnya (Girik, Letter C, dll)';
  }
  if (norm.includes('tidak punya')) return 'Tidak Punya';
  return String(val).trim();
}

export function mapJenisLantai(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('marmer') || norm.includes('granit')) return 'Marmer/granit';
  if (norm.includes('keramik')) return 'Keramik';
  if (norm.includes('parket') || norm.includes('vinil') || norm.includes('karpet')) return 'Parket/vinil/karpet';
  if (norm.includes('ubin') || norm.includes('tegel') || norm.includes('tegal') || norm.includes('teraso')) {
    return 'Ubin/tegel/teraso';
  }
  if (norm.includes('kayu') || norm.includes('papan')) return 'Kayu/papan';
  if (norm.includes('semen') || norm.includes('bata merah')) return 'Semen/bata merah';
  if (norm.includes('bambu')) return 'Bambu';
  if (norm.includes('tanah')) return 'Tanah';
  if (norm.includes('lain')) return 'Lainnya';
  return String(val).trim();
}

export function mapJenisDinding(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('tembok')) return 'Tembok';
  if (norm.includes('plesteran') || norm.includes('anyaman') || norm.includes('kawat')) {
    return 'Plesteran anyaman bambu/kawat';
  }
  if (norm.includes('kayu') || norm.includes('papan') || norm.includes('gypsum') || norm.includes('grc') || norm.includes('calciboard')) {
    return 'Kayu/Papan/Gypsum/GRC/Calciboard';
  }
  if (norm.includes('anyaman bambu') || norm === 'bambu') return 'Anyaman bambu';
  if (norm.includes('batang kayu')) return 'Batang kayu';
  if (norm.includes('lain')) return 'Lainnya';
  return String(val).trim();
}

export function mapJenisAtap(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('beton')) return 'Beton';
  if (norm.includes('genteng')) return 'Genteng';
  if (norm.includes('seng')) return 'Seng';
  if (norm.includes('asbes')) return 'Asbes';
  if (norm.includes('kayu') || norm.includes('sirap')) return 'Kayu/sirap';
  if (norm.includes('bambu')) return 'Bambu';
  if (norm.includes('jerami') || norm.includes('ijuk') || norm.includes('daun') || norm.includes('rumbia')) {
    return 'Jerami/ijuk/daun-daunan/rumbia';
  }
  if (norm.includes('lain')) return 'Lainnya';
  return String(val).trim();
}

export function mapKondisiMaterial(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm === 'baik' || norm.includes('bagus') || norm.includes('kualitas tinggi')) return 'Baik';
  if (norm.includes('rusak ringan')) return 'Rusak Ringan';
  if (norm.includes('rusak sedang')) return 'Rusak Sedang';
  if (norm.includes('rusak berat') || norm.includes('jelek') || norm.includes('kualitas rendah')) return 'Rusak Berat';
  return String(val).trim();
}

export function mapSumberAir(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('bermerk')) return 'Air kemasan bermerk';
  if (norm.includes('isi ulang')) return 'Air isi ulang';
  if (norm.includes('leding') || norm.includes('pdam')) return 'Leding';
  if (norm.includes('sumur bor') || norm.includes('pompa')) return 'Sumur bor/pompa';
  if (norm.includes('sumur terlindung')) return 'Sumur terlindung';
  if (norm.includes('sumur tak terlindung')) return 'Sumur tak terlindung';
  if (norm.includes('mata air terlindung')) return 'Mata air terlindung';
  if (norm.includes('mata air tak terlindung')) return 'Mata air tak terlindung';
  if (norm.includes('permukaan') || norm.includes('sungai') || norm.includes('danau') || norm.includes('waduk')) return 'Air permukaan';
  if (norm.includes('hujan')) return 'Air hujan';
  if (norm.includes('lain')) return 'Lainnya';
  return String(val).trim();
}

export function mapFasilitasBab(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('sendiri') || norm.includes('dalam satu rumah')) {
    return 'Ada, digunakan oleh anggota keluarga dalam satu rumah';
  }
  if (norm.includes('tertentu') || norm.includes('beberapa rumah') || norm.includes('bersama')) {
    if (norm.includes('komunal')) return 'Ada, di MCK komunal';
    if (norm.includes('umum')) return 'Ada, di MCK umum/siapapun menggunakan';
    return 'Ada, digunakan bersama oleh anggota keluarga dari beberapa rumah';
  }
  if (norm.includes('komunal')) return 'Ada, di MCK komunal';
  if (norm.includes('umum')) return 'Ada, di MCK umum/siapapun menggunakan';
  if (norm.includes('tidak menggunakan')) return 'Ada, anggota keluarga tidak menggunakan';
  if (norm.includes('tidak ada')) return 'Tidak ada fasilitas';
  return String(val).trim();
}

export function mapJenisKloset(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('leher angsa')) return 'Leher angsa';
  if (norm.includes('plengsengan dengan tutup')) return 'Plengsengan dengan tutup';
  if (norm.includes('plengsengan tanpa tutup')) return 'Plengsengan tanpa tutup';
  if (norm.includes('cemplung') || norm.includes('cubluk')) return 'Cemplung/cubluk';
  return String(val).trim();
}

export function mapPembuanganTinja(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('tangki septik')) return 'Tangki septik';
  if (norm.includes('ipal') || norm.includes('spal')) return 'IPAL';
  if (norm.includes('lubang tanah')) return 'Lubang tanah';
  if (norm.includes('kolam') || norm.includes('sawah') || norm.includes('sungai') || norm.includes('danau') || norm.includes('laut')) {
    return 'Kolam/sawah/sungai/danau/laut';
  }
  if (norm.includes('pantai') || norm.includes('tanah lapang') || norm.includes('kebun')) {
    return 'Pantai/tanah lapang/kebun';
  }
  if (norm.includes('lain')) return 'Lainnya';
  return String(val).trim();
}

export function mapSumberListrik(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('pln dengan meteran')) return 'Listrik PLN dengan meteran';
  if (norm.includes('pln tanpa meteran')) return 'Listrik PLN tanpa meteran';
  if (norm.includes('non-pln') || norm.includes('non pln')) return 'Listrik Non-PLN';
  if (norm.includes('bukan listrik')) return 'Bukan listrik';
  return String(val).trim();
}

export function mapDayaListrik(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('450')) return '450 watt';
  if (norm.includes('900')) return '900 watt';
  if (norm.includes('1300') || norm.includes('1.300')) return '1.300 watt';
  if (norm.includes('2200') || norm.includes('2.200')) {
    if (norm.includes('>') || norm.includes('lebih')) return '> 2.200 watt';
    return '2.200 watt';
  }
  if (norm.includes('tidak tahu')) return 'Tidak tahu';
  if (norm.includes('lain')) return 'Lainnya';
  return String(val).trim();
}

export function mapStatusKeberadaan(val) {
  const raw = String(val ?? '').trim();
  const norm = normalizeText(raw);
  if (!norm) return '';
  if (raw === '1' || norm.includes('tinggal bersama keluarga')) return 'Tinggal bersama keluarga';
  if (raw === '2' || norm.includes('meninggal')) return 'Meninggal';
  if (raw === '3' || norm.includes('pindah ke daerah lain') || norm.includes('dalam negeri')) {
    return 'Pindah ke daerah lain di Indonesia';
  }
  if (raw === '4' || norm.includes('luar negeri')) return 'Pindah ke luar negeri';
  if (raw === '5' || raw === '6' || norm.includes('pisah')) return 'Sudah pisah kartu keluarga';
  if (norm.includes('tidak ditemukan') || norm.includes('tidak dikenal')) return 'Tidak ditemukan/tidak dikenal';
  return raw;
}

export function mapJenisKelamin(val) {
  const norm = normalizeText(val);
  if (norm === 'l' || norm.includes('laki')) return 'Laki-Laki';
  if (norm === 'p' || norm.includes('perempuan')) return 'Perempuan';
  return String(val ?? '').trim();
}

export function mapStatusKawin(val) {
  const raw = String(val ?? '').trim();
  const norm = normalizeText(raw);
  if (!norm) return '';
  if (raw === '1' || norm.includes('belum kawin')) return 'Belum Kawin';
  if (raw === '2' || (norm.includes('kawin') && !norm.includes('cerai') && !norm.includes('belum'))) {
    return 'Kawin/Nikah';
  }
  if (raw === '3' || norm.includes('cerai hidup')) return 'Cerai Hidup';
  if (raw === '4' || norm.includes('cerai mati')) return 'Cerai Mati';
  if (raw === '5' || norm.includes('tidak terdefinisi')) return '';
  return raw;
}

export function mapHubunganKeluarga(val) {
  const raw = String(val ?? '').trim();
  const norm = normalizeText(raw);
  if (!norm || raw === '0' || norm.includes('blm ditentukan')) return '';
  if (raw === '1' || norm.includes('kepala')) return 'Kepala keluarga';
  if (raw === '2' || raw === '3' || norm.includes('istri') || norm.includes('suami')) return 'Istri/suami';
  if (raw === '4' || norm === 'anak') return 'Anak';
  if (raw === '5' || norm.includes('menantu')) return 'Menantu';
  if (raw === '6' || norm.includes('cucu')) return 'Cucu';
  if (raw === '7' || raw === '8' || norm.includes('orang tua') || norm.includes('mertua')) return 'Orang tua/mertua';
  if (raw === '9' || norm.includes('famili')) return 'Lainnya';
  if (raw === '10' || norm.includes('pembantu') || norm.includes('sopir')) return 'Pembantu/sopir';
  if (raw === '11' || norm.includes('lain')) return 'Lainnya';
  return raw;
}

export function mapRekeningAktif(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('usaha dan pribadi') || norm.includes('pribadi dan usaha')) return 'Ya untuk usaha dan pribadi';
  if (norm.includes('usaha')) return 'Ya untuk usaha';
  if (norm.includes('pribadi')) return 'Ya untuk pribadi';
  if (norm.includes('tidak')) return 'Tidak ada';
  return String(val).trim();
}

export function mapPartisipasiSekolah(val) {
  const norm = normalizeText(val);
  if (!norm) return '';
  if (norm.includes('belum pernah sekolah') || norm.includes('tidak/belum')) return 'Tidak/belum pernah sekolah';
  if (norm.includes('masih sekolah')) return 'Masih sekolah';
  if (norm.includes('tidak bersekolah lagi')) return 'Tidak bersekolah lagi';
  return String(val).trim();
}

export function mapIjazahTertinggi(val) {
  const raw = String(val ?? '').trim();
  const norm = normalizeText(raw);
  if (!norm || /^\d+$/.test(raw) || norm === 'belum ditentukan') return '';
  if (norm.includes('tidak punya ijazah sd') || norm.includes('belum tamat')) return 'Tidak Punya Ijazah SD';
  if (['sd', 'mi', 'paket a', 'sdlb', 'sd/sederajat'].includes(norm) || norm.includes('sd/sederajat')) {
    return 'SD/Sederajat';
  }
  if (['smp', 'mts', 'paket b', 'smp lb', 'smplb', 'smp/sederajat'].includes(norm) || norm.includes('smp/sederajat')) {
    return 'SMP/Sederajat';
  }
  if (['sma', 'ma', 'smk', 'mak', 'paket c', 'smlb', 'sma/sederajat'].includes(norm) || norm.includes('sma/sederajat')) {
    return 'SMA/Sederajat';
  }
  if (norm.includes('d1') || norm.includes('di/d2/d3') || norm.includes('d2') || norm.includes('d3') || norm.includes('diploma')) {
    return 'Diploma (D1/D2/D3)';
  }
  if (norm.includes('d4') || norm.includes('s1')) return 'D4/S1';
  if (norm.includes('profesi')) return 'Profesi';
  if (norm === 's2' || norm.includes('magister')) return 'S2';
  if (norm === 's3' || norm.includes('doktor')) return 'S3';
  return raw;
}

export function mapLapanganUsaha(val, lapanganUsahaLainnya = '') {
  const raw = String(val ?? '').trim();
  const norm = normalizeText(raw);
  if (!norm) return '';
  if (norm === 'lainnya' && lapanganUsahaLainnya) {
    return String(lapanganUsahaLainnya).trim();
  }
  if (norm === 'buruh pertanian/perkebunan') {
    return 'Buruh Pertanian/Kehutanan';
  }
  return raw;
}

export function mapStatusPekerjaan(val) {
  const raw = String(val ?? '').trim();
  const norm = normalizeText(raw);
  if (!norm || norm === 'belum ditentukan' || norm === 'lainnya') return '';
  if (norm === '1' || norm.includes('berusaha sendiri')) return 'Berusaha sendiri';
  if (norm === '2' || norm.includes('berusaha dibantu buruh')) return 'Berusaha dibantu buruh';
  if (norm === '3' || norm.includes('buruh/karyawan') || norm.includes('pegawai swasta')) {
    return 'Buruh/karyawan/pegawai swasta';
  }
  if (
    norm === '4' ||
    norm.includes('pns') ||
    norm.includes('asn') ||
    norm.includes('pppk') ||
    norm.includes('tni') ||
    norm.includes('polri') ||
    norm.includes('bumn') ||
    norm.includes('bumd') ||
    norm.includes('legislatif') ||
    norm.includes('pejabat negara') ||
    norm.includes('kades') ||
    norm.includes('kepala desa')
  ) {
    return 'ASN/TNI/Polri/BUMN/BUMD/pejabat negara/kades';
  }
  if (norm === '5' || norm.includes('pekerja bebas')) return 'Pekerja bebas';
  if (norm === '6' || norm.includes('pekerja keluarga') || norm.includes('tidak dibayar') || norm.includes('tak dibayar')) {
    return 'Pekerja keluarga/tidak dibayar';
  }
  return raw;
}

const LEGACY_EMPTY_SENTINELS = new Set(['0', '-', 'none', 'null', 'belum ditentukan', 'blm ditentukan']);

export function mapPenyakitKronis(raw) {
  const items = splitMultiList(raw);
  if (items.length === 0) return ['Tidak Ada'];

  const out = [];
  for (const item of items) {
    const norm = normalizeText(item);
    if (!norm || LEGACY_EMPTY_SENTINELS.has(norm)) continue;
    if (norm === 'tidak ada') return ['Tidak Ada'];
    if (norm.includes('hipertensi')) {
      out.push('Hipertensi (tekanan darah tinggi)');
    } else if (norm.includes('rematik')) {
      out.push('Rematik');
    } else if (norm.includes('asma')) {
      out.push('Asma');
    } else if (norm.includes('jantung')) {
      out.push('Masalah jantung');
    } else if (norm.includes('diabetes') || norm.includes('kencing manis')) {
      out.push('Diabetes (kencing manis)');
    } else if (norm.includes('tbc') || norm.includes('tuberculosis') || norm.includes('tuberkulosis')) {
      out.push('Tuberculosis (TBC)');
    } else if (norm.includes('stroke')) {
      out.push('Stroke');
    } else if (norm.includes('kanker') || norm.includes('tumor ganas')) {
      out.push('Kanker atau tumor ganas');
    } else if (norm.includes('ginjal')) {
      out.push('Gagal ginjal');
    } else if (norm.includes('haemophilia') || norm.includes('hemofilia')) {
      out.push('Haemophilia');
    } else if (norm.includes('aids') || norm.includes('hiv')) {
      out.push('HIV/AIDS');
    } else if (norm.includes('kolesterol')) {
      out.push('Kolesterol');
    } else if (norm.includes('hati') || norm.includes('lever') || norm.includes('sirosis')) {
      out.push('Sirosis Hati');
    } else if (norm.includes('thalasimia') || norm.includes('thalasemia')) {
      out.push('Thalasemia');
    } else if (norm.includes('leukimia') || norm.includes('leukemia')) {
      out.push('Leukimia');
    } else if (norm.includes('alzheimer')) {
      out.push('Alzheimer');
    } else if (norm.includes('lain')) {
      out.push('Lainnya');
    } else {
      out.push(item.trim());
    }
  }
  return out.length > 0 ? [...new Set(out)] : ['Tidak Ada'];
}

export function mapDisabilitasFlags(raw) {
  const items = splitMultiList(raw);
  const flags = {
    fisik: false,
    mental: false,
    intelektual: false,
    netra: false,
    rungu: false,
    wicara: false,
    unmapped: [],
  };

  for (const item of items) {
    const norm = normalizeText(item);
    if (
      !norm ||
      LEGACY_EMPTY_SENTINELS.has(norm) ||
      norm === 'tidak' ||
      norm === 'tidak ada' ||
      norm === 'normal' ||
      norm === 'tidak disabilitas' ||
      norm === 'bukan disabilitas' ||
      norm === 'tidak menyandang'
    ) {
      continue;
    }
    if (norm.includes('ganda') || norm.includes('multi')) {
      flags.unmapped.push(item);
      continue;
    }
    if (norm.includes('fisik')) flags.fisik = true;
    else if (norm.includes('mental') || norm.includes('jiwa')) flags.mental = true;
    else if (norm.includes('intelektual')) flags.intelektual = true;
    else if (norm.includes('netra') || norm.includes('buta') || norm.includes('penglihatan')) flags.netra = true;
    else if (norm.includes('rungu') || norm.includes('tuli') || norm.includes('pendengaran')) flags.rungu = true;
    else if (norm.includes('wicara') || norm.includes('bisu') || norm.includes('bicara')) flags.wicara = true;
    else flags.unmapped.push(item);
  }

  return flags;
}

/**
 * Mengekstrak nilai Desil terbaru (1..10) beserta label periode dari objek data Chart.js
 * pada canvas grafik "Desil Nasional" SIKS-NG.
 */
export function extractDesilFromChartData(chartData) {
  if (!chartData || !Array.isArray(chartData.datasets) || chartData.datasets.length === 0) {
    return null;
  }

  const labels = Array.isArray(chartData.labels) ? chartData.labels : [];
  const preferred =
    chartData.datasets.find((ds) => /desil/i.test(String(ds?.label || ''))) ||
    chartData.datasets[0];

  const series = Array.isArray(preferred?.data) ? preferred.data : [];
  for (let i = series.length - 1; i >= 0; i--) {
    const raw = series[i];
    if (raw === null || raw === undefined) continue;
    const match = String(raw).trim().match(/^(?:desil\s*)?(10|[1-9])$/i);
    if (match) {
      return {
        desil: Number(match[1]),
        periode: labels[i] ? String(labels[i]).trim() : '',
      };
    }
  }

  return null;
}

export function parseSiksPeriode(label) {
  const m = String(label ?? '')
    .trim()
    .match(/^(?:ver(?:si)?|tw)\s*(\d+(?:\.\d+)?)\s+(\d{4})$/i);
  if (!m) return null;
  const triwulan = Number(m[1]);
  const tahun = Number(m[2]);
  if (!Number.isFinite(triwulan) || triwulan <= 0 || triwulan > 4.9 || !Number.isInteger(tahun)) {
    return null;
  }
  return { tahun, triwulan };
}

export function decideDesilAction(desilSiks, desilSinden) {
  const parsedSiks = Number.isInteger(desilSiks) && desilSiks >= 1 && desilSiks <= 10 ? desilSiks : null;
  const parsedSinden = Number.isInteger(desilSinden) && desilSinden >= 1 && desilSinden <= 10 ? desilSinden : null;

  if (parsedSiks === null) return 'manual_check_required';
  if (parsedSinden !== null && parsedSiks === parsedSinden) return 'sync_desil';
  return 'update_desil';
}

const CAROUSEL_UI_LABEL_RE =
  /^(konfirmasi keberadaan|ubah|kepala keluarga|istri\/suami|istri|suami|anak|menantu|cucu|orang tua|mertua|famili lain|pembantu|lainnya|tinggal bersama keluarga|meninggal|pindah.*|sudah pisah.*|total \d+ anggota keluarga)$/i;

function cleanMemberNameCandidate(raw) {
  const s = String(raw ?? '').replace(/\s+/g, ' ').trim();
  if (!s || CAROUSEL_UI_LABEL_RE.test(s) || !/[A-Za-z]{2,}/.test(s)) {
    return '';
  }
  return s;
}

/**
 * Mengekstrak NIK (16 digit) dan Nama Lengkap resmi dari teks kartu carousel BPS.
 */
export function parseCarouselCardIdentity(cardText) {
  const lines = String(cardText ?? '')
    .split(/\r?\n+/)
    .map((l) => l.replace(/\s+/g, ' ').trim())
    .filter(Boolean);

  let nik = '';
  let nikLineIdx = -1;
  for (let i = 0; i < lines.length; i++) {
    const m = lines[i].match(/\b(\d{16})\b/);
    if (m) {
      nik = m[1];
      nikLineIdx = i;
      break;
    }
  }

  let nama = '';
  const limitIdx = nikLineIdx >= 0 ? nikLineIdx : lines.length;
  for (let i = 0; i < limitIdx; i++) {
    const candidate = cleanMemberNameCandidate(lines[i]);
    if (candidate) {
      nama = candidate;
      break;
    }
  }

  if (!nama && nikLineIdx >= 0) {
    const withoutNik = lines[nikLineIdx]
      .replace(nik, ' ')
      .replace(/[:|-]+/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
    nama = cleanMemberNameCandidate(withoutNik);
  }

  return { nik, nama };
}

/**
 * Mencocokkan kartu carousel BPS dengan anggota SINDEN (prioritas NIK -> Nama persis -> Nama parsial unik).
 */
export function matchCarouselMember(anggotaList, cardIdentity, cardText, matchedIds) {
  const list = Array.isArray(anggotaList) ? anggotaList : [];
  const keyOf = (m) => m?.id || m?.nik || m?.nama;
  const unmatched = list.filter((m) => !matchedIds?.has(keyOf(m)));
  const cardNik = String(cardIdentity?.nik || '').replace(/\D+/g, '');
  const cardNamaNorm = normalizeText(cardIdentity?.nama || '');

  if (cardNik) {
    const byNik = unmatched.find((m) => String(m?.nik || '').replace(/\D+/g, '') === cardNik);
    if (byNik) return { member: byNik, matchBy: 'nik' };
  }

  if (cardNamaNorm) {
    const byExactName = unmatched.find((m) => m?.nama && normalizeText(m.nama) === cardNamaNorm);
    if (byExactName) return { member: byExactName, matchBy: 'nama_exact' };
  }

  // Hindari fallback parsial jika ada anggota lain dengan NIK/Nama persis sama dengan kartu
  const hasExactElsewhere =
    (cardNik && list.some((m) => String(m?.nik || '').replace(/\D+/g, '') === cardNik)) ||
    (cardNamaNorm && list.some((m) => m?.nama && normalizeText(m.nama) === cardNamaNorm));

  if (!hasExactElsewhere) {
    const normCard = normalizeText(cardText);
    const partialCandidates = unmatched.filter((m) => m?.nama && normCard.includes(normalizeText(m.nama)));
    if (partialCandidates.length === 1) {
      return { member: partialCandidates[0], matchBy: 'nama_partial' };
    }
  }

  return null;
}

/**
 * Menghitung selisih NIK / Nama antara anggota SINDEN dan identitas terkunci dari BPS.
 */
export function buildMemberSyncDiff(member, bpsNik, bpsNama, matchBy, allAnggotaList = []) {
  if (!member) return null;

  const oldNik = String(member.nik ?? '').replace(/\D+/g, '');
  const oldNama = String(member.nama ?? '').replace(/\s+/g, ' ').trim();
  const rawBpsNik = String(bpsNik ?? '').replace(/\D+/g, '');
  const cleanBpsNik = /^\d{16}$/.test(rawBpsNik) ? rawBpsNik : '';
  const cleanBpsNama = String(bpsNama ?? '').replace(/\s+/g, ' ').trim();

  const selfKey = member.id || member.nik || member.nama;
  const nikUsedByOther =
    cleanBpsNik !== '' &&
    cleanBpsNik !== oldNik &&
    (Array.isArray(allAnggotaList) ? allAnggotaList : []).some(
      (other) =>
        (other?.id || other?.nik || other?.nama) !== selfKey &&
        String(other?.nik ?? '').replace(/\D+/g, '') === cleanBpsNik
    );

  const nikChanged = !nikUsedByOther && cleanBpsNik !== '' && cleanBpsNik !== oldNik;
  const namaChanged = cleanBpsNama !== '' && normalizeText(cleanBpsNama) !== normalizeText(oldNama);

  if (!nikChanged && !namaChanged) {
    return null;
  }

  return {
    member_id: Number(member.id || 0),
    source: String(member.source || ''),
    old_nik: oldNik,
    old_nama: oldNama,
    bps_nik: nikChanged ? cleanBpsNik : oldNik,
    bps_nama: namaChanged ? cleanBpsNama : oldNama,
    nik_changed: nikChanged,
    nama_changed: namaChanged,
    match_by: matchBy || '',
    hubungan: String(member.hubungan || member.identitas?.hubungan || '').trim(),
  };
}

export function formatMemberSyncSummary(memberSyncs, { maskNik = false } = {}) {
  const list = Array.isArray(memberSyncs) ? memberSyncs : [];
  if (list.length === 0) return '';

  const fmtNik = (val) => {
    const s = String(val || '').trim();
    if (!maskNik) return s || '-';
    if (s.length <= 8) return s || '-';
    return `${s.slice(0, 6)}******${s.slice(-4)}`;
  };

  const entries = list
    .map((s) => {
      const parts = [];
      if (s?.nik_changed) parts.push(`NIK ${fmtNik(s.old_nik)}→${fmtNik(s.bps_nik)}`);
      if (s?.nama_changed) parts.push(`Nama "${s.old_nama || '-'}"→"${s.bps_nama || '-'}"`);
      return parts.join(', ');
    })
    .filter(Boolean);

  if (entries.length === 0) return '';
  return `Auto-Padan BPS (${entries.length} anggota): ${entries.join('; ')}`;
}

/**
 * Membuat struktur awal pelacakan progres & sisa antrean batch SIKS-NG.
 */
export function createBridgeProgress(requestedLimit = 0) {
  return {
    requestedLimit: Number(requestedLimit) || 0,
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
}

/**
 * Memperbarui objek progres berdasarkan 1 baris log stdout runner.js.
 */
export function applyLogLineToProgress(progress, line) {
  if (!progress || typeof progress !== 'object') return progress;
  const text = String(line || '').trim();
  if (!text) return progress;

  const queueMatch = text.match(/Antrean SINDEN ditemukan:\s*(\d+)\s*(?:KK|Usulan Bansos|Dokumentasi Bansos)/i);
  if (queueMatch) {
    progress.total = Number(queueMatch[1]) || 0;
    progress.remaining = Math.max(0, progress.total - progress.completed);
    return progress;
  }

  const itemMatch = text.match(/---\s*\[(\d+)\/(\d+)\]\s*Usulan\s*#(\d+)\s*\|\s*(?:KK|NIK)\s*([^|]+)\|\s*(.+?)\s*---/);
  if (itemMatch) {
    progress.currentIndex = Number(itemMatch[1]) || 0;
    progress.total = Number(itemMatch[2]) || progress.total;
    progress.currentKk = itemMatch[4].trim();
    progress.currentNama = itemMatch[5].trim();
    progress.currentStep = 'Menyiapkan data';
    progress.remaining = Math.max(0, progress.total - progress.completed);
    return progress;
  }

  const stepMatch = text.match(/\[Step\s*([1-5])\]/i);
  if (stepMatch) {
    progress.currentStep = `Step ${stepMatch[1]}`;
    return progress;
  }

  const ubStepMatch = text.match(/\[Usulan Bansos\]\s*([^:]+)/i);
  if (ubStepMatch) {
    progress.currentStep = ubStepMatch[1].trim().slice(0, 40);
    return progress;
  }

  if (/Foto sementara disiapkan/i.test(text)) {
    progress.currentStep = 'Membuka SIKS-NG';
    return progress;
  }

  if (
    /Selesai (?:KK|Usulan Bansos|Verifikasi Salur)\s+.*status=synced|\[DRY-RUN\]\s*Selesai aman untuk (?:KK|Usulan Bansos|Verifikasi Salur)|\[DRY-RUN\]\s*Melewati Apply SINDEN/i.test(text)
  ) {
    progress.succeeded += 1;
    progress.completed += 1;
    progress.currentStep = 'Selesai';
    progress.remaining = Math.max(0, progress.total - progress.completed);
    return progress;
  }

  if (/\[Verifikasi Salur\]\s*Menunggu operator/i.test(text)) {
    const bm = text.match(/Batch\s*\[(\d+\/\d+)\]/i);
    progress.currentStep = bm ? `Menunggu Captcha (Batch ${bm[1]})` : 'Menunggu Captcha (Edge)';
    return progress;
  }

  if (/diturunkan ke urutan bawah/i.test(text)) {
    progress.holdManual += 1;
    progress.completed += 1;
    progress.currentStep = 'Antrean diturunkan';
    progress.remaining = Math.max(0, progress.total - progress.completed);
    return progress;
  }

  const vsStepMatch = text.match(/\[Verifikasi Salur\]\s*([^:]+)/i);
  if (vsStepMatch) {
    progress.currentStep = vsStepMatch[1].trim().slice(0, 40);
    return progress;
  }

  if (/Selesai Usulan Bansos\s+.*status=rejected/i.test(text)) {
    progress.holdManual += 1;
    progress.completed += 1;
    progress.currentStep = 'Ditolak SIKS-NG';
    progress.remaining = Math.max(0, progress.total - progress.completed);
    return progress;
  }

  if (/ditandai\s+hold_manual\s*:/i.test(text)) {
    progress.holdManual += 1;
    progress.completed += 1;
    progress.currentStep = 'Hold Manual';
    progress.remaining = Math.max(0, progress.total - progress.completed);
    return progress;
  }

  if (/ditandai\s+error\s*:|Gagal menyelesaikan Apply\/Desil/i.test(text)) {
    progress.errored += 1;
    progress.completed += 1;
    progress.currentStep = 'Error';
    progress.remaining = Math.max(0, progress.total - progress.completed);
    return progress;
  }

  return progress;
}

/**
 * Menghitung usia lengkap (tahun) dari tanggal lahir format YYYY-MM-DD atau DD-MM-YYYY.
 * Mengembalikan null bila kosong, tidak valid, atau berada di masa depan.
 */
export function computeAgeYears(dobRaw, referenceDate = new Date()) {
  const s = String(dobRaw ?? '').trim();
  if (!s) return null;

  const datePart = s.split(/[T\s]/)[0];
  let year;
  let month;
  let day;

  let m = datePart.match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$/);
  if (m) {
    year = Number(m[1]);
    month = Number(m[2]);
    day = Number(m[3]);
  } else {
    m = datePart.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/);
    if (!m) return null;
    day = Number(m[1]);
    month = Number(m[2]);
    year = Number(m[3]);
  }

  if (year < 1900 || month < 1 || month > 12 || day < 1 || day > 31) return null;
  const dob = new Date(year, month - 1, day);
  if (dob.getFullYear() !== year || dob.getMonth() !== month - 1 || dob.getDate() !== day) {
    return null;
  }

  const ref = referenceDate instanceof Date ? referenceDate : new Date(referenceDate);
  if (!Number.isFinite(ref.getTime())) return null;

  let usia = ref.getFullYear() - year;
  if (ref.getMonth() < month - 1 || (ref.getMonth() === month - 1 && ref.getDate() < day)) {
    usia--;
  }
  return usia >= 0 ? usia : null;
}

/**
 * Memetakan program SINDEN ke checkbox Jenis Bansos di SIKS-NG (/usulan-bansos).
 * Hanya PKH dan SEMBAKO/BPNT yang didukung; PBI-JK mengembalikan ''.
 */
export function mapProgramUsulanBansos(rawName, programId = 0) {
  const norm = normalizeText(rawName).toUpperCase();
  const id = Number(programId) || 0;
  if (id === 5 || norm.includes('PBI')) return '';
  if (norm.includes('PKH') || id === 1) return 'PKH';
  if (norm.includes('SEMBAKO') || norm.includes('BPNT') || id === 2) return 'SEMBAKO';
  return '';
}

function normalizeDobDmy(raw) {
  const s = String(raw || '').trim();
  if (!s) return '';
  const ymd = s.match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})/);
  if (ymd) return `${ymd[3].padStart(2, '0')}-${ymd[2].padStart(2, '0')}-${ymd[1]}`;
  const dmy = s.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/);
  if (dmy) return `${dmy[1].padStart(2, '0')}-${dmy[2].padStart(2, '0')}-${dmy[3]}`;
  return '';
}

/**
 * Mencocokkan target warga SINDEN ke baris tabel "Daftar Anggota Keluarga" di modal SIKS-NG.
 * NIK di SIKS-NG dimasking 6 digit akhir (mis. "320533410758******").
 */
export function matchUsulanBansosModalRow(rows, target = {}) {
  const list = Array.isArray(rows) ? rows : [];
  const targetNik = String(target.nik || '').replace(/\D+/g, '');
  const targetPrefix12 = targetNik.length >= 12 ? targetNik.slice(0, 12) : '';
  const targetNama = normalizeText(target.nama || '');
  const targetDob = normalizeDobDmy(target.tanggal_lahir || target.tgl_lahir || '');

  const enriched = list.map((row, idx) => {
    const rawText = String(row?.text || '');
    const prefixMatch = String(row?.nikPrefix12 || rawText).match(/\b(\d{12})(?:\*+|\d{4})?/);
    const nikPrefix12 = String(row?.nikPrefix12 || (prefixMatch ? prefixMatch[1] : '')).replace(/\D+/g, '').slice(0, 12);
    const nama = normalizeText(row?.nama || '');
    const tglLahir = normalizeDobDmy(row?.tglLahir || row?.tanggal_lahir || '') || normalizeDobDmy((rawText.match(/\b(\d{2}-\d{2}-\d{4})\b/) || [])[1] || '');
    return {
      ...row,
      index: row?.index !== undefined ? row.index : idx,
      nikPrefix12,
      nama,
      tglLahir,
      rawNorm: normalizeText(rawText),
    };
  });

  if (targetPrefix12 && targetNama) {
    const exactBoth = enriched.filter((r) => {
      if (r.nikPrefix12 !== targetPrefix12) return false;
      return r.nama ? r.nama === targetNama : r.rawNorm.includes(targetNama);
    });
    if (exactBoth.length === 1) return { matched: exactBoth[0], reason: 'nik12+nama' };
    if (exactBoth.length > 1 && targetDob) {
      const dobFiltered = exactBoth.filter((r) => r.tglLahir === targetDob);
      if (dobFiltered.length === 1) return { matched: dobFiltered[0], reason: 'nik12+nama+dob' };
    }
  }

  if (targetPrefix12 && targetDob) {
    const byNikDob = enriched.filter((r) => r.nikPrefix12 === targetPrefix12 && r.tglLahir === targetDob);
    if (byNikDob.length === 1) return { matched: byNikDob[0], reason: 'nik12+dob' };
  }

  if (targetPrefix12) {
    const byPrefix = enriched.filter((r) => r.nikPrefix12 === targetPrefix12);
    if (byPrefix.length === 1) return { matched: byPrefix[0], reason: 'nik12_unique' };
  }

  if (targetNama) {
    const byNama = enriched.filter((r) => (r.nama ? r.nama === targetNama : r.rawNorm.includes(targetNama)));
    if (byNama.length === 1) return { matched: byNama[0], reason: 'nama_unique' };
  }

  return {
    matched: null,
    reason: enriched.length === 0 ? 'empty_table' : 'not_found_or_ambiguous',
  };
}

/**
 * Mengonversi teks periode SIKS-NG (mis. "SEMBAKO OKT - DES 2026")
 * menjadi format SINDEN ("Tahap 4 Tahun 2026").
 */
export function parseSiksPeriodeToTahap(periodeRaw) {
  const upper = String(periodeRaw || '').toUpperCase().trim();
  if (!upper) return '';

  const yearMatch = upper.match(/\b(20\d{2})\b/);
  const tahun = yearMatch ? yearMatch[1] : '';
  if (!tahun) return '';

  let tahap = '';
  const tahapMatch = upper.match(/TAHAP\s*(\d+)/);
  if (tahapMatch) {
    tahap = `Tahap ${tahapMatch[1]}`;
  } else if (/JAN|FEB|MAR/.test(upper)) {
    tahap = 'Tahap 1';
  } else if (/APR|MEI|JUN/.test(upper)) {
    tahap = 'Tahap 2';
  } else if (/JUL|AGS|AGU|SEP/.test(upper)) {
    tahap = 'Tahap 3';
  } else if (/OKT|NOV|DES/.test(upper)) {
    tahap = 'Tahap 4';
  }

  return tahap ? `${tahap} Tahun ${tahun}` : '';
}

/**
 * Mengonversi tahap_salur SINDEN ("Tahap 4 Tahun 2026") menjadi petunjuk pencocokan
 * opsi dropdown "Periode Bansos" di SIKS-NG.
 */
export function tahapToSiksPeriodeHints(tahapSalur) {
  const s = String(tahapSalur || '').trim();
  const yearMatch = s.match(/\b(20\d{2})\b/);
  const tahun = yearMatch ? yearMatch[1] : '';
  const tahapMatch = s.match(/Tahap\s*(\d+)/i);
  const tahapNum = tahapMatch ? Number(tahapMatch[1]) : 0;

  let monthsRe = null;
  if (tahapNum === 1) monthsRe = /JAN|FEB|MAR|TAHAP\s*1\b/i;
  else if (tahapNum === 2) monthsRe = /APR|MEI|MAY|JUN|TAHAP\s*2\b/i;
  else if (tahapNum === 3) monthsRe = /JUL|AGS|AGU|AUG|SEP|SEPT|TAHAP\s*3\b/i;
  else if (tahapNum === 4) monthsRe = /OKT|OCT|NOV|DES|DEC|TAHAP\s*4\b/i;

  return { tahun, tahapNum, monthsRe };
}

/**
 * Menyusun rencana batch pencarian SIKS-NG untuk Verifikasi Transaksi Salur.
 * - searchMode = 'nik': 1 batch per KPM menggunakan 16 digit NIK.
 * - searchMode = 'hybrid': mengelompokkan >= minGroupSize KPM per Program+Tahap
 *   memakai token 2 huruf (bigram) nama yang paling banyak menutupi sisa KPM,
 *   lalu sisanya otomatis menggunakan pencarian 16 digit NIK.
 */
export function planHybridSearchBatches(
  items = [],
  { searchMode = 'hybrid', minGroupSize = 4, minTokenCover = 3 } = {}
) {
  const list = Array.isArray(items) ? items : [];
  if (list.length === 0) return [];

  const getPrimaryProgram = (item) => {
    if (Array.isArray(item?.programs) && item.programs.length > 0) {
      const upper = String(item.programs[0] || '').toUpperCase();
      if (upper.includes('PKH')) return 'PKH';
      if (upper.includes('SEMBAKO') || upper.includes('BPNT')) return 'SEMBAKO';
    }
    const j = String(item?.jenis_bansos || '').toUpperCase();
    if (j.includes('PKH')) return 'PKH';
    if (j.includes('SEMBAKO') || j.includes('BPNT')) return 'SEMBAKO';
    return '';
  };

  if (searchMode === 'nik') {
    return list.map((item) => ({
      kind: 'nik',
      query: String(item?.nik || '').replace(/\D+/g, ''),
      program: getPrimaryProgram(item),
      tahap: String(item?.tahap_salur || '').trim(),
      items: [item],
    }));
  }

  const buckets = new Map();
  for (const item of list) {
    const program = getPrimaryProgram(item);
    const tahap = String(item?.tahap_salur || '').trim();
    const key = `${program}|${tahap}`;
    if (!buckets.has(key)) buckets.set(key, { program, tahap, items: [] });
    buckets.get(key).items.push(item);
  }

  const nameBatches = [];
  const nikBatches = [];

  for (const bucket of buckets.values()) {
    let unassigned = [...bucket.items];

    while (unassigned.length >= minGroupSize) {
      const tokenMap = new Map();
      for (const item of unassigned) {
        const cleanNama = normalizeText(item?.nama || '').toUpperCase();
        const words = cleanNama.split(/\s+/).filter(Boolean);
        const itemTokens = new Set();
        for (const w of words) {
          const letters = w.replace(/[^A-Z]/g, '');
          for (let i = 0; i <= letters.length - 2; i++) {
            itemTokens.add(letters.slice(i, i + 2));
          }
        }
        for (const tok of itemTokens) {
          if (!tokenMap.has(tok)) tokenMap.set(tok, []);
          tokenMap.get(tok).push(item);
        }
      }

      let bestToken = '';
      let bestMatched = [];
      for (const [tok, matched] of tokenMap.entries()) {
        if (
          matched.length > bestMatched.length ||
          (matched.length === bestMatched.length && (bestToken === '' || tok < bestToken))
        ) {
          bestToken = tok;
          bestMatched = matched;
        }
      }

      if (!bestToken || bestMatched.length < minTokenCover) {
        break;
      }

      const matchedIds = new Set(bestMatched.map((it) => it.id));
      nameBatches.push({
        kind: 'name_token',
        query: bestToken,
        program: bucket.program,
        tahap: bucket.tahap,
        items: bestMatched,
      });
      unassigned = unassigned.filter((it) => !matchedIds.has(it.id));
    }

    for (const item of unassigned) {
      nikBatches.push({
        kind: 'nik',
        query: String(item?.nik || '').replace(/\D+/g, ''),
        program: bucket.program,
        tahap: bucket.tahap,
        items: [item],
      });
    }
  }

  return [...nameBatches, ...nikBatches];
}

/**
 * Mencocokkan 1 baris tabel Verifikasi Transaksi Salur SIKS-NG
 * ke item antrean SINDEN berdasarkan NIK prefix 12 digit + Nama + Program + Tahap.
 */
export function matchVerifikasiSalurRow(siksRow, queueItems = []) {
  const list = Array.isArray(queueItems) ? queueItems : [];
  if (!siksRow || list.length === 0) return null;

  const rowPrefix12 = String(siksRow.nikPrefix12 || '').replace(/\D+/g, '').slice(0, 12);
  if (rowPrefix12.length !== 12) return null;

  const rowNamaNorm = normalizeText(siksRow.nama || '');
  const rowPrograms = [];
  if (siksRow.pkhYa) rowPrograms.push('PKH');
  if (siksRow.sembakoYa) rowPrograms.push('SEMBAKO');
  if (rowPrograms.length === 0) {
    const pUpper = String(siksRow.periode || '').toUpperCase();
    if (pUpper.includes('PKH')) rowPrograms.push('PKH');
    if (pUpper.includes('SEMBAKO') || pUpper.includes('BPNT')) rowPrograms.push('SEMBAKO');
  }
  const rowTahap = parseSiksPeriodeToTahap(siksRow.periode || '');

  const candidates = [];
  for (const item of list) {
    const itemNik = String(item?.nik || '').replace(/\D+/g, '');
    if (itemNik.length !== 16 || itemNik.slice(0, 12) !== rowPrefix12) continue;

    const itemPrograms = Array.isArray(item?.programs) && item.programs.length > 0
      ? item.programs.map((p) => String(p).toUpperCase())
      : (() => {
          const j = String(item?.jenis_bansos || '').toUpperCase();
          const out = [];
          if (j.includes('PKH')) out.push('PKH');
          if (j.includes('SEMBAKO') || j.includes('BPNT')) out.push('SEMBAKO');
          return out;
        })();

    const commonProg = rowPrograms.find((p) => itemPrograms.includes(p)) || '';
    if (!commonProg) continue;

    if (rowTahap && item?.tahap_salur && normalizeText(rowTahap) !== normalizeText(item.tahap_salur)) {
      continue;
    }

    const itemNamaNorm = normalizeText(item?.nama || '');
    const namaExact = Boolean(rowNamaNorm && itemNamaNorm && rowNamaNorm === itemNamaNorm);
    const hasOverlap = (() => {
      if (!rowNamaNorm || !itemNamaNorm) return false;
      if (rowNamaNorm.length >= 3 && itemNamaNorm.length >= 3) {
        if (rowNamaNorm.includes(itemNamaNorm) || itemNamaNorm.includes(rowNamaNorm)) {
          return true;
        }
      }
      const rowTokens = rowNamaNorm.split(/\s+/).filter((t) => t.length >= 3);
      const itemTokens = new Set(itemNamaNorm.split(/\s+/).filter((t) => t.length >= 3));
      return rowTokens.some((t) => itemTokens.has(t));
    })();
    const namaSimilar = namaExact || hasOverlap;
    if (rowNamaNorm && !namaSimilar) continue;
    candidates.push({ item, program: commonProg, namaExact });
  }

  const exactMatches = candidates.filter((c) => c.namaExact);
  if (exactMatches.length === 1) return exactMatches[0];
  if (candidates.length === 1) return candidates[0];
  return null;
}

/**
 * Validasi ganda 16 digit NIK utuh + Program pada teks modal
 * "Verifikasi Transaksi Salur Bansos" sebelum klik radio Ya.
 */
export function verifyModalMatchesItem(modalText, item, expectedProgram = '') {
  const clean = String(modalText || '').replace(/\s+/g, ' ').trim();
  const targetNik = String(item?.nik || '').replace(/\D+/g, '');
  if (targetNik.length !== 16) {
    return { ok: false, reason: 'NIK target di SINDEN bukan 16 digit.' };
  }

  if (!clean.includes(targetNik)) {
    return { ok: false, reason: '16 digit NIK di modal SIKS-NG tidak cocok dengan NIK target SINDEN.' };
  }

  const progUpper = String(expectedProgram || '').toUpperCase().trim();
  if (progUpper && !new RegExp(`\\b${progUpper}\\b`, 'i').test(clean)) {
    return { ok: false, reason: `Program "${progUpper}" tidak cocok dengan teks modal SIKS-NG.` };
  }

  return { ok: true, reason: 'nik16+program' };
}
