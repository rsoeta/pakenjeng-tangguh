import { saveScreenshot, logInfo, logWarn } from './logger.js';
import { mapProgramUsulanBansos, matchUsulanBansosModalRow, normalizeText } from './mapper.js';

export class UsulanBansosHoldError extends Error {
  constructor(message, screenshot = '') {
    super(message);
    this.name = 'UsulanBansosHoldError';
    this.screenshot = screenshot || '';
  }
}

function maskNikShort(nik) {
  const s = String(nik || '').replace(/\D+/g, '');
  if (s.length <= 8) return s || '-';
  return `${s.slice(0, 6)}******${s.slice(-4)}`;
}

/**
 * Membentuk alasan penolakan yang informatif dari dialog SV-DTSENBE-APU-18 SIKS-NG.
 * Contoh hasil: "(No. KK 3205331812070587) Masih penerima aktif PKH di SIKS-NG"
 */
export function formatSiksApu18Reason(dialogText, fallbackNoKk = '', fallbackProgram = '') {
  const clean = String(dialogText || '').replace(/\s+/g, ' ').trim();
  const kkMatch = clean.match(/\bNO\.?\s*KK\s*[:\-]?\s*(\d{16})\b/i);
  const fallbackCleanKk = String(fallbackNoKk || '').replace(/\D+/g, '');
  const noKk = kkMatch ? kkMatch[1] : fallbackCleanKk.length === 16 ? fallbackCleanKk : '';

  const progMatch = clean.match(
    /masih\s+penerima\s+aktif\s+([A-Za-z0-9/\-\s]+?)(?=\s+(?:Kode\s*:|SV-|\d{1,2}\/\d{1,2}\/\d{4}|Tutup|$))/i
  );
  const rawProgram = (progMatch ? progMatch[1] : fallbackProgram || 'bansos').replace(/\s+/g, ' ').trim();
  const programText = rawProgram || 'bansos';

  return noKk
    ? `(No. KK ${noKk}) Masih penerima aktif ${programText} di SIKS-NG`
    : `Masih penerima aktif ${programText} di SIKS-NG`;
}

/**
 * Mengklasifikasikan teks dialog respons SIKS-NG setelah klik "Ya, lanjutkan".
 * Sesuai ketentuan operator:
 * - Berhasil / Data berhasil diusulkan -> synced (code: OK)
 * - SV-DTSENBE-APU-19 (sudah diusulkan pada periode ini) -> synced (code: SV-DTSENBE-APU-19)
 * - SV-DTSENBE-APU-18 (masih penerima aktif PKH/Sembako) -> rejected (code: SV-DTSENBE-APU-18)
 * - Peringatan/error lain -> hold_manual
 */
export function classifySiksUsulanResponse(dialogText) {
  const clean = String(dialogText || '').replace(/\s+/g, ' ').trim();
  const codeMatch = clean.match(/\b(SV-[A-Z0-9-]+)\b/i);
  const extractedCode = codeMatch ? codeMatch[1].toUpperCase() : '';

  if (/SV-DTSENBE-APU-19|sudah diusulkan pada periode ini/i.test(clean)) {
    return {
      outcome: 'synced',
      code: 'SV-DTSENBE-APU-19',
      message: clean || 'Data sudah diusulkan pada periode ini (SV-DTSENBE-APU-19).',
    };
  }

  if (/SV-DTSENBE-APU-18|masih penerima aktif/i.test(clean)) {
    return {
      outcome: 'rejected',
      code: 'SV-DTSENBE-APU-18',
      message: clean || 'Masih penerima aktif bansos di SIKS-NG (SV-DTSENBE-APU-18).',
    };
  }

  if (/data berhasil diusulkan|\bberhasil\b/i.test(clean)) {
    return {
      outcome: 'synced',
      code: 'OK',
      message: clean || 'Data berhasil diusulkan di SIKS-NG.',
    };
  }

  return {
    outcome: 'hold_manual',
    code: extractedCode || 'SIKS_WARNING',
    message: clean || 'SIKS-NG menampilkan peringatan yang belum dikenali.',
  };
}

