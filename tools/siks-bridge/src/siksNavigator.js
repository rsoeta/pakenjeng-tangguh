import { logInfo, logWarn } from './logger.js';
import { extractDesilFromChartData } from './mapper.js';
import { FailSafeError } from './bpsFormFiller.js';

export class SiksBlockedError extends Error {
  constructor(message, code = 'SIKS_BLOCKED') {
    super(message);
    this.name = 'SiksBlockedError';
    this.code = code;
  }
}

export class SiksAlreadySubmittedError extends Error {
  constructor(message, code = 'SV-DTSENBE-APU-BPS-003', desilSiks = null, desilPeriode = '') {
    super(message);
    this.name = 'SiksAlreadySubmittedError';
    this.code = code;
    this.desilSiks = desilSiks;
    this.desilPeriode = desilPeriode;
  }
}

function getHost(urlStr) {
  try {
    return new URL(urlStr).host.toLowerCase();
  } catch {
    return '';
  }
}

function extractDesilFromAnyJson(obj, seen = new Set()) {
  if (!obj || typeof obj !== 'object') return null;
  if (seen.has(obj)) return null;
  seen.add(obj);

  if (Array.isArray(obj)) {
    for (const item of obj) {
      const found = extractDesilFromAnyJson(item, seen);
      if (found !== null) return found;
    }
    return null;
  }

  const priorityKeys = [
    'kategori_desil',
    'desil_keluarga',
    'peringkat_desil',
    'desil_nasional',
    'desil',
    'nilai_desil',
  ];

  for (const key of priorityKeys) {
    if (Object.prototype.hasOwnProperty.call(obj, key)) {
      const raw = obj[key];
      const match = String(raw ?? '').match(/\b(10|[1-9])\b/);
      if (match) return Number(match[1]);
    }
  }

  for (const [k, v] of Object.entries(obj)) {
    if (k.toLowerCase().includes('desil') && (typeof v === 'string' || typeof v === 'number')) {
      const match = String(v).match(/\b(10|[1-9])\b/);
      if (match) return Number(match[1]);
    }
    if (v && typeof v === 'object') {
      const nested = extractDesilFromAnyJson(v, seen);
      if (nested !== null) return nested;
    }
  }

  return null;
}

export function parseSiksSearchNoticeText(rawText) {
  const cleaned = String(rawText || '')
    .replace(/\b(?:Pembaruan\s+DTSEN|Riwayat\s+Pembaruan)\b/gi, ' ')
    .replace(/\r/g, '\n')
    .trim();
  if (!cleaned) return null;

  const regionMatch = cleaned.match(
    /berada\s+di\s+wilayah\s+domisili\s+berbeda(?:\s+yaitu\s*[:\-]?)?([\s\S]*)/i
  );
  if (regionMatch) {
    const detail = String(regionMatch[1] || '')
      .replace(/^[:\-\s]+/, '')
      .replace(/\s+/g, ' ')
      .trim()
      .slice(0, 220);
    return {
      type: 'different_region',
      detail,
      message: detail
        ? `Nomor KK berada di wilayah domisili berbeda (${detail})`
        : 'Nomor KK berada di wilayah domisili berbeda di DTSEN SIKS-NG',
    };
  }

  if (
    /belum\s+terdaftar(?:\s+di\s+dtsen)?/i.test(cleaned) ||
    /(?:data|nomor\s*kk|no\.?\s*kk|keluarga)(?:\s*[:\-]?\s*\d{6,16})?\s+(?:tidak\s+ditemukan|belum\s+terdaftar|tidak\s+terdaftar)|data\s+kosong|tidak\s+ada\s+data/i.test(
      cleaned
    )
  ) {
    const isUnregistered = /belum\s+terdaftar/i.test(cleaned);
    return {
      type: 'not_found',
      detail: '',
      message: isUnregistered
        ? 'Nomor KK belum terdaftar di DTSEN SIKS-NG'
        : 'Nomor KK tidak ditemukan pada daftar Pembaruan DTSEN SIKS-NG',
    };
  }

  return null;
}

export class SiksNavigator {
  constructor(context, config) {
    this.context = context;
    this.config = config;
    this.siksHost = getHost(config.siksUrl);
    this.lastSiksPage = null;
  }

