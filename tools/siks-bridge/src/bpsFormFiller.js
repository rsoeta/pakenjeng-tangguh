import {
  buildSlsRegex,
  mapBuktiKepemilikan,
  mapDayaListrik,
  mapDisabilitasFlags,
  mapFasilitasBab,
  mapIjazahTertinggi,
  mapJenisAtap,
  mapJenisDinding,
  mapJenisKelamin,
  mapJenisKloset,
  mapJenisLantai,
  mapKondisiMaterial,
  mapLapanganUsaha,
  mapPartisipasiSekolah,
  mapPembuanganTinja,
  mapPenyakitKronis,
  mapStatusKawin,
  mapStatusKeberadaan,
  mapStatusKepemilikan,
  mapStatusPekerjaan,
  mapSumberAir,
  mapSumberListrik,
  normalizeText,
  parseNumber,
  splitMultiList,
} from './mapper.js';
import { saveScreenshot, logInfo, logWarn } from './logger.js';

export class FailSafeError extends Error {
  constructor(message) {
    super(message);
    this.name = 'FailSafeError';
  }
}

function escapeRegExp(str) {
  return String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function matchTarget(text, target) {
  const normText = normalizeText(text);
  if (!normText) return false;
  if (target instanceof RegExp) return target.test(text);
  const normTarget = normalizeText(target);
  if (!normTarget) return false;
  return normText === normTarget || normText.includes(normTarget);
}

async function pauseAction(page, delayMs = 350) {
  await page.waitForTimeout(delayMs);
}

async function findVisibleCard(page, matcher, timeoutMs = 8000) {
  const cards = page.locator('.question-card-filled, .question-card');
  const deadline = Date.now() + timeoutMs;

  while (Date.now() < deadline) {
    const count = await cards.count();
    for (let i = 0; i < count; i++) {
      const card = cards.nth(i);
      if (!(await card.isVisible().catch(() => false))) continue;
      const qText = await card
        .locator('.question')
        .first()
        .innerText()
        .catch(async () => card.innerText().catch(() => ''));
      if (matchTarget(qText, matcher)) {
        return card;
      }
    }
    await page.waitForTimeout(250);
  }

  return null;
}

async function selectBestLabelOption(labelsLocator, target) {
  const count = await labelsLocator.count();
  const candidates = [];

  for (let i = 0; i < count; i++) {
    const lbl = labelsLocator.nth(i);
    if (!(await lbl.isVisible().catch(() => false))) continue;
    const text = (await lbl.innerText().catch(() => '')).trim();
    if (text) candidates.push({ idx: i, lbl, text, norm: normalizeText(text) });
  }

  if (target instanceof RegExp) {
    return candidates.find((c) => target.test(c.text))?.lbl || null;
  }

  const targetNorm = normalizeText(target);
  if (!targetNorm) return null;

  // 1. Persis sama
  const exact = candidates.find((c) => c.norm === targetNorm);
  if (exact) return exact.lbl;

  // 2. Diawali target (mis. RT 001 RW 002 DUSUN ...)
  const prefix = candidates.find((c) => c.norm.startsWith(targetNorm));
  if (prefix) return prefix.lbl;

  // 3. Mengandung target sebagai kata utuh
  const boundaryRe = new RegExp(`\\b${escapeRegExp(targetNorm)}\\b`, 'i');
  const boundary = candidates.find((c) => boundaryRe.test(c.norm));
  if (boundary) return boundary.lbl;

  // 4. Mengandung target
  const contains = candidates.find((c) => c.norm.includes(targetNorm));
  return contains ? contains.lbl : null;
}

async function selectViaLainnyaModal(page, card, target, searchHint = '', actionDelay = 350) {
  const lainnyaLbl = card.locator('label:has-text("Lainnya")').first();
  if (!(await lainnyaLbl.isVisible().catch(() => false))) {
    return false;
  }

  await lainnyaLbl.click();
  const modal = page.locator('.modal.fade.show').first();
  await modal.waitFor({ state: 'visible', timeout: 8000 });

  const searchQuery =
    searchHint ||
    (target instanceof RegExp ? target.source.replace(/[\^$\\b*+?()[\]{}|]/g, ' ').trim() : String(target));

  const searchInput = modal.locator('input[placeholder^="Cari"]').first();
  if (await searchInput.isVisible().catch(() => false)) {
    await searchInput.fill('');
    if (searchQuery) {
      await searchInput.fill(searchQuery);
    }
    await pauseAction(page, actionDelay);
  }

  const optionLbl = await selectBestLabelOption(modal.locator('label.radio.options, label'), target);
  if (!optionLbl) {
    const backBtn = modal.locator('button:has-text("kembali"), button:has-text("Kembali")').first();
    if (await backBtn.isVisible().catch(() => false)) await backBtn.click();
    return false;
  }

  await optionLbl.click();
  await pauseAction(page, 200);
  const pilihBtn = modal.locator('button:has-text("Pilih")').first();
  await pilihBtn.click();
  await modal.waitFor({ state: 'hidden', timeout: 8000 }).catch(() => {});
  await pauseAction(page, actionDelay);
  return true;
}

async function selectRadioInCard(page, card, target, options = {}) {
  const { allowLainnya = true, forceConfirm = false, searchHint = '', actionDelay = 350, labelForError = '' } = options;
  if (!card) {
    throw new FailSafeError(`Kartu pertanyaan "${labelForError || target}" tidak ditemukan di form BPS.`);
  }

  await card.scrollIntoViewIfNeeded().catch(() => {});
  const directLbl = await selectBestLabelOption(card.locator('label'), target);

  if (directLbl) {
    const forId = await directLbl.getAttribute('for');
    let alreadyChecked = false;
    if (forId) {
      const safeId = forId.replace(/\\/g, '\\\\').replace(/"/g, '\\"');
      alreadyChecked = await page.locator(`[id="${safeId}"]`).isChecked().catch(() => false);
    }
    if (!alreadyChecked || forceConfirm) {
      await directLbl.click();
      await pauseAction(page, actionDelay);
    }
    return true;
  }

  if (allowLainnya) {
    const ok = await selectViaLainnyaModal(page, card, target, searchHint, actionDelay);
    if (ok) return true;
  }

  throw new FailSafeError(`Opsi "${target}" tidak ditemukan pada pertanyaan "${labelForError}".`);
}

async function fillTextAndSave(page, card, value, inputIndex = 0, actionDelay = 350) {
  if (!card) return false;
  await card.scrollIntoViewIfNeeded().catch(() => {});
  const input = card.locator('input:not([type="radio"]):not([type="checkbox"]):not([type="file"]), textarea').nth(inputIndex);
  if (!(await input.isVisible().catch(() => false))) return false;
  if (await input.isDisabled().catch(() => false)) return false;

  const strVal = String(value ?? '').trim();
  await input.fill('');
  await input.fill(strVal);
  await input.dispatchEvent('change');
  await pauseAction(page, 180);

  const saveBtn = card.locator('button.btn-regsosek:has-text("Simpan"), button:has-text("Simpan")').first();
  if ((await saveBtn.isVisible().catch(() => false)) && !(await saveBtn.isDisabled().catch(() => false))) {
    await saveBtn.click();
    await pauseAction(page, actionDelay);
  }
  return true;
}

async function assertZeroInvalidFeedback(page, stepName) {
  const feedbacks = page.locator('.invalid-feedback');
  const count = await feedbacks.count();
  const errs = [];

  for (let i = 0; i < count; i++) {
    const fb = feedbacks.nth(i);
    if (await fb.isVisible().catch(() => false)) {
      const txt = (await fb.innerText().catch(() => '')).trim();
      if (txt) errs.push(txt);
    }
  }

  if (errs.length > 0) {
    throw new FailSafeError(`${stepName} masih memiliki error validasi BPS: ${errs.join(' | ')}`);
  }
}

async function clickSelanjutnyaAndWait(page, nextUrlPart, timeoutMs) {
  const nextBtn = page.locator('button:has-text("Selanjutnya")').last();
  await nextBtn.scrollIntoViewIfNeeded().catch(() => {});
  await nextBtn.click();
  await page.waitForURL((u) => u.toString().includes(nextUrlPart), { timeout: timeoutMs });
  await page.waitForSelector('.question-card-filled, .question-card, .card', { timeout: timeoutMs });
}

export class BpsFormFiller {
  constructor(config) {
    this.config = config;
  }

  async fillStep1Keluarga(page, item) {
    logInfo(`[Step 1] Mengisi Identitas Keluarga KK ${item.no_kk}`);
    const perum = item.perumahan || {};
    const wil = item.wilayah_nama || {};
    const geo = item.geo || {};
    const d = this.config.actionDelayMs;

    // Konfirmasi Provinsi & Kabupaten jika diminta ulang oleh BPS
    const provCard = await findVisibleCard(page, /^Provinsi/i, 5000);
    if (provCard && wil.provinsi) {
      await selectRadioInCard(page, provCard, wil.provinsi, {
        forceConfirm: true,
        actionDelay: d,
        labelForError: 'Provinsi',
      });
    }

    const kabCard = await findVisibleCard(page, /^Kabupaten\/Kota/i, 5000);
    if (kabCard && wil.kabupaten) {
      await selectRadioInCard(page, kabCard, wil.kabupaten, {
        forceConfirm: true,
        actionDelay: d,
        labelForError: 'Kabupaten/Kota',
      });
    }

    const kecCard = await findVisibleCard(page, /^Kecamatan/i, 8000);
    if (kecCard && wil.kecamatan) {
      await selectRadioInCard(page, kecCard, wil.kecamatan, {
        allowLainnya: true,
        searchHint: wil.kecamatan,
        actionDelay: d,
        labelForError: 'Kecamatan',
      });
    }

    const desaCard = await findVisibleCard(page, /^Desa\/Kelurahan/i, 8000);
    if (desaCard && wil.desa) {
      await selectRadioInCard(page, desaCard, wil.desa, {
        allowLainnya: true,
        searchHint: wil.desa,
        actionDelay: d,
        labelForError: 'Desa/Kelurahan',
      });
    }

    if (perum.kode_pos) {
      const posCard = await findVisibleCard(page, /Kode Pos/i, 4000);
      if (posCard) await fillTextAndSave(page, posCard, perum.kode_pos, 0, d);
    }

    // SLS dicocokkan lewat RT/RW regex agar tahan typo nama dusun
    if (perum.rt && perum.rw) {
      const slsCard = await findVisibleCard(page, /Satuan Lingkungan Setempat|\bSLS\b/i, 8000);
      if (slsCard) {
        const slsRegex = buildSlsRegex(perum.rt, perum.rw);
        const rtNum = String(Number(String(perum.rt).replace(/\D+/g, '')));
        await selectRadioInCard(page, slsCard, slsRegex, {
          allowLainnya: true,
          searchHint: `RT ${rtNum.padStart(3, '0')}`,
          actionDelay: d,
          labelForError: 'SLS',
        });
      }
    }

    if (perum.nama_jalan || perum.alamat) {
      const jlnCard = await findVisibleCard(page, /Nama Jalan/i, 3000);
      if (jlnCard) await fillTextAndSave(page, jlnCard, perum.nama_jalan || perum.alamat, 0, d);
    }
    if (perum.nomor_rumah) {
      const noRumahCard = await findVisibleCard(page, /Nomor Rumah/i, 3000);
      if (noRumahCard) await fillTextAndSave(page, noRumahCard, perum.nomor_rumah, 0, d);
    }
    if (perum.alamat) {
      const alamatCard = await findVisibleCard(page, /^Alamat/i, 3000);
      if (alamatCard) await fillTextAndSave(page, alamatCard, perum.alamat, 0, d);
    }

    // Alamat sesuai KK
    const sesuaiCard = await findVisibleCard(page, /apakah alamat di atas sesuai/i, 4000);
    if (sesuaiCard) {
      const targetSesuai = normalizeText(perum.is_alamat_sesuai_kk) === 'tidak' ? 'Tidak sesuai' : 'Ya, sesuai';
      await selectRadioInCard(page, sesuaiCard, targetSesuai, {
        allowLainnya: false,
        actionDelay: d,
        labelForError: 'Kesesuaian Alamat KK',
      });
    }

    // Geotag Lat & Lng + checkbox pernyataan
    const geoCard = await findVisibleCard(page, /titik lokasi|koordinat|geotag|peta/i, 4000);
    if (geoCard && geo.lat && geo.lng) {
      const latInput = geoCard.locator('input[placeholder*="-6"], input[type="text"]').first();
      const lngInput = geoCard.locator('input[placeholder*="106"], input[type="text"]').nth(1);
      if (await latInput.isVisible().catch(() => false)) {
        await latInput.fill(String(geo.lat));
      }
      if (await lngInput.isVisible().catch(() => false)) {
        await lngInput.fill(String(geo.lng));
      }
      const geoAgree = geoCard.locator('input[type="checkbox"]').first();
      if ((await geoAgree.isVisible().catch(() => false)) && !(await geoAgree.isChecked().catch(() => false))) {
        await geoAgree.check();
      }
      await pauseAction(page, d);
    }

    await assertZeroInvalidFeedback(page, 'Step 1 (Identitas Keluarga)');
    await clickSelanjutnyaAndWait(page, '/keterangan-perumahan', this.config.stepTimeoutMs);
  }

  async fillStep2Perumahan(page, item, photoFiles) {
    logInfo(`[Step 2] Mengisi Keterangan Perumahan KK ${item.no_kk}`);
    const k = item.kondisi || {};
    const s = item.sanitasi || {};
    const se = item.sosial_ekonomi || {};
    const d = this.config.actionDelayMs;

    const radioFields = [
      [/status kepemilikan bangunan tempat tinggal/i, mapStatusKepemilikan(k.status_kepemilikan || item.perumahan?.status_kepemilikan), 'Status Kepemilikan'],
      [/bukti kepemilikan/i, mapBuktiKepemilikan(k.bukti_kepemilikan), 'Bukti Kepemilikan'],
      [/jenis lantai terluas/i, mapJenisLantai(k.jenis_lantai), 'Jenis Lantai'],
      [/kondisi lantai/i, mapKondisiMaterial(k.kondisi_lantai), 'Kondisi Lantai'],
      [/jenis dinding terluas/i, mapJenisDinding(k.jenis_dinding), 'Jenis Dinding'],
      [/kondisi dinding/i, mapKondisiMaterial(k.kondisi_dinding), 'Kondisi Dinding'],
      [/jenis atap terluas/i, mapJenisAtap(k.jenis_atap), 'Jenis Atap'],
      [/kondisi atap/i, mapKondisiMaterial(k.kondisi_atap), 'Kondisi Atap'],
      [/sumber air minum utama/i, mapSumberAir(k.sumber_air), 'Sumber Air Minum'],
      [/kepemilikan dan penggunaan fasilitas tempat buang air besar/i, mapFasilitasBab(s.fasilitas_bab), 'Fasilitas BAB'],
      [/jenis kloset/i, mapJenisKloset(s.jenis_kloset), 'Jenis Kloset'],
      [/tempat pembuangan akhir tinja/i, mapPembuanganTinja(s.pembuangan_tinja), 'Pembuangan Tinja'],
      [/sumber penerangan utama/i, mapSumberListrik(k.sumber_listrik), 'Sumber Listrik'],
    ];

    for (const [qRe, mappedVal, label] of radioFields) {
      if (!mappedVal) continue;
      const card = await findVisibleCard(page, qRe, 2500);
      if (card) {
        await selectRadioInCard(page, card, mappedVal, {
          allowLainnya: true,
          actionDelay: d,
          labelForError: label,
        });
      }
    }

    if (k.luas_lantai) {
      const luasCard = await findVisibleCard(page, /luas lantai/i, 2500);
      if (luasCard) await fillTextAndSave(page, luasCard, parseNumber(k.luas_lantai), 0, d);
    }

    // Listrik: meteran / IDPEL / daya
    if (k.daya_listrik || k.nomor_pelanggan || k.nomor_meter) {
      const dayaList = splitMultiList(k.daya_listrik);
      const idpelList = splitMultiList(k.nomor_pelanggan);
      const meterList = splitMultiList(k.nomor_meter);

      const idpelCard = await findVisibleCard(page, /IDPEL|nomor pelanggan/i, 2500);
      if (idpelCard && idpelList.length > 0) {
        for (let i = 0; i < idpelList.length; i++) {
          await fillTextAndSave(page, idpelCard, idpelList[i], i, d);
        }
      }

      const meterCard = await findVisibleCard(page, /nomor meter/i, 2500);
      if (meterCard && meterList.length > 0) {
        for (let i = 0; i < meterList.length; i++) {
          await fillTextAndSave(page, meterCard, meterList[i], i, d);
        }
      }

      const dayaCard = await findVisibleCard(page, /daya terpasang/i, 2500);
      if (dayaCard && dayaList.length > 0) {
        await selectRadioInCard(page, dayaCard, mapDayaListrik(dayaList[0]), {
          allowLainnya: true,
          actionDelay: d,
          labelForError: 'Daya Listrik',
        });
      }
    }

    // Pengeluaran rumah tangga
    const expFields = [
      [/pengeluaran.*listrik/i, se.pengeluaran_listrik],
      [/pengeluaran.*pulsa/i, se.pengeluaran_pulsa],
      [/pengeluaran.*internet/i, se.pengeluaran_internet],
      [/makanan.*minuman|konsumsi makanan/i, se.pengeluaran_makan_mingguan],
      [/non.?makanan.*sebulan|per bulan/i, se.pengeluaran_non_makan_bulanan],
      [/non.?makanan.*setahun|per tahun/i, se.pengeluaran_non_makan_tahunan],
    ];
    for (const [qRe, rawVal] of expFields) {
      if (rawVal === null || rawVal === undefined || rawVal === '') continue;
      const card = await findVisibleCard(page, qRe, 2000);
      if (card) await fillTextAndSave(page, card, parseNumber(rawVal), 0, d);
    }

    // Pendapatan (Ada / Tidak Ada + nominal + Simpan)
    const incFields = [
      [/gaji|upah/i, se.pendapatan_gaji, 'Pendapatan Gaji'],
      [/usaha/i, se.pendapatan_usaha, 'Pendapatan Usaha'],
      [/pendapatan lainnya/i, se.pendapatan_lainnya, 'Pendapatan Lainnya'],
    ];
    for (const [qRe, rawVal, label] of incFields) {
      const card = await findVisibleCard(page, qRe, 2000);
      if (!card) continue;
      const num = parseNumber(rawVal);
      if (num > 0) {
        await selectRadioInCard(page, card, /^Ada$/i, { allowLainnya: false, actionDelay: d, labelForError: label });
        await fillTextAndSave(page, card, num, 0, d);
      } else {
        await selectRadioInCard(page, card, /Tidak Ada/i, { allowLainnya: false, actionDelay: d, labelForError: label });
      }
    }

    // Opsi B Disetujui: Unggah ulang 3 foto dari SINDEN ke slot BPS
    const uploadInputs = page.locator('.upload-card input[type="file"]');
    const uploadCount = await uploadInputs.count();
    const slotOrder = ['depan', 'dalam', 'kamar_mandi'];
    for (let i = 0; i < Math.min(uploadCount, slotOrder.length); i++) {
      const filePath = photoFiles?.[slotOrder[i]];
      if (!filePath) continue;
      logInfo(`[Step 2] Mengunggah ulang foto slot "${slotOrder[i]}"`);
      await uploadInputs.nth(i).setInputFiles(filePath);
      await pauseAction(page, 1200);
    }

    await assertZeroInvalidFeedback(page, 'Step 2 (Keterangan Perumahan)');
    await clickSelanjutnyaAndWait(page, '/kepemilikan-aset', this.config.stepTimeoutMs);
  }

  async fillStep3Aset(page, item) {
    logInfo(`[Step 3] Mengisi Kepemilikan Aset KK ${item.no_kk}`);
    const aset = item.aset || {};
    const d = this.config.actionDelayMs;

    const specs = [
      { match: /Tabung Gas 3 KG/i, qty: parseNumber(aset.tabung_gas_3kg) },
      { match: /Tabung Gas 5,5 KG/i, qty: parseNumber(aset.tabung_gas) },
      { match: /Lemari Es|Kulkas/i, qty: parseNumber(aset.kulkas) },
      { match: /\bAC\b|Air Conditioner/i, qty: parseNumber(aset.ac) },
      { match: /Emas|Perhiasan/i, qty: parseNumber(aset.emas) },
      { match: /Komputer|Laptop|Tablet/i, qty: parseNumber(aset.laptop) },
      { match: /Sepeda Motor/i, qty: parseNumber(aset.sepeda_motor), nilai: parseNumber(aset.nilai_sepeda_motor) },
      { match: /\bMobil\b/i, qty: parseNumber(aset.mobil), nilai: parseNumber(aset.nilai_mobil) },
      { match: /Rumah\/Bangunan/i, qty: parseNumber(aset.rumah_lain), nilai: parseNumber(aset.nilai_rumah_lain) },
      { match: /Lahan Lainnya/i, qty: parseNumber(aset.luas_sawah), nilai: parseNumber(aset.nilai_sawah) },
    ];

    const subCards = page.locator('.question-card-filled .d-flex.flex-column.justify-content-center, .question-card-filled');
    const subCount = await subCards.count();

    for (const spec of specs) {
      let targetCard = null;
      for (let i = 0; i < subCount; i++) {
        const c = subCards.nth(i);
        const txt = await c.innerText().catch(() => '');
        if (spec.match.test(txt)) {
          targetCard = c;
          break;
        }
      }
      if (!targetCard) continue;

      if (spec.qty > 0) {
        await selectRadioInCard(page, targetCard, /^Ya$/i, { allowLainnya: false, actionDelay: 200 });
        const inputs = targetCard.locator('input[type="text"], input[type="number"]');
        if ((await inputs.count()) >= 1) {
          await inputs.nth(0).fill(String(spec.qty));
        }
        if (spec.nilai !== undefined && (await inputs.count()) >= 2) {
          await inputs.nth(1).fill(String(spec.nilai));
        }
        await pauseAction(page, d);
      } else {
        await selectRadioInCard(page, targetCard, /^Tidak$/i, { allowLainnya: false, actionDelay: 200 });
      }
    }

    await assertZeroInvalidFeedback(page, 'Step 3 (Kepemilikan Aset)');
    await clickSelanjutnyaAndWait(page, '/daftar-keluarga', this.config.stepTimeoutMs);
  }

  async fillSingleMemberForm(page, member) {
    const id = member.identitas || {};
    const edu = member.pendidikan || {};
    const work = member.tenaga_kerja || {};
    const health = member.kesehatan || {};
    const d = this.config.actionDelayMs;

    const statusKeberadaan = mapStatusKeberadaan(id.status_keberadaan || 'Tinggal bersama keluarga');
    const statusCard = await findVisibleCard(page, /status keberadaan/i, 5000);
    if (statusCard && statusKeberadaan) {
      await selectRadioInCard(page, statusCard, statusKeberadaan, {
        allowLainnya: true,
        actionDelay: d,
        labelForError: `Status Keberadaan (${member.nama})`,
      });
    }

    const jk = mapJenisKelamin(id.jenis_kelamin);
    if (jk) {
      const jkCard = await findVisibleCard(page, /jenis kelamin/i, 2500);
      if (jkCard) await selectRadioInCard(page, jkCard, jk, { allowLainnya: false, actionDelay: d });
    }

    const kawin = mapStatusKawin(id.status_kawin);
    if (kawin) {
      const kCard = await findVisibleCard(page, /status perkawinan/i, 2500);
      if (kCard) await selectRadioInCard(page, kCard, kawin, { allowLainnya: false, actionDelay: d });
    }

    const partSekolah = mapPartisipasiSekolah(edu.partisipasi_sekolah);
    if (partSekolah) {
      const pCard = await findVisibleCard(page, /partisipasi sekolah/i, 2500);
      if (pCard) await selectRadioInCard(page, pCard, partSekolah, { allowLainnya: false, actionDelay: d });
    }

    const ijazah = mapIjazahTertinggi(edu.ijazah_tertinggi || id.pendidikan_terakhir);
    if (ijazah) {
      const iCard = await findVisibleCard(page, /ijazah.*tertinggi|ijazah yang dimiliki/i, 2500);
      if (iCard) {
        await selectRadioInCard(page, iCard, ijazah, {
          allowLainnya: true,
          searchHint: ijazah,
          actionDelay: d,
          labelForError: `Ijazah (${member.nama})`,
        });
      }
    }

    const lapUsahaRaw = work.lapangan_usaha || '';
    const isBekerja = normalizeText(work.bekerja_seminggu) === 'ya' || (lapUsahaRaw && normalizeText(lapUsahaRaw) !== 'tidak bekerja');
    const bekCard = await findVisibleCard(page, /bekerja.*seminggu terakhir/i, 2500);
    if (bekCard) {
      await selectRadioInCard(page, bekCard, isBekerja ? /^Ya$/i : /^Tidak$/i, { allowLainnya: false, actionDelay: d });
    }

    if (isBekerja) {
      const lapTarget = mapLapanganUsaha(lapUsahaRaw, work.lapangan_usaha_lainnya);
      if (lapTarget) {
        const lapCard = await findVisibleCard(page, /lapangan usaha/i, 2500);
        if (lapCard) {
          await selectRadioInCard(page, lapCard, lapTarget, {
            allowLainnya: true,
            searchHint: lapTarget,
            actionDelay: d,
            labelForError: `Lapangan Usaha (${member.nama})`,
          });
        }
      }

      const stKerja = mapStatusPekerjaan(work.status_pekerjaan);
      if (stKerja) {
        const skCard = await findVisibleCard(page, /status.*kedudukan.*pekerjaan/i, 2500);
        if (skCard) {
          await selectRadioInCard(page, skCard, stKerja, {
            allowLainnya: true,
            searchHint: stKerja,
            actionDelay: d,
            labelForError: `Status Pekerjaan (${member.nama})`,
          });
        }
      }
    }

    // Disabilitas (6 kartu terpisah; hentikan aman jika ada nilai unmapped seperti Sensorik Ganda)
    const disFlags = mapDisabilitasFlags(health.disabilitas);
    if (disFlags.unmapped.length > 0) {
      throw new FailSafeError(
        `Disabilitas "${disFlags.unmapped.join(', ')}" untuk ${member.nama} butuh pemetaan manual di BPS.`
      );
    }

    const disCards = [
      [/disabilitas fisik/i, disFlags.fisik],
      [/disabilitas mental/i, disFlags.mental],
      [/disabilitas intelektual/i, disFlags.intelektual],
      [/disabilitas sensorik netra/i, disFlags.netra],
      [/disabilitas sensorik rungu/i, disFlags.rungu],
      [/disabilitas sensorik wicara/i, disFlags.wicara],
    ];
    for (const [qRe, yes] of disCards) {
      const card = await findVisibleCard(page, qRe, 1500);
      if (card) {
        await selectRadioInCard(page, card, yes ? /^Ya$/i : /^Tidak$/i, { allowLainnya: false, actionDelay: 200 });
      }
    }

    // Penyakit kronis (checkbox)
    const kronisCard = await findVisibleCard(page, /penyakit kronis/i, 2500);
    if (kronisCard) {
      const list = mapPenyakitKronis(health.penyakit_kronis);
      for (const penyakit of list) {
        const chk = await selectBestLabelOption(kronisCard.locator('label'), penyakit);
        if (chk) await chk.click();
      }
    }

    await assertZeroInvalidFeedback(page, `Step 4 Anggota (${member.nama})`);
  }

  async runTambahAnggotaWizard(page, member) {
    logInfo(`[Step 4] Tambah Anggota Baru progresif: ${member.nama}`);
    const d = this.config.actionDelayMs;
    const id = member.identitas || {};

    for (let turn = 0; turn < 12; turn++) {
      await pauseAction(page, d);
      const nameCard = await findVisibleCard(page, /siapa nama anggota keluarga tersebut/i, 2000);
      if (nameCard) {
        const inp = nameCard.locator('input[type="text"]').first();
        if (await inp.isVisible().catch(() => false)) {
          const current = (await inp.inputValue().catch(() => '')).trim();
          if (!current) {
            await fillTextAndSave(page, nameCard, member.nama, 0, d);
            continue;
          }
        }
      }

      const nikCard = await findVisibleCard(page, /nomor induk kependudukan|\bNIK\b/i, 2000);
      if (nikCard && id.nik) {
        const inp = nikCard.locator('input[type="text"]').first();
        if (await inp.isVisible().catch(() => false)) {
          const current = (await inp.inputValue().catch(() => '')).trim();
          if (!current) {
            await fillTextAndSave(page, nikCard, id.nik, 0, d);
            continue;
          }
        }
      }

      // Isi pertanyaan lanjutan menggunakan handler umum lalu simpan/lanjut
      await this.fillSingleMemberForm(page, member);

      const submitBtn = page.locator('button:has-text("Simpan Anggota"), button:has-text("Selesai"), button:has-text("Simpan")').last();
      if ((await submitBtn.isVisible().catch(() => false)) && !(await submitBtn.isDisabled().catch(() => false))) {
        await submitBtn.click();
        await pauseAction(page, 800);
      }

      // Bila kembali ke tampilan daftar keluarga dengan pertanyaan "Apakah ada anggota keluarga lain?" -> selesai
      const moreCard = await findVisibleCard(page, /apakah ada anggota keluarga lain/i, 2000);
      if (moreCard) {
        return;
      }
    }

    throw new FailSafeError(`Wizard Tambah Anggota untuk "${member.nama}" tidak selesai dalam batas langkah aman.`);
  }

  async fillStep4Anggota(page, item) {
    logInfo(`[Step 4] Mengisi Daftar Anggota Keluarga KK ${item.no_kk}`);
    const anggotaList = Array.isArray(item.anggota) ? item.anggota : [];
    const matchedIds = new Set();

    // Iterasi kartu anggota di carousel BPS
    for (let pageIdx = 0; pageIdx < 15; pageIdx++) {
      const detailCards = page.locator('.detail-card');
      const count = await detailCards.count();

      for (let i = 0; i < count; i++) {
        const card = detailCards.nth(i);
        if (!(await card.isVisible().catch(() => false))) continue;
        const cardText = await card.innerText().catch(() => '');
        const nikMatch = cardText.match(/\b(\d{16})\b/);
        const cardNik = nikMatch ? nikMatch[1] : '';

        let matched = null;
        if (cardNik) {
          matched = anggotaList.find((m) => String(m.nik || '').trim() === cardNik);
        }
        if (!matched) {
          const normCard = normalizeText(cardText);
          matched = anggotaList.find((m) => m.nama && normCard.includes(normalizeText(m.nama)));
        }
        if (!matched) continue;

        matchedIds.add(matched.id || matched.nik || matched.nama);
        const btn = card.locator('button:has-text("Konfirmasi Keberadaan"), button:has-text("Ubah")').first();
        if (await btn.isVisible().catch(() => false)) {
          await btn.click();
          await pauseAction(page, 600);
          await this.fillSingleMemberForm(page, matched);
          const saveMemberBtn = page.locator('button:has-text("Simpan")').last();
          if ((await saveMemberBtn.isVisible().catch(() => false)) && !(await saveMemberBtn.isDisabled().catch(() => false))) {
            await saveMemberBtn.click();
            await pauseAction(page, 600);
          }
        }
      }

      const nextCarouselBtn = page.locator('button.carousel__next').first();
      const canNext =
        (await nextCarouselBtn.isVisible().catch(() => false)) &&
        !(await nextCarouselBtn.getAttribute('class').then((c) => String(c || '').includes('in-active')).catch(() => true));
      if (!canNext) break;
      await nextCarouselBtn.click();
      await pauseAction(page, 500);
    }

    // Anggota baru SINDEN yang belum ada di carousel BPS
    const unmatched = anggotaList.filter((m) => !matchedIds.has(m.id || m.nik || m.nama));
    if (unmatched.length > 0) {
      for (const newMember of unmatched) {
        const moreCard = await findVisibleCard(page, /apakah ada anggota keluarga lain/i, 4000);
        if (!moreCard) {
          throw new FailSafeError(`Anggota "${newMember.nama}" belum ada di carousel BPS, tetapi opsi Tambah Anggota tidak tampil.`);
        }
        await selectRadioInCard(page, moreCard, /^Ya$/i, { allowLainnya: false, actionDelay: 500 });
        await this.runTambahAnggotaWizard(page, newMember);
      }
    }

    const moreAfter = await findVisibleCard(page, /apakah ada anggota keluarga lain/i, 2000);
    if (moreAfter) {
      await selectRadioInCard(page, moreAfter, /^Tidak$/i, { allowLainnya: false, actionDelay: 350 });
    }

    await assertZeroInvalidFeedback(page, 'Step 4 (Daftar Keluarga)');
    await clickSelanjutnyaAndWait(page, '/ringkasan', this.config.stepTimeoutMs);
  }

  async finalizeRingkasan(page, item, { dryRun }) {
    logInfo(`[Step 5] Fail-Safe Review /ringkasan KK ${item.no_kk}`);
    await assertZeroInvalidFeedback(page, 'Ringkasan (/ringkasan)');

    const kirimDataBtn = page.locator('button:has-text("Kirim Data")').first();
    await kirimDataBtn.waitFor({ state: 'visible', timeout: this.config.stepTimeoutMs });
    if (await kirimDataBtn.isDisabled().catch(() => false)) {
      throw new FailSafeError('Tombol "Kirim Data" di /ringkasan masih nonaktif (masih ada bagian belum lengkap).');
    }

    if (dryRun) {
      const shot = await saveScreenshot(page, `dryrun_ringkasan_${item.no_kk}`);
      logWarn(`[DRY-RUN] Form lengkap s.d. /ringkasan, berhenti aman sebelum Kirim Data. Screenshot: ${shot}`);
      return { submitted: false, screenshot: shot };
    }

    await kirimDataBtn.click();
    const modal = page.locator('.modal.fade.show').first();
    await modal.waitFor({ state: 'visible', timeout: this.config.stepTimeoutMs });

    for (const idSel of ['#agree1', '#agree2', '#agree3']) {
      const chk = modal.locator(idSel).first();
      await chk.waitFor({ state: 'visible', timeout: 5000 });
      if (!(await chk.isChecked().catch(() => false))) {
        await chk.check();
      }
    }

    const finalKirimBtn = modal.locator('button:has-text("Kirim")').last();
    await finalKirimBtn.click();

    await page
      .locator('text=/Data berhasil disubmit/i')
      .first()
      .waitFor({ state: 'visible', timeout: 30000 });

    const shot = await saveScreenshot(page, `submitted_${item.no_kk}`);
    logInfo(`BPS konfirmasi sukses: "Data berhasil disubmit" untuk KK ${item.no_kk}`);
    return { submitted: true, screenshot: shot };
  }

  async fillAllSteps(bpsPage, item, photoFiles, { dryRun = false } = {}) {
    await this.fillStep1Keluarga(bpsPage, item);
    await this.fillStep2Perumahan(bpsPage, item, photoFiles);
    await this.fillStep3Aset(bpsPage, item);
    await this.fillStep4Anggota(bpsPage, item);
    return this.finalizeRingkasan(bpsPage, item, { dryRun });
  }
}