export function selectUsulanBansosPage(pages, targetUrl = 'https://siks.kemensos.go.id/usulan-bansos') {
  let targetHost = 'siks.kemensos.go.id';
  try {
    targetHost = new URL(targetUrl).host.toLowerCase();
  } catch {
    // Gunakan default host
  }

  const openPages = (pages || []).filter((p) => p && (typeof p.isClosed !== 'function' || !p.isClosed()));

  const parsePageUrl = (p) => {
    try {
      const raw = typeof p.url === 'function' ? p.url() : '';
      return new URL(raw);
    } catch {
      return null;
    }
  };

  const exactUsulanPage = openPages.find((p) => {
    const u = parsePageUrl(p);
    return Boolean(u && u.host.toLowerCase() === targetHost && u.pathname.toLowerCase().includes('/usulan-bansos'));
  });
  if (exactUsulanPage) {
    return { page: exactUsulanPage, needsGoto: false };
  }

  const sameHostPage = openPages.find((p) => {
    const u = parsePageUrl(p);
    return Boolean(u && u.host.toLowerCase() === targetHost);
  });
  if (sameHostPage) {
    return { page: sameHostPage, needsGoto: true };
  }

  return { page: null, needsGoto: true };
}

function getSafePageUrl(page) {
  try {
    return typeof page?.url === 'function' ? String(page.url() || '') : '';
  } catch {
    return '';
  }
}

function isLoginRedirectUrl(page) {
  const curUrl = getSafePageUrl(page).toLowerCase();
  return curUrl.includes('/login') || curUrl.includes('sso') || curUrl.includes('auth');
}

export class UsulanBansosFiller {
  constructor(config) {
    this.config = config;
    this.lastModalSignature = '';
  }

  getTargetUrl() {
    return this.config.siksUsulanBansosUrl || 'https://siks.kemensos.go.id/usulan-bansos';
  }

  async ensurePengusulanTabActive(page) {
    try {
      const tabLoc = page.locator('[role="tab"]:has-text("Pengusulan"), button:has-text("Pengusulan")');
      const pengusulanTab = typeof tabLoc?.first === 'function' ? tabLoc.first() : tabLoc;
      if (pengusulanTab && (await pengusulanTab.isVisible().catch(() => false))) {
        const selected = await pengusulanTab.getAttribute('aria-selected').catch(() => 'true');
        if (selected !== 'true') {
          await pengusulanTab.click().catch(() => {});
          await page.waitForTimeout(400);
        }
      }
    } catch {
      // Abaikan jika mock/halaman belum menyediakan selector tab Pengusulan
    }
  }

  async ensureUsulanBansosPage(context) {
    const pages = context.pages().filter((p) => !p.isClosed());
    const targetUrl = this.getTargetUrl();
    const { page: existingPage, needsGoto } = selectUsulanBansosPage(pages, targetUrl);
    let page = existingPage;

    if (!page) {
      logInfo(`[Usulan Bansos] Membuka tab SIKS-NG: ${targetUrl}`);
      page = await context.newPage();
      await page.goto(targetUrl, { waitUntil: 'domcontentloaded', timeout: this.config.stepTimeoutMs });
    } else if (needsGoto) {
      logInfo(`[Usulan Bansos] Mengarahkan tab SIKS-NG ke: ${targetUrl}`);
      await page.goto(targetUrl, { waitUntil: 'domcontentloaded', timeout: this.config.stepTimeoutMs });
    }

    if (typeof page.bringToFront === 'function') {
      await page.bringToFront().catch(() => {});
    }

    const readyDeadline = Date.now() + Math.min(15000, this.config.stepTimeoutMs || 15000);
    while (Date.now() < readyDeadline) {
      if (isLoginRedirectUrl(page)) {
        throw new Error('SIKS-NG belum login atau sesi telah habis. Silakan login terlebih dahulu di browser operator.');
      }

      await this.ensurePengusulanTabActive(page);
      const nikReady = await this.tryFindNikInput(page);
      if (nikReady) {
        break;
      }

      await page.waitForTimeout(300);
    }

    if (isLoginRedirectUrl(page)) {
      throw new Error('SIKS-NG belum login atau sesi telah habis. Silakan login terlebih dahulu di browser operator.');
    }

    await this.resetSearchPage(page);
    return page;
  }