  async readSiksSearchNotice(siksPage) {
    const texts = await siksPage
      .evaluate(() => {
        const isVisible = (el) =>
          Boolean(el && (el.offsetWidth || el.offsetHeight || el.getClientRects().length));
        const selectors = [
          '.MuiCard-root.card-shadow',
          '.MuiCard-root',
          '.MuiAlert-root',
          '.MuiSnackbar-root',
        ];
        const out = [];
        const seen = new Set();
        for (const sel of selectors) {
          for (const el of document.querySelectorAll(sel)) {
            if (seen.has(el) || !isVisible(el)) continue;
            if (el.closest('.MuiDrawer-root, .MuiDialog-paperFullScreen, nav')) continue;
            seen.add(el);
            const txt = (el.innerText || el.textContent || '').trim();
            if (txt) out.push(txt);
          }
        }
        return out;
      })
      .catch(() => []);

    for (const txt of texts) {
      const parsed = parseSiksSearchNoticeText(txt);
      if (parsed) return parsed;
    }
    return null;
  }

  async closeStaleTabs({ keepPage = null } = {}) {
    const pages = this.context.pages().filter((p) => !p.isClosed());
    const toClose = pages.filter((p) => {
      if (keepPage && p === keepPage) return false;
      const url = p.url();
      const host = getHost(url);
      return host.includes('bps.go.id') || (host === this.siksHost && url.includes('dtsen-list-pemutakhiran-bps-form'));
    });

    // Pastikan minimal masih ada 1 tab tersisa agar jendela browser CDP tidak ikut tertutup
    const remainingCount = pages.length - toClose.length;
    if (remainingCount <= 0) {
      await this.context.newPage();
    }

    for (const p of toClose) {
      await p.close().catch(() => {});
    }
  }

  async getSiksPage({ forceFresh = true } = {}) {
    if (!forceFresh) {
      const pages = this.context.pages().filter((p) => !p.isClosed());
      const existing = pages.find((p) => getHost(p.url()) === this.siksHost);
      if (existing) {
        if (!existing.url().includes('dtsen-list-pemutakhiran-bps-form')) {
          await existing.goto(this.config.siksUrl, {
            waitUntil: 'domcontentloaded',
            timeout: this.config.stepTimeoutMs,
          });
        }
        return existing;
      }
    }

    // Selalu buka tab SIKS-NG baru dan tutup tab SIKS-NG/BPS lama agar React state & riwayat KK sebelumnya bersih total
    const page = await this.context.newPage();
    await this.closeStaleTabs({ keepPage: page });
    await page.goto(this.config.siksUrl, {
      waitUntil: 'domcontentloaded',
      timeout: this.config.stepTimeoutMs,
    });

    const url = page.url().toLowerCase();
    if (url.includes('/login') || url.includes('sso')) {
      throw new Error(
        'Tab SIKS-NG belum login atau sesi SSO habis. Silakan login manual (termasuk CAPTCHA) lalu jalankan ulang runner.'
      );
    }

    return page;
  }

  async dismissAnyOpenDialog(siksPage) {
    for (let attempt = 0; attempt < 5; attempt++) {
      const dialogs = siksPage.locator('.MuiDialog-root:visible');
      const count = await dialogs.count().catch(() => 0);
      if (count === 0) return;

      // Selalu tutup dialog paling atas (.last()), karena MUI menumpuk beberapa dialog berurutan
      const topDialog = dialogs.last();
      logInfo(`Menutup dialog/modal SIKS-NG teratas (${attempt + 1}/${count})...`);

      const closeBtn = topDialog
        .locator('button:has-text("Tutup"), button:has-text("Batal"), button[aria-label="close"], button:has(svg[data-testid="CloseIcon"])')
        .last();

      if (await closeBtn.isVisible().catch(() => false)) {
        try {
          await closeBtn.click({ timeout: 3000 });
        } catch {
          await closeBtn.evaluate((el) => el.click()).catch(async () => {
            await siksPage.keyboard.press('Escape');
          });
        }
      } else {
        await siksPage.keyboard.press('Escape');
      }

      await siksPage.waitForTimeout(400);
    }
  }

