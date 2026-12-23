import crypto from 'node:crypto';
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { spawn } from 'node:child_process';
import { BRIDGE_ROOT, parseConfig } from './config.js';
import { logError, logInfo, logWarn } from './logger.js';
import { applyLogLineToProgress, createBridgeProgress } from './mapper.js';

const TOKEN_FILE = path.join(BRIDGE_ROOT, '.agent-token');
const MAX_LOG_LINES = 100;

function loadOrCreateToken(configToken) {
  if (configToken && configToken.trim().length >= 16) {
    return configToken.trim();
  }
  if (fs.existsSync(TOKEN_FILE)) {
    const existing = fs.readFileSync(TOKEN_FILE, 'utf8').trim();
    if (existing.length >= 16) return existing;
  }
  const generated = crypto.randomBytes(24).toString('hex');
  fs.writeFileSync(TOKEN_FILE, `${generated}\n`, { encoding: 'utf8', mode: 0o600 });
  return generated;
}

function getAllowedOrigins(config) {
  const allowed = new Set([
    'https://sinden.pasirlangu.desa.id',
    'http://localhost:8080',
    'http://127.0.0.1:8080',
  ]);
  try {
    allowed.add(new URL(config.sindenUrl).origin);
  } catch {
    // Abaikan jika format SINDEN_URL tidak standar
  }
  return allowed;
}

function timingSafeEquals(a, b) {
  const bufA = Buffer.from(String(a || ''), 'utf8');
  const bufB = Buffer.from(String(b || ''), 'utf8');
  if (bufA.length !== bufB.length || bufA.length === 0) return false;
  return crypto.timingSafeEqual(bufA, bufB);
}

async function isCdpReachable(cdpUrl) {
  try {
    const resp = await fetch(`${cdpUrl.replace(/\/+$/, '')}/json/version`);
    return resp.ok;
  } catch {
    return false;
  }
}

function launchBrowserCdp(config) {
  const psScript = path.join(BRIDGE_ROOT, 'start-browser.ps1');
  const child = spawn(
    'powershell.exe',
    [
      '-NoProfile',
      '-ExecutionPolicy',
      'Bypass',
      '-File',
      psScript,
      '-SindenUrl',
      config.sindenUrl,
      '-SiksUrl',
      config.siksUrl,
    ],
    {
      cwd: BRIDGE_ROOT,
      detached: true,
      stdio: 'ignore',
      shell: false,
    }
  );
  child.unref();
}

function readJsonBody(req, maxBytes = 16384) {
  return new Promise((resolve, reject) => {
    let size = 0;
    const chunks = [];
    req.on('data', (chunk) => {
      size += chunk.length;
      if (size > maxBytes) {
        reject(new Error('Payload terlalu besar'));
        req.destroy();
        return;
      }
      chunks.push(chunk);
    });
    req.on('end', () => {
      const raw = Buffer.concat(chunks).toString('utf8').trim();
      if (!raw) {
        resolve({});
        return;
      }
      try {
        resolve(JSON.parse(raw));
      } catch {
        reject(new Error('Body bukan JSON valid'));
      }
    });
    req.on('error', reject);
  });
}

function sendJson(res, statusCode, payload, corsOrigin = '') {
  const headers = {
    'Content-Type': 'application/json; charset=utf-8',
    'Cache-Control': 'no-store',
  };
  if (corsOrigin) {
    headers['Access-Control-Allow-Origin'] = corsOrigin;
    headers['Vary'] = 'Origin';
  }
  res.writeHead(statusCode, headers);
  res.end(JSON.stringify(payload));
}