  async closeAllResponseDialogs(page) {
    for (let i = 0; i < 6; i++) {
      const tutupBtn = page.locator('.MuiDialog-root button:has-text("Tutup")').last();
      if (!(await tutupBtn.isVisible().catch(() => false))) break;
      await tutupBtn.click().catch(() => {});
      await page.waitForTimeout(350);
    }
  }

  async resetSearchPage(page) {
    await this.closeAllResponseDialogs(page);

    const batalBtn = page.locator('.MuiDialog-root button:has-text("Batal")').last();
    if (await batalBtn.isVisible().catch(() => false)) {
      await batalBtn.click().catch(() => {});
      await page.waitForTimeout(300);
    }

    const kembaliBtn = page.locator('.MuiDialog-root button:has-text("Kembali")').last();
    if (await kembaliBtn.isVisible().catch(() => false)) {
      await kembaliBtn.click().catch(() => {});
      await page.waitForTimeout(300);
    }

    const resetBtn = page.locator('button:has-text("Reset")').first();
    if (await resetBtn.isVisible().catch(() => false)) {
      await resetBtn.click().catch(() => {});
      await page.waitForTimeout(500);
    }
  }

  async tryFindNikInput(page) {
    const labeled = page
      .locator('.MuiFormControl-root')
      .filter({ has: page.locator('label', { hasText: /^NIK\s*\*?$/i }) })
      .first()
      .locator('input')
      .first();

    if (await labeled.isVisible().catch(() => false)) {
      return labeled;
    }

    const controls = page.locator('.MuiFormControl-root');
    const count = typeof controls?.count === 'function' ? await controls.count().catch(() => 0) : 0;
    for (let i = 0; i < count; i++) {
      const fc = controls.nth(i);
      if (!(await fc.isVisible().catch(() => false))) continue;
      const lblTxt = normalizeText(await fc.locator('label').first().innerText().catch(() => ''));
      if (lblTxt === 'nik') {
        const inp = fc.locator('input').first();
        if (await inp.isVisible().catch(() => false)) return inp;
      }
    }

    return null;
  }

  async findNikInput(page, timeoutMs = 10000) {
    const deadline = Date.now() + Math.max(0, timeoutMs);

    while (true) {
      if (isLoginRedirectUrl(page)) {
        throw new Error('SIKS-NG belum login atau sesi telah habis. Silakan login terlebih dahulu di browser operator.');
      }

      const found = await this.tryFindNikInput(page);
      if (found) {
        return found;
      }

      await this.ensurePengusulanTabActive(page);

      if (Date.now() >= deadline) {
        break;
      }
      await page.waitForTimeout(300);
    }

    const curUrl = getSafePageUrl(page);
    throw new Error(
      `Kolom input NIK pada halaman Pengusulan SIKS-NG tidak ditemukan${curUrl ? ` (URL saat ini: ${curUrl})` : ''}.`
    );
  }

  async captureHoldAndReset(page, cleanNik, message) {
    const shot = await saveScreenshot(page, `usulan_bansos_hold_${cleanNik || 'unknown'}`).catch(() => '');
    await this.resetSearchPage(page).catch(() => {});
    throw new UsulanBansosHoldError(message, shot);
  }

  async selectSearchResultRow(page) {
    try {
      const cellLoc = page.locator('.MuiDataGrid-row .MuiDataGrid-cell, [role="row"][data-rowindex="0"] [role="cell"]');
      const cell = typeof cellLoc?.first === 'function' ? cellLoc.first() : cellLoc;
      if (cell && typeof cell.isVisible === 'function' && (await cell.isVisible().catch(() => false))) {
        await cell.click().catch(() => {});
        await page.waitForTimeout(250);
      }
    } catch {
      // Abaikan jika halaman/mock tidak menggunakan DataGrid standar
    }
    await this.scrollSearchResultRight(page);
  }