  async searchAndOpenForm(noKk) {
    this.lastSiksPage = null;
    const siksPage = await this.getSiksPage({ forceFresh: true });
    this.lastSiksPage = siksPage;
    await siksPage.bringToFront();
    await this.dismissAnyOpenDialog(siksPage);

    let capturedDesilXhr = null;
    const responseHandler = async (resp) => {
      try {
        if (!resp.url().includes('kemensos.go.id')) return;
        const ct = (resp.headers()['content-type'] || '').toLowerCase();
        if (!ct.includes('json')) return;
        const data = await resp.json();
        const maybe = extractDesilFromAnyJson(data);
        if (maybe !== null) {
          capturedDesilXhr = maybe;
        }
      } catch {
        // Abaikan respon non-JSON atau stream tertutup
      }
    };

    siksPage.on('response', responseHandler);

    try {
      // Pastikan tab "Pembaruan DTSEN" aktif (klik hanya jika belum terpilih)
      const tabBtn = siksPage.locator('button[role="tab"]:has-text("Pembaruan DTSEN")').first();
      if (await tabBtn.isVisible().catch(() => false)) {
        const isSelected = await tabBtn.getAttribute('aria-selected').catch(() => 'false');
        if (isSelected !== 'true') {
          await tabBtn.click();
        }
      }

      // Isi input pencarian No KK
      const searchInput = siksPage.locator('input[type="text"]').first();
      await searchInput.waitFor({ state: 'visible', timeout: this.config.stepTimeoutMs });
      await searchInput.click();
      await searchInput.fill('');
      await searchInput.fill(String(noKk));
      await searchInput.press('Enter');

      // Tunggu hasil kartu muncul, tombol Pemutakhiran Data / Usulan Keluarga Baru, atau pemberitahuan KK luar wilayah/tidak ditemukan
      const resultBtn = siksPage.locator('button.MuiButton-containedSuccess:has-text("Pemutakhiran Data")').first();
      const newFamilyBtn = siksPage.locator('button.MuiButton-containedSuccess:has-text("Usulan Keluarga Baru")').first();
      const cardArea = siksPage.locator('.MuiCardActionArea-root').first();

      const searchDeadline = Date.now() + this.config.stepTimeoutMs;
      let searchFound = false;
      let isNewFamily = false;
      while (Date.now() < searchDeadline) {
        if (
          (await resultBtn.isVisible().catch(() => false)) ||
          (await cardArea.isVisible().catch(() => false))
        ) {
          searchFound = true;
          isNewFamily = false;
          break;
        }

        if (await newFamilyBtn.isVisible().catch(() => false)) {
          searchFound = true;
          isNewFamily = true;
          break;
        }

        const notice = await this.readSiksSearchNotice(siksPage);
        if (notice) {
          await siksPage.waitForTimeout(300);
          if (await newFamilyBtn.isVisible().catch(() => false)) {
            searchFound = true;
            isNewFamily = true;
            break;
          }
          const fullNotice = (await this.readSiksSearchNotice(siksPage)) || notice;
          if (fullNotice.type === 'different_region') {
            throw new FailSafeError(
              `SIKS-NG: ${fullNotice.message}. Ajukan Pindah Domisili di SIKS-NG atau periksa domisili keluarga.`
            );
          }
          throw new FailSafeError(
            `SIKS-NG: ${fullNotice.message}. Cek kebenaran No. KK atau pastikan sudah terdaftar di DTSEN wilayah desa.`
          );
        }

        await siksPage.waitForTimeout(250);
      }

      if (!searchFound) {
        throw new Error(`Timeout ${this.config.stepTimeoutMs}ms exceeded waiting for hasil pencarian SIKS-NG`);
      }

      // Tunggu sebentar agar grafik Desil Nasional (<canvas> React Chart.js) & XHR sempat dimuat (kecuali Usulan Keluarga Baru)
      let desilSiks = null;
      let desilSource = isNewFamily ? 'new_family' : 'none';
      let desilPeriode = '';

      if (isNewFamily) {
        logInfo('KK belum terdaftar di DTSEN -> membuka form Usulan Keluarga Baru...');
      }

      const readCanvasChartList = async () =>
        siksPage
          .evaluate(() => {
            const results = [];
            const canvases = Array.from(document.querySelectorAll('canvas'));
            for (const c of canvases) {
              const globalChart = window.Chart?.getChart?.(c);
              if (globalChart?.data?.datasets) {
                results.push(globalChart.data);
              }
              const keys = Object.getOwnPropertyNames(c);
              const reactKey = keys.find(
                (k) => k.startsWith('__reactFiber$') || k.startsWith('__reactProps$')
              );
              if (reactKey) {
                let cur = c[reactKey];
                for (let depth = 0; depth < 10 && cur; depth++) {
                  const props = cur.memoizedProps || cur;
                  if (props?.data?.datasets) {
                    results.push(props.data);
                    break;
                  }
                  if (props?.datasets) {
                    results.push(props);
                    break;
                  }
                  cur = cur.return;
                }
              }
            }
            return results;
          })
          .catch(() => []);

      if (!isNewFamily) {
        const canvasDeadline = Date.now() + 2600;
        while (Date.now() < canvasDeadline) {
          const chartList = await readCanvasChartList();
          for (const chartData of chartList) {
            const parsed = extractDesilFromChartData(chartData);
            if (parsed && parsed.desil !== null) {
              desilSiks = parsed.desil;
              desilPeriode = parsed.periode || '';
              desilSource = desilPeriode ? `chart_canvas (${desilPeriode})` : 'chart_canvas';
              break;
            }
          }
          if (desilSiks !== null) break;
          if (capturedDesilXhr !== null) {
            desilSiks = capturedDesilXhr;
            desilSource = 'xhr';
            break;
          }
          await siksPage.waitForTimeout(350);
        }

        if (desilSiks === null && capturedDesilXhr !== null) {
          desilSiks = capturedDesilXhr;
          desilSource = 'xhr';
        }

        if (desilSiks === null) {
          desilSiks = await siksPage.evaluate(() => {
            const text = document.body?.innerText || '';
            const direct = text.match(
              /(?:(?:posisi|kategori)\s+desil|desil(?:\s+(?:keluarga|nasional|dtsen))?)\s*[:\-]?\s*(10|[1-9])\b/i
            );
            if (direct) return Number(direct[1]);

            const svgTexts = Array.from(document.querySelectorAll('svg text, svg tspan'))
              .map((el) => (el.textContent || '').trim())
              .join(' ');
            const svgMatch = svgTexts.match(/desil\s*[:\-]?\s*(10|[1-9])\b/i);
            return svgMatch ? Number(svgMatch[1]) : null;
          });
          if (desilSiks !== null) desilSource = 'dom';
        }
      }

      // Buka form BPS sambil memantau peringatan SV-DTSENBE-* jika Kemensos menolak permintaan
      const actionBtn = isNewFamily ? newFamilyBtn : resultBtn;
      await actionBtn.waitFor({ state: 'visible', timeout: this.config.stepTimeoutMs });

      const pagePromise = this.context.waitForEvent('page', { timeout: this.config.stepTimeoutMs });
      const CAPIL_REJECT_RE =
        /adminduk|dukcapil|capil|nomor\s*kk.*(?:tidak valid|tidak ditemukan|tidak sesuai|salah)|tidak ditemukan di (?:adminduk|dukcapil|capil)|data (?:kk|keluarga) tidak ditemukan|gagal memproses/i;
      const baseAlertLoc = siksPage.locator(
        'text=/SV-DTSENBE-[A-Z0-9-]+|Permintaan tidak dapat diproses|sudah dikerjakan\\s+pada periode ini/i'
      );
      const overlayCapilLoc = siksPage
        .locator('.MuiDialog-root, .MuiSnackbar-root, .MuiAlert-root, [role="alert"], [role="dialog"]')
        .filter({ hasText: CAPIL_REJECT_RE });
      const alertLocator = isNewFamily ? baseAlertLoc.or(overlayCapilLoc) : baseAlertLoc;

      const alertPromise = alertLocator
        .first()
        .waitFor({ state: 'visible', timeout: this.config.stepTimeoutMs })
        .then(async () => {
          await siksPage.waitForTimeout(300);
          const matchingOverlayText = await siksPage
            .locator('.MuiDialog-root, .MuiSnackbar-root, .MuiAlert-root, [role="alert"], [role="dialog"]')
            .filter({
              hasText:
                /SV-DTSENBE-|Permintaan tidak dapat diproses|sudah dikerjakan|adminduk|dukcapil|capil|nomor\s*kk|tidak ditemukan|gagal memproses/i,
            })
            .last()
            .innerText()
            .catch(() => '');
          const bodyTxt =
            matchingOverlayText ||
            (await siksPage
              .locator('.MuiDialog-root, .MuiSnackbar-root, .MuiAlert-root')
              .last()
              .innerText()
              .catch(async () => siksPage.evaluate(() => document.body?.innerText || '')));
          const cleanBody = String(bodyTxt || '').replace(/\s+/g, ' ').trim();
          const codeMatch = cleanBody.match(/SV-DTSENBE-[A-Z0-9-]+/i);
          const code = codeMatch ? codeMatch[0].toUpperCase() : 'SIKS_ALERT';
          const alreadySubmitted =
            code === 'SV-DTSENBE-APU-BPS-003' ||
            /sudah dikerjakan\s+pada periode ini/i.test(cleanBody);
          const capilRejected =
            !alreadySubmitted &&
            (isNewFamily || /adminduk|dukcapil|capil/i.test(cleanBody)) &&
            CAPIL_REJECT_RE.test(cleanBody);

          return {
            blocked: true,
            alreadySubmitted,
            capilRejected,
            code,
            detail: alreadySubmitted
              ? `Data keluarga sudah dikerjakan di SIKS-NG pada periode aktif (${code})`
              : capilRejected
              ? `SIKS-NG: Usulan Keluarga Baru ditolak validasi Dukcapil/Adminduk (${cleanBody.slice(0, 220)}). Periksa kembali kebenaran 16 digit Nomor KK di SINDEN.`
              : `SIKS-NG menolak permintaan (${code})`,
          };
        });

      await actionBtn.click();
      const raceResult = await Promise.race([
        pagePromise.then((p) => ({ blocked: false, page: p })),
        alertPromise,
      ]);

      if (raceResult?.blocked) {
        if (!isNewFamily && desilSiks === null) {
          const chartListAfter = await readCanvasChartList();
          for (const chartData of chartListAfter) {
            const parsed = extractDesilFromChartData(chartData);
            if (parsed && parsed.desil !== null) {
              desilSiks = parsed.desil;
              desilPeriode = parsed.periode || '';
              desilSource = desilPeriode ? `chart_canvas (${desilPeriode})` : 'chart_canvas';
              break;
            }
          }
        }
        if (!isNewFamily && desilSiks === null && capturedDesilXhr !== null) {
          desilSiks = capturedDesilXhr;
          desilSource = 'xhr';
        }
        if (desilSiks !== null) {
          logInfo(`Desil live SIKS-NG terbaca (${desilSource}): Desil ${desilSiks}`);
        }
        await this.dismissAnyOpenDialog(siksPage);
        if (raceResult.alreadySubmitted) {
          throw new SiksAlreadySubmittedError(raceResult.detail, raceResult.code, desilSiks, desilPeriode);
        }
        if (raceResult.capilRejected) {
          throw new FailSafeError(raceResult.detail);
        }
        throw new SiksBlockedError(raceResult.detail, raceResult.code);
      }

      const bpsPage = raceResult.page;

      await bpsPage.waitForLoadState('domcontentloaded', { timeout: this.config.stepTimeoutMs });
      await bpsPage.waitForSelector('.question-card-filled, .question-card', {
        timeout: this.config.stepTimeoutMs,
      });

      if (!isNewFamily && desilSiks === null && capturedDesilXhr !== null) {
        desilSiks = capturedDesilXhr;
        desilSource = 'xhr_after_click';
      }

      if (desilSiks !== null) {
        logInfo(`Desil live SIKS-NG terbaca (${desilSource}): Desil ${desilSiks}`);
      } else if (!isNewFamily) {
        logWarn('Desil live SIKS-NG tidak terbaca otomatis dari grafik/XHR.');
      }

      return { siksPage, bpsPage, desilSiks, desilSource, desilPeriode, isNewFamily };
    } finally {
      siksPage.off('response', responseHandler);
    }
  }

  async closeAfterSubmit(siksPage, bpsPage, { keepBpsOpen = false } = {}) {
    if (!keepBpsOpen) {
      try {
        if (bpsPage && !bpsPage.isClosed()) {
          await bpsPage.close();
        }
      } catch {
        // Abaikan jika sudah tertutup
      }
    }

    try {
      if (siksPage && !siksPage.isClosed()) {
        await this.dismissAnyOpenDialog(siksPage);
        await this.closeStaleTabs({ keepPage: keepBpsOpen ? bpsPage : null });
      } else {
        await this.closeStaleTabs({ keepPage: keepBpsOpen ? bpsPage : null });
      }
    } catch {
      // Abaikan jika tab/modal sudah tertutup
    }
  }
}
