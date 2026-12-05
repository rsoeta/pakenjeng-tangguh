import {
  buildMemberSyncDiff,
  buildSlsRegex,
  computeAgeYears,
  formatMemberSyncSummary,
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
  matchCarouselMember,
  normalizeText,
  parseAsetQty,
  parseCarouselCardIdentity,
  parseDecimal,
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

function randomInt(min, max) {
  return Math.floor(Math.random() * (max - min + 1)) + min;
}

async function pauseAction(page, delayMs = 700) {
  const jitter = randomInt(Math.round(delayMs * 0.8), Math.round(delayMs * 1.25));
  await page.waitForTimeout(Math.max(150, jitter));
}

async function scrollCenter(locator) {
  await locator
    .evaluate((el) => el.scrollIntoView({ block: 'center', behavior: 'smooth' }))
    .catch(() => {});
  await new Promise((r) => setTimeout(r, 220));
}

export async function findVisibleCard(page, matcher, timeoutMs = 8000) {
  const cards = page.locator('.question-card-filled, .question-card');
  const deadline = Date.now() + timeoutMs;

  while (Date.now() < deadline) {
    const count = await cards.count();
    for (let i = 0; i < count; i++) {
      const card = cards.nth(i);
      if (!(await card.isVisible().catch(() => false))) continue;
      const qLoc = card.locator('.question').first();
      const qCount = await qLoc.count().catch(() => 0);
      const qText = qCount > 0
        ? await qLoc.innerText({ timeout: 500 }).catch(() => '')
        : await card.innerText({ timeout: 500 }).catch(() => '');
      if (matchTarget(qText, matcher)) {
        if (qCount > 0) {
          const cleanQ = qText.replace(/\s+/g, ' ').trim();
          if (cleanQ) {
            const anchored = cards.filter({ has: page.locator('.question', { hasText: cleanQ }) });
            if ((await anchored.count().catch(() => 0)) === 1) {
              return anchored.first();
            }
          }
          if (matcher instanceof RegExp) {
            const anchoredRe = cards.filter({ has: page.locator('.question', { hasText: matcher }) });
            if ((await anchoredRe.count().catch(() => 0)) === 1) {
              return anchoredRe.first();
            }
          }
        }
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
  if (contains) return contains.lbl;

  // 5. Fallback compact (abaikan spasi dan garis miring, mis. "Orang tua/mertua" vs "Orangtua/mertua")
  const compact = (s) => normalizeText(s).replace(/[\s/]+/g, '');
  const targetCompact = compact(targetNorm);
  if (targetCompact.length >= 4) {
    const compactExact = candidates.find((c) => compact(c.norm) === targetCompact);
    if (compactExact) return compactExact.lbl;
    const compactContains = candidates.find((c) => compact(c.norm).includes(targetCompact));
    if (compactContains) return compactContains.lbl;
  }

  return null;
}

async function getCheckedLabelTextInCard(page, card) {
  if (!card) return '';
  const checked = card.locator('input[type="radio"]:checked').first();
  if ((await checked.count().catch(() => 0)) === 0) return '';
  const id = await checked.getAttribute('id').catch(() => '');
  if (id) {
    const safeId = id.replace(/\\/g, '\\\\').replace(/"/g, '\\"');
    const lbl = card.locator(`label[for="${safeId}"]`).first();
    if ((await lbl.count().catch(() => 0)) > 0) {
      return (await lbl.innerText().catch(() => '')).trim();
    }
  }
  const parentLbl = checked.locator('xpath=ancestor::label[1]').first();
  if ((await parentLbl.count().catch(() => 0)) > 0) {
    return (await parentLbl.innerText().catch(() => '')).trim();
  }
  return '';
}

async function pickOptionInOpenModal(page, modal, target, searchHint = '', actionDelay = 350, waitGetResponse = false) {
  const searchQuery =
    searchHint ||
    (target instanceof RegExp ? target.source.replace(/[\^$\\b*+?()[\]{}|]/g, ' ').trim() : String(target));

  const searchInput = modal.locator('input[placeholder^="Cari"]').first();
  const hasSearchInput = await searchInput.isVisible().catch(() => false);
  if (hasSearchInput) {
    await searchInput.click().catch(() => {});
    await searchInput.fill('');
    if (searchQuery) {
      await searchInput.pressSequentially(searchQuery, { delay: randomInt(25, 45) });
      await searchInput.dispatchEvent('input');
    }
    await pauseAction(page, Math.max(350, actionDelay));
  }

  let optionLbl = null;
  const optDeadline = Date.now() + (hasSearchInput && searchQuery ? 2200 : 4500);
  while (!optionLbl && Date.now() < optDeadline) {
    optionLbl = await selectBestLabelOption(modal.locator('label.radio.options, label'), target);
    if (!optionLbl) await pauseAction(page, 250);
  }

  // Fallback jika filter pencarian Cari menyaring menjadi 0 hasil karena perbedaan ejaan/spasi
  if (!optionLbl && hasSearchInput && searchQuery) {
    await searchInput.fill('').catch(() => {});
    await searchInput.dispatchEvent('input').catch(() => {});
    await pauseAction(page, Math.max(350, actionDelay));
    const clearDeadline = Date.now() + 2200;
    while (!optionLbl && Date.now() < clearDeadline) {
      optionLbl = await selectBestLabelOption(modal.locator('label.radio.options, label'), target);
      if (!optionLbl) await pauseAction(page, 250);
    }
  }

  if (!optionLbl) {
    const modalLabels = modal.locator('label.radio.options, label');
    const modalTexts = [];
    const mCount = await modalLabels.count().catch(() => 0);
    for (let i = 0; i < Math.min(mCount, 15); i++) {
      const t = (await modalLabels.nth(i).innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
      if (t) modalTexts.push(t);
    }
    logWarn(`[Modal Lainnya] Opsi "${target}" tidak ditemukan (opsi dalam modal: ${modalTexts.join(', ') || 'kosong'})`);
    const backBtn = modal.locator('button:has-text("kembali"), button:has-text("Kembali")').first();
    if (await backBtn.isVisible().catch(() => false)) {
      await backBtn.click();
      await modal.waitFor({ state: 'hidden', timeout: 4000 }).catch(() => {});
    }
    return false;
  }

  await optionLbl.click();
  await pauseAction(page, 250);
  const pilihBtn = modal.locator('button:has-text("Pilih")').first();
  await pilihBtn.waitFor({ state: 'visible', timeout: 3000 }).catch(() => {});
  const respPromise = waitGetResponse
    ? page
        .waitForResponse((r) => r.url().includes('bps.go.id') && r.request().method() === 'GET', { timeout: 6500 })
        .catch(() => null)
    : Promise.resolve(null);
  await pilihBtn.click();
  await modal.waitFor({ state: 'hidden', timeout: 8000 }).catch(() => {});
  await respPromise;
  await pauseAction(page, actionDelay);
  return true;
}

async function selectViaLainnyaModal(page, card, target, searchHint = '', actionDelay = 350, waitGetResponse = false) {
  // Cari tombol/label modal "Lainnya" (prioritaskan label paling akhir), bukan radio inline "Lainnya (tidak ada dalam daftar)"
  const lainnyaLabels = card.locator('label:has-text("Lainnya")');
  const lCount = await lainnyaLabels.count();
  let lainnyaLbl = null;
  for (let i = lCount - 1; i >= 0; i--) {
    const lbl = lainnyaLabels.nth(i);
    if (!(await lbl.isVisible().catch(() => false))) continue;
    const txt = normalizeText(await lbl.innerText().catch(() => ''));
    if (txt.includes('tidak ada dalam daftar')) continue;
    lainnyaLbl = lbl;
    break;
  }
  if (!lainnyaLbl) {
    return false;
  }

  await lainnyaLbl.click();
  const modal = page.locator('.modal.fade.show').first();
  await modal.waitFor({ state: 'visible', timeout: 8000 });

  return await pickOptionInOpenModal(page, modal, target, searchHint, actionDelay, waitGetResponse);
}

async function isLabelInputChecked(scope, lbl) {
  if (!lbl || !scope) return false;
  const forId = await lbl.getAttribute('for').catch(() => '');
  if (forId) {
    const safeId = forId.replace(/\\/g, '\\\\').replace(/"/g, '\\"');
    const linked = scope.locator(`[id="${safeId}"]`).first();
    if ((await linked.count().catch(() => 0)) > 0) {
      return await linked.isChecked({ timeout: 800 }).catch(() => false);
    }
  }
  const nested = lbl.locator('input[type="checkbox"], input[type="radio"]').first();
  if ((await nested.count().catch(() => 0)) > 0) {
    return await nested.isChecked({ timeout: 800 }).catch(() => false);
  }
  return false;
}

async function isModalOptionActive(modal, optionLbl) {
  if (!optionLbl) return false;
  const cls = (await optionLbl.getAttribute('class').catch(() => '')) || '';
  if (/\boptions-active\b|\bactive\b|\bselected\b/i.test(cls)) {
    return true;
  }
  return await isLabelInputChecked(modal, optionLbl);
}

async function isKronisModalTriggerLabel(lbl) {
  if (!lbl) return false;
  if (typeof lbl.locator === 'function') {
    const hasIcon = (await lbl.locator('.vue-feather--chevron-down, svg').count().catch(() => 0)) > 0;
    if (hasIcon) return true;
  }
  const forAttr = (await lbl.getAttribute('for').catch(() => '')) || '';
  const norm = normalizeText(await lbl.innerText().catch(() => ''));
  if (!forAttr && (norm === 'lainnya' || /^lainnya\s*\+?$/.test(norm))) {
    return true;
  }
  return false;
}

async function findOuterKronisLabel(kronisCard, target, { allowRenderedLainnya = false } = {}) {
  const labelsLocator = kronisCard.locator('label');
  const count = await labelsLocator.count();
  const candidates = [];

  for (let i = 0; i < count; i++) {
    const lbl = labelsLocator.nth(i);
    if (!(await lbl.isVisible().catch(() => false))) continue;
    const text = (await lbl.innerText().catch(() => '')).trim();
    const norm = normalizeText(text);
    if (!norm) continue;
    // Tombol pembuka modal "Lainnya +" / "Lainnya ⌄" di kartu luar BUKAN checkbox jawaban "Lainnya"
    if (norm === 'lainnya' || /^lainnya\s*\+?$/.test(norm)) {
      if (!allowRenderedLainnya) continue;
      if (await isKronisModalTriggerLabel(lbl)) continue;
    }
    candidates.push({ lbl, text, norm });
  }

  const targetNorm = normalizeText(target);
  if (!targetNorm) return null;

  const exact = candidates.find((c) => c.norm === targetNorm);
  if (exact) return exact.lbl;

  const prefix = candidates.find((c) => c.norm.startsWith(targetNorm));
  if (prefix) return prefix.lbl;

  const boundaryRe = new RegExp(`\\b${escapeRegExp(targetNorm)}\\b`, 'i');
  const boundary = candidates.find((c) => boundaryRe.test(c.norm));
  if (boundary) return boundary.lbl;

  const contains = candidates.find((c) => c.norm.includes(targetNorm));
  return contains ? contains.lbl : null;
}

export async function selectKronisInCard(page, kronisCard, penyakitList, actionDelay = 350, memberName = '') {
  if (!kronisCard) return;
  const uniqueList = [...new Set((Array.isArray(penyakitList) ? penyakitList : []).map((p) => String(p || '').trim()).filter(Boolean))];
  if (uniqueList.length === 0) return;

  await scrollCenter(kronisCard);

  const isTidakAdaOnly = uniqueList.length === 1 && normalizeText(uniqueList[0]) === 'tidak ada';
  if (isTidakAdaOnly) {
    const tidakAdaLbl = await findOuterKronisLabel(kronisCard, 'Tidak Ada');
    if (tidakAdaLbl && !(await isLabelInputChecked(page, tidakAdaLbl))) {
      await tidakAdaLbl.click();
      await pauseAction(page, 200);
    }
    return;
  }

  const modalTargets = [];
  for (const penyakit of uniqueList) {
    if (normalizeText(penyakit) === 'tidak ada') continue;
    if (normalizeText(penyakit) === 'lainnya') {
      const existingLainnya = await findOuterKronisLabel(kronisCard, 'Lainnya', { allowRenderedLainnya: true });
      if (existingLainnya && (await isLabelInputChecked(page, existingLainnya))) {
        continue;
      }
      modalTargets.push('Lainnya');
      continue;
    }

    const outerLbl = await findOuterKronisLabel(kronisCard, penyakit);
    if (outerLbl) {
      if (!(await isLabelInputChecked(page, outerLbl))) {
        await outerLbl.click();
        await pauseAction(page, 200);
      }
    } else {
      modalTargets.push(penyakit);
    }
  }

  if (modalTargets.length > 0) {
    const triggerLbl = kronisCard.locator('label:has-text("Lainnya")').last();
    if (!(await triggerLbl.isVisible().catch(() => false))) {
      throw new FailSafeError(
        `Opsi "${modalTargets.join(', ')}" tidak ditemukan pada Keluhan Kesehatan Kronis (${memberName}) dan tombol Lainnya tidak tersedia.`
      );
    }

    logInfo(`[Step 4] Membuka modal Lainnya Keluhan Kronis (${memberName || '-'}): ${modalTargets.join(', ')}`);
    await triggerLbl.click();
    const modal = page.locator('.modal.fade.show').first();
    try {
      await modal.waitFor({ state: 'visible', timeout: 8000 });
    } catch {
      throw new FailSafeError(
        `Modal "Lainnya" Keluhan Kesehatan Kronis (${memberName}) tidak terbuka untuk memilih "${modalTargets.join(', ')}".`
      );
    }

    const closeModalSafely = async () => {
      const backBtn = modal.locator('button:has-text("kembali"), button:has-text("Kembali"), button:has-text("Tutup"), .btn-close').first();
      if (await backBtn.isVisible().catch(() => false)) {
        await backBtn.click().catch(() => {});
        await modal.waitFor({ state: 'hidden', timeout: 4000 }).catch(() => {});
      }
    };

    try {
      const searchInput = modal.locator('input[placeholder^="Cari"]').first();
      const hasSearch = await searchInput.isVisible().catch(() => false);
      const modalOptionLocator = modal.locator('label.options, label.options-active, label.checkbox.options, label.radio.options, label');
      const modalFallbackLocator = modal.locator('.options, .options-active, li');
      const findOptionInModal = async (target, timeoutMs) => {
        let found = null;
        const deadline = Date.now() + timeoutMs;
        while (!found && Date.now() < deadline) {
          found = await selectBestLabelOption(modalOptionLocator, target);
          if (!found) {
            found = await selectBestLabelOption(modalFallbackLocator, target);
          }
          if (!found) await pauseAction(page, 250);
        }
        return found;
      };
      const unmatched = [];

      for (const target of modalTargets) {
        // Cari langsung terlebih dahulu tanpa mengetik ke "Cari" karena 13 opsi Kronis sudah tampil langsung
        let optionLbl = await findOptionInModal(target, 1200);

        if (!optionLbl && hasSearch) {
          await searchInput.click().catch(() => {});
          await searchInput.fill('');
          await searchInput.pressSequentially(target, { delay: randomInt(25, 45) });
          await searchInput.dispatchEvent('input');
          await pauseAction(page, Math.max(300, actionDelay));
          optionLbl = await findOptionInModal(target, 2500);

          if (!optionLbl) {
            await searchInput.fill('').catch(() => {});
            await searchInput.dispatchEvent('input').catch(() => {});
            await pauseAction(page, Math.max(300, actionDelay));
            optionLbl = await findOptionInModal(target, 1500);
          }
        }

        if (!optionLbl) {
          unmatched.push(target);
          continue;
        }

        const alreadyActive = await isModalOptionActive(modal, optionLbl);
        logInfo(`[Step 4] Memilih opsi modal Keluhan Kronis (${memberName || '-'}): "${target}" (active=${alreadyActive})`);
        if (!alreadyActive) {
          await optionLbl.scrollIntoViewIfNeeded().catch(() => {});
          try {
            await optionLbl.click({ timeout: 4000 });
          } catch {
            await optionLbl.evaluate((el) => el.click());
          }
          await pauseAction(page, 250);

          let nowActive = await isModalOptionActive(modal, optionLbl);
          if (!nowActive) {
            await optionLbl.evaluate((el) => el.click()).catch(() => {});
            await pauseAction(page, 250);
            nowActive = await isModalOptionActive(modal, optionLbl);
          }

          const clsAfter = (await optionLbl.getAttribute('class').catch(() => '')) || '';
          if (!nowActive && /\boptions\b/i.test(clsAfter)) {
            logWarn(`[Step 4] Opsi "${target}" di modal Keluhan Kronis (${memberName || '-'}) gagal aktif (class="${clsAfter}").`);
            await closeModalSafely();
            throw new FailSafeError(
              `Opsi "${target}" pada modal Keluhan Kesehatan Kronis (${memberName}) gagal menjadi aktif (class="${clsAfter}").`
            );
          }
        }
      }

      if (unmatched.length > 0) {
        await closeModalSafely();
        throw new FailSafeError(
          `Opsi "${unmatched.join(', ')}" tidak ditemukan pada modal Keluhan Kesehatan Kronis (${memberName}).`
        );
      }

      const pilihBtn = modal
        .locator('button.btn-regsosek-bg-blue:has-text("Pilih"), button:text-is("Pilih"), button:has-text("Pilih")')
        .last();
      await pilihBtn.waitFor({ state: 'visible', timeout: 3000 }).catch(() => {});
      await pilihBtn.scrollIntoViewIfNeeded().catch(() => {});
      logInfo(`[Step 4] Menekan tombol Pilih pada modal Keluhan Kronis (${memberName || '-'})`);
      try {
        await pilihBtn.click({ timeout: 5000 });
      } catch {
        await pilihBtn.evaluate((el) => el.click());
      }

      let modalClosed = await modal
        .waitFor({ state: 'hidden', timeout: 5000 })
        .then(() => true)
        .catch(() => false);

      if (!modalClosed) {
        await pilihBtn.evaluate((el) => el.click()).catch(() => {});
        modalClosed = await modal
          .waitFor({ state: 'hidden', timeout: 3000 })
          .then(() => true)
          .catch(() => false);
      }

      if (!modalClosed) {
        await closeModalSafely();
        throw new FailSafeError(
          `Tombol "Pilih" pada modal Keluhan Kesehatan Kronis (${memberName}) gagal menutup modal untuk "${modalTargets.join(', ')}".`
        );
      }
      await pauseAction(page, actionDelay);
    } catch (err) {
      await closeModalSafely();
      if (err instanceof FailSafeError) throw err;
      throw new FailSafeError(
        `Gagal memilih "${modalTargets.join(', ')}" pada modal Keluhan Kesehatan Kronis (${memberName}): ${err.message}`
      );
    }
  }

  // Pastikan pil "Tidak Ada" tidak ikut tercentang bila ada keluhan penyakit kronis lain
  const tidakAdaLbl = await findOuterKronisLabel(kronisCard, 'Tidak Ada');
  const tidakAdaChecked = tidakAdaLbl ? await isLabelInputChecked(page, tidakAdaLbl) : false;

  let anyOtherChecked = false;
  const checkDeadline = Date.now() + 1500;
  while (!anyOtherChecked) {
    const allOuterLabels = kronisCard.locator('label');
    const outerCount = await allOuterLabels.count().catch(() => 0);
    for (let i = 0; i < outerCount; i++) {
      const lbl = allOuterLabels.nth(i);
      if (!(await lbl.isVisible().catch(() => false))) continue;
      if (await isKronisModalTriggerLabel(lbl)) continue;
      const normTxt = normalizeText(await lbl.innerText().catch(() => ''));
      if (!normTxt || normTxt === 'tidak ada') continue;
      if (await isLabelInputChecked(page, lbl)) {
        anyOtherChecked = true;
        break;
      }
    }
    if (!anyOtherChecked) {
      const checkedBoxes = kronisCard.locator('input[type="checkbox"]:checked');
      const checkedCount = await checkedBoxes.count().catch(() => 0);
      if (checkedCount > (tidakAdaChecked ? 1 : 0)) {
        anyOtherChecked = true;
      }
    }
    if (anyOtherChecked || Date.now() >= checkDeadline) break;
    await pauseAction(page, 200);
  }

  if (!anyOtherChecked) {
    throw new FailSafeError(
      `Keluhan Kesehatan Kronis (${memberName}) gagal menyimpan pilihan "${uniqueList.join(', ')}" di Form BPS.`
    );
  }

  if (tidakAdaLbl && tidakAdaChecked) {
    await tidakAdaLbl.click();
    await pauseAction(page, 200);
  }
}

export async function selectRadioInCard(page, card, target, options = {}) {
  const {
    allowLainnya = true,
    forceConfirm = false,
    searchHint = '',
    actionDelay = 350,
    labelForError = '',
    waitGetResponse = false,
  } = options;
  if (!card) {
    throw new FailSafeError(`Kartu pertanyaan "${labelForError || target}" tidak ditemukan di form BPS.`);
  }

  await scrollCenter(card);
  await card.locator('label').first().waitFor({ state: 'visible', timeout: 2000 }).catch(() => {});

  let directLbl = await selectBestLabelOption(card.locator('label'), target);
  if (!directLbl) {
    await pauseAction(page, 350);
    directLbl = await selectBestLabelOption(card.locator('label'), target);
  }

  if (directLbl) {
    const forId = await directLbl.getAttribute('for');
    let alreadyChecked = false;
    let linkedVal = '';
    if (forId) {
      const safeId = forId.replace(/\\/g, '\\\\').replace(/"/g, '\\"');
      const linkedInput = page.locator(`[id="${safeId}"]`).first();
      if ((await linkedInput.count().catch(() => 0)) > 0) {
        alreadyChecked = await linkedInput.isChecked({ timeout: 800 }).catch(() => false);
        linkedVal = (await linkedInput.getAttribute('value').catch(() => '')) || '';
      }
    }

    const directTextNorm = normalizeText(await directLbl.innerText().catch(() => ''));
    const linkedValNorm = normalizeText(linkedVal);
    const isLikelyLainnyaTrigger = allowLainnya && (linkedValNorm === 'lainnya' || /^lainnya\s*[+∨v▾▼]?$/.test(directTextNorm));

    if (allowLainnya && linkedValNorm === 'lainnya') {
      const ok = await selectViaLainnyaModal(page, card, target, searchHint, actionDelay, waitGetResponse);
      if (ok) return true;
    } else {
      if (!alreadyChecked || forceConfirm || isLikelyLainnyaTrigger) {
        const respPromise = waitGetResponse
          ? page
              .waitForResponse((r) => r.url().includes('bps.go.id') && r.request().method() === 'GET', { timeout: 6500 })
              .catch(() => null)
          : Promise.resolve(null);
        await directLbl.click();

        if (isLikelyLainnyaTrigger) {
          const modal = page.locator('.modal.fade.show').first();
          const modalOpened = await modal.waitFor({ state: 'visible', timeout: 1000 }).then(() => true).catch(() => false);
          if (modalOpened) {
            const ok = await pickOptionInOpenModal(page, modal, target, searchHint, actionDelay, waitGetResponse);
            await respPromise;
            if (ok) return true;
            const availModal = await card.locator('label').allInnerTexts().catch(() => []);
            throw new FailSafeError(
              `Opsi "${target}" tidak ditemukan pada modal pertanyaan "${labelForError}" (opsi terlihat: ${availModal.map((s) => s.trim()).filter(Boolean).join(', ') || 'kosong'}).`
            );
          }
        }

        await respPromise;
        await pauseAction(page, actionDelay);
      }
      return true;
    }
  }

  if (allowLainnya) {
    const ok = await selectViaLainnyaModal(page, card, target, searchHint, actionDelay, waitGetResponse);
    if (ok) return true;
  }

  const avail = await card.locator('label').allInnerTexts().catch(() => []);
  throw new FailSafeError(
    `Opsi "${target}" tidak ditemukan pada pertanyaan "${labelForError}" (opsi terlihat: ${avail.map((s) => s.trim()).filter(Boolean).join(', ') || 'kosong'}).`
  );
}

async function fillTextInputOnly(page, card, value, inputIndex = 0) {
  if (!card) return false;
  await scrollCenter(card);
  const input = card
    .locator('input:not([type="radio"]):not([type="checkbox"]):not([type="file"]), textarea')
    .nth(inputIndex);
  try {
    await input.waitFor({ state: 'visible', timeout: 2500 });
  } catch {
    return false;
  }
  if (await input.isDisabled().catch(() => false)) return false;

  const strVal = String(value ?? '').trim();
  await input.click().catch(() => {});
  await input.fill('');
  if (strVal.length > 0 && strVal.length <= 36) {
    await input.pressSequentially(strVal, { delay: randomInt(32, 62) });
  } else {
    await input.fill(strVal);
  }
  await input.dispatchEvent('input');
  await input.dispatchEvent('change');
  await pauseAction(page, 320);

  // Fallback jika input bermasker (seperti 1111-1111-1111-1111) menolak isi awal
  const actual = await input.inputValue().catch(() => '');
  if (strVal !== '' && actual.replace(/\D+/g, '') === '' && /^\d+$/.test(strVal)) {
    await input.click();
    await input.fill('');
    await input.pressSequentially(strVal, { delay: randomInt(40, 70) });
    await input.dispatchEvent('change');
    await pauseAction(page, 280);
  }
  return true;
}

async function clickCardSave(page, card, actionDelay = 350) {
  if (!card) return false;
  const saveBtn = card.locator('button.btn-regsosek:has-text("Simpan"), button:has-text("Simpan")').first();
  if ((await saveBtn.isVisible().catch(() => false)) && !(await saveBtn.isDisabled().catch(() => false))) {
    await saveBtn.click();
    await pauseAction(page, actionDelay);
    return true;
  }
  return false;
}

async function fillTextAndSave(page, card, value, inputIndex = 0, actionDelay = 350) {
  const filled = await fillTextInputOnly(page, card, value, inputIndex);
  if (!filled) return false;
  await clickCardSave(page, card, actionDelay);
  return true;
}

const BPS_VALIDATION_ALERT_RE =
  /wajib diisi|harus diisi|tidak boleh kosong|belum lengkap|tidak valid|tidak sesuai|tidak padan|tidak ditemukan|telah terdaftar|sudah terdaftar|nomor induk kependudukan|kartu keluarga|nomor\s*kk|adminduk|capil|dukcapil|minimal\s+rp|maksimal\s+rp|pengeluaran.*wajib|gagal menyimpan|kesalahan validasi/i;
const BPS_SUCCESS_MODAL_RE = /(?<!tidak\s)(?<!belum\s)(?<!gagal\s)\b(berhasil|sukses|tersimpan)\b/i;

export async function collectBpsValidationAlerts(page, opts = {}) {
  const { scopeCard = null } = opts || {};
  const inlineRoot = scopeCard || page;
  const errs = [];
  const seen = new Set();
  const pushUnique = (rawText) => {
    const clean = String(rawText || '').replace(/\s+/g, ' ').trim();
    if (!clean) return;
    const key = clean.toLowerCase();
    if (!seen.has(key)) {
      seen.add(key);
      errs.push(clean);
    }
  };

  // 1. Pesan inline .invalid-feedback yang terlihat (dibatasi ke scopeCard bila diberikan)
  const feedbacks = inlineRoot.locator('.invalid-feedback');
  const fbCount = await feedbacks.count().catch(() => 0);
  for (let i = 0; i < fbCount; i++) {
    const fb = feedbacks.nth(i);
    if (await fb.isVisible().catch(() => false)) {
      pushUnique(await fb.innerText().catch(() => ''));
    }
  }

  // 1b. Pesan inline tambahan pada kartu/scope (.text-danger, .error-message, .invalid-tooltip)
  const inlineAlerts = inlineRoot.locator('.text-danger, .error-message, .invalid-tooltip');
  const inlineCount = await inlineAlerts.count().catch(() => 0);
  for (let i = 0; i < inlineCount; i++) {
    const el = inlineAlerts.nth(i);
    if (!(await el.isVisible().catch(() => false))) continue;
    const txt = (await el.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
    if (txt && BPS_VALIDATION_ALERT_RE.test(txt) && !BPS_SUCCESS_MODAL_RE.test(txt)) {
      pushUnique(txt);
    }
  }

  // 2. Alert/Toast/SweetAlert global BPS yang berisi pesan validasi wajib diisi / Capil / error
  const globalAlertSelectors =
    '.alert-danger, .alert-warning, [role="alert"], .toast.show, .Toastify__toast, .swal2-popup .swal2-html-container, .swal2-popup .swal2-title, .v-toast, .noty_body';
  const alerts = page.locator(globalAlertSelectors);
  const alertCount = await alerts.count().catch(() => 0);
  for (let i = 0; i < alertCount; i++) {
    const el = alerts.nth(i);
    if (!(await el.isVisible().catch(() => false))) continue;
    const txt = (await el.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
    if (txt && BPS_VALIDATION_ALERT_RE.test(txt) && !BPS_SUCCESS_MODAL_RE.test(txt)) {
      pushUnique(txt);
    }
  }

  // 3. Modal alert/dialog Bootstrap (.modal.fade.show) yang menampilkan error validasi
  const modals = page.locator('.modal.fade.show');
  const modalCount = await modals.count().catch(() => 0);
  for (let i = 0; i < modalCount; i++) {
    const modal = modals.nth(i);
    if (!(await modal.isVisible().catch(() => false))) continue;
    const bodyText = await modal.locator('.modal-body').first().innerText().catch(() => '');
    const fallbackText = bodyText.trim() ? bodyText : await modal.locator('.modal-content').first().innerText().catch(() => '');
    const txt = String(fallbackText || '').replace(/\s+/g, ' ').trim();
    if (txt && BPS_VALIDATION_ALERT_RE.test(txt) && !BPS_SUCCESS_MODAL_RE.test(txt)) {
      pushUnique(txt);
    }
  }

  return errs;
}

async function assertZeroInvalidFeedback(page, stepName, opts = {}) {
  const errs = await collectBpsValidationAlerts(page, opts);

  if (errs.length > 0) {
    throw new FailSafeError(`${stepName} masih memiliki error validasi BPS: ${errs.join(' | ')}`);
  }
}

async function dismissSaveDialogIfAny(page, waitMs = 4500, stepName = '') {
  const modal = page.locator('.modal.fade.show').first();
  try {
    await modal.waitFor({ state: 'visible', timeout: waitMs });
  } catch {
    return false;
  }

  const bodyText = await modal.locator('.modal-body').first().innerText().catch(() => '');
  const rawModalText = bodyText.trim() ? bodyText : await modal.innerText().catch(() => '');
  const cleanModalText = String(rawModalText || '').replace(/\s+/g, ' ').trim();
  if (cleanModalText && BPS_VALIDATION_ALERT_RE.test(cleanModalText) && !BPS_SUCCESS_MODAL_RE.test(cleanModalText)) {
    throw new FailSafeError(`${stepName ? `${stepName} ` : ''}masih memiliki error validasi BPS: ${cleanModalText}`);
  }

  const okBtn = modal
    .locator('button:has-text("Tutup"), button:has-text("Oke"), button:has-text("OK"), button:has-text("Ya")')
    .first();
  if (await okBtn.isVisible().catch(() => false)) {
    await okBtn.click();
    await modal.waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});
    await pauseAction(page, 450);
    return true;
  }
  return false;
}

export async function clickSelanjutnyaAndWait(page, nextUrlPart, timeoutMs, btnSelector = 'button:has-text("Selanjutnya")', stepName = '') {
  const stepLabel = stepName || `Halaman sebelum ${nextUrlPart}`;
  const nextBtn = page.locator(btnSelector).last();
  await nextBtn.waitFor({ state: 'visible', timeout: timeoutMs });
  await scrollCenter(nextBtn);
  if (await nextBtn.isDisabled().catch(() => false)) {
    throw new FailSafeError(`Tombol navigasi menuju ${nextUrlPart} masih nonaktif (masih ada field wajib belum lengkap).`);
  }
  await nextBtn.click();

  if (!page.url().includes(nextUrlPart)) {
    await pauseAction(page, 600);
    if (!page.url().includes(nextUrlPart)) {
      const immediateErrs = await collectBpsValidationAlerts(page);
      if (immediateErrs.length > 0 && !page.url().includes(nextUrlPart)) {
        throw new FailSafeError(`${stepLabel} masih memiliki error validasi BPS: ${immediateErrs.join(' | ')}`);
      }
    }
  }

  // Jika BPS menampilkan modal konfirmasi simpan sebelum berpindah URL, tutup otomatis lalu cek lagi
  for (let i = 0; i < 2; i++) {
    if (page.url().includes(nextUrlPart)) break;
    const dismissed = await dismissSaveDialogIfAny(page, 3000, stepLabel);
    if (!dismissed) break;
    if (!page.url().includes(nextUrlPart) && (await nextBtn.isVisible().catch(() => false))) {
      if (!(await nextBtn.isDisabled().catch(() => false))) {
        await nextBtn.click().catch(() => {});
        await pauseAction(page, 450);
      }
    }
    if (!page.url().includes(nextUrlPart)) {
      const modalAfterErrs = await collectBpsValidationAlerts(page);
      if (modalAfterErrs.length > 0 && !page.url().includes(nextUrlPart)) {
        throw new FailSafeError(`${stepLabel} masih memiliki error validasi BPS: ${modalAfterErrs.join(' | ')}`);
      }
    }
  }

  try {
    await page.waitForURL((u) => u.toString().includes(nextUrlPart), { timeout: timeoutMs });
  } catch (waitErr) {
    if (!page.url().includes(nextUrlPart)) {
      const lateErrs = await collectBpsValidationAlerts(page);
      if (lateErrs.length > 0 && !page.url().includes(nextUrlPart)) {
        throw new FailSafeError(`${stepLabel} masih memiliki error validasi BPS: ${lateErrs.join(' | ')}`);
      }
    }
    throw waitErr;
  }
  await page.waitForSelector('.question-card-filled, .question-card, .card', { timeout: timeoutMs });
  await pauseAction(page, 600);
}

async function readLocatorTextWithFallback(locator, timeoutMs = 1000) {
  const inner = await locator.innerText({ timeout: timeoutMs }).catch(() => '');
  if (inner && inner.trim()) return inner;
  return (await locator.textContent({ timeout: timeoutMs }).catch(() => '')) || '';
}

export async function collectCarouselSnapshot(slideCards) {
  const snapshot = [];
  const count = await slideCards.count().catch(() => 0);

  for (let i = 0; i < count; i++) {
    const card = slideCards.nth(i);
    const detailText = await readLocatorTextWithFallback(card.locator('.detail-card').first(), 1000);
    const cardText = detailText.trim()
      ? detailText
      : await readLocatorTextWithFallback(card, 1000);
    const { nik, nama } = parseCarouselCardIdentity(cardText);
    const maskedNik = nik.length > 8 ? `${nik.slice(0, 6)}******${nik.slice(-4)}` : nik;

    const konfirmasiBtn = card.locator('button:has-text("Konfirmasi Keberadaan")').first();
    const ubahBtn = card.locator('button:has-text("Ubah")').first();
    const hasKonfirmasiBtn = (await konfirmasiBtn.count().catch(() => 0)) > 0;
    const hasUbahBtn = !hasKonfirmasiBtn && (await ubahBtn.count().catch(() => 0)) > 0;

    let buttonText = '';
    if (hasKonfirmasiBtn) {
      buttonText = 'Konfirmasi Keberadaan';
    } else if (hasUbahBtn) {
      buttonText = 'Ubah';
    } else {
      buttonText = (await readLocatorTextWithFallback(card.locator('button').first(), 600)).replace(/\s+/g, ' ').trim();
    }

    snapshot.push({
      idx: i,
      nik,
      maskedNik,
      nama,
      isUnconfirmed: hasKonfirmasiBtn,
      buttonText,
    });
  }

  return snapshot;
}

export async function collectUnconfirmedCarouselMembers(slideCards) {
  const snapshot = await collectCarouselSnapshot(slideCards);
  const unconfirmed = [];
  const seen = new Set();

  for (const item of snapshot) {
    if (!item.isUnconfirmed) continue;
    const key = item.nik || normalizeText(item.nama) || `idx_${item.idx}`;
    if (seen.has(key)) continue;
    seen.add(key);

    let label = `kartu #${item.idx + 1}`;
    if (item.nama && item.maskedNik) {
      label = `"${item.nama}" (${item.maskedNik})`;
    } else if (item.nama) {
      label = `"${item.nama}"`;
    } else if (item.maskedNik) {
      label = `NIK ${item.maskedNik}`;
    }
    unconfirmed.push(label);
  }

  return unconfirmed;
}

export function resolveKepalaKeluargaMember(item) {
  const anggotaList = Array.isArray(item?.anggota) ? item.anggota : [];
  const rawPerumNama = String(item?.perumahan?.kepala_keluarga || item?.kepala_keluarga || '').trim();
  const perumNama = rawPerumNama && rawPerumNama !== '-' ? rawPerumNama : '';
  const perumNik = String(item?.perumahan?.nik_kepala_keluarga || item?.nik_kepala_keluarga || '').replace(/\D+/g, '');

  const byHub = anggotaList.find((m) => /kepala\s*keluarga/i.test(String(m?.hubungan || m?.identitas?.hubungan || '')));
  const byNik =
    perumNik.length === 16
      ? anggotaList.find((m) => String(m?.nik || m?.identitas?.nik || '').replace(/\D+/g, '') === perumNik)
      : null;
  const byNama = perumNama
    ? anggotaList.find((m) => normalizeText(m?.nama || m?.identitas?.nama || '') === normalizeText(perumNama))
    : null;
  const member = byHub || byNik || byNama || anggotaList[0] || null;

  const memberNama = String(member?.nama || member?.identitas?.nama || '').trim();
  const memberNik = String(member?.nik || member?.identitas?.nik || '').replace(/\D+/g, '');

  const nama = perumNama || memberNama;
  const nik = perumNik.length === 16 ? perumNik : memberNik.length === 16 ? memberNik : perumNik || memberNik;
  return { member, nama, nik };
}

function formatDateDmy(rawDate) {
  const s = String(rawDate || '').trim();
  if (!s) return '';
  const iso = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})/);
  if (iso) {
    return `${iso[3].padStart(2, '0')}-${iso[2].padStart(2, '0')}-${iso[1]}`;
  }
  const dmy = s.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
  if (dmy) {
    return `${dmy[1].padStart(2, '0')}-${dmy[2].padStart(2, '0')}-${dmy[3]}`;
  }
  return s;
}

async function isCardFilled(card) {
  if (!card) return false;
  const cls = await card.getAttribute('class').catch(() => '');
  return String(cls || '').split(/\s+/).includes('question-card-filled');
}

async function submitNikCardAndCheckCapil(page, nikCard, nikVal, stepLabel, actionDelay) {
  const cleanNik = String(nikVal || '').replace(/\D+/g, '');
  if (cleanNik.length !== 16) {
    throw new FailSafeError(`${stepLabel}: NIK di SINDEN kosong atau bukan 16 digit.`);
  }
  await fillTextInputOnly(page, nikCard, cleanNik, 0);
  const nikRespPromise = page
    .waitForResponse(
      (r) => r.url().includes('bps.go.id') && ['POST', 'PUT', 'GET'].includes(r.request().method()),
      { timeout: 6000 }
    )
    .catch(() => null);
  await clickCardSave(page, nikCard, actionDelay);
  await nikRespPromise;
  await pauseAction(page, 600);
  await assertZeroInvalidFeedback(page, stepLabel, { scopeCard: nikCard });

  const nikHasInvalid =
    (await nikCard.locator('.is-invalid, [aria-invalid="true"]').count().catch(() => 0)) > 0;
  if (nikHasInvalid) {
    await pauseAction(page, 600);
    await assertZeroInvalidFeedback(page, stepLabel, { scopeCard: nikCard });
    throw new FailSafeError(
      `${stepLabel} masih memiliki error validasi BPS: Nomor Induk Kependudukan tidak valid atau tidak sesuai dengan Nomor KK di Dukcapil.`
    );
  }
}

export class BpsFormFiller {
  constructor(config) {
    this.config = config;
  }

  async fillStep1Keluarga(page, item, { isNewFamily = false } = {}) {
    logInfo(`[Step 1] Mengisi Identitas Keluarga KK ${item.no_kk}${isNewFamily ? ' (Usulan Keluarga Baru)' : ''}`);
    const perum = item.perumahan || {};
    const wil = item.wilayah_nama || {};
    const geo = item.geo || {};
    const d = this.config.actionDelayMs;
    const kepalaInfo = resolveKepalaKeluargaMember(item);

    // 1. Kartu progresif Usulan Keluarga Baru & sinkronisasi Nama KK / NIK KK mengikuti SINDEN
    const namaKepalaCard = await findVisibleCard(page, /siapa nama kepala keluarga di kartu keluarga/i, isNewFamily ? 5000 : 800);
    if (namaKepalaCard) {
      const inp = namaKepalaCard.locator('input:not([type="radio"]):not([type="checkbox"])').first();
      if (await inp.isVisible().catch(() => false)) {
        const isDisabled = await inp.isDisabled().catch(() => false);
        const curVal = (await inp.inputValue().catch(() => '')).trim();
        const needsFill = !curVal || !(await isCardFilled(namaKepalaCard));
        const differsFromSinden = Boolean(kepalaInfo.nama) && normalizeText(curVal) !== normalizeText(kepalaInfo.nama);
        if (!isDisabled && (needsFill || differsFromSinden)) {
          if (!kepalaInfo.nama) {
            throw new FailSafeError('Step 1 (Identitas Keluarga): Nama Kepala Keluarga di SINDEN kosong.');
          }
          if (curVal && differsFromSinden) {
            logInfo(`[Step 1] Memperbarui Nama Kepala Keluarga BPS "${curVal}" -> "${kepalaInfo.nama}"`);
          }
          await fillTextAndSave(page, namaKepalaCard, kepalaInfo.nama, 0, d);
          await pauseAction(page, 450);
          await assertZeroInvalidFeedback(page, 'Step 1 (Identitas Keluarga)', { scopeCard: namaKepalaCard });
        }
      }
    }

    const nikKepalaCard = await findVisibleCard(
      page,
      /nomor induk kependudukan.*kepala keluarga|\bNIK\b.*kepala keluarga/i,
      isNewFamily || namaKepalaCard ? 4000 : 600
    );
    if (nikKepalaCard) {
      const inp = nikKepalaCard.locator('input:not([type="radio"]):not([type="checkbox"])').first();
      if (await inp.isVisible().catch(() => false)) {
        const isDisabled = await inp.isDisabled().catch(() => false);
        const curDigits = (await inp.inputValue().catch(() => '')).replace(/\D+/g, '');
        const needsFill = curDigits.length !== 16 || !(await isCardFilled(nikKepalaCard));
        const differsFromSinden = kepalaInfo.nik.length === 16 && curDigits !== kepalaInfo.nik;
        if (!isDisabled && (needsFill || differsFromSinden)) {
          if (curDigits.length === 16 && differsFromSinden) {
            logInfo(
              `[Step 1] Memperbarui NIK Kepala Keluarga BPS mengikuti data SINDEN (${kepalaInfo.nik.slice(0, 6)}******${kepalaInfo.nik.slice(-4)})`
            );
          }
          await submitNikCardAndCheckCapil(page, nikKepalaCard, kepalaInfo.nik, 'Step 1 (Identitas Keluarga)', d);
        }
      }
    }

    // Pastikan tab BPS yang terbuka benar-benar milik KK target (bukan sisa KK sebelumnya)
    const kkCardCheck = await findVisibleCard(page, /Nomor Kartu Keluarga|\bNo\.?\s*KK\b/i, 4000);
    if (kkCardCheck && item.no_kk) {
      const kkInp = kkCardCheck.locator('input:not([type="radio"]):not([type="checkbox"])').first();
      const actualKkVal = await kkInp.inputValue().catch(() => '');
      const actualDigits = String(actualKkVal || '').replace(/\D+/g, '');
      const expectedDigits = String(item.no_kk || '').replace(/\D+/g, '');
      if (actualDigits.length === 16 && expectedDigits.length === 16 && actualDigits !== expectedDigits) {
        throw new FailSafeError(
          `Form BPS yang terbuka milik KK lain (${actualDigits.slice(0, 6)}******${actualDigits.slice(-4)}), bukan KK target ${expectedDigits.slice(0, 6)}******${expectedDigits.slice(-4)}.`
        );
      }

      const nextCardReady = await findVisibleCard(page, /berapa jumlah anggota keluarga|^Provinsi/i, 500);
      if (isNewFamily || !(await isCardFilled(kkCardCheck)) || !nextCardReady) {
        const isDisabled = await kkInp.isDisabled().catch(() => true);
        if (!isDisabled && actualDigits !== expectedDigits && expectedDigits.length === 16) {
          await fillTextInputOnly(page, kkCardCheck, expectedDigits, 0);
        }
        const saveBtn = kkCardCheck.locator('button:has-text("Simpan")').first();
        if ((await saveBtn.isVisible().catch(() => false)) && !(await saveBtn.isDisabled().catch(() => false))) {
          const kkRespPromise = page
            .waitForResponse(
              (r) => r.url().includes('bps.go.id') && ['POST', 'PUT', 'GET'].includes(r.request().method()),
              { timeout: 6000 }
            )
            .catch(() => null);
          await clickCardSave(page, kkCardCheck, d);
          await kkRespPromise;
          await pauseAction(page, 600);
          await assertZeroInvalidFeedback(page, 'Step 1 (Identitas Keluarga)', { scopeCard: kkCardCheck });

          const kkHasInvalid =
            (await kkCardCheck.locator('.is-invalid, [aria-invalid="true"]').count().catch(() => 0)) > 0;
          if (kkHasInvalid) {
            await pauseAction(page, 600);
            await assertZeroInvalidFeedback(page, 'Step 1 (Identitas Keluarga)', { scopeCard: kkCardCheck });
            throw new FailSafeError(
              'Step 1 (Usulan Keluarga Baru): Nomor KK tidak lolos validasi Dukcapil/Adminduk di Form BPS. Periksa kembali kebenaran 16 digit Nomor KK di SINDEN.'
            );
          }
        }
        if (isNewFamily) {
          const unlockedNext = await findVisibleCard(page, /berapa jumlah anggota keluarga|^Provinsi/i, 3500);
          if (!unlockedNext) {
            await assertZeroInvalidFeedback(page, 'Step 1 (Identitas Keluarga)', { scopeCard: kkCardCheck });
            throw new FailSafeError(
              'Step 1 (Usulan Keluarga Baru): Nomor KK tidak lolos validasi Dukcapil/Adminduk di Form BPS (pertanyaan lanjutan tidak terbuka). Periksa kembali kebenaran 16 digit Nomor KK di SINDEN.'
            );
          }
        }
      }
    }

    const jmlAnggotaCard = await findVisibleCard(
      page,
      /berapa jumlah anggota keluarga/i,
      isNewFamily || namaKepalaCard ? 4000 : 600
    );
    if (jmlAnggotaCard) {
      const anggotaList = Array.isArray(item.anggota) ? item.anggota : [];
      const targetJml = Math.max(1, (anggotaList.length > 0 ? anggotaList.length : parseNumber(perum.jumlah_anggota)) || 1);
      const jmlInp = jmlAnggotaCard.locator('input:not([type="radio"]):not([type="checkbox"])').first();
      const curJml = (await jmlInp.inputValue().catch(() => '')).trim();
      if (!curJml || Number(curJml) !== targetJml || !(await isCardFilled(jmlAnggotaCard))) {
        await fillTextAndSave(page, jmlAnggotaCard, targetJml, 0, d);
        await pauseAction(page, 450);
        await assertZeroInvalidFeedback(page, 'Step 1 (Identitas Keluarga)', { scopeCard: jmlAnggotaCard });
      }
    }

    // Helper pilih opsi acak lain lalu kembali memilih opsi target (termasuk lewat modal "Lainnya") agar daftar wilayah turunan memuat ulang saat jaringan lambat
    const pickRandomOtherAndRestore = async (
      card,
      targetName,
      waitAfterMs = 1100,
      labelErr = 'Provinsi',
      dependentCard = null
    ) => {
      if (!card || !targetName) return;
      const readCardSignature = async (c) => {
        if (!c) return '';
        const texts = await c.locator('label').allInnerTexts().catch(() => []);
        return normalizeText(texts.join('|'));
      };

      const prevDepSig = await readCardSignature(dependentCard);
      const allLbls = card.locator('label');
      const lblCount = await allLbls.count();
      const candidates = [];

      for (let i = 0; i < lblCount; i++) {
        const alt = allLbls.nth(i);
        if (!(await alt.isVisible().catch(() => false))) continue;
        const altTxt = normalizeText(await alt.innerText().catch(() => ''));
        if (!altTxt || altTxt.includes('lainnya') || altTxt === normalizeText(targetName)) continue;
        candidates.push(alt);
      }

      if (candidates.length > 0) {
        const picked = candidates[Math.floor(Math.random() * candidates.length)];
        await scrollCenter(picked);
        const respOther = page
          .waitForResponse((r) => r.url().includes('bps.go.id') && r.request().method() === 'GET', { timeout: 5500 })
          .catch(() => null);
        await picked.click();
        await respOther;
        await pauseAction(page, Math.max(700, waitAfterMs));
      }

      const depSigAfterOther = await readCardSignature(dependentCard);

      await selectRadioInCard(page, card, targetName, {
        allowLainnya: true,
        forceConfirm: true,
        searchHint: targetName,
        actionDelay: waitAfterMs,
        labelForError: labelErr,
        waitGetResponse: true,
      });

      const targetNorm = normalizeText(targetName);
      let checkedNorm = normalizeText(await getCheckedLabelTextInCard(page, card));
      if (checkedNorm && !checkedNorm.includes(targetNorm)) {
        await pauseAction(page, 400);
        await selectRadioInCard(page, card, targetName, {
          allowLainnya: true,
          forceConfirm: true,
          searchHint: targetName,
          actionDelay: waitAfterMs,
          labelForError: labelErr,
          waitGetResponse: true,
        });
        checkedNorm = normalizeText(await getCheckedLabelTextInCard(page, card));
        if (checkedNorm && !checkedNorm.includes(targetNorm)) {
          logWarn(`[Step 1] Pilihan ${labelErr} terbaca "${checkedNorm}", diharapkan "${targetName}".`);
        }
      }

      if (dependentCard) {
        const depDeadline = Date.now() + 5500;
        while (Date.now() < depDeadline) {
          const curSig = await readCardSignature(dependentCard);
          if (curSig && curSig !== depSigAfterOther && (curSig !== prevDepSig || !prevDepSig)) {
            break;
          }
          await pauseAction(page, 350);
        }
      }
    };

    const ensureReconfirmed = async (card, targetName, labelErr, opts = {}) => {
      if (!card) return;
      if (targetName) {
        await selectRadioInCard(page, card, targetName, {
          allowLainnya: true,
          forceConfirm: true,
          searchHint: targetName,
          actionDelay: d,
          labelForError: labelErr,
          waitGetResponse: Boolean(opts.waitGetResponse),
        });
      }
      await pauseAction(page, 250);
      const errVisible = await card.locator('.invalid-feedback:visible').first().isVisible().catch(() => false);
      if (errVisible && targetName) {
        await pickRandomOtherAndRestore(
          card,
          targetName,
          Math.max(900, d),
          labelErr,
          opts.dependentCard || null
        );
      }
    };

    const provCard = await findVisibleCard(page, /^Provinsi/i, 6000);
    let kabCard = await findVisibleCard(page, /^Kabupaten\/Kota/i, 800);
    await ensureReconfirmed(provCard, wil.provinsi, 'Provinsi', {
      waitGetResponse: true,
      dependentCard: kabCard,
    });
    if (!kabCard) {
      kabCard = await findVisibleCard(page, /^Kabupaten\/Kota/i, 6000);
    }

    // Pastikan daftar Kabupaten/Kota sudah siap lalu pilih Kabupaten target (inline maupun via modal "Lainnya")
    if (kabCard && wil.kabupaten) {
      let kabMatched = false;
      for (let attempt = 0; attempt < 3; attempt++) {
        const waitDeadline = Date.now() + 3000;
        while (Date.now() < waitDeadline) {
          const hasAnyLabel = (await kabCard.locator('label:visible').count().catch(() => 0)) > 0;
          if (hasAnyLabel) break;
          await pauseAction(page, 300);
        }

        try {
          await ensureReconfirmed(kabCard, wil.kabupaten, 'Kabupaten/Kota', { waitGetResponse: true });
          kabMatched = true;
          break;
        } catch (err) {
          if (attempt < 2 && provCard && wil.provinsi) {
            logWarn(
              `[Step 1] Kabupaten "${wil.kabupaten}" belum muncul (${err.message}). Memuat ulang Provinsi acak -> "${wil.provinsi}" (percobaan ${attempt + 1}/2)...`
            );
            await pickRandomOtherAndRestore(provCard, wil.provinsi, 1200, 'Provinsi', kabCard);
          } else {
            throw err;
          }
        }
      }
      if (!kabMatched) {
        throw new FailSafeError(`Gagal memuat Kabupaten/Kota "${wil.kabupaten}" setelah reset Provinsi.`);
      }
    } else {
      await ensureReconfirmed(kabCard, wil.kabupaten, 'Kabupaten/Kota', { waitGetResponse: true });
    }

    const kecCard = await findVisibleCard(page, /^Kecamatan/i, 8000);
    if (kecCard && wil.kecamatan) {
      await ensureReconfirmed(kecCard, wil.kecamatan, 'Kecamatan', { waitGetResponse: true });
    }

    const desaCard = await findVisibleCard(page, /^Desa\/Kelurahan/i, 8000);
    if (desaCard && wil.desa) {
      await ensureReconfirmed(desaCard, wil.desa, 'Desa/Kelurahan', { waitGetResponse: true });
    }

    if (perum.kode_pos) {
      const posCard = await findVisibleCard(page, /Kode Pos/i, 6000);
      if (posCard) await fillTextAndSave(page, posCard, perum.kode_pos, 0, d);
    }

    // SLS dicocokkan lewat RT/RW regex; jika tidak ada di daftar, pilih "Lainnya (tidak ada dalam daftar)" & isi manual
    if (perum.rt && perum.rw) {
      const slsCard = await findVisibleCard(page, /Satuan Lingkungan Setempat|\bSLS\b/i, 8000);
      if (slsCard) {
        const slsRegex = buildSlsRegex(perum.rt, perum.rw);
        const rtNum = String(Number(String(perum.rt).replace(/\D+/g, ''))).padStart(3, '0');
        const rwNum = String(Number(String(perum.rw).replace(/\D+/g, ''))).padStart(3, '0');
        const directSls = await selectBestLabelOption(slsCard.locator('label'), slsRegex);

        if (directSls) {
          await selectRadioInCard(page, slsCard, slsRegex, {
            allowLainnya: false,
            actionDelay: d,
            labelForError: 'SLS',
          });
        } else {
          const modalWorked = await selectViaLainnyaModal(page, slsCard, slsRegex, `RT ${rtNum}`, d);
          if (!modalWorked) {
            const inlineLainnya = await selectBestLabelOption(
              slsCard.locator('label'),
              /Lainnya.*tidak ada dalam daftar/i
            );
            if (!inlineLainnya) {
              throw new FailSafeError(`Opsi SLS RT ${rtNum} RW ${rwNum} tidak ditemukan pada form BPS.`);
            }
            await inlineLainnya.click();
            await pauseAction(page, d);
            const dusunPart = perum.dusun ? ` ${String(perum.dusun).trim().toUpperCase()}` : '';
            const slsManualName = `RT ${rtNum} RW ${rwNum}${dusunPart}`;
            await fillTextAndSave(page, slsCard, slsManualName, 0, d);
          }
        }
      }
    }

    if (perum.alamat) {
      const alamatCard = await findVisibleCard(page, /^Alamat/i, 5000);
      if (alamatCard) await fillTextAndSave(page, alamatCard, perum.alamat, 0, d);
    }
    if (perum.nama_jalan || perum.alamat) {
      const jlnCard = await findVisibleCard(page, /Nama Jalan/i, 5000);
      if (jlnCard) await fillTextAndSave(page, jlnCard, perum.nama_jalan || perum.alamat, 0, d);
    }
    const noRumahCard = await findVisibleCard(page, /Nomor Rumah/i, perum.nomor_rumah || isNewFamily ? 5000 : 1200);
    if (noRumahCard) {
      const noRumahVal = perum.nomor_rumah ? String(perum.nomor_rumah).trim() : '';
      if (noRumahVal) {
        await fillTextAndSave(page, noRumahCard, noRumahVal, 0, d);
      } else if (!(await findVisibleCard(page, /apakah alamat .*sesuai dengan (?:kk|kartu keluarga)/i, 500))) {
        await fillTextAndSave(page, noRumahCard, '-', 0, d);
      }
    }

    // Alamat sesuai KK (BPS terbaru: "Apakah alamat tempat tinggal saat ini sesuai dengan Kartu Keluarga?")
    const sesuaiCard = await findVisibleCard(
      page,
      /apakah alamat .*sesuai dengan (?:kk|kartu keluarga)/i,
      6000
    );
    if (sesuaiCard) {
      const targetSesuai = normalizeText(perum.is_alamat_sesuai_kk) === 'tidak' ? 'Tidak sesuai' : 'Ya, sesuai';
      await selectRadioInCard(page, sesuaiCard, targetSesuai, {
        allowLainnya: false,
        actionDelay: d + 200,
        labelForError: 'Kesesuaian Alamat KK',
      });
    } else {
      throw new FailSafeError('Pertanyaan "Apakah alamat tempat tinggal saat ini sesuai dengan Kartu Keluarga?" tidak ditemukan di Step 1.');
    }

    // Geotag Lat & Lng + checkbox pernyataan (terkadang baru tampil setelah kesesuaian alamat dipilih)
    const geoCard = await findVisibleCard(page, /titik lokasi|koordinat|geotag|peta/i, 5000);
    if (geoCard && geo.lat && geo.lng) {
      await scrollCenter(geoCard);
      const latInput = geoCard.locator('input[placeholder*="-6"], input[type="text"]').first();
      const lngInput = geoCard.locator('input[placeholder*="106"], input[type="text"]').nth(1);
      if (await latInput.isVisible().catch(() => false)) {
        await latInput.fill(String(geo.lat));
        await latInput.dispatchEvent('input');
        await latInput.dispatchEvent('change');
      }
      if (await lngInput.isVisible().catch(() => false)) {
        await lngInput.fill(String(geo.lng));
        await lngInput.dispatchEvent('input');
        await lngInput.dispatchEvent('change');
      }
      await pauseAction(page, d);
    }

    // Checkbox pernyataan titik lokasi rumah (#checkApakahDirumah berada pada card tersendiri di bawah peta)
    const geoAgreeById = page.locator('#checkApakahDirumah').first();
    await geoAgreeById.waitFor({ state: 'visible', timeout: 3000 }).catch(() => {});
    const geoAgreeLbl = page
      .locator('label[for="checkApakahDirumah"], label:has-text("titik lokasi di peta sudah sesuai")')
      .first();
    const geoAgreeCard = await findVisibleCard(page, /titik lokasi di peta sudah sesuai/i, 1500);
    const geoAgreeCheckbox = (await geoAgreeById.count().catch(() => 0)) > 0
      ? geoAgreeById
      : geoAgreeCard
      ? geoAgreeCard.locator('input[type="checkbox"]').first()
      : geoCard
      ? geoCard.locator('input[type="checkbox"]').first()
      : null;

    if (geoAgreeCheckbox && (await geoAgreeCheckbox.count().catch(() => 0)) > 0) {
      if (await geoAgreeCheckbox.isVisible().catch(() => false)) {
        await scrollCenter(geoAgreeCheckbox);
        if (!(await geoAgreeCheckbox.isChecked().catch(() => false))) {
          await geoAgreeCheckbox.check().catch(async () => {
            if (await geoAgreeLbl.isVisible().catch(() => false)) {
              await geoAgreeLbl.click();
            }
          });
          await pauseAction(page, d);
        }
      } else if (await geoAgreeLbl.isVisible().catch(() => false)) {
        await scrollCenter(geoAgreeLbl);
        if (!(await geoAgreeCheckbox.isChecked().catch(() => false))) {
          await geoAgreeLbl.click();
          await pauseAction(page, d);
        }
      }
    } else if (await geoAgreeLbl.isVisible().catch(() => false)) {
      await scrollCenter(geoAgreeLbl);
      await geoAgreeLbl.click();
      await pauseAction(page, d);
    }

    await assertZeroInvalidFeedback(page, 'Step 1 (Identitas Keluarga)');
    await clickSelanjutnyaAndWait(page, '/keterangan-perumahan', this.config.stepTimeoutMs, 'button:has-text("Selanjutnya")', 'Step 1 (Identitas Keluarga)');
  }

  async fillStep2Perumahan(page, item, photoFiles) {
    logInfo(`[Step 2] Mengisi Keterangan Perumahan KK ${item.no_kk}`);
    const k = item.kondisi || {};
    const s = item.sanitasi || {};
    const se = item.sosial_ekonomi || {};
    const d = this.config.actionDelayMs;

    // 1. Jenis bangunan & keluarga lain dalam rumah
    if (k.jenis_bangunan) {
      const jbCard = await findVisibleCard(page, /jenis bangunan tempat tinggal/i, 4000);
      if (jbCard) {
        await selectRadioInCard(page, jbCard, mapJenisBangunan(k.jenis_bangunan), {
          allowLainnya: true,
          actionDelay: d,
          labelForError: 'Jenis Bangunan',
        });
      }
    }

    const tinggalBersamaRaw = normalizeText(k.is_tinggal_bersama);
    const adaKkLain = tinggalBersamaRaw === 'ya';
    const bersamaCard = await findVisibleCard(page, /apakah ada keluarga lain yang tinggal/i, 4000);
    if (bersamaCard && (tinggalBersamaRaw === 'ya' || tinggalBersamaRaw === 'tidak')) {
      await selectRadioInCard(page, bersamaCard, adaKkLain ? /^Ya$/i : /^Tidak$/i, {
        allowLainnya: false,
        actionDelay: d + 200,
        labelForError: 'Keluarga Lain Dalam Rumah',
      });

      if (adaKkLain) {
        const jmlKk = parseNumber(k.jumlah_kk_dalam_rumah);
        if (jmlKk > 0) {
          const jmlKkCard = await findVisibleCard(
            page,
            /berapa jumlah keluarga.*tinggal dalam rumah|jumlah keluarga \(selain keluarga anda\)/i,
            4000
          );
          if (jmlKkCard) {
            await fillTextAndSave(page, jmlKkCard, jmlKk, 0, d + 200);
          }
        }

        const kkLainList = splitMultiList(k.no_kk_lainnya)
          .map((x) => x.replace(/\D+/g, ''))
          .filter(Boolean);
        if (kkLainList.length > 0) {
          const kkLainCard = await findVisibleCard(
            page,
            /tuliskan nomor kk dari keluarga|nomor kk.*keluarga.*lain/i,
            4000
          );
          if (kkLainCard) {
            for (let i = 0; i < kkLainList.length; i++) {
              await fillTextInputOnly(page, kkLainCard, kkLainList[i], i);
            }
            await clickCardSave(page, kkLainCard, d);
          }
        }
      }
    }

    // 2. Jumlah orang dalam rumah
    const jmlOrang = parseNumber(k.jumlah_orang_dalam_rumah);
    if (jmlOrang > 0) {
      const orangCard = await findVisibleCard(page, /berapa orang yang tinggal dalam 1 rumah/i, 4000);
      if (orangCard) await fillTextAndSave(page, orangCard, jmlOrang, 0, d);
    }

    // 3. Status kepemilikan & bukti kepemilikan
    const statusPemilik = mapStatusKepemilikan(k.status_kepemilikan || item.perumahan?.status_kepemilikan);
    if (statusPemilik) {
      const spCard = await findVisibleCard(page, /status kepemilikan bangunan tempat tinggal/i, 4000);
      if (spCard) {
        await selectRadioInCard(page, spCard, statusPemilik, {
          allowLainnya: true,
          actionDelay: d + 200,
          labelForError: 'Status Kepemilikan',
        });
      }
    }

    const buktiPemilik = mapBuktiKepemilikan(k.bukti_kepemilikan);
    if (buktiPemilik) {
      const bkCard = await findVisibleCard(page, /bukti kepemilikan/i, 3000);
      if (bkCard) {
        await selectRadioInCard(page, bkCard, buktiPemilik, {
          allowLainnya: true,
          actionDelay: d,
          labelForError: 'Bukti Kepemilikan',
        });
      }
    }

    // 4. Perkiraan harga sewa/bulan (termasuk redaksi Kontrak/Sewa) & luas lantai
    const sewaVal = parseNumber(k.perkiraan_harga_sewa);
    const sewaCard = await findVisibleCard(
      page,
      /perkiraan harga sewa|harga kontrak\s*\/\s*sewa|harga sewa bangunan/i,
      3000
    );
    if (sewaCard) {
      if (sewaVal > 0) {
        await fillTextAndSave(page, sewaCard, sewaVal, 0, d);
      } else {
        const existingSewa = await sewaCard
          .locator('input:not([type="radio"]):not([type="checkbox"]):not([type="file"])')
          .first()
          .inputValue()
          .catch(() => '');
        if (String(existingSewa).trim() === '') {
          throw new FailSafeError(
            'Step 2 (Keterangan Perumahan): Perkiraan Sewa/Bulan (Nilai Bangunan) belum terisi di Tab Rumah SINDEN.'
          );
        }
      }
    }

    const luasVal = parseDecimal(k.luas_lantai);
    if (luasVal > 0) {
      const luasCard = await findVisibleCard(page, /luas lantai/i, 3000);
      if (luasCard) await fillTextAndSave(page, luasCard, luasVal, 0, d);
    }

    // 5. Material rumah, sanitasi & air minum
    const radioFields = [
      [/jenis lantai terluas/i, mapJenisLantai(k.jenis_lantai), 'Jenis Lantai'],
      [/kondisi lantai/i, mapKondisiMaterial(k.kondisi_lantai), 'Kondisi Lantai'],
      [/jenis dinding terluas/i, mapJenisDinding(k.jenis_dinding), 'Jenis Dinding'],
      [/kondisi dinding/i, mapKondisiMaterial(k.kondisi_dinding), 'Kondisi Dinding'],
      [/jenis atap terluas/i, mapJenisAtap(k.jenis_atap), 'Jenis Atap'],
      [/kondisi atap/i, mapKondisiMaterial(k.kondisi_atap), 'Kondisi Atap'],
      [/fasilitas tempat buang air besar|\bBAB\b/i, mapFasilitasBab(s.fasilitas_bab), 'Fasilitas BAB', true],
      [/jenis kloset/i, mapJenisKloset(s.jenis_kloset), 'Jenis Kloset'],
      [/tempat pembuangan akhir tinja/i, mapPembuanganTinja(s.pembuangan_tinja), 'Pembuangan Tinja'],
      [/sumber air minum utama/i, mapSumberAir(k.sumber_air), 'Sumber Air Minum'],
      [/sumber penerangan utama/i, mapSumberListrik(k.sumber_listrik), 'Sumber Listrik'],
    ];

    for (const [qRe, mappedVal, label, forceConfirm] of radioFields) {
      if (!mappedVal) continue;
      const card = await findVisibleCard(page, qRe, 3500);
      if (card) {
        await selectRadioInCard(page, card, mappedVal, {
          allowLainnya: true,
          forceConfirm: Boolean(forceConfirm),
          actionDelay: d + (forceConfirm ? 250 : 0),
          labelForError: label,
        });
      }
    }

    // 6. Listrik: jumlah meteran -> IDPEL / No Meter / Daya per meteran
    const dayaList = splitMultiList(k.daya_listrik);
    const idpelList = splitMultiList(k.nomor_pelanggan);
    const meterList = splitMultiList(k.nomor_meter);
    const jmlMeteran = parseNumber(k.jumlah_meteran_listrik) || Math.max(dayaList.length, idpelList.length, meterList.length);

    if (jmlMeteran > 0) {
      const jmlMeterCard = await findVisibleCard(page, /jumlah meteran listrik/i, 3500);
      if (jmlMeterCard) {
        await fillTextAndSave(page, jmlMeterCard, jmlMeteran, 0, d + 250);
      }
    }

    const totalMeterLoops = Math.max(jmlMeteran, dayaList.length, idpelList.length, meterList.length);
    for (let mIdx = 0; mIdx < totalMeterLoops; mIdx++) {
      const meterRe = new RegExp(`daya pada meteran listrik ke-${mIdx + 1}\\b|daya pada meteran listrik|daya terpasang`, 'i');
      const meterCard = await findVisibleCard(page, meterRe, 3500);
      if (!meterCard) continue;

      if (idpelList[mIdx]) {
        await fillTextInputOnly(page, meterCard, idpelList[mIdx], 0);
      }
      if (meterList[mIdx]) {
        await fillTextInputOnly(page, meterCard, meterList[mIdx], 1);
      }
      if (dayaList[mIdx]) {
        await selectRadioInCard(page, meterCard, mapDayaListrik(dayaList[mIdx]), {
          allowLainnya: true,
          actionDelay: d,
          labelForError: `Daya Listrik ke-${mIdx + 1}`,
        });
      }
      await clickCardSave(page, meterCard, d);
    }

    // 7. Pengeluaran rumah tangga
    const expFields = [
      [/pengeluaran.*listrik/i, se.pengeluaran_listrik, 'Total Pengeluaran Listrik Sebulan wajib diisi'],
      [/pengeluaran.*pulsa/i, se.pengeluaran_pulsa, null],
      [/pengeluaran.*internet/i, se.pengeluaran_internet, 'Total Pengeluaran Internet Sebulan wajib diisi'],
      [/pengeluaran makanan.*seminggu|makanan keluarga selama seminggu|makanan.*minuman|konsumsi makanan/i, se.pengeluaran_makan_mingguan, null],
      [/pengeluaran (?:bukan|non)[- ]?makanan.*sebulan|bukan makanan rutin keluarga selama sebulan/i, se.pengeluaran_non_makan_bulanan, null],
      [/pengeluaran (?:bukan|non)[- ]?makanan.*setahun|bukan makanan rutin keluarga selama setahun/i, se.pengeluaran_non_makan_tahunan, null],
    ];
    const missingRequiredExp = [];
    for (const [qRe, rawVal, requiredAlert] of expFields) {
      const isEmpty = rawVal === null || rawVal === undefined || String(rawVal).trim() === '';
      if (isEmpty) {
        if (requiredAlert) {
          const card = await findVisibleCard(page, qRe, 2500);
          if (card) {
            const existingVal = await card
              .locator('input:not([type="radio"]):not([type="checkbox"]):not([type="file"])')
              .first()
              .inputValue()
              .catch(() => '');
            if (String(existingVal).trim() === '') {
              missingRequiredExp.push(requiredAlert);
            }
          }
        }
        continue;
      }
      const card = await findVisibleCard(page, qRe, 2500);
      if (card) await fillTextAndSave(page, card, parseNumber(rawVal), 0, d);
    }
    if (missingRequiredExp.length > 0) {
      throw new FailSafeError(`Step 2 (Keterangan Perumahan) masih memiliki error validasi BPS: ${missingRequiredExp.join(' | ')}`);
    }

    // 8. Pendapatan (Ada / Tidak Ada + tunggu input muncul + nominal + Simpan)
    const incFields = [
      [/dari pekerjaan|gaji|upah/i, se.pendapatan_gaji, 'Pendapatan Gaji'],
      [/dari usaha|pendapatan.*usaha/i, se.pendapatan_usaha, 'Pendapatan Usaha'],
      [/penerimaan lain|pendapatan lainnya/i, se.pendapatan_lainnya, 'Pendapatan Lainnya'],
    ];
    for (const [qRe, rawVal, label] of incFields) {
      const card = await findVisibleCard(page, qRe, 2500);
      if (!card) continue;
      const num = parseNumber(rawVal);
      if (num > 0) {
        await selectRadioInCard(page, card, /^Ada$/i, { allowLainnya: false, actionDelay: d + 200, labelForError: label });
        await fillTextAndSave(page, card, num, 0, d);
      } else {
        await selectRadioInCard(page, card, /Tidak Ada/i, { allowLainnya: false, actionDelay: d, labelForError: label });
      }
    }

    // 9. Opsi B Disetujui: Unggah ulang 3 foto dari SINDEN ke slot BPS
    // Tunggu elemen upload muncul karena baru dirender setelah kartu pendapatan dijawab
    await page
      .locator('.upload-card input[type="file"], input[type="file"]')
      .first()
      .waitFor({ state: 'attached', timeout: 6000 })
      .catch(() => {});

    let uploadInputs = page.locator('.upload-card input[type="file"]');
    let uploadCount = await uploadInputs.count();
    if (uploadCount === 0) {
      uploadInputs = page.locator('input[type="file"]');
      uploadCount = await uploadInputs.count();
    }

    const slotOrder = ['depan', 'dalam', 'kamar_mandi'];
    for (let i = 0; i < Math.min(uploadCount, slotOrder.length); i++) {
      const slot = slotOrder[i];
      const filePath = photoFiles?.[slot];
      if (!filePath) {
        logWarn(`[Step 2] Foto slot "${slot}" tidak tersedia dari SINDEN, dilewati.`);
        continue;
      }

      logInfo(`[Step 2] Mengunggah ulang foto slot "${slot}"`);
      const inputEl = uploadInputs.nth(i);
      await inputEl.scrollIntoViewIfNeeded().catch(() => {});

      const uploadRespPromise = page
        .waitForResponse(
          (r) => r.url().includes('bps.go.id') && ['POST', 'PUT'].includes(r.request().method()),
          { timeout: 10000 }
        )
        .catch(() => null);

      await inputEl.setInputFiles(filePath);
      await uploadRespPromise;
      await pauseAction(page, 1500);
    }

    await assertZeroInvalidFeedback(page, 'Step 2 (Keterangan Perumahan)');
    await clickSelanjutnyaAndWait(page, '/kepemilikan-aset', this.config.stepTimeoutMs, 'button:has-text("Selanjutnya")', 'Step 2 (Keterangan Perumahan)');
  }

  async fillStep3Aset(page, item) {
    logInfo(`[Step 3] Mengisi Kepemilikan Aset KK ${item.no_kk}`);
    const aset = item.aset || {};
    const d = this.config.actionDelayMs;

    const specs = [
      { label: 'Tabung Gas 3 KG', match: /Tabung Gas 3 KG/i, qty: parseAsetQty(aset.tabung_gas_3kg) },
      { label: 'Tabung Gas 5,5 KG', match: /Tabung Gas 5,5 KG/i, qty: parseAsetQty(aset.tabung_gas) },
      { label: 'Kulkas', match: /Lemari Es|Kulkas/i, qty: parseAsetQty(aset.kulkas) },
      { label: 'AC', match: /\bAC\b|Air Conditioner/i, qty: parseAsetQty(aset.ac) },
      { label: 'Emas', match: /Emas|Perhiasan/i, qty: parseAsetQty(aset.emas) },
      { label: 'Laptop', match: /Komputer|Laptop|Tablet/i, qty: parseAsetQty(aset.laptop) },
      { label: 'Sepeda Motor', match: /Sepeda Motor/i, qty: parseAsetQty(aset.sepeda_motor), nilai: parseNumber(aset.nilai_sepeda_motor) },
      { label: 'Mobil', match: /\bMobil\b/i, qty: parseAsetQty(aset.mobil), nilai: parseNumber(aset.nilai_mobil) },
      { label: 'Rumah/Bangunan Lain', match: /Rumah\/Bangunan/i, qty: parseAsetQty(aset.rumah_lain), nilai: parseNumber(aset.nilai_rumah_lain) },
      { label: 'Lahan Lainnya', match: /Lahan Lainnya/i, qty: parseAsetQty(aset.luas_sawah), nilai: parseNumber(aset.nilai_sawah) },
    ];

    // Pilih kartu daun aset terlepas dari modifier kelas (.d-flex / .question-card-filled / error state)
    const allCards = page.locator('[class*="question-card"]');
    await allCards.first().waitFor({ state: 'visible', timeout: this.config.stepTimeoutMs });
    await pauseAction(page, 800);

    const findLeafCardForSpec = async (spec) => {
      const count = await allCards.count();
      for (let i = 0; i < count; i++) {
        const c = allCards.nth(i);
        if (!(await c.isVisible().catch(() => false))) continue;
        // Skip wrapper card yang membungkus sub-kartu aset di dalamnya
        const hasChildCard = (await c.locator('[class*="question-card"]').count().catch(() => 0)) > 0;
        if (hasChildCard) continue;
        const qText = await c.innerText({ timeout: 1000 }).catch(() => '');
        if (spec.match.test(qText)) {
          return c;
        }
      }
      return null;
    };

    const applyAsetSpec = async (spec, forceConfirm = false) => {
      const targetCard = await findLeafCardForSpec(spec);
      if (!targetCard) {
        logWarn(`[Step 3] Sub-kartu "${spec.label}" tidak ditemukan.`);
        return;
      }

      if (spec.qty > 0) {
        await selectRadioInCard(page, targetCard, /^Ya$/i, {
          allowLainnya: false,
          forceConfirm,
          actionDelay: 250,
          labelForError: spec.label,
        });
        await fillTextInputOnly(page, targetCard, spec.qty, 0);
        if (spec.nilai !== undefined && spec.nilai > 0) {
          await fillTextInputOnly(page, targetCard, spec.nilai, 1);
        }
        await clickCardSave(page, targetCard, d);
      } else {
        await selectRadioInCard(page, targetCard, /^Tidak$/i, {
          allowLainnya: false,
          forceConfirm,
          actionDelay: 250,
          labelForError: spec.label,
        });
      }
    };

    for (const spec of specs) {
      await applyAsetSpec(spec, false);
    }

    // Verifikasi ulang: pastikan pilihan Ya/Tidak benar-benar sesuai nilai SINDEN (termasuk mengganti prefill Ya -> Tidak jika NULL/0)
    for (const spec of specs) {
      const c = await findLeafCardForSpec(spec);
      if (!c) continue;
      const checkedLabel = normalizeText(await getCheckedLabelTextInCard(page, c));
      if (spec.qty > 0) {
        const inp0 = c.locator('input[type="text"], input[type="number"]').first();
        const val0 = await inp0.inputValue().catch(() => '');
        if (checkedLabel !== 'ya' || !val0) {
          logWarn(`[Step 3] Mengulang pengisian "${spec.label}" karena status/angka belum sesuai.`);
          await applyAsetSpec(spec, true);
        }
      } else if (checkedLabel !== 'tidak') {
        logWarn(`[Step 3] Mengulang pengisian "${spec.label}" -> "Tidak" (sebelumnya: "${checkedLabel || 'kosong'}").`);
        await applyAsetSpec(spec, true);
      }
    }

    await assertZeroInvalidFeedback(page, 'Step 3 (Kepemilikan Aset)');
    await clickSelanjutnyaAndWait(page, '/daftar-keluarga', this.config.stepTimeoutMs, 'button:has-text("Selanjutnya")', 'Step 3 (Kepemilikan Aset)');
  }

  async fillSingleMemberForm(page, member, { isNewMember = false } = {}) {
    const id = member.identitas || {};
    const edu = member.pendidikan || {};
    const work = member.tenaga_kerja || {};
    const health = member.kesehatan || {};
    const d = this.config.actionDelayMs;

    const statusKeberadaan = mapStatusKeberadaan(id.status_keberadaan || 'Tinggal bersama keluarga');
    const statusCard = await findVisibleCard(page, /dimana keberadaan|status keberadaan/i, isNewMember ? 800 : 4000);
    if (statusCard && statusKeberadaan) {
      await selectRadioInCard(page, statusCard, statusKeberadaan, {
        allowLainnya: true,
        actionDelay: d + 150,
        labelForError: `Status Keberadaan (${member.nama})`,
      });
    }

    // Jika Meninggal / Pindah / Pisah KK, BPS menyembunyikan pertanyaan lanjutan
    const isTinggalBersama = normalizeText(statusKeberadaan) === 'tinggal bersama keluarga';
    const jkDetected = await findVisibleCard(page, /jenis kelamin/i, isTinggalBersama ? 2500 : 800);
    if (!jkDetected && !isTinggalBersama) {
      await assertZeroInvalidFeedback(page, `Step 4 Anggota (${member.nama})`);
      return;
    }

    if (id.no_hp) {
      const hpCard = await findVisibleCard(page, /nomor handphone/i, 1200);
      if (hpCard) await fillTextInputOnly(page, hpCard, id.no_hp, 0);
    }

    const jk = mapJenisKelamin(id.jenis_kelamin);
    if (jk) {
      let jkCard = (await findVisibleCard(page, /jenis kelamin/i, 1500)) || jkDetected;
      if (jkCard && (await jkCard.locator('label').count().catch(() => 0)) < 2) {
        await pauseAction(page, 350);
        jkCard = (await findVisibleCard(page, /jenis kelamin/i, 1500)) || jkCard;
      }
      if (jkCard) {
        await selectRadioInCard(page, jkCard, jk, {
          allowLainnya: false,
          actionDelay: d,
          labelForError: `Jenis Kelamin (${member.nama})`,
        });
      }
    }

    const formattedDob = formatDateDmy(id.tanggal_lahir);
    if (formattedDob) {
      const dobCard = await findVisibleCard(page, /tanggal lahir/i, 1200);
      if (dobCard) {
        const dobInput = dobCard.locator('input:not([type="radio"]):not([type="checkbox"])').first();
        if ((await dobInput.isVisible().catch(() => false)) && !(await dobInput.isDisabled().catch(() => false))) {
          const currentDob = (await dobInput.inputValue().catch(() => '')).trim();
          if (!currentDob) {
            await fillTextInputOnly(page, dobCard, formattedDob, 0);
          }
        }
      }
    }

    const hub = mapHubunganKeluarga(id.hubungan || member.hubungan);
    if (hub) {
      const hubCard = await findVisibleCard(page, /status hubungan.*dengan kepala keluarga/i, 1500);
      if (hubCard) {
        const isOrtuMertua = /orang\s*tua|mertua/i.test(hub);
        const isPembantuSopir = /pembantu|sopir/i.test(hub);
        const hubTarget = isOrtuMertua
          ? /orang\s*tua\s*\/?\s*mertua|\bmertua\b|\borang\s*tua\b/i
          : isPembantuSopir
            ? /pembantu|sopir|asisten\s*rumah\s*tangga/i
            : hub;
        const hubSearchHint = isOrtuMertua ? 'mertua' : isPembantuSopir ? 'pembantu' : hub;
        await selectRadioInCard(page, hubCard, hubTarget, {
          allowLainnya: true,
          searchHint: hubSearchHint,
          actionDelay: d,
          labelForError: `Hubungan Keluarga (${member.nama})`,
        });
      }
    }

    const kawin = mapStatusKawin(id.status_kawin);
    if (kawin) {
      const kCard = await findVisibleCard(page, /status perkawinan/i, 1500);
      if (kCard) {
        await selectRadioInCard(page, kCard, kawin, {
          allowLainnya: false,
          actionDelay: d,
          labelForError: `Status Perkawinan (${member.nama})`,
        });
      }
    }

    const partSekolah = mapPartisipasiSekolah(edu.partisipasi_sekolah);
    const isBelumPernahSekolah = normalizeText(partSekolah).includes('belum pernah sekolah');
    if (partSekolah) {
      const pCard = await findVisibleCard(page, /status partisipasi sekolah|partisipasi sekolah/i, 1500);
      if (pCard) {
        await selectRadioInCard(page, pCard, partSekolah, {
          allowLainnya: false,
          actionDelay: isBelumPernahSekolah ? d + 250 : d,
          labelForError: `Partisipasi Sekolah (${member.nama})`,
        });
      }
    }

    if (isBelumPernahSekolah) {
      logInfo(`[Step 4] Partisipasi Sekolah "${partSekolah}" (${member.nama}) -> lewati kartu Ijazah di Form BPS.`);
    } else {
      const ijazah =
        mapIjazahTertinggi(edu.ijazah_tertinggi) ||
        mapIjazahTertinggi(id.pendidikan_terakhir);
      if (ijazah) {
        const iCard = await findVisibleCard(page, /ijazah.*sttb.*tertinggi|ijazah.*tertinggi|ijazah yang dimiliki/i, 1500);
        if (iCard) {
          const qTextRaw = await iCard.locator('.question').first().innerText({ timeout: 500 }).catch(() => '');
          const iCardQ = qTextRaw.trim()
            ? qTextRaw
            : await iCard.innerText({ timeout: 500 }).catch(() => '');
          if (/ijazah/i.test(iCardQ)) {
            await selectRadioInCard(page, iCard, ijazah, {
              allowLainnya: true,
              searchHint: ijazah,
              actionDelay: d,
              labelForError: `Ijazah (${member.nama})`,
            });
          } else {
            logWarn(`[Step 4] Kartu Ijazah (${member.nama}) sudah tidak tampil di DOM (bergeser ke "${iCardQ.replace(/\s+/g, ' ').trim().slice(0, 60)}"), dilewati.`);
          }
        }
      }
    }

    const lapUsahaRaw = work.lapangan_usaha || '';
    const isBekerja =
      normalizeText(work.bekerja_seminggu) === 'ya' ||
      (lapUsahaRaw !== '' && normalizeText(lapUsahaRaw) !== 'tidak bekerja');

    const lapCard = await findVisibleCard(page, /profesi pekerjaan utama|lapangan usaha/i, 1500);
    if (lapCard) {
      const lapTarget = isBekerja
        ? mapLapanganUsaha(lapUsahaRaw, work.lapangan_usaha_lainnya)
        : 'Tidak Bekerja';
      if (lapTarget) {
        await selectRadioInCard(page, lapCard, lapTarget, {
          allowLainnya: true,
          searchHint: lapTarget,
          actionDelay: d + 150,
          labelForError: `Profesi/Lapangan Usaha (${member.nama})`,
        });
      }
    }

    if (isBekerja) {
      const stKerja = mapStatusPekerjaan(work.status_pekerjaan);
      if (stKerja) {
        const skCard = await findVisibleCard(page, /status kedudukan.*dalam pekerjaan|status.*kedudukan.*pekerjaan/i, 1500);
        if (skCard) {
          const isPekerjaKeluarga = normalizeText(stKerja).includes('pekerja keluarga');
          await selectRadioInCard(page, skCard, isPekerjaKeluarga ? /pekerja keluarga/i : stKerja, {
            allowLainnya: true,
            searchHint: isPekerjaKeluarga ? 'Pekerja keluarga' : stKerja,
            actionDelay: d,
            labelForError: `Status Kedudukan Pekerjaan (${member.nama})`,
          });
        }
      }
    }

    let rek = mapRekeningAktif(work.rekening_aktif);
    if (!rek) {
      const usia = computeAgeYears(id.tanggal_lahir || member.tanggal_lahir);
      const isTenagaKerjaTerkunci =
        (usia !== null && usia <= 5) ||
        (!lapCard && !String(work.lapangan_usaha || '').trim() && !String(work.status_pekerjaan || '').trim());
      if (isTenagaKerjaTerkunci) {
        rek = 'Tidak ada';
        logInfo(`[Step 4] Anggota usia <= 5 thn / Tab Tenaga Kerja terkunci (${member.nama}) -> otomatis pilih Rekening Aktif: "Tidak ada"`);
      }
    }
    const rekCard = await findVisibleCard(page, /rekening aktif|dompet digital/i, 1200);
    if (rekCard) {
      if (rek) {
        await selectRadioInCard(page, rekCard, rek, {
          allowLainnya: false,
          actionDelay: d,
          labelForError: `Rekening Aktif (${member.nama})`,
        });
      } else {
        const existingRek = normalizeText(await getCheckedLabelTextInCard(page, rekCard));
        if (!existingRek) {
          throw new FailSafeError(
            `Step 4 Anggota (${member.nama}): Rekening Aktif / Dompet Digital belum diisi di Tab Anggota SINDEN.`
          );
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
      const card = await findVisibleCard(page, qRe, 1000);
      if (card) {
        await selectRadioInCard(page, card, yes ? /^Ya$/i : /^Tidak$/i, { allowLainnya: false, actionDelay: 180 });
      }
    }

    // Penyakit kronis (checkbox + modal Lainnya +)
    const kronisCard = await findVisibleCard(page, /keluhan kesehatan kronis|penyakit kronis/i, 1500);
    if (kronisCard) {
      const list = mapPenyakitKronis(health.penyakit_kronis);
      await selectKronisInCard(page, kronisCard, list, d, member.nama);
    }

    await assertZeroInvalidFeedback(page, `Step 4 Anggota (${member.nama})`);
  }

  async runTambahAnggotaWizard(page, member) {
    logInfo(`[Step 4] Tambah Anggota Baru progresif: ${member.nama}`);
    const d = this.config.actionDelayMs;
    const id = member.identitas || {};

    for (let turn = 0; turn < 12; turn++) {
      await pauseAction(page, d);
      const nameCard = await findVisibleCard(
        page,
        /siapa nama (?:kepala keluarga di kartu keluarga|anggota keluarga tersebut)/i,
        2000
      );
      if (nameCard) {
        const inp = nameCard.locator('input[type="text"]').first();
        if (await inp.isVisible().catch(() => false)) {
          const current = (await inp.inputValue().catch(() => '')).trim();
          if (!current || !(await isCardFilled(nameCard))) {
            await fillTextAndSave(page, nameCard, member.nama, 0, d);
            await pauseAction(page, 450);
            await assertZeroInvalidFeedback(page, `Step 4 Tambah Anggota (${member.nama})`);
            continue;
          }
        }
      }

      const nikCard = await findVisibleCard(page, /nomor induk kependudukan|\bNIK\b/i, 2000);
      if (nikCard) {
        const inp = nikCard.locator('input[type="text"]').first();
        if (await inp.isVisible().catch(() => false)) {
          const current = (await inp.inputValue().catch(() => '')).replace(/\D+/g, '');
          if (current.length !== 16 || !(await isCardFilled(nikCard))) {
            await submitNikCardAndCheckCapil(page, nikCard, id.nik, `Step 4 Tambah Anggota (${member.nama})`, d);
            continue;
          }
          await assertZeroInvalidFeedback(page, `Step 4 Tambah Anggota (${member.nama})`);
        }
      }

      // Isi pertanyaan lanjutan menggunakan handler umum lalu simpan/lanjut
      await this.fillSingleMemberForm(page, member, { isNewMember: true });

      const nextMemberBtn = page.locator('button:has-text("Selanjutnya")').last();
      const altSubmitBtn = page.locator('button:has-text("Simpan Anggota"), button:has-text("Selesai")').last();
      const submitBtn = (await nextMemberBtn.isVisible().catch(() => false)) ? nextMemberBtn : altSubmitBtn;
      if ((await submitBtn.isVisible().catch(() => false)) && !(await submitBtn.isDisabled().catch(() => false))) {
        await scrollCenter(submitBtn);
        await pauseAction(page, 350);
        await submitBtn.click();
        await dismissSaveDialogIfAny(page, 12000, `Step 4 Tambah Anggota (${member.nama})`);
        await pauseAction(page, 500);
      }

      if (page.url().includes('/ringkasan')) {
        return;
      }

      // Bila kembali ke tampilan daftar keluarga dengan pertanyaan "Apakah ada anggota keluarga lain?" -> selesai
      const moreCard = await findVisibleCard(page, /apakah ada anggota keluarga lain/i, 2500);
      if (moreCard) {
        return;
      }
    }

    throw new FailSafeError(`Wizard Tambah Anggota untuk "${member.nama}" tidak selesai dalam batas langkah aman.`);
  }

  async fillStep4Anggota(page, item, { isNewFamily = false } = {}) {
    logInfo(`[Step 4] Mengisi Daftar Anggota Keluarga KK ${item.no_kk}${isNewFamily ? ' (Usulan Keluarga Baru)' : ''}`);
    const anggotaList = Array.isArray(item.anggota) ? item.anggota : [];
    const matchedIds = new Set();
    const processedCardKeys = new Set();
    const processedCardNames = new Set();
    const memberSyncs = [];

    const getMemberSlideCards = () =>
      page.locator(
        '.question-card-filled:not(.align-items-center):has(.detail-card), .question-card:not(.align-items-center):has(.detail-card)'
      );

    // Pada Usulan Keluarga Baru, Step 4 langsung menampilkan form Kepala Keluarga tanpa carousel
    const newKkHeadCard = await findVisibleCard(
      page,
      /siapa nama kepala keluarga di kartu keluarga/i,
      isNewFamily ? 4500 : 900
    );
    if (newKkHeadCard) {
      const kepalaInfo = resolveKepalaKeluargaMember(item);
      const kepalaMember = kepalaInfo.member || {
        id: `kk_${item.no_kk || 'head'}`,
        nik: kepalaInfo.nik,
        nama: kepalaInfo.nama,
        hubungan: 'Kepala keluarga',
        identitas: {
          nik: kepalaInfo.nik,
          nama: kepalaInfo.nama,
          hubungan: 'Kepala keluarga',
        },
        pendidikan: {},
        tenaga_kerja: {},
        kesehatan: {},
      };
      logInfo(`[Step 4][Usulan Baru] Mengisi Kepala Keluarga awal: ${kepalaMember.nama}`);
      await this.runTambahAnggotaWizard(page, kepalaMember);
      const headIdKey = kepalaMember.id || kepalaMember.nik || kepalaMember.nama;
      if (headIdKey) matchedIds.add(headIdKey);
      const headNikClean = String(kepalaMember.nik || kepalaMember.identitas?.nik || '').replace(/\D+/g, '');
      if (headNikClean) processedCardKeys.add(headNikClean);
    } else {
      await getMemberSlideCards().first().waitFor({ state: 'visible', timeout: this.config.stepTimeoutMs }).catch(() => {});

      // Iterasi kartu anggota di carousel BPS (jangan ulangi kartu yang sudah diproses)
      const maxCarouselPasses = Math.max(30, anggotaList.length * 6);
      let emptyScrollSteps = 0;
      for (let pageIdx = 0; pageIdx < maxCarouselPasses; pageIdx++) {
        const slideCards = getMemberSlideCards();
        const count = await slideCards.count();
        if (pageIdx === 0) {
          logInfo(`[Step 4] Ditemukan ${count} slot kartu di carousel BPS (anggota SINDEN: ${anggotaList.length})`);
        }

        let processedInPass = 0;
        for (let i = 0; i < count; i++) {
          const card = slideCards.nth(i);
          const cardText = await readLocatorTextWithFallback(card, 1000);
          if (!cardText.trim()) continue;

          const detailText = await readLocatorTextWithFallback(card.locator('.detail-card').first(), 1000);
          const cardIdentity = parseCarouselCardIdentity(detailText.trim() ? detailText : cardText);
          const cardNik = cardIdentity.nik;
          const cardKey = cardNik || `idx_${i}_${normalizeText(cardText).slice(0, 40)}`;
          if (processedCardKeys.has(cardKey)) continue;

          const matchRes = matchCarouselMember(anggotaList, cardIdentity, cardText, matchedIds);
          if (!matchRes) continue;
          const { member: matched, matchBy } = matchRes;

          const memberIdKey = matched.id || matched.nik || matched.nama;
          if (matchedIds.has(memberIdKey)) {
            processedCardKeys.add(cardKey);
            continue;
          }

          const btn = card.locator('button:has-text("Konfirmasi Keberadaan"), button:has-text("Ubah")').first();
          if (!(await btn.isVisible().catch(() => false))) {
            continue;
          }

          if (count > 3) {
            let clippedOutside = false;
            try {
              const vpBox = await page.locator('.carousel__viewport').first().boundingBox?.().catch(() => null);
              const btnBox = await btn.boundingBox?.().catch(() => null);
              if (vpBox && btnBox) {
                const centerX = btnBox.x + btnBox.width / 2;
                if (centerX < vpBox.x - 4 || centerX > vpBox.x + vpBox.width + 4) {
                  clippedOutside = true;
                }
              }
            } catch {
              clippedOutside = false;
            }
            if (clippedOutside) {
              continue;
            }
          }

          await scrollCenter(btn);
          let clickedMemberBtn = false;
          try {
            await btn.click({ timeout: 5000 });
            clickedMemberBtn = true;
          } catch {
            try {
              await btn.evaluate((el) => el.click(), { timeout: 3000 });
              clickedMemberBtn = true;
            } catch {
              clickedMemberBtn = false;
            }
          }
          if (!clickedMemberBtn) {
            logWarn(`[Step 4] Gagal mengklik kartu carousel untuk ${matched.nama}; akan dicoba ulang pada pass berikutnya.`);
            continue;
          }

          logInfo(`[Step 4] Mengisi anggota carousel (${matchedIds.size + 1}): ${matched.nama}`);
          processedCardKeys.add(cardKey);
          if (cardIdentity.nama) processedCardNames.add(normalizeText(cardIdentity.nama));
          if (matched.nama) processedCardNames.add(normalizeText(matched.nama));
          matchedIds.add(memberIdKey);
          processedInPass++;
          await pauseAction(page, 600);

          if (!cardIdentity.nama) {
            const statusCard = await findVisibleCard(page, /dimana keberadaan|status keberadaan/i, 1500);
            if (statusCard) {
              const qText = await statusCard.innerText().catch(() => '');
              const mNama = qText.match(/dimana keberadaan\s+(.+?)\s+sekarang\??/i);
              if (mNama && mNama[1]) {
                cardIdentity.nama = mNama[1].replace(/\s+/g, ' ').trim();
              }
            }
          }

          const syncDiff = buildMemberSyncDiff(matched, cardIdentity.nik, cardIdentity.nama, matchBy, anggotaList);
          if (syncDiff) {
            memberSyncs.push(syncDiff);
            logInfo(`[Step 4][Auto-Padan] ${formatMemberSyncSummary([syncDiff], { maskNik: true })}`);
          }

          await this.fillSingleMemberForm(page, matched);

          // Simpan perubahan anggota dengan tombol Selanjutnya -> tutup alert "Data anggota keluarga berhasil disimpan!"
          const saveMemberNext = page.locator('button:has-text("Selanjutnya")').last();
          const saveVisible = await saveMemberNext.isVisible().catch(() => false);
          if (saveVisible) {
            const enableDeadline = Date.now() + 4000;
            let saveEnabled = !(await saveMemberNext.isDisabled().catch(() => false));
            while (!saveEnabled && Date.now() < enableDeadline) {
              await pauseAction(page, 200);
              if (!(await saveMemberNext.isVisible().catch(() => false))) break;
              saveEnabled = !(await saveMemberNext.isDisabled().catch(() => false));
            }

            if (!saveEnabled) {
              await assertZeroInvalidFeedback(page, `Step 4 Anggota (${matched.nama})`);
              throw new FailSafeError(
                `Step 4 Anggota (${matched.nama}): Tombol "Selanjutnya" tetap nonaktif setelah semua field diisi (masih ada kolom wajib belum terpenuhi di Form BPS).`
              );
            }

            const isMemberFormStillOpen = async () => {
              if (page.url().includes('/ringkasan')) return false;
              return Boolean(await findVisibleCard(page, /dimana keberadaan|status keberadaan/i, 250));
            };

            for (let attempt = 0; attempt < 2; attempt++) {
              await scrollCenter(saveMemberNext);
              await pauseAction(page, 400);
              await saveMemberNext.click();
              await dismissSaveDialogIfAny(page, 12000, `Step 4 Anggota (${matched.nama})`);

              const closeDeadline = Date.now() + 2500;
              while (Date.now() < closeDeadline) {
                if (page.url().includes('/ringkasan')) break;
                const hasSimpanData = await page
                  .locator('button:has-text("Simpan Data")')
                  .first()
                  .isVisible()
                  .catch(() => false);
                if (hasSimpanData) break;
                if (!(await isMemberFormStillOpen())) break;
                await pauseAction(page, 200);
              }
              await pauseAction(page, 400);

              if (!(await isMemberFormStillOpen())) {
                break;
              }

              await assertZeroInvalidFeedback(page, `Step 4 Anggota (${matched.nama})`);
              const canRetry =
                attempt === 0 &&
                (await saveMemberNext.isVisible().catch(() => false)) &&
                !(await saveMemberNext.isDisabled().catch(() => false));
              if (canRetry) {
                logWarn(`[Step 4] Form anggota (${matched.nama}) belum menutup setelah klik Selanjutnya; mengulang klik 1x.`);
                continue;
              }
              break;
            }

            if (await isMemberFormStillOpen()) {
              await assertZeroInvalidFeedback(page, `Step 4 Anggota (${matched.nama})`);
              if (await saveMemberNext.isDisabled().catch(() => false)) {
                throw new FailSafeError(
                  `Step 4 Anggota (${matched.nama}): Tombol "Selanjutnya" menjadi nonaktif saat menyimpan data anggota di Form BPS.`
                );
              }
              throw new Error(
                `Step 4 Anggota (${matched.nama}): Form anggota sudah terisi tetapi tombol "Selanjutnya" tidak berhasil menyimpan/menutup form di BPS. Silakan Reset ke Antre dan coba ulang.`
              );
            }
          }

          if (page.url().includes('/ringkasan')) {
            return memberSyncs;
          }

          if (count > 3) {
            // Carousel vue3-carousel reset ke slide 0..2 setiap selesai menyimpan anggota
            break;
          }
        }

        if (page.url().includes('/ringkasan')) {
          return memberSyncs;
        }
        if (matchedIds.size >= anggotaList.length && anggotaList.length > 0) {
          break;
        }

        if (processedInPass > 0 && count > 3) {
          emptyScrollSteps = 0;
          continue;
        }

        emptyScrollSteps = processedInPass > 0 ? 0 : emptyScrollSteps + 1;
        const maxEmptySteps = Math.max(count, 6);

        const nextCarouselBtn = page.locator('button.carousel__next').first();
        const isNextDisabled = await nextCarouselBtn.isDisabled().catch(() => false);
        const nextCls = await nextCarouselBtn.getAttribute('class').catch(() => '');
        const canNext =
          (await nextCarouselBtn.isVisible().catch(() => false)) &&
          !isNextDisabled &&
          !String(nextCls || '').includes('in-active');
        if (!canNext || emptyScrollSteps >= maxEmptySteps) break;

        try {
          await nextCarouselBtn.click({ timeout: 3000 });
        } catch {
          await nextCarouselBtn.evaluate((el) => el.click(), { timeout: 3000 }).catch(() => {});
        }
        await pauseAction(page, 500);
      }
    }

    if (page.url().includes('/ringkasan')) {
      return memberSyncs;
    }

    const carouselSnap = await collectCarouselSnapshot(getMemberSlideCards());
    const unconfirmedSnap = carouselSnap.filter((c) => c.isUnconfirmed);
    if (unconfirmedSnap.length > 0) {
      const seenUnconf = new Set();
      const unmatchedLabels = [];
      const processedUnconfirmedLabels = [];

      for (const c of unconfirmedSnap) {
        const key = c.nik || normalizeText(c.nama) || `idx_${c.idx}`;
        if (seenUnconf.has(key)) continue;
        seenUnconf.add(key);

        let label = `kartu #${c.idx + 1}`;
        if (c.nama && c.maskedNik) {
          label = `"${c.nama}" (${c.maskedNik})`;
        } else if (c.nama) {
          label = `"${c.nama}"`;
        } else if (c.maskedNik) {
          label = `NIK ${c.maskedNik}`;
        }

        const wasProcessed =
          (c.nik && processedCardKeys.has(c.nik)) ||
          (c.nama && processedCardNames.has(normalizeText(c.nama)));
        if (wasProcessed) {
          processedUnconfirmedLabels.push(label);
        } else {
          unmatchedLabels.push(label);
        }
      }

      if (unmatchedLabels.length > 0) {
        throw new FailSafeError(
          `Step 4 (Daftar Keluarga): Anggota di Form BPS ${unmatchedLabels.join(', ')} belum terkonfirmasi karena tidak ditemukan/tidak cocok dengan data Tab Anggota di SINDEN. Silakan tambahkan atau sesuaikan data anggota tersebut di SINDEN (termasuk jika sudah meninggal/pindah/pisah KK).`
        );
      }
      if (processedUnconfirmedLabels.length > 0) {
        throw new Error(
          `Step 4 (Daftar Keluarga): Anggota ${processedUnconfirmedLabels.join(', ')} sudah diproses tetapi status konfirmasi di Form BPS belum tersimpan ("Ubah"). Silakan Reset ke Antre dan coba ulang.`
        );
      }
    }

    // Anggota baru SINDEN yang belum ada di carousel BPS
    const unmatched = anggotaList.filter((m) => !matchedIds.has(m.id || m.nik || m.nama));
    if (unmatched.length > 0) {
      for (const newMember of unmatched) {
        const moreCard = await findVisibleCard(page, /apakah ada anggota keluarga lain/i, 4000);
        if (!moreCard) {
          const carouselSnap = await collectCarouselSnapshot(getMemberSlideCards());
          const snapSummary = carouselSnap
            .map((c) => `${c.nama || '-'} [${c.maskedNik || '-'}] <${c.buttonText || '-'}>`)
            .join('; ');
          const unmatchedNames = unmatched.map((u) => u.nama || u.nik || '-').join(', ');
          logWarn(
            `[Step 4] Anggota belum ter-match (${unmatchedNames}) & opsi Tambah Anggota tidak tampil. Carousel BPS (${carouselSnap.length} kartu vs ${anggotaList.length} SINDEN): ${snapSummary || 'kosong'}`
          );

          const memberNik = String(newMember.nik || newMember.identitas?.nik || '').replace(/\D+/g, '');
          const memberNamaNorm = normalizeText(newMember.nama || newMember.identitas?.nama || '');
          const existingCard = carouselSnap.find(
            (c) => (memberNik && c.nik === memberNik) || (memberNamaNorm && normalizeText(c.nama) === memberNamaNorm)
          );
          if (existingCard) {
            throw new FailSafeError(
              `Step 4 (Daftar Keluarga): Anggota "${newMember.nama}" sudah tercatat di carousel BPS (status: ${existingCard.buttonText || 'terdaftar'}), tetapi belum berhasil diproses/dicocokkan otomatis. Periksa kesesuaian NIK/Nama atau status pecah KK di SINDEN.`
            );
          }

          throw new FailSafeError(
            `Anggota "${newMember.nama}" belum ada di carousel BPS (${carouselSnap.length} kartu), tetapi opsi Tambah Anggota tidak tampil.`
          );
        }
        await selectRadioInCard(page, moreCard, /^Ya$/i, { allowLainnya: false, actionDelay: 500 });
        await this.runTambahAnggotaWizard(page, newMember);
        await dismissSaveDialogIfAny(page, 3000);
      }
    }

    const waitForNextActionOrMore = async (timeoutMs = 10000) => {
      const startedAt = Date.now();
      const deadline = startedAt + timeoutMs;
      while (Date.now() < deadline) {
        if (page.url().includes('/ringkasan')) return { ringkasan: true };
        const moreCard = await findVisibleCard(page, /apakah ada anggota keluarga lain/i, 200);
        if (moreCard) return { moreCard };
        const simpanVisible = await page.locator('button:has-text("Simpan Data")').first().isVisible().catch(() => false);
        if (simpanVisible) return { ready: true };
        if (Date.now() - startedAt >= 1200) {
          const memberStillOpen = Boolean(await findVisibleCard(page, /dimana keberadaan|status keberadaan/i, 120));
          const nextVisible =
            !memberStillOpen &&
            (await page.locator('button:has-text("Selanjutnya")').last().isVisible().catch(() => false));
          if (nextVisible) return { ready: true };
        }
        await pauseAction(page, 250);
      }
      return {};
    };

    const waitForStep4SubmitReady = async (timeoutMs = 3500) => {
      const deadline = Date.now() + timeoutMs;
      while (Date.now() < deadline) {
        if (page.url().includes('/ringkasan')) return true;
        const simpanVisible = await page.locator('button:has-text("Simpan Data")').first().isVisible().catch(() => false);
        const nextVisible = await page.locator('button:has-text("Selanjutnya")').last().isVisible().catch(() => false);
        if (simpanVisible || nextVisible) return true;
        await pauseAction(page, 250);
      }
      return false;
    };

    const clickTidakOnMoreCard = async (card) => {
      try {
        await selectRadioInCard(page, card, /^Tidak$/i, {
          allowLainnya: false,
          forceConfirm: true,
          actionDelay: 450,
          labelForError: 'Apakah ada anggota keluarga lain?',
        });
      } catch (radioErr) {
        const tidakBtn = card.locator('button:text-is("Tidak"), button:has-text("Tidak")').first();
        if (await tidakBtn.isVisible().catch(() => false)) {
          await tidakBtn.click();
          await pauseAction(page, 450);
          return;
        }
        throw radioErr;
      }
    };

    const afterState = await waitForNextActionOrMore(10000);
    if (afterState.moreCard) {
      await clickTidakOnMoreCard(afterState.moreCard);
      const readyAfterFirst = await waitForStep4SubmitReady(3500);
      if (!readyAfterFirst && !page.url().includes('/ringkasan')) {
        const retryCard = await findVisibleCard(page, /apakah ada anggota keluarga lain/i, 400);
        if (retryCard) {
          logWarn('[Step 4] Tombol Simpan Data/Selanjutnya belum muncul setelah pilih Tidak; mengulang klik Tidak.');
          await clickTidakOnMoreCard(retryCard);
          await waitForStep4SubmitReady(3000);
        }
      }
    } else if (!page.url().includes('/ringkasan')) {
      const hasSimpanPre = await page.locator('button:has-text("Simpan Data")').first().isVisible().catch(() => false);
      const hasNextPre = await page.locator('button:has-text("Selanjutnya")').last().isVisible().catch(() => false);
      if (!hasSimpanPre && !hasNextPre) {
        const lateMoreCard = await findVisibleCard(page, /apakah ada anggota keluarga lain/i, 2000);
        if (lateMoreCard) {
          await clickTidakOnMoreCard(lateMoreCard);
          await waitForStep4SubmitReady(3500);
        }
      }
    }

    await assertZeroInvalidFeedback(page, 'Step 4 (Daftar Keluarga)');
    if (!page.url().includes('/ringkasan')) {
      const hasSimpanData = await page.locator('button:has-text("Simpan Data")').first().isVisible().catch(() => false);
      const finalStep4Sel = hasSimpanData ? 'button:has-text("Simpan Data")' : 'button:has-text("Selanjutnya")';
      await clickSelanjutnyaAndWait(
        page,
        '/ringkasan',
        this.config.stepTimeoutMs,
        finalStep4Sel,
        'Step 4 (Daftar Keluarga)'
      );
    }

    return memberSyncs;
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
        await chk.check().catch(async () => {
          const cleanId = idSel.slice(1);
          await modal.locator(`label[for="${cleanId}"]`).first().click();
        });
      }
      await pauseAction(page, 220);
    }

    const finalKirimBtn = modal.locator('button:text-is("Kirim"), button:has-text("Kirim")').last();
    await finalKirimBtn.waitFor({ state: 'visible', timeout: 5000 });
    await page.waitForFunction(
      (btn) => btn && !btn.disabled,
      await finalKirimBtn.elementHandle(),
      { timeout: 5000 }
    ).catch(() => {});

    if (await finalKirimBtn.isDisabled().catch(() => false)) {
      throw new FailSafeError('Tombol "Kirim" di modal konfirmasi masih nonaktif setelah 3 checkbox dicentang.');
    }

    await pauseAction(page, 700);

    let bpsSubmit2xx = false;
    let sawHttp403 = false;
    const onResponse = (resp) => {
      try {
        const st = typeof resp.status === 'function' ? resp.status() : 0;
        const url = typeof resp.url === 'function' ? String(resp.url() || '') : '';
        const req = typeof resp.request === 'function' ? resp.request() : null;
        const method = req && typeof req.method === 'function' ? req.method() : '';
        if (url.includes('bps.go.id') && ['POST', 'PUT'].includes(method) && st >= 200 && st < 300) {
          bpsSubmit2xx = true;
        }
        if (st === 403) {
          sawHttp403 = true;
        }
      } catch {
        // abaikan error listener respons
      }
    };

    page.on?.('response', onResponse);
    try {
      await finalKirimBtn.click();

      const successP = page
        .locator('text=/Data berhasil disubmit/i')
        .first()
        .waitFor({ state: 'visible', timeout: 30000 })
        .then(() => ({ outcome: 'success' }))
        .catch((err) => ({ outcome: 'error', err }));

      const forbiddenP = page
        .locator('text=/403 Forbidden|Request forbidden by administrative rules/i')
        .first()
        .waitFor({ state: 'visible', timeout: 30000 })
        .then(() => ({ outcome: 'forbidden' }))
        .catch(() => new Promise(() => {}));

      const raceRes = await Promise.race([successP, forbiddenP]);
      if (raceRes.outcome === 'forbidden' || (raceRes.outcome === 'error' && sawHttp403)) {
        const redirectedAway = !String(page.url?.() || '').includes('dtsen-form.bps.go.id');
        if (bpsSubmit2xx || redirectedAway) {
          throw new Error(
            'Submit BPS kemungkinan sudah masuk, namun halaman konfirmasi SIKS-NG terkena blokir sementara 403 Forbidden (WAF). Tunggu 1-2 menit lalu Reset ke Antre agar otomatis tersinkronisasi (SV-DTSENBE-APU-BPS-003).'
          );
        }
        throw new Error(
          'Permintaan submit ditolak sementara oleh server BPS/SIKS-NG (403 Forbidden / WAF). Tunggu 1-2 menit lalu Reset ke Antre dan coba ulang.'
        );
      }
      if (raceRes.outcome === 'error') {
        throw raceRes.err;
      }
    } finally {
      page.off?.('response', onResponse);
    }

    const shot = await saveScreenshot(page, `submitted_${item.no_kk}`);
    logInfo(`BPS konfirmasi sukses: "Data berhasil disubmit" untuk KK ${item.no_kk}`);
    return { submitted: true, screenshot: shot };
  }

  async fillAllSteps(bpsPage, item, photoFiles, { dryRun = false, isNewFamily = false } = {}) {
    const visited = new Set();
    let memberSyncs = [];

    for (let stepHop = 0; stepHop < 6; stepHop++) {
      const currentUrl = bpsPage.url();
      logInfo(`Halaman aktif BPS: ${currentUrl}`);

      if (currentUrl.includes('/keterangan-keluarga')) {
        if (visited.has('step1')) throw new FailSafeError('Terjebak berulang di Step 1 (/keterangan-keluarga).');
        visited.add('step1');
        await this.fillStep1Keluarga(bpsPage, item, { isNewFamily });
      } else if (currentUrl.includes('/keterangan-perumahan')) {
        if (visited.has('step2')) throw new FailSafeError('Terjebak berulang di Step 2 (/keterangan-perumahan).');
        visited.add('step2');
        await this.fillStep2Perumahan(bpsPage, item, photoFiles);
      } else if (currentUrl.includes('/kepemilikan-aset')) {
        if (visited.has('step3')) throw new FailSafeError('Terjebak berulang di Step 3 (/kepemilikan-aset).');
        visited.add('step3');
        await this.fillStep3Aset(bpsPage, item);
      } else if (currentUrl.includes('/daftar-keluarga')) {
        if (visited.has('step4')) throw new FailSafeError('Terjebak berulang di Step 4 (/daftar-keluarga).');
        visited.add('step4');
        memberSyncs = (await this.fillStep4Anggota(bpsPage, item, { isNewFamily })) || [];
      } else if (currentUrl.includes('/ringkasan')) {
        const ringRes = await this.finalizeRingkasan(bpsPage, item, { dryRun });
        return { ...ringRes, memberSyncs };
      } else {
        throw new FailSafeError(`Halaman form BPS tidak dikenali: ${currentUrl}`);
      }
    }

    throw new FailSafeError('Navigasi step BPS tidak mencapai halaman /ringkasan.');
  }
}
