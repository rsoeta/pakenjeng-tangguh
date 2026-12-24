import { logInfo, logWarn, saveScreenshot } from './logger.js';
import { normalizeText, tahapToSiksPeriodeHints } from './mapper.js';

/**
 * Memilih tab SIKS-NG /verifikasi-transaksi-sudah-salur-bansos.
 * Wajib mencocokkan hostname agar tidak pernah memilih tab SINDEN.
 */
export function selectVerifikasiSalurPage(
  pages,
  targetUrl = 'https://siks.kemensos.go.id/verifikasi-transaksi-sudah-salur-bansos'
) {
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

  const exactPage = openPages.find((p) => {
    const u = parsePageUrl(p);
    return Boolean(
      u && u.host.toLowerCase() === targetHost && u.pathname.toLowerCase().includes('/verifikasi-transaksi-sudah-salur-bansos')
    );
  });
  if (exactPage) {
    return { page: exactPage, needsGoto: false };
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

function maskNikShort(nik) {
  const s = String(nik || '').replace(/\D+/g, '');
  if (s.length <= 8) return s || '-';
  return `${s.slice(0, 6)}******${s.slice(-4)}`;
}

export function buildPageSignature(rows = []) {
  if (!Array.isArray(rows) || rows.length === 0) return '';
  return rows
    .slice(0, 3)
    .map((r) => `${r?.nikPrefix12 || ''}|${r?.nama || ''}|${r?.periode || ''}`)
    .join('||');
}

export class VerifikasiSalurFiller {
  constructor(config = {}) {
    this.config = config;
  }

  getTargetUrl() {
    return (
      this.config.siksVerifikasiSalurUrl ||
      'https://siks.kemensos.go.id/verifikasi-transaksi-sudah-salur-bansos'
    );
  }

  async ensurePage(context) {
    const pages = context.pages().filter((p) => !p.isClosed());
    const targetUrl = this.getTargetUrl();
    const { page: existingPage, needsGoto } = selectVerifikasiSalurPage(pages, targetUrl);
    let page = existingPage;

    if (!page) {
      logInfo(`[Verifikasi Salur] Membuka tab SIKS-NG: ${targetUrl}`);
      page = await context.newPage();
      await page.goto(targetUrl, { waitUntil: 'domcontentloaded', timeout: this.config.stepTimeoutMs || 25000 });
    } else if (needsGoto) {
      logInfo(`[Verifikasi Salur] Mengarahkan tab SIKS-NG ke: ${targetUrl}`);
      await page.goto(targetUrl, { waitUntil: 'domcontentloaded', timeout: this.config.stepTimeoutMs || 25000 });
    }

    if (typeof page.bringToFront === 'function') {
      await page.bringToFront().catch(() => {});
    }

    await page.waitForTimeout(800);
    if (isLoginRedirectUrl(page)) {
      throw new Error('SIKS-NG belum login atau sesi telah habis. Silakan login terlebih dahulu di browser Edge.');
    }

    return page;
  }

  async focusCaptchaInput(page) {
    // STRICT: Hanya menggulir, memfokuskan kursor, & menyeleksi teks lama agar operator mudah mengetik ulang.
    // TIDAK pernah membaca, menghitung, atau mengisi nilai Captcha maupun menekan tombol Cari.
    try {
      const captchaInput = page.locator('.MuiTextField-root input').last();
      if (await captchaInput.isVisible().catch(() => false)) {
        await captchaInput.scrollIntoViewIfNeeded().catch(() => {});
        if (typeof captchaInput.focus === 'function') {
          await captchaInput.focus().catch(() => {});
        }
        if (typeof captchaInput.evaluate === 'function') {
          await captchaInput.evaluate((el) => {
            if (el && typeof el.select === 'function') el.select();
          }).catch(() => {});
        }
        return true;
      }
    } catch {
      // Abaikan jika input Captcha tidak ditemukan
    }
    return false;
  }

  async dismissCaptchaReloadDialog(page) {
    try {
      const dialogs = page.locator('.MuiDialog-root');
      const dCount = typeof dialogs?.count === 'function' ? await dialogs.count().catch(() => 0) : 0;
      const captchaRe = /captcha|Kode:\s*222|Peringatan|tidak\s+sesuai|tidak\s+valid|\bsalah\b/i;
      const skipRe = /Verifikasi Transaksi Salur Bansos|Ya,\s*lanjutkan/i;

      for (let i = dCount - 1; i >= 0; i--) {
        const dlg = dialogs.nth(i);
        if (!(await dlg.isVisible().catch(() => false))) continue;
        const txt = (await dlg.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
        if (!txt || skipRe.test(txt) || !captchaRe.test(txt)) continue;

        const tutupBtn = dlg.locator('button:has-text("Tutup")').last();
        if (!(await tutupBtn.isVisible().catch(() => false))) continue;

        await tutupBtn.click({ timeout: 2000 }).catch(async () => {
          await tutupBtn.click({ force: true, timeout: 1500 }).catch(async () => {
            if (typeof tutupBtn.evaluate === 'function') {
              await tutupBtn.evaluate((el) => el.click()).catch(() => {});
            }
          });
        });
        await page.waitForTimeout(150);
        await this.focusCaptchaInput(page);
        logInfo(
          '[Verifikasi Salur] Alert Captcha/Peringatan ditutup otomatis — kursor diarahkan kembali ke kolom Kode Captcha.'
        );
        return true;
      }
    } catch {
      // Abaikan jika tidak ada dialog Captcha/Peringatan
    }
    return false;
  }

  async closeResponseDialogs(page) {
    let sawCaptchaReload = false;
    for (let i = 0; i < 8; i++) {
      if (!sawCaptchaReload) {
        const captchaDlg = page
          .locator('.MuiDialog-root')
          .filter({ hasText: /muat ulang captcha|Kode:\s*222/i })
          .last();
        if (await captchaDlg.isVisible().catch(() => false)) {
          sawCaptchaReload = true;
        }
      }

      const tutupBtn = page.locator('.MuiDialog-root button:has-text("Tutup")').last();
      if (!(await tutupBtn.isVisible().catch(() => false))) break;
      await tutupBtn.click({ timeout: 2000 }).catch(async () => {
        await tutupBtn.click({ force: true, timeout: 1500 }).catch(async () => {
          if (typeof tutupBtn.evaluate === 'function') {
            await tutupBtn.evaluate((el) => el.click()).catch(() => {});
          }
        });
      });
      await page.waitForTimeout(150);
    }
    return sawCaptchaReload;
  }

  async isResultTabsVisible(page) {
    try {
      const tabBelum = page.locator('[role="tab"]:has-text("Daftar Belum Verifikasi"), button:has-text("Daftar Belum Verifikasi")').first();
      const tabSudah = page.locator('[role="tab"]:has-text("Daftar Sudah Verifikasi"), button:has-text("Daftar Sudah Verifikasi")').first();
      const bVis = await tabBelum.isVisible().catch(() => false);
      const sVis = await tabSudah.isVisible().catch(() => false);
      return bVis || sVis;
    } catch {
      return false;
    }
  }

  /**
   * Mengisi filter pencarian SIKS-NG (Nama/NIK + Bansos + Periode Bansos).
   * STRICT: Tidak pernah membaca, menghitung, atau mengisi kolom Captcha maupun menekan tombol Cari.
   */
  async prepareSearchForm(page, { nama = '', nik = '', program = '', tahap = '' } = {}) {
    await this.closeResponseDialogs(page).catch(() => {});

    // Catat signature hasil lama sebelum Reset agar waitForSearchTableReady bisa menolak data stale
    const prevRows = await this.extractTableRows(page).catch(() => []);
    const prevSignature = buildPageSignature(prevRows);

    // Klik Reset secara tegas agar riwayat pencarian sebelumnya benar-benar bersih
    let tabsCleared = !(await this.isResultTabsVisible(page));
    try {
      const resetBtn = page.locator('button:has-text("Reset")').first();
      if (
        (await resetBtn.isVisible().catch(() => false)) &&
        !(await resetBtn.isDisabled().catch(() => true))
      ) {
        if (typeof resetBtn.scrollIntoViewIfNeeded === 'function') {
          await resetBtn.scrollIntoViewIfNeeded().catch(() => {});
        }
        await resetBtn.click({ timeout: 2500 }).catch(async () => {
          await resetBtn.click({ force: true, timeout: 1500 }).catch(() => {});
        });
        const resetDeadline = Date.now() + 3500;
        while (Date.now() < resetDeadline) {
          const tabsVis = await this.isResultTabsVisible(page);
          if (!tabsVis) {
            tabsCleared = true;
            break;
          }
          const curRows = await this.extractTableRows(page).catch(() => []);
          if (curRows.length === 0) {
            break;
          }
          await page.waitForTimeout(200);
        }
        tabsCleared = !(await this.isResultTabsVisible(page));
        await page.waitForTimeout(250);
      }
    } catch {
      // Abaikan jika tombol Reset tidak tersedia
    }

    const findLabeledControl = async (labelRe) => {
      const byLabel = page
        .locator('.MuiFormControl-root')
        .filter({ has: page.locator('label', { hasText: labelRe }) })
        .first();
      const lCount = typeof byLabel?.count === 'function' ? await byLabel.count().catch(() => 0) : 0;
      if (lCount > 0) return byLabel;
      return page.locator('.MuiFormControl-root').filter({ hasText: labelRe }).first();
    };

    const fillLabeledInput = async (labelRe, value) => {
      try {
        const ctrl = await findLabeledControl(labelRe);
        const input = ctrl.locator('input').first();
        if (await input.isVisible().catch(() => false)) {
          await input.fill(String(value || '')).catch(() => {});
          return true;
        }
      } catch {
        // Abaikan jika input tidak ditemukan
      }
      return false;
    };

    // Bersihkan Nama & NIK terlebih dahulu, lalu isi sesuai mode batch
    const namaOk = await fillLabeledInput(/^Nama$/i, nama || '');
    const nikOk = await fillLabeledInput(/^NIK$/i, nik || '');

    const selectMuiCombo = async (labelRe, matcherFn, waitEnabledMs = 0) => {
      try {
        const ctrl = await findLabeledControl(labelRe);
        const combo = ctrl.locator('[role="combobox"]').first();
        if (!(await combo.isVisible().catch(() => false))) return '';

        if (waitEnabledMs > 0) {
          const enDeadline = Date.now() + waitEnabledMs;
          while (Date.now() < enDeadline) {
            const ariaDis = await combo.getAttribute('aria-disabled').catch(() => '');
            if (ariaDis !== 'true') break;
            await page.waitForTimeout(200);
          }
        }
        const ariaDisabled = await combo.getAttribute('aria-disabled').catch(() => '');
        if (ariaDisabled === 'true') return '';

        await combo.click().catch(() => {});
        const optDeadline = Date.now() + 2500;
        const options = page.locator('[role="listbox"] [role="option"], .MuiMenu-list [role="option"]');
        let optCount = 0;
        while (Date.now() < optDeadline) {
          optCount = typeof options?.count === 'function' ? await options.count().catch(() => 0) : 0;
          if (optCount > 0) break;
          await page.waitForTimeout(150);
        }

        const optItems = [];
        for (let i = 0; i < optCount; i++) {
          const opt = options.nth(i);
          const txt = (await opt.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
          optItems.push({ opt, txt });
        }

        const chosen = matcherFn(optItems);
        if (chosen) {
          await chosen.opt.click().catch(() => {});
          await page.waitForTimeout(250);
          return chosen.txt || 'OK';
        }

        if (typeof page?.keyboard?.press === 'function') {
          await page.keyboard.press('Escape').catch(() => {});
        }
      } catch {
        // Abaikan jika combobox gagal dipilih
      }
      return '';
    };

    const progUpper = String(program || '').toUpperCase().trim();
    let bansosPicked = '';
    if (progUpper === 'PKH' || progUpper === 'SEMBAKO') {
      const progRe = progUpper === 'PKH' ? /\bPKH\b/i : /\b(?:SEMBAKO|BPNT)\b/i;
      bansosPicked = await selectMuiCombo(
        /^Bansos$/i,
        (opts) => opts.find((o) => progRe.test(o.txt)) || null
      );
    }

    let periodePicked = '';
    if (tahap) {
      const hints = tahapToSiksPeriodeHints(tahap);
      if (hints.monthsRe) {
        const progRe =
          progUpper === 'PKH'
            ? /\bPKH\b/i
            : progUpper === 'SEMBAKO'
              ? /\b(?:SEMBAKO|BPNT)\b/i
              : null;
        periodePicked = await selectMuiCombo(
          /^Periode Bansos$/i,
          (opts) => {
            const matchesPeriod = opts.filter(
              (o) =>
                hints.monthsRe.test(o.txt) &&
                (!hints.tahun || o.txt.includes(hints.tahun))
            );
            if (matchesPeriod.length === 0) return null;
            if (progRe) {
              const withProg = matchesPeriod.find((o) => progRe.test(o.txt));
              if (withProg) return withProg;
            }
            return matchesPeriod[0];
          },
          2000
        );
      }
    }

    logInfo(
      `[Verifikasi Salur] Status pengisian filter SIKS-NG: Nama=${namaOk ? (nama ? `"${nama}"` : '(kosong)') : 'GAGAL'} | NIK=${nikOk ? (nik ? '(terisi)' : '(kosong)') : 'GAGAL'} | Bansos=${bansosPicked || (progUpper ? 'GAGAL' : '-')} | Periode=${periodePicked || (tahap ? 'GAGAL' : '-')}`
    );

    // Gulir dan arahkan fokus kursor ke kolom input Captcha agar operator langsung mengetik
    await this.focusCaptchaInput(page);

    return {
      filled: {
        nama: String(nama || ''),
        nik: String(nik || ''),
        program: progUpper,
        tahap: String(tahap || ''),
        namaOk,
        nikOk,
        bansosPicked,
        periodePicked,
      },
      prevSignature,
      tabsCleared,
    };
  }

  /**
   * Human-in-the-Loop Captcha: TIDAK membaca, menghitung, atau mengisi Captcha.
   * Hanya menunggu operator menyelesaikan Captcha dan menekan Cari di Edge.
   */
  async waitForSearchTableReady(
    page,
    maxWaitMs = 300000,
    promptMessage = '',
    { expectFreshSearch = false, prevSignature = '', expectedNikPrefix12 = '' } = {}
  ) {
    await this.dismissCaptchaReloadDialog(page);
    if (!expectFreshSearch && (await this.isResultTabsVisible(page))) {
      return true;
    }

    logWarn(
      promptMessage ||
        '[Verifikasi Salur] Menunggu operator memilih filter (Bansos/Periode), mengisi Captcha, lalu klik Cari di browser Edge...'
    );

    const waitUntilLoaded = async () => {
      const loadDeadline = Date.now() + 5000;
      while (Date.now() < loadDeadline) {
        if (!(await this.isTableLoading(page))) break;
        await page.waitForTimeout(200);
      }
    };

    const deadline = Date.now() + Math.max(5000, maxWaitMs);
    let sawTabsHidden = !expectFreshSearch || !(await this.isResultTabsVisible(page));
    let sawLoading = false;

    while (Date.now() < deadline) {
      if (isLoginRedirectUrl(page)) {
        throw new Error('SIKS-NG redirect ke halaman login. Silakan login ulang di browser Edge.');
      }

      const dismissed = await this.dismissCaptchaReloadDialog(page);
      if (dismissed) {
        await page.waitForTimeout(250);
        continue;
      }

      const tabsVis = await this.isResultTabsVisible(page);
      if (!tabsVis) {
        sawTabsHidden = true;
        await page.waitForTimeout(400);
        continue;
      }

      const loading = await this.isTableLoading(page);
      if (loading) {
        sawLoading = true;
        await page.waitForTimeout(300);
        continue;
      }

      if (!expectFreshSearch || sawTabsHidden || sawLoading) {
        logInfo('[Verifikasi Salur] Tabel hasil SIKS-NG terdeteksi. Melanjutkan proses otomatis...');
        await waitUntilLoaded();
        await page.waitForTimeout(250);
        return true;
      }

      // Tabs belum sempat hilang setelah Reset -> pastikan isi baris benar-benar baru (bukan stale!)
      const curRows = await this.extractTableRows(page).catch(() => []);
      if (curRows.length > 0) {
        const nikMatch =
          Boolean(expectedNikPrefix12) &&
          curRows.some((r) => r.nikPrefix12 === expectedNikPrefix12);
        const sigChanged =
          Boolean(prevSignature) && buildPageSignature(curRows) !== prevSignature;
        if (nikMatch || sigChanged) {
          logInfo('[Verifikasi Salur] Tabel hasil pencarian baru SIKS-NG terdeteksi. Melanjutkan proses otomatis...');
          await waitUntilLoaded();
          await page.waitForTimeout(200);
          return true;
        }
      }

      await page.waitForTimeout(400);
    }

    throw new Error('Waktu tunggu hasil pencarian (Captcha oleh operator) habis.');
  }

  async switchTab(page, tabText, { fastEmptyMs = 0 } = {}) {
    const tab = page.locator(`[role="tab"]:has-text("${tabText}"), button:has-text("${tabText}")`).first();
    if (!(await tab.isVisible().catch(() => false))) {
      return false;
    }
    const selected = await tab.getAttribute('aria-selected').catch(() => '');
    if (selected !== 'true') {
      const prevRows = await this.extractTableRows(page).catch(() => []);
      const prevSig = buildPageSignature(prevRows);
      await tab.click().catch(() => {});

      const start = Date.now();
      const deadline = start + 15000;
      const idleBreakMs = fastEmptyMs > 0 ? fastEmptyMs : 3500;
      let sawLoading = false;

      while (Date.now() < deadline) {
        await page.waitForTimeout(300);
        const nowSelected = await tab.getAttribute('aria-selected').catch(() => '');
        const loading = await this.isTableLoading(page);
        if (loading) {
          sawLoading = true;
          continue;
        }
        const rows = await this.extractTableRows(page).catch(() => []);
        const curSig = buildPageSignature(rows);
        const sigChanged = rows.length > 0 && (!prevSig || curSig !== prevSig);
        if (nowSelected === 'true' && (sigChanged || sawLoading || Date.now() - start >= idleBreakMs)) {
          break;
        }
      }
    }
    return true;
  }

  async isTableLoading(page) {
    try {
      const spinners = page.locator('.MuiCircularProgress-root, .MuiLinearProgress-root');
      const sCount = typeof spinners?.count === 'function' ? await spinners.count().catch(() => 0) : 0;
      for (let i = 0; i < sCount; i++) {
        if (await spinners.nth(i).isVisible().catch(() => false)) {
          return true;
        }
      }

      const overlays = page.locator('.MuiDataGrid-overlay');
      const oCount = typeof overlays?.count === 'function' ? await overlays.count().catch(() => 0) : 0;
      for (let i = 0; i < oCount; i++) {
        const ov = overlays.nth(i);
        if (!(await ov.isVisible().catch(() => false))) continue;
        const txt = await ov.innerText().catch(() => '');
        if (/loading|memuat/i.test(txt)) return true;
      }
    } catch {
      // Abaikan jika pengecekan loading gagal
    }
    return false;
  }

  async waitForTableRowsLoaded(page, timeoutMs = 12000, { idleEmptyMs = 2500 } = {}) {
    const deadline = Date.now() + Math.max(1000, timeoutMs);
    const minIdleMs = Math.max(200, Number(idleEmptyMs) || 2500);
    let idleSince = 0;

    while (Date.now() < deadline) {
      const rows = await this.extractTableRows(page);
      if (rows.length > 0) {
        return rows;
      }

      const loading = await this.isTableLoading(page);
      if (loading) {
        idleSince = 0;
      } else {
        if (!idleSince) {
          idleSince = Date.now();
        } else if (Date.now() - idleSince >= minIdleMs) {
          return [];
        }
      }

      await page.waitForTimeout(350);
    }

    return await this.extractTableRows(page);
  }

  async extractTableRows(page) {
    if (typeof page?.evaluate === 'function') {
      const fastRows = await page
        .evaluate(() => {
          const idxMap = { nik: 0, nama: 1, pkh: 6, sembako: 7, periode: 8, aksi: 9 };
          const ths = document.querySelectorAll('table thead th, [role="columnheader"]');
          ths.forEach((th, i) => {
            const txt = (th.innerText || '').replace(/\s+/g, ' ').trim().toUpperCase();
            if (txt === 'NIK') idxMap.nik = i;
            else if (txt === 'NAMA') idxMap.nama = i;
            else if (txt.includes('PKH')) idxMap.pkh = i;
            else if (txt.includes('SEMBAKO') || txt.includes('BPNT')) idxMap.sembako = i;
            else if (txt.includes('PERIODE')) idxMap.periode = i;
            else if (txt.includes('AKSI')) idxMap.aksi = i;
          });

          const trs = document.querySelectorAll('table tbody tr, .MuiDataGrid-row, [role="row"]');
          const out = [];
          for (let i = 0; i < trs.length; i++) {
            const tr = trs[i];
            const rect = tr.getBoundingClientRect();
            if (rect.width <= 0 || rect.height <= 0) continue;
            const rawText = (tr.innerText || '').replace(/\s+/g, ' ').trim();
            if (!rawText || /^NIK\s+NAMA\s+KELURAHAN/i.test(rawText)) continue;

            const cells = tr.querySelectorAll('td, [role="gridcell"], [role="cell"], .MuiDataGrid-cell');
            const cCount = cells.length;
            let nikCell = '';
            let nama = '';
            let pkhTxt = '';
            let sembakoTxt = '';
            let periode = '';

            if (cCount >= 3) {
              nikCell = cCount > idxMap.nik ? (cells[idxMap.nik].innerText || '').trim() : rawText;
              nama = cCount > idxMap.nama ? (cells[idxMap.nama].innerText || '').trim() : '';
              pkhTxt = cCount > idxMap.pkh ? (cells[idxMap.pkh].innerText || '').trim() : '';
              sembakoTxt = cCount > idxMap.sembako ? (cells[idxMap.sembako].innerText || '').trim() : '';
              periode = cCount > idxMap.periode ? (cells[idxMap.periode].innerText || '').trim() : '';
            } else {
              nikCell = rawText;
            }

            const prefixMatch =
              String(nikCell || '').match(/\b(\d{12})(?:\*+|\d{4})?/) ||
              String(rawText || '').match(/\b(\d{12})(?:\*+|\d{4})?/);
            if (!prefixMatch) continue;

            if (!pkhTxt && !sembakoTxt) {
              const yaTidak = rawText.match(/\b(Ya|Tidak)\s+(Ya|Tidak)\b/i);
              if (yaTidak) {
                pkhTxt = yaTidak[1];
                sembakoTxt = yaTidak[2];
              }
            }
            if (!periode) {
              const pMatch = rawText.match(
                /\b((?:PKH|SEMBAKO|BPNT)?\s*(?:JAN|FEB|MAR|APR|MEI|MAY|JUN|JUL|AGS|AGU|AUG|SEP|OKT|OCT|NOV|DES|DEC)\s*[-–]\s*(?:JAN|FEB|MAR|APR|MEI|MAY|JUN|JUL|AGS|AGU|AUG|SEP|OKT|OCT|NOV|DES|DEC)\s*\d{4}|(?:PKH|SEMBAKO|BPNT)?\s*TAHAP\s*\d+\s*(?:TAHUN\s*)?\d{4})/i
              );
              if (pMatch) periode = pMatch[1].trim();
            }

            const hasVerifBtn = [...tr.querySelectorAll('button')].some((b) =>
              /Verifikasi Data/i.test(b.innerText || '')
            );

            out.push({
              index: i,
              rawText,
              nikPrefix12: prefixMatch[1],
              nama,
              pkhYa: /^ya$/i.test(pkhTxt),
              sembakoYa: /^ya$/i.test(sembakoTxt),
              periode,
              hasVerifBtn,
            });
          }
          return out;
        })
        .catch(() => null);

      if (Array.isArray(fastRows)) {
        const trs = page.locator('table tbody tr, .MuiDataGrid-row, [role="row"]');
        return fastRows.map((r) => {
          const tr = trs.nth(r.index);
          return {
            index: r.index,
            locator: tr,
            verifBtn: r.hasVerifBtn ? tr.locator('button:has-text("Verifikasi Data")').first() : null,
            rawText: r.rawText,
            nikPrefix12: r.nikPrefix12,
            nama: r.nama,
            pkhYa: r.pkhYa,
            sembakoYa: r.sembakoYa,
            periode: r.periode,
          };
        });
      }
    }

    const idxMap = { nik: 0, nama: 1, pkh: 6, sembako: 7, periode: 8, aksi: 9 };

    try {
      const ths = page.locator('table thead th, [role="columnheader"]');
      const thCount = typeof ths?.count === 'function' ? await ths.count().catch(() => 0) : 0;
      for (let i = 0; i < thCount; i++) {
        const txt = normalizeText(await ths.nth(i).innerText().catch(() => '')).toUpperCase();
        if (txt === 'NIK') idxMap.nik = i;
        else if (txt === 'NAMA') idxMap.nama = i;
        else if (txt.includes('PKH')) idxMap.pkh = i;
        else if (txt.includes('SEMBAKO') || txt.includes('BPNT')) idxMap.sembako = i;
        else if (txt.includes('PERIODE')) idxMap.periode = i;
        else if (txt.includes('AKSI')) idxMap.aksi = i;
      }
    } catch {
      // Gunakan indeks default sesuai dump VM179/VM445
    }

    const trs = page.locator('table tbody tr, .MuiDataGrid-row, [role="row"]');
    const count = await trs.count().catch(() => 0);
    const rows = [];

    for (let i = 0; i < count; i++) {
      const tr = trs.nth(i);
      if (typeof tr.isVisible === 'function' && !(await tr.isVisible().catch(() => false))) {
        continue;
      }
      const rawText = (await tr.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
      if (!rawText) continue;
      if (/^NIK\s+NAMA\s+KELURAHAN/i.test(rawText)) continue;

      const cells = tr.locator('td, [role="gridcell"], [role="cell"], .MuiDataGrid-cell');
      const cCount = await cells.count().catch(() => 0);

      let nikCell = '';
      let nama = '';
      let pkhTxt = '';
      let sembakoTxt = '';
      let periode = '';

      if (cCount >= 3) {
        nikCell = cCount > idxMap.nik ? (await cells.nth(idxMap.nik).innerText().catch(() => '')).trim() : rawText;
        nama = cCount > idxMap.nama ? (await cells.nth(idxMap.nama).innerText().catch(() => '')).trim() : '';
        pkhTxt = cCount > idxMap.pkh ? (await cells.nth(idxMap.pkh).innerText().catch(() => '')).trim() : '';
        sembakoTxt = cCount > idxMap.sembako ? (await cells.nth(idxMap.sembako).innerText().catch(() => '')).trim() : '';
        periode = cCount > idxMap.periode ? (await cells.nth(idxMap.periode).innerText().catch(() => '')).trim() : '';
      } else {
        nikCell = rawText;
        const yaTidakMatch = rawText.match(/\b(Ya|Tidak)\s+(Ya|Tidak)\b/i);
        if (yaTidakMatch) {
          pkhTxt = yaTidakMatch[1];
          sembakoTxt = yaTidakMatch[2];
        }
        const periodeMatch = rawText.match(
          /\b((?:PKH|SEMBAKO|BPNT)?\s*(?:JAN|FEB|MAR|APR|MEI|MAY|JUN|JUL|AGS|AGU|AUG|SEP|OKT|OCT|NOV|DES|DEC)\s*[-–]\s*(?:JAN|FEB|MAR|APR|MEI|MAY|JUN|JUL|AGS|AGU|AUG|SEP|OKT|OCT|NOV|DES|DEC)\s*\d{4}|(?:PKH|SEMBAKO|BPNT)?\s*TAHAP\s*\d+\s*(?:TAHUN\s*)?\d{4})/i
        );
        if (periodeMatch) {
          periode = periodeMatch[1].trim();
        }
      }

      const prefixMatch =
        String(nikCell || '').match(/\b(\d{12})(?:\*+|\d{4})?/) ||
        String(rawText || '').match(/\b(\d{12})(?:\*+|\d{4})?/);
      if (!prefixMatch) continue;

      if (!pkhTxt && !sembakoTxt) {
        const yaTidakFallback = rawText.match(/\b(Ya|Tidak)\s+(Ya|Tidak)\b/i);
        if (yaTidakFallback) {
          pkhTxt = yaTidakFallback[1];
          sembakoTxt = yaTidakFallback[2];
        }
      }
      if (!periode) {
        const periodeFallback = rawText.match(
          /\b((?:PKH|SEMBAKO|BPNT)?\s*(?:JAN|FEB|MAR|APR|MEI|MAY|JUN|JUL|AGS|AGU|AUG|SEP|OKT|OCT|NOV|DES|DEC)\s*[-–]\s*(?:JAN|FEB|MAR|APR|MEI|MAY|JUN|JUL|AGS|AGU|AUG|SEP|OKT|OCT|NOV|DES|DEC)\s*\d{4}|(?:PKH|SEMBAKO|BPNT)?\s*TAHAP\s*\d+\s*(?:TAHUN\s*)?\d{4})/i
        );
        if (periodeFallback) {
          periode = periodeFallback[1].trim();
        }
      }

      const verifBtn = tr.locator('button:has-text("Verifikasi Data")').first();
      const hasVerifBtn = (await verifBtn.count().catch(() => 0)) > 0;

      rows.push({
        index: i,
        locator: tr,
        verifBtn: hasVerifBtn ? verifBtn : null,
        rawText,
        nikPrefix12: prefixMatch[1],
        nama,
        pkhYa: /^ya$/i.test(pkhTxt),
        sembakoYa: /^ya$/i.test(sembakoTxt),
        periode,
      });
    }

    return rows;
  }

  async verifyRowInModal(page, row, item, matchedProgram, verifyModalFn, { dryRun = false, radioEnableTimeoutMs = 5000 } = {}) {
    const cleanNik = String(item?.nik || '').replace(/\D+/g, '');
    const maskedNik = maskNikShort(cleanNik);
    if (!row?.verifBtn) {
      return { outcome: 'error', note: `Tombol "Verifikasi Data" tidak ditemukan pada baris ${item?.nama || maskedNik}.` };
    }

    logInfo(`[Verifikasi Salur] Membuka modal Verifikasi Data (${matchedProgram}) untuk ${item?.nama || maskedNik}...`);
    await row.verifBtn.scrollIntoViewIfNeeded().catch(() => {});
    await row.verifBtn.click();

    const modal = page
      .locator('.MuiDialog-root')
      .filter({ hasText: /Verifikasi Transaksi Salur Bansos/i })
      .last();
    try {
      await modal.waitFor({ state: 'visible', timeout: 8000 });
    } catch {
      return { outcome: 'error', note: 'Modal "Verifikasi Transaksi Salur Bansos" tidak terbuka.' };
    }

    const modalText = (await modal.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
    const check = verifyModalFn(modalText, item, matchedProgram);
    if (!check.ok) {
      logWarn(
        `[Verifikasi Salur] Validasi modal GAGAL untuk ${item?.nama || maskedNik}: ${check.reason} | Modal: ${modalText.slice(0, 140)}`
      );
      const batalBtn = modal.locator('button:has-text("Batal")').last();
      if (await batalBtn.isVisible().catch(() => false)) {
        await batalBtn.click().catch(() => {});
      }
      return { outcome: 'mismatch', note: check.reason };
    }

    // Siapkan locator radio "Ya" dan tombol "Simpan Verifikasi" (aman terhadap mock tanpa .filter pada label)
    const yaRadio = modal.locator('input[type="radio"][value="1"]').first();
    const getYaLabel = () => {
      const lbl = modal.locator('label');
      if (lbl && typeof lbl.filter === 'function') {
        return lbl.filter({ hasText: /^Ya$/i }).first();
      }
      return null;
    };
    const simpanBtn = modal.locator('button:has-text("Simpan Verifikasi")').last();

    const isSimpanEnabled = async () =>
      (await simpanBtn.isVisible().catch(() => false)) &&
      !(await simpanBtn.isDisabled().catch(() => true));

    const isYaChecked = async () => {
      const count = await yaRadio.count().catch(() => 0);
      if (count > 0 && typeof yaRadio.isChecked === 'function') {
        return await yaRadio.isChecked().catch(() => false);
      }
      return false;
    };

    // Tunggu sebentar hingga opsi radio "Ya" selesai dirender di dalam dialog MUI
    const radioReadyDeadline = Date.now() + 3000;
    while (Date.now() < radioReadyDeadline) {
      const hasRadio = (await yaRadio.count().catch(() => 0)) > 0;
      const yaLabel = getYaLabel();
      const hasLabel = yaLabel ? (await yaLabel.count().catch(() => 0)) > 0 : false;
      if (hasRadio || hasLabel) break;
      await page.waitForTimeout(100);
    }

    // Pilih radio "Ya" (value="1") dengan retry terverifikasi hingga tombol Simpan Verifikasi aktif
    let enabled = false;
    let attempt = 0;
    const enableDeadline = Date.now() + radioEnableTimeoutMs;
    while (Date.now() < enableDeadline) {
      const hasRadio = (await yaRadio.count().catch(() => 0)) > 0;
      const yaLabel = getYaLabel();
      const hasLabelVisible = yaLabel
        ? (typeof yaLabel.isVisible === 'function'
            ? await yaLabel.isVisible().catch(() => false)
            : (await yaLabel.count().catch(() => 0)) > 0)
        : false;

      if (attempt === 0) {
        if (hasRadio) {
          await yaRadio.check({ timeout: 1500 }).catch(async () => {
            await yaRadio.click({ force: true, timeout: 1500 }).catch(() => {});
          });
        } else if (yaLabel && hasLabelVisible) {
          await yaLabel.click({ timeout: 1500 }).catch(async () => {
            await yaLabel.click({ force: true, timeout: 1500 }).catch(() => {});
          });
        }
      } else if (attempt % 3 === 1) {
        if (yaLabel && hasLabelVisible) {
          await yaLabel.click({ timeout: 1500 }).catch(async () => {
            await yaLabel.click({ force: true, timeout: 1500 }).catch(() => {});
          });
        } else if (hasRadio) {
          await yaRadio.click({ force: true, timeout: 1500 }).catch(() => {});
        }
      } else if (attempt % 3 === 2) {
        if (hasRadio) {
          await yaRadio.check({ force: true, timeout: 1500 }).catch(async () => {
            await yaRadio.click({ force: true, timeout: 1500 }).catch(() => {});
          });
        }
      } else if (hasRadio && typeof yaRadio.evaluate === 'function') {
        await yaRadio.evaluate((el) => el.click()).catch(() => {});
      } else if (yaLabel && hasLabelVisible) {
        await yaLabel.click({ force: true, timeout: 1500 }).catch(() => {});
      } else if (hasRadio) {
        await yaRadio.click({ force: true, timeout: 1500 }).catch(() => {});
      }

      await page.waitForTimeout(200);
      if (await isSimpanEnabled()) {
        enabled = true;
        break;
      }

      await page.waitForTimeout(150);
      if (await isSimpanEnabled()) {
        enabled = true;
        break;
      }
      attempt += 1;
    }

    if (!enabled) {
      const yaChecked = await isYaChecked();
      const shot = await saveScreenshot(page, `verifikasi_salur_simpan_disabled_${cleanNik}`, {
        fullPage: false,
        timeout: 2500,
      }).catch(() => '');
      const batalBtn = modal.locator('button:has-text("Batal")').last();
      if (await batalBtn.isVisible().catch(() => false)) await batalBtn.click().catch(() => {});
      return {
        outcome: 'hold_manual',
        note: yaChecked
          ? 'Tombol "Simpan Verifikasi" tetap nonaktif walau radio Ya sudah terpilih.'
          : 'Radio "Ya" gagal terpilih sehingga tombol "Simpan Verifikasi" tetap nonaktif.',
        screenshot: shot,
      };
    }

    if (dryRun) {
      const screenshot = await saveScreenshot(page, `dryrun_verifikasi_salur_${cleanNik}`, {
        fullPage: false,
        timeout: 2500,
      });
      const batalBtn = modal.locator('button:has-text("Batal")').last();
      if (await batalBtn.isVisible().catch(() => false)) {
        await batalBtn.click().catch(() => {});
      }
      await page.waitForTimeout(300);
      return {
        outcome: 'dry_run_ok',
        note: `Dry-run lolos (16 digit NIK & program ${matchedProgram} cocok, radio Ya terpilih, Simpan Verifikasi aktif).`,
        screenshot,
        needCaptchaReload: false,
      };
    }

    await simpanBtn.click();

    // Tunggu dialog Konfirmasi "Ya, lanjutkan"
    const confirmDlg = page
      .locator('.MuiDialog-root')
      .filter({ hasText: /Ya,\s*lanjutkan/i })
      .last();
    try {
      await confirmDlg.waitFor({ state: 'visible', timeout: 8000 });
    } catch {
      const shot = await saveScreenshot(page, `verifikasi_salur_noconfirm_${cleanNik}`).catch(() => '');
      return { outcome: 'hold_manual', note: 'Dialog konfirmasi "Ya, lanjutkan" tidak muncul.', screenshot: shot };
    }

    await confirmDlg.locator('button:has-text("Ya, lanjutkan")').last().click();

    // Tunggu dialog hasil Berhasil atau peringatan/Kode: 222 (tangani dialog bertumpuk)
    const respDeadline = Date.now() + Math.max(15000, this.config.stepTimeoutMs || 25000);
    let respText = '';
    let successText = '';
    let captchaText = '';
    while (Date.now() < respDeadline) {
      const dialogs = page.locator('.MuiDialog-root');
      const dCount = await dialogs.count().catch(() => 0);
      for (let i = dCount - 1; i >= 0; i--) {
        const dlg = dialogs.nth(i);
        if (!(await dlg.isVisible().catch(() => false))) continue;
        const txt = (await dlg.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
        if (!txt) continue;
        if (/Apakah anda yakin ingin melanjutkan/i.test(txt)) continue;
        if (/Apakah PM sudah transaksi/i.test(txt) && !/Berhasil|Peringatan|Kode:\s*222|Tutup/i.test(txt)) continue;
        if (/Berhasil Melakukan Verifikasi Data|\bberhasil\b/i.test(txt)) {
          successText = txt;
        } else if (/muat ulang captcha|Kode:\s*222/i.test(txt)) {
          captchaText = txt;
        } else if (/Peringatan|Gagal|Error/i.test(txt) && !respText) {
          respText = txt;
        }
      }
      if (successText || captchaText || respText) break;
      await page.waitForTimeout(150);
    }

    const screenshot = await saveScreenshot(page, `verifikasi_salur_${cleanNik}`, {
      fullPage: false,
      timeout: 2500,
    }).catch(() => '');
    const needCaptchaFromClosing = await this.closeResponseDialogs(page);
    await page.waitForTimeout(200);
    const tabsStillVisible = await this.isResultTabsVisible(page);

    if (successText) {
      return {
        outcome: 'synced',
        note: `Berhasil Melakukan Verifikasi Data (${matchedProgram}) di SIKS-NG — Otomatis dikunci di SINDEN.`,
        screenshot,
        needCaptchaReload: !tabsStillVisible,
      };
    }

    if (captchaText) {
      return {
        outcome: 'captcha_expired',
        note: 'SIKS-NG meminta muat ulang captcha (Kode: 222).',
        screenshot,
        needCaptchaReload: true,
      };
    }

    return {
      outcome: 'hold_manual',
      note: respText || 'SIKS-NG tidak mengembalikan pesan Berhasil setelah konfirmasi.',
      screenshot,
      needCaptchaReload: needCaptchaFromClosing || !tabsStillVisible,
    };
  }

  async resetTableVerticalScroll(page) {
    if (typeof page?.evaluate !== 'function') return;
    await page
      .evaluate(() => {
        const scrollers = document.querySelectorAll('.MuiDataGrid-virtualScroller, .MuiTableContainer-root');
        for (const el of scrollers) {
          if (el && el.scrollTop > 0) {
            el.scrollTop = 0;
          }
        }
      })
      .catch(() => {});
    await page.waitForTimeout(250);
  }

  async scrollTableVerticallyStep(page) {
    if (typeof page?.evaluate !== 'function') return false;
    const moved = await page
      .evaluate(() => {
        const scrollerSet = new Set(
          document.querySelectorAll('.MuiDataGrid-virtualScroller, .MuiTableContainer-root')
        );
        const firstRow = document.querySelector('table tbody tr, .MuiDataGrid-row');
        let cur = firstRow ? firstRow.parentElement : null;
        while (cur && cur !== document.body && cur !== document.documentElement) {
          if (cur.clientHeight > 0 && cur.scrollHeight > cur.clientHeight + 4) {
            const overflowY = String(window.getComputedStyle(cur).overflowY || '').toLowerCase();
            if (overflowY === 'auto' || overflowY === 'scroll') {
              scrollerSet.add(cur);
            }
          }
          cur = cur.parentElement;
        }

        let anyMoved = false;
        for (const el of scrollerSet) {
          if (!el || el.clientHeight <= 0 || el.scrollHeight <= el.clientHeight + 4) continue;
          const prev = el.scrollTop;
          const step = Math.max(250, Math.floor(el.clientHeight * 0.7));
          const next = Math.min(el.scrollHeight - el.clientHeight, prev + step);
          if (next > prev + 2) {
            el.scrollTop = next;
            anyMoved = true;
          }
        }
        return anyMoved;
      })
      .catch(() => false);
    if (moved) {
      await page.waitForTimeout(150);
    }
    return Boolean(moved);
  }

  async maximizeRowsPerPage(page) {
    try {
      const selects = page.locator('.MuiTablePagination-select');
      const count = typeof selects?.count === 'function' ? await selects.count().catch(() => 0) : 0;
      let target = null;
      for (let i = 0; i < count; i++) {
        const el = selects.nth(i);
        if (await el.isVisible().catch(() => false)) {
          target = el;
          break;
        }
      }
      if (!target) return false;

      const readPaginationState = async () => {
        if (typeof page?.evaluate !== 'function') return null;
        return await page
          .evaluate(() => {
            const dispEls = [...document.querySelectorAll('.MuiTablePagination-displayedRows')];
            const dispEl = dispEls.find((el) => el.offsetParent !== null) || dispEls[0] || null;
            const txt = dispEl ? (dispEl.innerText || '').replace(/\s+/g, ' ').trim() : '';
            const m = txt.match(/(\d+)\s*[-–]\s*(\d+)\s*(?:of|dari)\s*(\d+)/i);
            const start = m ? parseInt(m[1], 10) : 0;
            const end = m ? parseInt(m[2], 10) : 0;
            const total = m ? parseInt(m[3], 10) : 0;

            const scrollerSet = new Set(
              document.querySelectorAll('.MuiDataGrid-virtualScroller, .MuiTableContainer-root')
            );
            const firstRow = document.querySelector('table tbody tr, .MuiDataGrid-row');
            let cur = firstRow ? firstRow.parentElement : null;
            while (cur && cur !== document.body && cur !== document.documentElement) {
              if (cur.clientHeight > 0 && cur.scrollHeight > cur.clientHeight + 4) {
                const overflowY = String(window.getComputedStyle(cur).overflowY || '').toLowerCase();
                if (overflowY === 'auto' || overflowY === 'scroll') {
                  scrollerSet.add(cur);
                }
              }
              cur = cur.parentElement;
            }
            let isScrollable = false;
            for (const el of scrollerSet) {
              if (el && el.clientHeight > 0 && el.scrollHeight > el.clientHeight + 4) {
                isScrollable = true;
                break;
              }
            }
            return { text: txt, start, end, total, isScrollable };
          })
          .catch(() => null);
      };

      const waitAfterResize = async (beforeCount) => {
        const waitStart = Date.now();
        const deadline = waitStart + 20000;
        let sawLoading = false;
        let pagChangedAt = 0;
        while (Date.now() < deadline) {
          const loading = await this.isTableLoading(page);
          const rows = await this.extractTableRows(page);
          if (loading) {
            sawLoading = true;
            await page.waitForTimeout(350);
            continue;
          }

          const pagState = await readPaginationState();
          if (pagState && pagState.total > 0) {
            if (pagState.end > beforeCount) {
              if (rows.length > beforeCount) {
                logInfo(
                  `[Verifikasi Salur] Ukuran halaman aktif: ${pagState.text} (${rows.length} baris terlihat).`
                );
                return true;
              }
              if (!pagChangedAt) {
                pagChangedAt = Date.now();
              } else if (pagState.isScrollable && Date.now() - pagChangedAt >= 3000) {
                logInfo(
                  `[Verifikasi Salur] Ukuran halaman aktif: ${pagState.text} (${rows.length} baris terlihat).`
                );
                return true;
              }
              await page.waitForTimeout(350);
              continue;
            }
            if (pagState.end === pagState.total && pagState.total <= beforeCount) {
              logInfo(
                `[Verifikasi Salur] Ukuran halaman aktif: ${pagState.text} (${rows.length} baris terlihat).`
              );
              return true;
            }
            // Masih menampilkan 1–10 padahal total > 10 -> tunggu XHR selesai
            await page.waitForTimeout(350);
            continue;
          }

          if (rows.length > beforeCount) {
            logInfo(`[Verifikasi Salur] Ukuran halaman aktif: ${rows.length} baris dimuat.`);
            return true;
          } else if (sawLoading && rows.length > 0) {
            logInfo(`[Verifikasi Salur] Ukuran halaman aktif: ${rows.length} baris dimuat.`);
            return true;
          } else if (!sawLoading && Date.now() - waitStart >= 4500) {
            break;
          }
          await page.waitForTimeout(400);
        }
        return true;
      };

      const beforeCount = (await this.extractTableRows(page)).length;
      const tagName = await target
        .evaluate((el) => String(el?.tagName || '').toUpperCase())
        .catch(() => '');

      if (tagName === 'SELECT') {
        const currentRaw = await target.inputValue().catch(() => '');
        const currentVal = parseInt(String(currentRaw || '').replace(/\D+/g, ''), 10) || 0;
        const options = target.locator('option');
        const optCount = typeof options?.count === 'function' ? await options.count().catch(() => 0) : 0;
        let bestVal = currentVal;
        let bestAttr = '';
        for (let i = 0; i < optCount; i++) {
          const opt = options.nth(i);
          const valAttr = await opt.getAttribute('value').catch(() => '');
          const txt = await opt.innerText().catch(() => '');
          const num = parseInt(String(valAttr || txt || '').replace(/\D+/g, ''), 10);
          if (Number.isFinite(num) && num > bestVal) {
            bestVal = num;
            bestAttr = String(valAttr || txt || '');
          }
        }
        if (bestVal > currentVal && bestAttr) {
          logInfo(`[Verifikasi Salur] Mengubah ukuran halaman tabel menjadi ${bestVal} baris/halaman...`);
          await target.selectOption(bestAttr);
          await page.waitForTimeout(400);
          return await waitAfterResize(beforeCount);
        }
        return false;
      }

      const currentText = await target.innerText().catch(() => '');
      const currentVal = parseInt(String(currentText || '').replace(/\D+/g, ''), 10) || 0;

      await target.click();
      await page.waitForTimeout(250);

      const options = page.locator('[role="listbox"] [role="option"], .MuiMenu-list [role="option"]');
      const optCount = typeof options?.count === 'function' ? await options.count().catch(() => 0) : 0;
      let bestVal = currentVal;
      let bestOpt = null;
      for (let i = 0; i < optCount; i++) {
        const opt = options.nth(i);
        if (typeof opt.isVisible === 'function' && !(await opt.isVisible().catch(() => false))) {
          continue;
        }
        const txt = await opt.innerText().catch(() => '');
        const num = parseInt(String(txt || '').replace(/\D+/g, ''), 10);
        if (Number.isFinite(num) && num > bestVal) {
          bestVal = num;
          bestOpt = opt;
        }
      }

      if (bestOpt && bestVal > currentVal) {
        logInfo(`[Verifikasi Salur] Mengubah ukuran halaman tabel menjadi ${bestVal} baris/halaman...`);
        await bestOpt.click();
        await page.waitForTimeout(400);
        return await waitAfterResize(beforeCount);
      }

      if (typeof page?.keyboard?.press === 'function') {
        await page.keyboard.press('Escape').catch(() => {});
      }
      return false;
    } catch {
      return false;
    }
  }

  async goToNextTablePage(page, prevPageSignature = '') {
    try {
      const candidates = page.locator(
        '.MuiTablePagination-actions button:last-child, button[aria-label*="next" i], button[aria-label*="selanjutnya" i], button[title*="next" i]'
      );
      const count = typeof candidates?.count === 'function' ? await candidates.count().catch(() => 0) : 0;
      let clicked = false;
      for (let i = 0; i < count; i++) {
        const btn = candidates.nth(i);
        if (!(await btn.isVisible().catch(() => false))) continue;
        if (await btn.isDisabled().catch(() => true)) continue;
        await btn.click();
        clicked = true;
        break;
      }
      if (!clicked) {
        return { moved: false, captchaExpired: false };
      }

      await page.waitForTimeout(400);
      await this.resetTableVerticalScroll(page);

      const deadline = Date.now() + 25000;
      let idleEmptySince = 0;

      while (Date.now() < deadline) {
        if (!(await this.isResultTabsVisible(page))) {
          return { moved: false, captchaExpired: true };
        }

        const rows = await this.extractTableRows(page);
        if (rows.length > 0) {
          idleEmptySince = 0;
          if (!prevPageSignature || buildPageSignature(rows) !== prevPageSignature) {
            return { moved: true, captchaExpired: false };
          }
        } else {
          const loading = await this.isTableLoading(page);
          if (loading) {
            idleEmptySince = 0;
          } else if (!idleEmptySince) {
            idleEmptySince = Date.now();
          } else if (Date.now() - idleEmptySince >= 2500) {
            return { moved: false, captchaExpired: false };
          }
        }

        await page.waitForTimeout(350);
      }

      logWarn('[Verifikasi Salur] Pindah halaman berikutnya melebihi batas waktu tanpa perubahan baris.');
      return { moved: false, captchaExpired: false };
    } catch {
      return { moved: false, captchaExpired: false };
    }
  }

  async fastForwardPages(page, pagesToSkip = 0) {
    const totalSkip = Math.max(0, Number(pagesToSkip) || 0);
    for (let p = 1; p <= totalSkip; p++) {
      const curRows = await this.extractTableRows(page).catch(() => []);
      const curSig = buildPageSignature(curRows);
      logInfo(`[Verifikasi Salur] Melompati halaman ${p}/${totalSkip} yang sudah dipindai...`);
      const { moved, captchaExpired } = await this.goToNextTablePage(page, curSig);
      if (captchaExpired) {
        return { ok: false, captchaExpired: true };
      }
      if (!moved) {
        return { ok: false, captchaExpired: false };
      }
    }
    return { ok: true, captchaExpired: false };
  }

  async diagnoseEmptyTable(page) {
    if (typeof page?.evaluate !== 'function') {
      return { url: getSafePageUrl(page), note: 'evaluate_unavailable' };
    }

    try {
      return await page.evaluate(() => {
        const tabs = [...document.querySelectorAll('[role="tab"]')].map((el) => ({
          text: (el.innerText || '').replace(/\s+/g, ' ').trim(),
          selected: el.getAttribute('aria-selected'),
          visible: Boolean(el.offsetParent),
        }));

        const trCount = document.querySelectorAll('table tbody tr').length;
        const gridRowCount = document.querySelectorAll('.MuiDataGrid-row').length;
        const roleRowCount = document.querySelectorAll('[role="row"]').length;
        const iframeCount = document.querySelectorAll('iframe').length;

        const dialogs = [...document.querySelectorAll('.MuiDialog-root')]
          .filter((el) => el.offsetParent !== null)
          .slice(0, 2)
          .map((el) => (el.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 140));

        const alerts = [...document.querySelectorAll('.MuiAlert-root')]
          .filter((el) => el.offsetParent !== null)
          .slice(0, 2)
          .map((el) => (el.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 140));

        const sampleRows = [...document.querySelectorAll('table tbody tr, .MuiDataGrid-row, [role="row"]')]
          .slice(0, 3)
          .map((el) => ({
            tag: el.tagName,
            cls: String(el.className || '').slice(0, 60),
            vis: Boolean(el.offsetParent),
            cells: el.querySelectorAll('td, [role="gridcell"], [role="cell"], .MuiDataGrid-cell').length,
            text: (el.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 120),
          }));

        let emptyHint = '';
        const hintRe = /tidak ada|kosong|belum ada|silakan|captcha|kedaluwarsa|kadaluarsa|error|gagal/i;
        for (const el of document.querySelectorAll('.MuiDataGrid-overlay, tbody, main')) {
          if (el.offsetParent === null) continue;
          const txt = (el.innerText || '').replace(/\s+/g, ' ').trim();
          if (txt && hintRe.test(txt)) {
            emptyHint = txt.slice(0, 140);
            break;
          }
        }

        return {
          url: location.href,
          tabs,
          trCount,
          gridRowCount,
          roleRowCount,
          iframeCount,
          dialogs,
          alerts,
          sampleRows,
          emptyHint,
        };
      });
    } catch (err) {
      return { url: getSafePageUrl(page), error: String(err?.message || err) };
    }
  }
}
