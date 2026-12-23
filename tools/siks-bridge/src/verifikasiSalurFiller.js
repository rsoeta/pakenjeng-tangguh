import { logInfo, logWarn, saveScreenshot } from './logger.js';
import { normalizeText } from './mapper.js';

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

  async dismissCaptchaReloadDialog(page) {
    try {
      const dlg = page
        .locator('.MuiDialog-root')
        .filter({ hasText: /muat ulang captcha|Kode:\s*222/i })
        .last();
      if (await dlg.isVisible().catch(() => false)) {
        const tutupBtn = dlg.locator('button:has-text("Tutup")').last();
        if (await tutupBtn.isVisible().catch(() => false)) {
          await tutupBtn.click().catch(() => {});
          await page.waitForTimeout(350);
          return true;
        }
      }
    } catch {
      // Abaikan jika tidak ada dialog Kode: 222
    }
    return false;
  }

  async closeResponseDialogs(page) {
    let sawCaptchaReload = false;
    for (let i = 0; i < 6; i++) {
      const captchaDlg = page
        .locator('.MuiDialog-root')
        .filter({ hasText: /muat ulang captcha|Kode:\s*222/i })
        .last();
      if (await captchaDlg.isVisible().catch(() => false)) {
        sawCaptchaReload = true;
        const btn = captchaDlg.locator('button:has-text("Tutup")').last();
        if (await btn.isVisible().catch(() => false)) {
          await btn.click().catch(() => {});
          await page.waitForTimeout(350);
          continue;
        }
      }

      const tutupBtn = page.locator('.MuiDialog-root button:has-text("Tutup")').last();
      if (!(await tutupBtn.isVisible().catch(() => false))) break;
      await tutupBtn.click().catch(() => {});
      await page.waitForTimeout(350);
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
   * Human-in-the-Loop Captcha: TIDAK membaca, menghitung, atau mengisi Captcha.
   * Hanya menunggu operator memilih filter, menyelesaikan Captcha, dan menekan Cari di Edge.
   */
  async waitForSearchTableReady(page, maxWaitMs = 300000) {
    await this.dismissCaptchaReloadDialog(page);
    if (await this.isResultTabsVisible(page)) {
      return true;
    }

    logWarn(
      '[Verifikasi Salur] Menunggu operator memilih filter (Bansos/Periode), mengisi Captcha, lalu klik Cari di browser Edge...'
    );

    const deadline = Date.now() + Math.max(5000, maxWaitMs);
    while (Date.now() < deadline) {
      if (isLoginRedirectUrl(page)) {
        throw new Error('SIKS-NG redirect ke halaman login. Silakan login ulang di browser Edge.');
      }
      await this.dismissCaptchaReloadDialog(page);
      if (await this.isResultTabsVisible(page)) {
        logInfo('[Verifikasi Salur] Tabel hasil SIKS-NG terdeteksi. Melanjutkan proses otomatis...');
        await page.waitForTimeout(600);
        return true;
      }
      await page.waitForTimeout(1000);
    }

    throw new Error('Waktu tunggu hasil pencarian (Captcha oleh operator) habis.');
  }

  async switchTab(page, tabText) {
    const tab = page.locator(`[role="tab"]:has-text("${tabText}"), button:has-text("${tabText}")`).first();
    if (!(await tab.isVisible().catch(() => false))) {
      return false;
    }
    const selected = await tab.getAttribute('aria-selected').catch(() => '');
    if (selected !== 'true') {
      await tab.click().catch(() => {});
      await page.waitForTimeout(900);
    }
    return true;
  }

  async extractTableRows(page) {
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

    const trs = page.locator('table tbody tr, [role="rowgroup"] [role="row"]');
    const count = await trs.count().catch(() => 0);
    const rows = [];

    for (let i = 0; i < count; i++) {
      const tr = trs.nth(i);
      const rawText = (await tr.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
      if (!rawText) continue;
      if (/^NIK\s+NAMA\s+KELURAHAN/i.test(rawText)) continue;

      const cells = tr.locator('td, [role="cell"]');
      const cCount = await cells.count().catch(() => 0);
      if (cCount < 3) continue;

      const nikCell = cCount > idxMap.nik ? (await cells.nth(idxMap.nik).innerText().catch(() => '')).trim() : rawText;
      const nama = cCount > idxMap.nama ? (await cells.nth(idxMap.nama).innerText().catch(() => '')).trim() : '';
      const pkhTxt = cCount > idxMap.pkh ? (await cells.nth(idxMap.pkh).innerText().catch(() => '')).trim() : '';
      const sembakoTxt = cCount > idxMap.sembako ? (await cells.nth(idxMap.sembako).innerText().catch(() => '')).trim() : '';
      const periode = cCount > idxMap.periode ? (await cells.nth(idxMap.periode).innerText().catch(() => '')).trim() : '';

      const prefixMatch =
        String(nikCell || '').match(/\b(\d{12})(?:\*+|\d{4})?/) ||
        String(rawText || '').match(/\b(\d{12})(?:\*+|\d{4})?/);
      if (!prefixMatch) continue;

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

  async verifyRowInModal(page, row, item, matchedProgram, verifyModalFn, { dryRun = false } = {}) {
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
      .first();
    try {
      await modal.waitFor({ state: 'visible', timeout: 8000 });
    } catch {
      return { outcome: 'error', note: 'Modal "Verifikasi Transaksi Salur Bansos" tidak terbuka.' };
    }

    const modalText = (await modal.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
    const check = verifyModalFn(modalText, item, matchedProgram);
    if (!check.ok) {
      logWarn(`[Verifikasi Salur] Validasi modal GAGAL untuk ${item?.nama || maskedNik}: ${check.reason}`);
      const batalBtn = modal.locator('button:has-text("Batal")').last();
      if (await batalBtn.isVisible().catch(() => false)) {
        await batalBtn.click().catch(() => {});
      }
      return { outcome: 'mismatch', note: check.reason };
    }

    // Pilih radio "Ya" (value="1")
    const yaRadio = modal.locator('input[type="radio"][value="1"]').first();
    if ((await yaRadio.count().catch(() => 0)) > 0) {
      await yaRadio.check().catch(async () => {
        await yaRadio.click({ force: true });
      });
    } else {
      const yaLabel = modal.locator('label').filter({ hasText: /^Ya$/i }).first();
      await yaLabel.click();
    }
    await page.waitForTimeout(200);

    // Pastikan tombol Simpan Verifikasi aktif
    const simpanBtn = modal.locator('button:has-text("Simpan Verifikasi")').last();
    let enabled = false;
    const enableDeadline = Date.now() + 3000;
    while (Date.now() < enableDeadline) {
      if (
        (await simpanBtn.isVisible().catch(() => false)) &&
        !(await simpanBtn.isDisabled().catch(() => true))
      ) {
        enabled = true;
        break;
      }
      await page.waitForTimeout(150);
    }

    if (!enabled) {
      const batalBtn = modal.locator('button:has-text("Batal")').last();
      if (await batalBtn.isVisible().catch(() => false)) await batalBtn.click().catch(() => {});
      return { outcome: 'hold_manual', note: 'Tombol "Simpan Verifikasi" tetap nonaktif setelah memilih Ya.' };
    }

    if (dryRun) {
      const screenshot = await saveScreenshot(page, `dryrun_verifikasi_salur_${cleanNik}`);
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
      await page.waitForTimeout(300);
    }

    const screenshot = await saveScreenshot(page, `verifikasi_salur_${cleanNik}`).catch(() => '');
    const needCaptchaFromClosing = await this.closeResponseDialogs(page);
    const needCaptchaReload =
      needCaptchaFromClosing ||
      Boolean(captchaText) ||
      !(await this.isResultTabsVisible(page));

    if (successText) {
      return {
        outcome: 'synced',
        note: `Berhasil Melakukan Verifikasi Data (${matchedProgram}) di SIKS-NG — Otomatis dikunci di SINDEN.`,
        screenshot,
        needCaptchaReload,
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
      needCaptchaReload,
    };
  }

  async goToNextTablePage(page) {
    try {
      const nextBtn = page
        .locator('button[aria-label*="next" i], button[title*="next" i], .MuiTablePagination-actions button:last-child')
        .first();
      if (!(await nextBtn.isVisible().catch(() => false))) return false;
      if (await nextBtn.isDisabled().catch(() => true)) return false;
      await nextBtn.click();
      await page.waitForTimeout(800);
      return true;
    } catch {
      return false;
    }
  }
}
