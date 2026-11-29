import fs from 'node:fs';
import path from 'node:path';
import { TMP_DIR, ensureRuntimeDirs } from './config.js';
import { logInfo, logWarn } from './logger.js';

function getHost(urlStr) {
  try {
    return new URL(urlStr).host.toLowerCase();
  } catch {
    return '';
  }
}

export class SindenClient {
  constructor(context, config) {
    this.context = context;
    this.config = config;
    this.host = getHost(config.sindenUrl);
  }

  async getPage() {
    const pages = this.context.pages().filter((p) => !p.isClosed());
    let page = pages.find((p) => getHost(p.url()) === this.host);

    if (!page) {
      page = await this.context.newPage();
      await page.goto(`${this.config.sindenUrl}/pembaruan-keluarga/submitted`, {
        waitUntil: 'domcontentloaded',
        timeout: this.config.stepTimeoutMs,
      });
    }

    const currentUrl = page.url().toLowerCase();
    if (currentUrl.includes('/login') || currentUrl.includes('/auth')) {
      throw new Error(
        `Tab SINDEN (${this.config.sindenUrl}) belum login. Silakan login sebagai Operator (role <= 3) terlebih dahulu di browser.`
      );
    }

    return page;
  }

  async apiGet(relativePath) {
    const page = await this.getPage();
    const res = await page.evaluate(async (url) => {
      const resp = await fetch(url, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      const text = await resp.text();
      return { ok: resp.ok, status: resp.status, url: resp.url, text };
    }, `${this.config.sindenUrl}${relativePath}`);

    if (res.url && res.url.toLowerCase().includes('/login')) {
      throw new Error('Sesi SINDEN habis (redirect ke /login). Silakan login ulang di browser.');
    }

    let parsed;
    try {
      parsed = JSON.parse(res.text);
    } catch {
      throw new Error(`Respon SINDEN bukan JSON valid (HTTP ${res.status}): ${res.text.slice(0, 180)}`);
    }

    if (!res.ok || parsed?.status === 'error' || parsed?.status === 'forbidden') {
      throw new Error(parsed?.message || `HTTP ${res.status} dari SINDEN`);
    }

    return parsed;
  }

  async apiPost(relativePath, bodyObj) {
    const page = await this.getPage();
    const res = await page.evaluate(
      async ({ url, body }) => {
        const resp = await fetch(url, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
          },
          body: JSON.stringify(body),
        });
        const text = await resp.text();
        return { ok: resp.ok, status: resp.status, url: resp.url, text };
      },
      { url: `${this.config.sindenUrl}${relativePath}`, body: bodyObj }
    );

    if (res.url && res.url.toLowerCase().includes('/login')) {
      throw new Error('Sesi SINDEN habis (redirect ke /login). Silakan login ulang di browser.');
    }

    let parsed;
    try {
      parsed = JSON.parse(res.text);
    } catch {
      throw new Error(`Respon SINDEN POST bukan JSON valid (HTTP ${res.status}): ${res.text.slice(0, 180)}`);
    }

    if (!res.ok || parsed?.status === 'error' || parsed?.status === 'forbidden') {
      throw new Error(parsed?.message || `HTTP ${res.status} dari SINDEN`);
    }

    return parsed;
  }

  async fetchQueue() {
    const qs = new URLSearchParams();
    qs.set('limit', String(this.config.limit));
    if (this.config.kk) qs.set('no_kk', this.config.kk);
    if (this.config.usulanId) qs.set('usulan_id', String(this.config.usulanId));
    if (this.config.includeHold) qs.set('include_hold', '1');

    return this.apiGet(`/pembaruan-keluarga/siks-queue?${qs.toString()}`);
  }

  async updateStatus(usulanId, status, note = '', desilSiks = null) {
    return this.apiPost('/pembaruan-keluarga/siks-status', {
      usulan_id: usulanId,
      status,
      note,
      desil_siks: desilSiks,
    });
  }

  async completeUsulan(usulanId, desilSiks = null, note = '') {
    return this.apiPost('/pembaruan-keluarga/siks-complete', {
      usulan_id: usulanId,
      desil_siks: desilSiks,
      note,
    });
  }

  async downloadPhotosToTmp(usulanId, fotoUrls = {}) {
    ensureRuntimeDirs();
    const page = await this.getPage();
    const downloaded = {};
    const createdPaths = [];

    for (const slot of ['depan', 'dalam', 'kamar_mandi']) {
      const relUrl = fotoUrls?.[slot];
      if (!relUrl) continue;

      const absUrl = relUrl.startsWith('http') ? relUrl : `${this.config.sindenUrl}${relUrl}`;
      const result = await page.evaluate(async (url) => {
        const resp = await fetch(url, { credentials: 'same-origin' });
        if (!resp.ok) return { ok: false, status: resp.status };
        const buf = await resp.arrayBuffer();
        const bytes = new Uint8Array(buf);
        let binary = '';
        const chunk = 0x8000;
        for (let i = 0; i < bytes.length; i += chunk) {
          binary += String.fromCharCode(...bytes.subarray(i, i + chunk));
        }
        return { ok: true, base64: btoa(binary) };
      }, absUrl);

      if (result.ok && result.base64) {
        const ext = path.extname(relUrl.split('?')[0]) || '.jpg';
        const outPath = path.join(TMP_DIR, `u${usulanId}_${slot}${ext}`);
        fs.writeFileSync(outPath, Buffer.from(result.base64, 'base64'));
        downloaded[slot] = outPath;
        createdPaths.push(outPath);
      } else {
        logWarn(`Gagal mengunduh foto slot "${slot}" (${absUrl}): HTTP ${result.status || 'unknown'}`);
      }
    }

    logInfo(`Foto sementara disiapkan untuk usulan #${usulanId}: ${Object.keys(downloaded).join(', ') || 'tidak ada'}`);

    return {
      files: downloaded,
      cleanup() {
        for (const p of createdPaths) {
          try {
            if (fs.existsSync(p)) fs.unlinkSync(p);
          } catch {
            // Abaikan gagal hapus temp file
          }
        }
      },
    };
  }
}
