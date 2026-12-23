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
    const bulkIds = Array.isArray(this.config.usulanIds)
      ? this.config.usulanIds.map((id) => Number(id)).filter((id) => Number.isInteger(id) && id > 0)
      : [];
    const effectiveLimit = bulkIds.length > 0 ? Math.max(this.config.limit || 20, bulkIds.length) : this.config.limit;
    qs.set('limit', String(effectiveLimit));
    if (this.config.kk) qs.set('no_kk', this.config.kk);
    if (this.config.usulanId) qs.set('usulan_id', String(this.config.usulanId));
    if (bulkIds.length > 0) qs.set('usulan_ids', bulkIds.join(','));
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

  async completeUsulan(usulanId, desilSiks = null, note = '', periode = null, memberSyncs = []) {
    const payload = {
      usulan_id: usulanId,
      desil_siks: desilSiks,
      note,
    };
    if (periode && periode.tahun && periode.triwulan) {
      payload.tahun_berlaku = periode.tahun;
      payload.triwulan_berlaku = periode.triwulan;
    }
    if (Array.isArray(memberSyncs) && memberSyncs.length > 0) {
      payload.member_syncs = memberSyncs;
    }
    return this.apiPost('/pembaruan-keluarga/siks-complete', payload);
  }

  async fetchUsulanBansosQueue() {
    const qs = new URLSearchParams();
    const bulkIds = Array.isArray(this.config.usulanIds)
      ? this.config.usulanIds.map((id) => Number(id)).filter((id) => Number.isInteger(id) && id > 0)
      : [];
    const effectiveLimit = bulkIds.length > 0 ? Math.max(this.config.limit || 20, bulkIds.length) : this.config.limit;
    qs.set('limit', String(effectiveLimit));
    if (this.config.nik) qs.set('nik', this.config.nik);
    if (this.config.usulanId) qs.set('usulan_id', String(this.config.usulanId));
    if (bulkIds.length > 0) qs.set('usulan_ids', bulkIds.join(','));
    if (this.config.bulan) qs.set('bulan', String(this.config.bulan));
    if (this.config.tahun) qs.set('tahun', String(this.config.tahun));
    if (this.config.includeHold) qs.set('include_hold', '1');

    return this.apiGet(`/usulan-bansos/siks-queue?${qs.toString()}`);
  }

  async updateUsulanBansosStatus(usulanId, status, note = '') {
    return this.apiPost('/usulan-bansos/siks-status', {
      usulan_id: usulanId,
      status,
      note,
    });
  }

  async completeUsulanBansos(usulanId, note = '', resultCode = '') {
    return this.apiPost('/usulan-bansos/siks-complete', {
      usulan_id: usulanId,
      note,
      result_code: resultCode,
    });
  }

  async rejectUsulanBansos(usulanId, alasan = '', note = '', resultCode = '') {
    return this.apiPost('/usulan-bansos/siks-reject', {
      usulan_id: usulanId,
      alasan,
      note: note || alasan,
      result_code: resultCode,
    });
  }

  async fetchBansosKksQueue() {
    const qs = new URLSearchParams();
    const bulkIds = Array.isArray(this.config.ids) && this.config.ids.length > 0
      ? this.config.ids
      : Array.isArray(this.config.usulanIds)
        ? this.config.usulanIds
        : [];
    const cleanIds = bulkIds.map((id) => Number(id)).filter((id) => Number.isInteger(id) && id > 0);
    const effectiveLimit = cleanIds.length > 0 ? Math.max(this.config.limit || 50, cleanIds.length) : (this.config.limit || 50);
    qs.set('limit', String(effectiveLimit));
    if (cleanIds.length > 0) qs.set('ids', cleanIds.join(','));
    if (this.config.tahap) qs.set('tahap', this.config.tahap);
    if (this.config.jenis) qs.set('jenis', this.config.jenis);
    if (this.config.rw) qs.set('rw', this.config.rw);
    if (this.config.rt) qs.set('rt', this.config.rt);
    if (this.config.petugas) qs.set('petugas', this.config.petugas);
    if (this.config.includeHold) qs.set('include_hold', '1');
    if (this.config.onlyReady && cleanIds.length === 0) qs.set('only_ready', '1');

    return this.apiGet(`/bansos-kks/siks-queue?${qs.toString()}`);
  }

  async completeBansosKks(id, note = '', source = 'verified_form') {
    return this.apiPost('/bansos-kks/siks-complete', {
      id,
      note,
      source,
    });
  }

  async updateBansosKksStatus(id, status, note = '') {
    return this.apiPost('/bansos-kks/siks-status', {
      id,
      status,
      note,
    });
  }

  async deferBansosKks(id, note = '') {
    return this.apiPost('/bansos-kks/siks-defer', {
      id,
      note,
    });
  }

  /**
   * Turunkan antrean ke urutan paling bawah di /pembaruan-keluarga/submitted
   * dengan menekan #btnSimpanDataLokasi -> konfirmasi "Ya, Simpan Data!".
   */
  async bumpToBottomViaUi(usulanId) {
    const tempPage = await this.context.newPage();
    try {
      await tempPage.goto(`${this.config.sindenUrl}/pembaruan-keluarga/lanjutkan/${usulanId}`, {
        waitUntil: 'domcontentloaded',
        timeout: this.config.stepTimeoutMs,
      });

      const saveBtn = tempPage.locator('#btnSimpanDataLokasi').first();
      await saveBtn.waitFor({ state: 'visible', timeout: 10000 });

      // Tunggu dropdown wilayah Capil terisi penuh sebelum submit agar lolos validasi client
      await tempPage
        .waitForFunction(
          () => {
            const v = document.querySelector('#rumah_village');
            return v && v.value && v.value.trim() !== '';
          },
          null,
          { timeout: 6000 }
        )
        .catch(() => {});

      await saveBtn.scrollIntoViewIfNeeded().catch(() => {});
      await saveBtn.click();

      const confirmYaBtn = tempPage.locator('.swal2-container button.swal2-confirm').first();
      await confirmYaBtn.waitFor({ state: 'visible', timeout: 8000 });

      const saveRespPromise = tempPage
        .waitForResponse((r) => r.url().includes('/pembaruan-keluarga/save-keluarga'), { timeout: 10000 })
        .catch(() => null);

      await confirmYaBtn.click();
      await saveRespPromise;
      await tempPage.waitForTimeout(500);
      logInfo(`Usulan #${usulanId} diturunkan ke urutan bawah Submitted via #btnSimpanDataLokasi.`);
      return true;
    } catch (err) {
      logWarn(`Gagal menurunkan usulan #${usulanId} via #btnSimpanDataLokasi: ${err.message}`);
      return false;
    } finally {
      await tempPage.close().catch(() => {});
    }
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
