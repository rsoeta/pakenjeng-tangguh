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

export function logInfo(msg) {
  console.log(`[${new Date().toISOString()}] INFO  ${msg}`);
}

export function logWarn(msg) {
  console.warn(`[${new Date().toISOString()}] WARN  ${msg}`);
}

export function logError(msg) {
  console.error(`[${new Date().toISOString()}] ERROR ${msg}`);
}

export async function saveScreenshot(page, prefix = 'capture') {
  ensureRuntimeDirs();
  if (!page || page.isClosed()) return '';
  const safePrefix = String(prefix).replace(/[^a-zA-Z0-9_-]/g, '_').slice(0, 60);
  const fileName = `${formatStamp()}_${safePrefix}.png`;
  const fullPath = path.join(SCREENSHOTS_DIR, fileName);
  try {
    await page.screenshot({ path: fullPath, fullPage: true });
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
