import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
export const BRIDGE_ROOT = path.resolve(__dirname, '..');
export const LOGS_DIR = path.join(BRIDGE_ROOT, 'logs');
export const SCREENSHOTS_DIR = path.join(BRIDGE_ROOT, 'screenshots');
export const TMP_DIR = path.join(BRIDGE_ROOT, 'tmp');

function loadDotEnv() {
  const envPath = path.join(BRIDGE_ROOT, '.env');
  const loaded = {};
  if (!fs.existsSync(envPath)) return loaded;

  const lines = fs.readFileSync(envPath, 'utf8').split(/\r?\n/);
  for (const rawLine of lines) {
    const line = rawLine.trim();
    if (!line || line.startsWith('#')) continue;
    const eqIdx = line.indexOf('=');
    if (eqIdx === -1) continue;
    const key = line.slice(0, eqIdx).trim();
    let val = line.slice(eqIdx + 1).trim();
    if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
      val = val.slice(1, -1);
    }
    loaded[key] = val;
  }
  return loaded;
}

export function ensureRuntimeDirs() {
  for (const dir of [LOGS_DIR, SCREENSHOTS_DIR, TMP_DIR]) {
    if (!fs.existsSync(dir)) {
      fs.mkdirSync(dir, { recursive: true });
    }
  }
}

export function printHelp() {
  console.log(`
SINDEN <-> SIKS-NG Local Automation Bridge

Penggunaan:
  node src/runner.js [opsi]

Opsi:
  --dry-run             Isi Step 1 s.d. /ringkasan lalu STOP sebelum modal Kirim (disarankan untuk uji awal)
  --kk=<16-digit>       Proses hanya 1 Nomor KK tertentu
  --usulan-id=<angka>   Proses hanya 1 usulan_id tertentu
  --usulan-ids=<daftar> Proses daftar usulan_id tertentu (dipisah koma, maks 200)
  --limit=<angka>       Batasi jumlah KK per sesi (default: 20, max: 200)
  --include-hold        Sertakan usulan berstatus hold_manual / error
  --fast                Gunakan jeda lebih singkat (mode cepat)
  --sinden-url=<url>    URL SINDEN (default: https://sinden.pasirlangu.desa.id)
  --siks-url=<url>      URL SIKS-NG (default: https://siks.kemensos.go.id/dtsen-list-pemutakhiran-bps-form)
  --cdp=<url>           Endpoint Chrome DevTools Protocol (default: http://127.0.0.1:9222)
  --help, -h            Tampilkan bantuan ini
`);
}

