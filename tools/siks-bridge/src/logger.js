import fs from 'node:fs';
import path from 'node:path';
import { LOGS_DIR, SCREENSHOTS_DIR, ensureRuntimeDirs } from './config.js';

function pad(n) {
  return String(n).padStart(2, '0');
}

function formatDateYmd(date = new Date()) {
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function formatStamp(date = new Date()) {
  return `${formatDateYmd(date)}_${pad(date.getHours())}${pad(date.getMinutes())}${pad(date.getSeconds())}`;
}

function csvEscape(val) {
  const s = val === null || val === undefined ? '' : String(val);
  if (/[",\r\n]/.test(s)) {
    return `"${s.replace(/"/g, '""')}"`;
  }
  return s;
}

export function maskKkForConsole(kk) {
  const s = String(kk || '').trim();
  if (s.length <= 8) return s || '-';
  return `${s.slice(0, 6)}******${s.slice(-4)}`;
}

/**
 * Menyederhanakan pesan error teknis Playwright agar mudah dipahami operator di web SINDEN.
 */
export function formatHumanError(rawMsg) {
  const raw = String(rawMsg || '').trim();
  if (!raw) return 'Terjadi kendala saat sinkronisasi ke SIKS-NG / BPS.';

  if (/page\.waitForURL|waiting for navigation/i.test(raw)) {
    return 'Halaman formulir BPS gagal berpindah atau terlalu lama dimuat (koneksi ke server Kemensos/BPS lambat). Silakan Reset ke Antre dan coba lagi.';
  }
  if (/waitForEvent.*page|waiting for event "page"/i.test(raw)) {
    return 'Tab formulir BPS tidak kunjung terbuka dari SIKS-NG. Pastikan sesi login SIKS-NG aktif lalu coba ulang.';
  }
  if (/locator\.waitFor.*Selanjutnya/is.test(raw)) {
    return 'Tombol "Selanjutnya" pada formulir BPS belum muncul karena masih ada kolom wajib yang belum lengkap.';
  }
  if (/Timeout\s+\d+ms\s+exceeded|waitForSelector|locator\.waitFor/i.test(raw)) {
    const waitingMatch = raw.match(/waiting for\s+([^\r\n]+)/i);
    const prefixLine = raw.split(/\r?\n/)[0].replace(/Timeout\s+\d+ms\s+exceeded\.?/i, '').trim();
    const rawHint = (waitingMatch ? waitingMatch[1] : prefixLine).replace(/\s+/g, ' ').trim();
    const cleanHint = rawHint.length > 80 ? `${rawHint.slice(0, 77)}...` : rawHint;
    return cleanHint
      ? `Server SIKS-NG atau BPS terlalu lama merespons (batas waktu habis: ${cleanHint}). Silakan Reset ke Antre dan coba beberapa saat lagi.`
      : 'Server SIKS-NG atau BPS terlalu lama merespons (batas waktu habis). Silakan Reset ke Antre dan coba beberapa saat lagi.';
  }
  if (/Target page, context or browser has been closed|Target closed|Execution context was destroyed/i.test(raw)) {
    return 'Tab atau jendela browser tertutup sebelum pengisian selesai. Jangan menutup tab saat proses berjalan.';
  }
  if (/Failed to fetch|NetworkError|ERR_NETWORK|ERR_INTERNET_DISCONNECTED|ERR_CONNECTION_/i.test(raw)) {
    return 'Koneksi ke server SINDEN terputus saat mengambil data atau foto (internet tidak stabil atau tab SINDEN sedang di-refresh). Pastikan koneksi stabil, lalu Reset ke Antre dan coba ulang.';
  }

  return raw.split(/\n=+\s*logs\s*=+/i)[0].trim() || raw;
}

export function logInfo(msg) {
  console.log(`[${new Date().toISOString()}] INFO  ${msg}`);
}

export function logWarn(msg) {
  console.warn(`[${new Date().toISOString()}] WARN  ${msg}`);
}

export function logError(msg) {
  console.error(`[${new Date().toISOString()}] ERROR ${msg}`);
}

export async function saveScreenshot(page, prefix = 'capture', { fullPage = true, timeout = 8000 } = {}) {
  ensureRuntimeDirs();
  if (!page || page.isClosed()) return '';
  const safePrefix = String(prefix).replace(/[^a-zA-Z0-9_-]/g, '_').slice(0, 60);
  const fileName = `${formatStamp()}_${safePrefix}.png`;
  const fullPath = path.join(SCREENSHOTS_DIR, fileName);
  try {
    await page.screenshot({ path: fullPath, fullPage, timeout });
    return fullPath;
  } catch {
    return '';
  }
}

export function appendRunCsv(record) {
  ensureRuntimeDirs();
  const csvPath = path.join(LOGS_DIR, `run-${formatDateYmd()}.csv`);
  const header = 'timestamp,usulan_id,no_kk,kepala_keluarga,mode,status,desil_sinden,desil_siks,desil_action,note,screenshot\n';

  if (!fs.existsSync(csvPath)) {
    fs.writeFileSync(csvPath, header, 'utf8');
  }

  const row = [
    new Date().toISOString(),
    record.usulan_id ?? '',
    record.no_kk ?? '',
    record.kepala_keluarga ?? '',
    record.mode ?? '',
    record.status ?? '',
    record.desil_sinden ?? '',
    record.desil_siks ?? '',
    record.desil_action ?? '',
    record.note ?? '',
    record.screenshot ?? '',
  ]
    .map(csvEscape)
    .join(',');

  fs.appendFileSync(csvPath, `${row}\n`, 'utf8');
  return csvPath;
}

export function appendUsulanBansosCsv(record) {
  ensureRuntimeDirs();
  const csvPath = path.join(LOGS_DIR, `usulan-bansos-${formatDateYmd()}.csv`);
  const header = 'timestamp,usulan_id,nik,no_kk,nama,program,mode,status,result_code,note,screenshot\n';

  if (!fs.existsSync(csvPath)) {
    fs.writeFileSync(csvPath, header, 'utf8');
  }

  const row = [
    new Date().toISOString(),
    record.usulan_id ?? '',
    record.nik ?? '',
    record.no_kk ?? '',
    record.nama ?? '',
    record.program ?? '',
    record.mode ?? '',
    record.status ?? '',
    record.result_code ?? '',
    record.note ?? '',
    record.screenshot ?? '',
  ]
    .map(csvEscape)
    .join(',');

  fs.appendFileSync(csvPath, `${row}\n`, 'utf8');
  return csvPath;
}

export function appendVerifikasiSalurCsv(record) {
  ensureRuntimeDirs();
  const csvPath = path.join(LOGS_DIR, `verifikasi-salur-${formatDateYmd()}.csv`);
  const header = 'timestamp,id,nik,nama,program,tahap_salur,mode,status,note,screenshot\n';

  if (!fs.existsSync(csvPath)) {
    fs.writeFileSync(csvPath, header, 'utf8');
  }

  const row = [
    new Date().toISOString(),
    record.id ?? '',
    record.nik ?? '',
    record.nama ?? '',
    record.program ?? '',
    record.tahap_salur ?? '',
    record.mode ?? '',
    record.status ?? '',
    record.note ?? '',
    record.screenshot ?? '',
  ]
    .map(csvEscape)
    .join(',');

  fs.appendFileSync(csvPath, `${row}\n`, 'utf8');
  return csvPath;
}