async function main() {
  const config = parseConfig();
  const port = config.localAgentPort || 47822;
  const token = loadOrCreateToken(config.localAgentToken);
  const allowedOrigins = getAllowedOrigins(config);

  const state = {
    busy: false,
    child: null,
    pid: null,
    jobType: '',
    mode: '',
    targetKk: '',
    usulanId: 0,
    startedAt: '',
    finishedAt: '',
    exitCode: null,
    logs: [],
    progress: createBridgeProgress(0),
  };

  function pushLog(line) {
    const clean = String(line || '').trimEnd();
    if (!clean) return;
    applyLogLineToProgress(state.progress, clean);
    state.logs.push(clean);
    if (state.logs.length > MAX_LOG_LINES) {
      state.logs.splice(0, state.logs.length - MAX_LOG_LINES);
    }
  }

  const server = http.createServer(async (req, res) => {
    const origin = req.headers.origin ? String(req.headers.origin) : '';

    // Tolak origin lain (blokir akses situs eksternal / CSRF)
    if (origin && !allowedOrigins.has(origin)) {
      sendJson(res, 403, { ok: false, message: 'Origin tidak diizinkan oleh Local Bridge Agent.' });
      return;
    }

    const corsOrigin = origin && allowedOrigins.has(origin) ? origin : '';

    if (req.method === 'OPTIONS') {
      const headers = {
        'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
        'Access-Control-Allow-Headers': 'Content-Type, X-Bridge-Token',
        'Access-Control-Allow-Private-Network': 'true',
        'Access-Control-Max-Age': '600',
        Vary: 'Origin',
      };
      if (corsOrigin) headers['Access-Control-Allow-Origin'] = corsOrigin;
      res.writeHead(204, headers);
      res.end();
      return;
    }

    const urlObj = new URL(req.url || '/', `http://127.0.0.1:${port}`);
    const pathname = urlObj.pathname;

    if (req.method === 'GET' && pathname === '/health') {
      const browserReady = await isCdpReachable(config.cdpUrl);
      sendJson(
        res,
        200,
        {
          ok: true,
          busy: state.busy,
          browserReady,
          pid: state.pid,
          jobType: state.jobType,
          mode: state.mode,
          exitCode: state.exitCode,
          progress: { ...state.progress },
        },
        corsOrigin
      );
      return;
    }

    // Semua endpoint selain /health wajib token lokal
    const reqToken = req.headers['x-bridge-token'];
    if (!timingSafeEquals(reqToken, token)) {
      sendJson(res, 401, { ok: false, message: 'Token Local Bridge Agent tidak valid.' }, corsOrigin);
      return;
    }

    if (req.method === 'GET' && pathname === '/status') {
      const browserReady = await isCdpReachable(config.cdpUrl);
      sendJson(
        res,
        200,
        {
          ok: true,
          busy: state.busy,
          browserReady,
          pid: state.pid,
          jobType: state.jobType,
          mode: state.mode,
          targetKk: state.targetKk,
          usulanId: state.usulanId,
          startedAt: state.startedAt,
          finishedAt: state.finishedAt,
          exitCode: state.exitCode,
          progress: { ...state.progress },
          logs: state.logs.slice(-60),
        },
        corsOrigin
      );
      return;
    }

    if (req.method === 'POST' && pathname === '/open-browser') {
      const ready = await isCdpReachable(config.cdpUrl);
      if (!ready) {
        launchBrowserCdp(config);
        pushLog('[AGENT] Meluncurkan Edge CDP (port 9222)...');
      }
      sendJson(res, 200, { ok: true, alreadyOpen: ready }, corsOrigin);
      return;
    }

    if (req.method === 'POST' && pathname === '/stop') {
      if (!state.busy || !state.child) {
        sendJson(res, 200, { ok: true, message: 'Tidak ada proses berjalan.' }, corsOrigin);
        return;
      }
      pushLog('[AGENT] Menghentikan proses runner atas permintaan operator...');
      state.child.kill('SIGTERM');
      sendJson(res, 200, { ok: true, message: 'Sinyal henti dikirim ke runner.' }, corsOrigin);
      return;
    }

    if (req.method === 'POST' && pathname === '/run') {
      if (state.busy) {
        sendJson(res, 409, { ok: false, message: 'Runner sedang memproses antrean lain.' }, corsOrigin);
        return;
      }

      let body;
      try {
        body = await readJsonBody(req);
      } catch (err) {
        sendJson(res, 400, { ok: false, message: err.message }, corsOrigin);
        return;
      }

      const mode = body.mode === 'dry-run' ? 'dry-run' : body.mode === 'auto' ? 'auto' : '';
      if (!mode) {
        sendJson(res, 400, { ok: false, message: 'Mode harus "dry-run" atau "auto".' }, corsOrigin);
        return;
      }

      const jobType =
        body.job_type === 'usulan_bansos'
          ? 'usulan_bansos'
          : body.job_type === 'bansos_kks'
            ? 'bansos_kks'
            : 'pembaruan';

      const rawKk = body.kk !== undefined && body.kk !== null ? String(body.kk).trim() : '';
      const kk = rawKk ? rawKk.replace(/\D+/g, '') : '';
      if (rawKk && !/^\d{16}$/.test(kk)) {
        sendJson(res, 400, { ok: false, message: 'Nomor KK harus 16 digit angka.' }, corsOrigin);
        return;
      }

      const rawNik = body.nik !== undefined && body.nik !== null ? String(body.nik).trim() : '';
      const nik = rawNik ? rawNik.replace(/\D+/g, '') : '';
      if (rawNik && !/^\d{16}$/.test(nik)) {
        sendJson(res, 400, { ok: false, message: 'NIK harus 16 digit angka.' }, corsOrigin);
        return;
      }

      const bulan = body.bulan !== undefined && body.bulan !== null ? String(body.bulan).replace(/\D+/g, '') : '';
      const tahun = body.tahun !== undefined && body.tahun !== null ? String(body.tahun).replace(/\D+/g, '') : '';

      const usulanId = body.usulan_id ? Number(body.usulan_id) : 0;
      if (body.usulan_id && (!Number.isInteger(usulanId) || usulanId <= 0)) {
        sendJson(res, 400, { ok: false, message: 'usulan_id tidak valid.' }, corsOrigin);
        return;
      }

      let usulanIds = [];
      if (body.usulan_ids !== undefined) {
        if (!Array.isArray(body.usulan_ids)) {
          sendJson(res, 400, { ok: false, message: 'usulan_ids harus berupa array angka.' }, corsOrigin);
          return;
        }
        const seenIds = new Set();
        for (const rawId of body.usulan_ids) {
          const parsedId = Number(rawId);
          if (!Number.isInteger(parsedId) || parsedId <= 0) {
            sendJson(res, 400, { ok: false, message: 'Setiap elemen usulan_ids harus integer positif.' }, corsOrigin);
            return;
          }
          if (!seenIds.has(parsedId)) {
            seenIds.add(parsedId);
            usulanIds.push(parsedId);
            if (usulanIds.length >= 200) break;
          }
        }
        if (usulanIds.length === 0) {
          sendJson(res, 400, { ok: false, message: 'usulan_ids tidak boleh kosong.' }, corsOrigin);
          return;
        }
      }

      const limit = body.limit ? Math.max(1, Math.min(200, Number(body.limit) || 5)) : 5;
      let targetSindenUrl = config.sindenUrl;
      if (body.sinden_url) {
        try {
          const parsedUrl = new URL(String(body.sinden_url));
          if (!allowedOrigins.has(parsedUrl.origin)) {
            sendJson(res, 403, { ok: false, message: 'sinden_url di luar origin yang diizinkan.' }, corsOrigin);
            return;
          }
          targetSindenUrl = parsedUrl.origin;
        } catch {
          sendJson(res, 400, { ok: false, message: 'sinden_url tidak valid.' }, corsOrigin);
          return;
        }
      }

      const cdpOk = await isCdpReachable(config.cdpUrl);
      if (!cdpOk) {
        sendJson(
          res,
          412,
          {
            ok: false,
            message: 'Browser CDP (port 9222) belum aktif. Klik "Buka Browser" atau jalankan .\\start-browser.ps1 lalu login SINDEN & SIKS-NG.',
          },
          corsOrigin
        );
        return;
      }

      const runnerScript =
        jobType === 'usulan_bansos'
          ? 'src/usulanBansosRunner.js'
          : jobType === 'bansos_kks'
            ? 'src/verifikasiSalurRunner.js'
            : 'src/runner.js';
      const runnerArgs = [runnerScript];
      if (mode === 'dry-run') runnerArgs.push('--dry-run');
      if (jobType === 'usulan_bansos') {
        if (nik) runnerArgs.push(`--nik=${nik}`);
        else if (usulanIds.length > 0) runnerArgs.push(`--usulan-ids=${usulanIds.join(',')}`);
        else if (usulanId) runnerArgs.push(`--usulan-id=${usulanId}`);
        else runnerArgs.push(`--limit=${limit}`);
        if (bulan) runnerArgs.push(`--bulan=${bulan}`);
        if (tahun) runnerArgs.push(`--tahun=${tahun}`);
      } else if (jobType === 'bansos_kks') {
        if (usulanIds.length > 0) runnerArgs.push(`--ids=${usulanIds.join(',')}`);
        else runnerArgs.push(`--limit=${limit}`);
        if (body.tahap) runnerArgs.push(`--tahap=${String(body.tahap).trim()}`);
        if (body.jenis) runnerArgs.push(`--jenis=${String(body.jenis).trim()}`);
        if (body.rw) runnerArgs.push(`--rw=${String(body.rw).trim()}`);
        if (body.rt) runnerArgs.push(`--rt=${String(body.rt).trim()}`);
        if (body.petugas) runnerArgs.push(`--petugas=${String(body.petugas).trim()}`);
        if (body.only_ready) runnerArgs.push('--only-ready');
        const reqSearchMode = String(body.search_mode || '').trim().toLowerCase();
        if (['hybrid', 'nik', 'table'].includes(reqSearchMode)) {
          runnerArgs.push(`--search-mode=${reqSearchMode}`);
        }
      } else {
        if (kk) runnerArgs.push(`--kk=${kk}`);
        else if (usulanIds.length > 0) runnerArgs.push(`--usulan-ids=${usulanIds.join(',')}`);
        else if (usulanId) runnerArgs.push(`--usulan-id=${usulanId}`);
        else runnerArgs.push(`--limit=${limit}`);
      }
      if (body.include_hold) runnerArgs.push('--include-hold');
      runnerArgs.push(`--sinden-url=${targetSindenUrl}`);

      const requestedTotal = usulanIds.length > 0 ? usulanIds.length : (kk || nik || usulanId ? 1 : limit);
      const startTargetLabel = nik
        ? ` NIK ${nik.slice(0, 6)}******${nik.slice(-4)}`
        : kk
          ? ` KK ${kk.slice(0, 6)}******${kk.slice(-4)}`
          : usulanIds.length > 0
            ? ` ${usulanIds.length} ${jobType === 'usulan_bansos' ? 'Usulan' : jobType === 'bansos_kks' ? 'KPM' : 'KK'} terpilih`
            : ` limit=${limit}`;

      state.busy = true;
      state.jobType = jobType;
      state.mode = mode;
      state.targetKk = nik || kk;
      state.usulanId = usulanIds.length === 1 ? usulanIds[0] : usulanId;
      state.startedAt = new Date().toISOString();
      state.finishedAt = '';
      state.exitCode = null;
      state.progress = createBridgeProgress(requestedTotal);
      const runnerLabel =
        jobType === 'usulan_bansos'
          ? 'usulanBansosRunner'
          : jobType === 'bansos_kks'
            ? 'verifikasiSalurRunner'
            : 'runner';
      state.logs = [`[AGENT] Memulai ${runnerLabel} (${mode}${startTargetLabel})...`];

      const child = spawn(process.execPath, runnerArgs, {
        cwd: BRIDGE_ROOT,
        shell: false,
        stdio: ['ignore', 'pipe', 'pipe'],
      });

      state.child = child;
      state.pid = child.pid;
      let completionGuardTimer = null;

      const clearCompletionGuard = () => {
        if (completionGuardTimer) {
          clearTimeout(completionGuardTimer);
          completionGuardTimer = null;
        }
      };

      const finishChildState = (code, errMsg = '') => {
        clearCompletionGuard();
        if (state.child !== child && !state.busy) return;
        state.busy = false;
        state.child = null;
        state.pid = null;
        state.exitCode = code;
        state.finishedAt = new Date().toISOString();
        if (errMsg) {
          pushLog(`[ERR] Gagal menjalankan/mengawasi runner: ${errMsg}`);
        } else {
          pushLog(`[AGENT] Runner selesai dengan kode keluar: ${code}`);
        }
      };

      child.stdout.on('data', (chunk) => {
        for (const ln of chunk.toString('utf8').split(/\r?\n/)) {
          if (ln.trim()) {
            pushLog(ln);
            console.log(ln);
            if (
              !completionGuardTimer &&
              (ln.includes('Seluruh antrean pada sesi ini selesai diproses.') ||
                ln.includes('Tidak ada antrean yang perlu diproses. Selesai.'))
            ) {
              completionGuardTimer = setTimeout(() => {
                if (state.child === child && state.busy) {
                  pushLog('[AGENT] Runner selesai memproses antrean; menutup sisa proses...');
                  child.kill('SIGTERM');
                }
              }, 3000);
            }
          }
        }
      });

      child.stderr.on('data', (chunk) => {
        for (const ln of chunk.toString('utf8').split(/\r?\n/)) {
          if (ln.trim()) {
            pushLog(`[ERR] ${ln}`);
            console.error(ln);
          }
        }
      });

      child.on('error', (err) => {
        finishChildState(1, err?.message || 'Child process error');
      });

      child.on('close', (code) => {
        finishChildState(code);
      });

      sendJson(res, 202, { ok: true, pid: child.pid, mode, jobType }, corsOrigin);
      return;
    }

    sendJson(res, 404, { ok: false, message: 'Endpoint tidak ditemukan.' }, corsOrigin);
  });

  server.listen(port, '127.0.0.1', () => {
    logInfo(`Local Bridge Agent aktif pada http://127.0.0.1:${port}`);
    logInfo(`Origin diizinkan: ${Array.from(allowedOrigins).join(', ')}`);
    logInfo(`TOKEN BRIDGE LOKAL (simpan di browser SINDEN Anda): ${token}`);
    logWarn('Jangan bagikan token ini dan biarkan jendela ini tetap terbuka saat memicu dari web SINDEN.');
  });

  server.on('error', (err) => {
    logError(`Gagal menjalankan Local Bridge Agent: ${err.message}`);
    process.exit(1);
  });
}

main();