  async scrollSearchResultRight(page) {
    if (typeof page?.evaluate !== 'function') return;
    await page
      .evaluate(() => {
        const selectors = ['.MuiDataGrid-virtualScroller', '.MuiTableContainer-root', '[role="grid"]'];
        for (const sel of selectors) {
          for (const el of document.querySelectorAll(sel)) {
            if (el && el.scrollWidth > el.clientWidth) {
              el.scrollLeft = el.scrollWidth;
            }
          }
        }
      })
      .catch(() => {});
  }

  async isSearchLoading(page, cariBtn) {
    try {
      if (cariBtn && (await cariBtn.isDisabled().catch(() => false))) {
        return true;
      }
      if (cariBtn && typeof cariBtn.getAttribute === 'function') {
        const cls = String((await cariBtn.getAttribute('class').catch(() => '')) || '');
        if (cls.includes('MuiLoadingButton-loading')) return true;
      }
      const spinner = page.locator('.MuiCircularProgress-root').first();
      if (spinner && typeof spinner.isVisible === 'function' && (await spinner.isVisible().catch(() => false))) {
        return true;
      }
    } catch {
      // Abaikan jika mock tidak mendukung seluruh selector loading
    }
    return false;
  }

  async extractModalMemberRows(dialog) {
    let headerNamaIdx = -1;
    let headerNikIdx = -1;
    let headerTglIdx = -1;

    try {
      const ths = dialog.locator('table thead th');
      const thCount = typeof ths?.count === 'function' ? await ths.count().catch(() => 0) : 0;
      for (let h = 0; h < thCount; h++) {
        const thText = normalizeText(await ths.nth(h).innerText().catch(() => '')).toUpperCase();
        if (!thText) continue;
        if (headerNamaIdx < 0 && thText.includes('NAMA')) headerNamaIdx = h;
        if (headerNikIdx < 0 && /\bNIK\b/.test(thText)) headerNikIdx = h;
        if (headerTglIdx < 0 && (thText.includes('TGL') || thText.includes('TANGGAL')) && thText.includes('LAHIR')) {
          headerTglIdx = h;
        }
      }
    } catch {
      // Gunakan fallback berbasis tdCount bila thead tidak tersedia
    }

    const trs = dialog.locator('table tbody tr');
    const count = await trs.count().catch(() => 0);
    const rows = [];

    for (let i = 0; i < count; i++) {
      const tr = trs.nth(i);
      const rawText = (await tr.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
      if (!rawText) continue;

      const chk = tr.locator('input[type="checkbox"]').first();
      const hasCheckbox = (await chk.count().catch(() => 0)) > 0;

      const tds = tr.locator('td');
      const tdCount = await tds.count().catch(() => 0);
      const namaIdx = headerNamaIdx >= 0 ? headerNamaIdx : tdCount >= 6 ? 2 : 1;
      const nikIdx = headerNikIdx >= 0 ? headerNikIdx : tdCount >= 6 ? 3 : 2;
      const tglIdx = headerTglIdx >= 0 ? headerTglIdx : tdCount >= 6 ? 5 : 4;

      const nama = tdCount > namaIdx ? (await tds.nth(namaIdx).innerText().catch(() => '')).trim() : '';
      const nikCell = tdCount > nikIdx ? (await tds.nth(nikIdx).innerText().catch(() => '')).trim() : rawText;
      const tglLahir = tdCount > tglIdx ? (await tds.nth(tglIdx).innerText().catch(() => '')).trim() : '';

      const prefixMatch =
        String(nikCell || '').match(/\b(\d{12})(?:\*+|\d{4})?/) ||
        String(rawText || '').match(/\b(\d{12})(?:\*+|\d{4})?/);

      // Abaikan baris placeholder / loading sebelum data anggota asli muncul
      if (!hasCheckbox && !prefixMatch) continue;

      const disabled = hasCheckbox ? await chk.isDisabled().catch(() => false) : false;

      rows.push({
        index: i,
        locator: tr,
        checkbox: chk,
        text: rawText,
        nama,
        nikPrefix12: prefixMatch ? prefixMatch[1] : '',
        tglLahir,
        disabled,
      });
    }

    return rows;
  }

  async waitForModalMemberRows(modalDialog, page, timeoutMs = 8000) {
    const deadline = Date.now() + Math.max(0, timeoutMs);
    while (true) {
      const rows = await this.extractModalMemberRows(modalDialog);
      if (rows.length > 0) {
        return rows;
      }
      if (Date.now() >= deadline) {
        return [];
      }
      await page.waitForTimeout(250);
    }
  }

  async waitForModalMemberMatch(modalDialog, page, item, timeoutMs = 8000) {
    const rowSig = (rows) => rows.map((r) => `${r.nikPrefix12}|${r.nama}`).join('||');
    const deadline = Date.now() + Math.max(0, timeoutMs);
    let settledOnceForSameSig = false;

    while (true) {
      const rows = await this.extractModalMemberRows(modalDialog);
      const matchResult = matchUsulanBansosModalRow(rows, item);

      if (matchResult.matched) {
        const sig = rowSig(rows);
        if (this.lastModalSignature && sig === this.lastModalSignature && !settledOnceForSameSig) {
          settledOnceForSameSig = true;
          await page.waitForTimeout(500);
          const finalRows = await this.extractModalMemberRows(modalDialog);
          const finalMatch = matchUsulanBansosModalRow(finalRows, item);
          if (finalMatch.matched) {
            this.lastModalSignature = rowSig(finalRows);
            return { rows: finalRows, matched: finalMatch.matched, reason: finalMatch.reason };
          }
        } else {
          this.lastModalSignature = sig;
          return { rows, matched: matchResult.matched, reason: matchResult.reason };
        }
      }

      if (Date.now() >= deadline) {
        if (rows.length > 0) {
          this.lastModalSignature = rowSig(rows);
        }
        return { rows, matched: null, reason: matchResult.reason };
      }

      await page.waitForTimeout(250);
    }
  }

  async findProgramCheckbox(dialog, targetProgram) {
    const expectedValue = targetProgram === 'SEMBAKO' ? '2' : targetProgram === 'PKH' ? '3' : '';
    const byLabel = dialog
      .locator('.MuiFormControlLabel-root')
      .filter({ hasText: new RegExp(`\\b${targetProgram}\\b`, 'i') })
      .first()
      .locator('input[type="checkbox"]')
      .first();

    if ((await byLabel.count().catch(() => 0)) > 0) {
      return byLabel;
    }

    if (expectedValue) {
      const byVal = dialog.locator(`input[type="checkbox"][value="${expectedValue}"]`).first();
      if ((await byVal.count().catch(() => 0)) > 0) {
        return byVal;
      }
    }

    return null;
  }

  async processItem(page, item, { dryRun = false } = {}) {
    const cleanNik = String(item?.nik || '').replace(/\D+/g, '');
    if (cleanNik.length !== 16) {
      throw new UsulanBansosHoldError(`NIK di SINDEN tidak valid (harus 16 digit): "${item?.nik || '-'}".`);
    }

    const targetProgram =
      item?.siks_program_target || mapProgramUsulanBansos(item?.program_nama, item?.program_bansos);
    if (!targetProgram) {
      throw new UsulanBansosHoldError(
        `Program "${item?.program_nama || item?.program_bansos || '-'}" tidak didukung otomasi /usulan-bansos (hanya PKH & SEMBAKO).`
      );
    }

    const maskedNik = maskNikShort(cleanNik);
    await this.resetSearchPage(page);

    // 1. Ketik NIK & klik Cari
    logInfo(`[Usulan Bansos] Mencari NIK ${maskedNik} di SIKS-NG...`);
    const nikInput = await this.findNikInput(page);
    await nikInput.click().catch(() => {});
    await nikInput.fill('');
    await nikInput.fill(cleanNik);
    await page.waitForTimeout(250);

    const cariBtn = page.locator('button:has-text("Cari")').first();
    await cariBtn.waitFor({ state: 'visible', timeout: 5000 });
    await cariBtn.click();

    // Tunggu muncul tombol Usulkan (valid) atau Reset tanpa Usulkan (NIK tidak ditemukan)
    const searchDeadline = Date.now() + Math.max(12000, this.config.stepTimeoutMs);
    let resetSeenWithoutUsulkanSince = 0;
    let usulkanMainBtn = null;

    while (Date.now() < searchDeadline) {
      const candidateBtn = page.locator('button:has-text("Usulkan")').first();
      if (await candidateBtn.isVisible().catch(() => false)) {
        usulkanMainBtn = candidateBtn;
        break;
      }

      const errDialog = page.locator('.MuiDialog-root').filter({ hasText: /Peringatan|Gagal|Error|SV-/i }).first();
      if (await errDialog.isVisible().catch(() => false)) {
        const errText = (await errDialog.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
        await this.captureHoldAndReset(
          page,
          cleanNik,
          errText || `NIK ${maskedNik} ditolak oleh SIKS-NG saat pencarian.`
        );
      }

      const resetVisible = await page.locator('button:has-text("Reset")').first().isVisible().catch(() => false);
      if (resetVisible) {
        await this.scrollSearchResultRight(page);
        const btnAfterScroll = page.locator('button:has-text("Usulkan")').first();
        if (await btnAfterScroll.isVisible().catch(() => false)) {
          usulkanMainBtn = btnAfterScroll;
          break;
        }
      }

      const stillLoading = await this.isSearchLoading(page, cariBtn);
      if (resetVisible && !stillLoading) {
        if (!resetSeenWithoutUsulkanSince) {
          resetSeenWithoutUsulkanSince = Date.now();
        } else if (Date.now() - resetSeenWithoutUsulkanSince >= 2500) {
          break;
        }
      } else {
        resetSeenWithoutUsulkanSince = 0;
      }

      await page.waitForTimeout(300);
    }

    if (!usulkanMainBtn) {
      await this.captureHoldAndReset(
        page,
        cleanNik,
        `NIK ${maskedNik} (${item?.nama || '-'}) tidak ditemukan atau tidak tersedia tombol Usulkan di SIKS-NG.`
      );
    }

    // 2. Pilih baris DataGrid & klik tombol Usulkan -> buka modal Pengusulan Bansos (retry 1x bila modal stale off-by-one)
    let matched = null;
    let reason = 'empty_table';
    let modalDialog = null;

    try {
      for (let modalAttempt = 1; modalAttempt <= 2; modalAttempt++) {
        await this.selectSearchResultRow(page);
        const activeUsulkanBtn = page.locator('button:has-text("Usulkan")').first();
        if (typeof activeUsulkanBtn?.waitFor === 'function') {
          await activeUsulkanBtn.waitFor({ state: 'visible', timeout: 5000 });
        }

        if (modalAttempt === 1) {
          logInfo(`[Usulan Bansos] Membuka modal Pengusulan Bansos (${targetProgram}) untuk ${item?.nama || maskedNik}...`);
        } else {
          logWarn(
            `[Usulan Bansos] Modal SIKS-NG menampilkan KK sebelumnya (stale) untuk ${item?.nama || maskedNik}; membuka ulang modal...`
          );
        }
        await activeUsulkanBtn.click();

        modalDialog = page
          .locator('.MuiDialog-root')
          .filter({ hasText: /Pengusulan Bansos/i })
          .first();
        try {
          await modalDialog.waitFor({ state: 'visible', timeout: 8000 });
        } catch {
          await this.captureHoldAndReset(page, cleanNik, 'Modal Pengusulan Bansos di SIKS-NG tidak terbuka.');
        }

        // 3. Cari & centang perwakilan warga pada tabel Daftar Anggota Keluarga
        const attemptTimeoutMs =
          modalAttempt === 1
            ? Math.min(2500, Math.max(1200, this.config.stepTimeoutMs || 2500))
            : Math.min(6000, Math.max(3000, this.config.stepTimeoutMs || 6000));
        const matchRes = await this.waitForModalMemberMatch(modalDialog, page, item, attemptTimeoutMs);
        matched = matchRes.matched;
        reason = matchRes.reason;

        if (matched) {
          break;
        }

        if (modalAttempt === 1) {
          // Tutup modal stale via Batal sebelum mencoba klik Usulkan ulang
          const batalBtn = modalDialog.locator('button:has-text("Batal")').last();
          if (await batalBtn.isVisible().catch(() => false)) {
            await batalBtn.click().catch(() => {});
            if (typeof modalDialog?.waitFor === 'function') {
              await modalDialog.waitFor({ state: 'hidden', timeout: 3000 }).catch(() => {});
            }
            await page.waitForTimeout(350);
          } else {
            break;
          }
        }
      }

      if (!matched) {
        await this.captureHoldAndReset(
          page,
          cleanNik,
          `Warga "${item?.nama || '-'}" (${maskedNik}) tidak ditemukan pada tabel Daftar Anggota Keluarga di SIKS-NG (${reason}).`
        );
      }

      if (matched.disabled) {
        await this.captureHoldAndReset(
          page,
          cleanNik,
          `Anggota "${item?.nama || '-'}" (${maskedNik}) tidak dapat dipilih sebagai perwakilan bansos di SIKS-NG (checkbox nonaktif).`
        );
      }

      if (!(await matched.checkbox.isChecked().catch(() => false))) {
        await matched.checkbox.scrollIntoViewIfNeeded().catch(() => {});
        await matched.checkbox.check().catch(async () => {
          await matched.checkbox.click({ force: true });
        });
        await page.waitForTimeout(200);
      }
      if (!(await matched.checkbox.isChecked().catch(() => false))) {
        await this.captureHoldAndReset(
          page,
          cleanNik,
          `Gagal mencentang perwakilan "${item?.nama || '-'}" (${maskedNik}) di modal SIKS-NG.`
        );
      }

      // 4. Centang Jenis Bansos (PKH / SEMBAKO)
      const progCheckbox = await this.findProgramCheckbox(modalDialog, targetProgram);
      if (!progCheckbox) {
        await this.captureHoldAndReset(
          page,
          cleanNik,
          `Pilihan program "${targetProgram}" tidak ditemukan pada modal Pengusulan Bansos SIKS-NG.`
        );
      }

      if (await progCheckbox.isDisabled().catch(() => false)) {
        await this.captureHoldAndReset(
          page,
          cleanNik,
          `Pilihan program "${targetProgram}" nonaktif (disabled) untuk ${item?.nama || maskedNik} di SIKS-NG.`
        );
      }

      if (!(await progCheckbox.isChecked().catch(() => false))) {
        await progCheckbox.scrollIntoViewIfNeeded().catch(() => {});
        await progCheckbox.check().catch(async () => {
          await progCheckbox.click({ force: true });
        });
        await page.waitForTimeout(200);
      }
      if (!(await progCheckbox.isChecked().catch(() => false))) {
        await this.captureHoldAndReset(
          page,
          cleanNik,
          `Gagal mencentang program "${targetProgram}" di modal SIKS-NG.`
        );
      }

      // Pastikan tombol Usulkan di dalam modal aktif
      const modalUsulkanBtn = modalDialog.locator('button:has-text("Usulkan")').last();
      const enableDeadline = Date.now() + 3000;
      let isSubmitEnabled = false;
      while (Date.now() < enableDeadline) {
        if (
          (await modalUsulkanBtn.isVisible().catch(() => false)) &&
          !(await modalUsulkanBtn.isDisabled().catch(() => true))
        ) {
          isSubmitEnabled = true;
          break;
        }
        await page.waitForTimeout(150);
      }

      if (!isSubmitEnabled) {
        await this.captureHoldAndReset(
          page,
          cleanNik,
          `Tombol "Usulkan" tetap nonaktif setelah memilih ${item?.nama || maskedNik} & ${targetProgram}.`
        );
      }

      // 5. Dry-Run berhenti sebelum klik Usulkan
      if (dryRun) {
        const screenshot = await saveScreenshot(page, `dryrun_usulan_bansos_${cleanNik}`);
        await this.resetSearchPage(page);
        return {
          outcome: 'dry_run_ok',
          code: 'DRY_RUN',
          note: `Dry-run lolos (warga & program ${targetProgram} tercentang, tombol Usulkan aktif).`,
          screenshot,
        };
      }

      // 6. Auto-Submit: Usulkan -> Konfirmasi "Ya, lanjutkan" -> baca respons dialog
      logInfo(`[Usulan Bansos] Mengirim pengusulan ${targetProgram} untuk ${item?.nama || maskedNik}...`);
      await modalUsulkanBtn.click();

      const confirmDialog = page
        .locator('.MuiDialog-root')
        .filter({ hasText: /Ya,\s*lanjutkan/i })
        .last();
      try {
        await confirmDialog.waitFor({ state: 'visible', timeout: 8000 });
      } catch {
        await this.captureHoldAndReset(page, cleanNik, 'Dialog konfirmasi "Ya, lanjutkan" SIKS-NG tidak muncul.');
      }

      await confirmDialog.locator('button:has-text("Ya, lanjutkan")').last().click();

      // Tunggu dialog hasil (Berhasil / SV-DTSENBE-APU-19 / SV-DTSENBE-APU-18 / Peringatan lain)
      const respDeadline = Date.now() + Math.max(15000, this.config.stepTimeoutMs);
      let respText = '';
      while (Date.now() < respDeadline) {
        const dialogs = page.locator('.MuiDialog-root');
        const dCount = await dialogs.count().catch(() => 0);
        for (let i = dCount - 1; i >= 0; i--) {
          const dlg = dialogs.nth(i);
          if (!(await dlg.isVisible().catch(() => false))) continue;
          const txt = (await dlg.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
          if (!txt) continue;
          if (/Saya bertanggung jawab atas pengusulan bansos ini/i.test(txt)) continue;
          if (/PILIH PERWAKILAN BANSOS/i.test(txt) && !/Berhasil|Peringatan|SV-|Tutup/i.test(txt)) continue;
          if (/Tutup|Berhasil|Data berhasil diusulkan|Peringatan|SV-DTSENBE-APU-|Gagal|Error/i.test(txt)) {
            respText = txt;
            break;
          }
        }
        if (respText) break;
        await page.waitForTimeout(300);
      }

      if (!respText) {
        const errShot = await saveScreenshot(page, `usulan_bansos_timeout_${cleanNik}`);
        await this.resetSearchPage(page);
        throw new Error(`SIKS-NG tidak menampilkan dialog hasil setelah konfirmasi (screenshot: ${errShot || '-'}).`);
      }

      const classified = classifySiksUsulanResponse(respText);
      const screenshot = await saveScreenshot(page, `usulan_bansos_${classified.outcome}_${cleanNik}`);

      // Tutup seluruh alert hasil (termasuk jika "Berhasil" muncul 2x bertumpuk) + Reset halaman
      await this.closeAllResponseDialogs(page);
      await this.resetSearchPage(page);

      if (classified.outcome === 'hold_manual') {
        logWarn(`[Usulan Bansos] SIKS-NG menolak (${classified.code}): ${classified.message}`);
        return {
          outcome: 'hold_manual',
          code: classified.code,
          note: classified.message,
          screenshot,
        };
      }

      if (classified.outcome === 'rejected') {
        const alasan = formatSiksApu18Reason(classified.message, item?.no_kk, targetProgram);
        logWarn(`[Usulan Bansos] SIKS-NG menolak penerima aktif (${classified.code}): ${alasan}`);
        return {
          outcome: 'rejected',
          code: classified.code,
          alasan,
          note: `${alasan} (${classified.code}) — Otomatis ditolak & WA penolakan dikirim.`,
          screenshot,
        };
      }

      const notePrefix =
        classified.code === 'SV-DTSENBE-APU-19'
          ? 'Sudah diusulkan pada periode ini (SV-DTSENBE-APU-19)'
          : `Berhasil diusulkan (${targetProgram}) di SIKS-NG`;

      return {
        outcome: 'synced',
        code: classified.code,
        note: `${notePrefix} — Otomatis diverifikasi & WA terkirim.`,
        screenshot,
      };
    } catch (err) {
      if (!(err instanceof UsulanBansosHoldError)) {
        await this.resetSearchPage(page).catch(() => {});
      }
      throw err;
    }
  }
}