export function parseConfig(argv = process.argv.slice(2)) {
  const fileEnv = loadDotEnv();
  const getEnv = (key, fallback) => process.env[key] || fileEnv[key] || fallback;

  const cfg = {
    sindenUrl: getEnv('SINDEN_URL', 'https://sinden.pasirlangu.desa.id').replace(/\/+$/, ''),
    siksUrl: getEnv('SIKS_URL', 'https://siks.kemensos.go.id/dtsen-list-pemutakhiran-bps-form'),
    siksUsulanBansosUrl: getEnv('SIKS_USULAN_BANSOS_URL', 'https://siks.kemensos.go.id/usulan-bansos'),
    siksVerifikasiSalurUrl: getEnv(
      'SIKS_VERIFIKASI_SALUR_URL',
      'https://siks.kemensos.go.id/verifikasi-transaksi-sudah-salur-bansos'
    ),
    cdpUrl: getEnv('CDP_URL', 'http://127.0.0.1:9222'),
    actionDelayMs: Number(getEnv('ACTION_DELAY_MS', 850)) || 850,
    humanMinDelayMs: Number(getEnv('HUMAN_MIN_DELAY_MS', 650)) || 650,
    humanMaxDelayMs: Number(getEnv('HUMAN_MAX_DELAY_MS', 1350)) || 1350,
    betweenKkDelayMs: Number(getEnv('BETWEEN_KK_DELAY_MS', 3500)) || 3500,
    stepTimeoutMs: Number(getEnv('STEP_TIMEOUT_MS', 25000)) || 25000,
    captchaWaitMs: Number(getEnv('CAPTCHA_WAIT_MS', 300000)) || 300000,
    localAgentPort: Number(getEnv('LOCAL_AGENT_PORT', 47822)) || 47822,
    localAgentToken: getEnv('LOCAL_AGENT_TOKEN', ''),
    dryRun: false,
    fast: false,
    kk: '',
    nik: '',
    bulan: '',
    tahun: '',
    tahap: '',
    jenis: '',
    rw: '',
    rt: '',
    petugas: '',
    usulanId: 0,
    usulanIds: [],
    ids: [],
    limit: 20,
    includeHold: false,
    onlyReady: false,
    checkAlreadyVerified: false,
    searchMode: 'hybrid',
    help: false,
  };

  for (const arg of argv) {
    if (arg === '--help' || arg === '-h') {
      cfg.help = true;
    } else if (arg === '--dry-run') {
      cfg.dryRun = true;
    } else if (arg === '--fast') {
      cfg.fast = true;
      cfg.actionDelayMs = 350;
      cfg.humanMinDelayMs = 250;
      cfg.humanMaxDelayMs = 450;
      cfg.betweenKkDelayMs = 2000;
    } else if (arg === '--include-hold') {
      cfg.includeHold = true;
    } else if (arg === '--only-ready') {
      cfg.onlyReady = true;
    } else if (arg === '--check-already-verified') {
      cfg.checkAlreadyVerified = true;
    } else if (arg.startsWith('--search-mode=')) {
      const m = arg.slice(14).trim().toLowerCase();
      if (['hybrid', 'nik', 'table'].includes(m)) {
        cfg.searchMode = m;
      }
    } else if (arg.startsWith('--kk=')) {
      cfg.kk = arg.slice(5).replace(/\D+/g, '');
    } else if (arg.startsWith('--nik=')) {
      cfg.nik = arg.slice(6).replace(/\D+/g, '');
    } else if (arg.startsWith('--bulan=')) {
      cfg.bulan = arg.slice(8).replace(/\D+/g, '');
    } else if (arg.startsWith('--tahun=')) {
      cfg.tahun = arg.slice(8).replace(/\D+/g, '');
    } else if (arg.startsWith('--tahap=')) {
      cfg.tahap = arg.slice(8).trim();
    } else if (arg.startsWith('--jenis=')) {
      cfg.jenis = arg.slice(8).trim().toUpperCase();
    } else if (arg.startsWith('--rw=')) {
      cfg.rw = arg.slice(5).trim();
    } else if (arg.startsWith('--rt=')) {
      cfg.rt = arg.slice(5).trim();
    } else if (arg.startsWith('--petugas=')) {
      cfg.petugas = arg.slice(10).trim();
    } else if (arg.startsWith('--ids=')) {
      const seen = new Set();
      for (const part of arg.slice(6).split(',')) {
        const idNum = parseInt(part.trim(), 10);
        if (Number.isInteger(idNum) && idNum > 0 && !seen.has(idNum)) {
          seen.add(idNum);
          cfg.ids.push(idNum);
          if (cfg.ids.length >= 200) break;
        }
      }
    } else if (arg.startsWith('--captcha-wait-ms=')) {
      cfg.captchaWaitMs = Math.max(5000, Number(arg.slice(18)) || 300000);
    } else if (arg.startsWith('--usulan-id=')) {
      cfg.usulanId = Number(arg.slice(12)) || 0;
    } else if (arg.startsWith('--usulan-ids=')) {
      const seen = new Set();
      for (const part of arg.slice(13).split(',')) {
        const idNum = parseInt(part.trim(), 10);
        if (Number.isInteger(idNum) && idNum > 0 && !seen.has(idNum)) {
          seen.add(idNum);
          cfg.usulanIds.push(idNum);
          if (cfg.usulanIds.length >= 200) break;
        }
      }
    } else if (arg.startsWith('--limit=')) {
      cfg.limit = Math.max(1, Math.min(200, Number(arg.slice(8)) || 20));
    } else if (arg.startsWith('--sinden-url=')) {
      cfg.sindenUrl = arg.slice(13).replace(/\/+$/, '');
    } else if (arg.startsWith('--siks-usulan-bansos-url=')) {
      cfg.siksUsulanBansosUrl = arg.slice(25);
    } else if (arg.startsWith('--siks-verifikasi-salur-url=')) {
      cfg.siksVerifikasiSalurUrl = arg.slice(28);
    } else if (arg.startsWith('--siks-url=')) {
      cfg.siksUrl = arg.slice(11);
    } else if (arg.startsWith('--cdp=')) {
      cfg.cdpUrl = arg.slice(6);
    }
  }

  return cfg;
}
