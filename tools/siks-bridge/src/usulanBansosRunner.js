import { chromium } from 'playwright-core';
import { ensureRuntimeDirs, parseConfig, printHelp } from './config.js';
import {
  appendUsulanBansosCsv,
  formatHumanError,
  logError,
  logInfo,
  logWarn,
  maskKkForConsole,
  saveScreenshot,
} from './logger.js';
import { SindenClient } from './sindenClient.js';
import { UsulanBansosFiller, UsulanBansosHoldError } from './usulanBansosFiller.js';

function randomBetween(minMs, maxMs) {
  return Math.floor(Math.random() * (maxMs - minMs + 1)) + minMs;
}

async function main() {
  const config = parseConfig();
  if (config.help) {
    printHelp();
    process.exit(0);
  }

  ensureRuntimeDirs();

  logInfo(`[Usulan Bansos] Menghubungkan ke browser CDP: ${config.cdpUrl}`);
  logInfo(
    `Mode: ${config.dryRun ? 'DRY-RUN (STOP sebelum klik Usulkan akhir)' : 'AUTO-SUBMIT USULAN BANSOS + VERIFIKASI & WA SINDEN'}`
  );

  let browser;
  try {
    browser = await chromium.connectOverCDP(config.cdpUrl);
  } catch (err) {
    logError(`Gagal terhubung ke browser CDP (${config.cdpUrl}). Jalankan ".\\start-browser.ps1" terlebih dahulu.`);
    logError(err.message);
    process.exit(1);
  }

  const context = browser.contexts()[0];
  if (!context) {
    logError('Browser context tidak ditemukan pada CDP.');
    process.exit(1);
  }

  const sinden = new SindenClient(context, config);
  const filler = new UsulanBansosFiller(config);

  const queueRes = await sinden.fetchUsulanBansosQueue();
  const items = queueRes?.items || [];
  logInfo(
    `Antrean SINDEN ditemukan: ${items.length} Usulan Bansos (periode: ${queueRes?.periode?.label || '-'})`
  );

  if (items.length === 0) {
    logInfo('Tidak ada antrean yang perlu diproses. Selesai.');
    process.exit(0);
  }

  let siksPage = await filler.ensureUsulanBansosPage(context);

  for (let idx = 0; idx < items.length; idx++) {
    const item = items[idx];
    const modeLabel = config.dryRun ? 'dry-run' : 'auto-submit';
    const maskedNik = maskKkForConsole(item.nik);
    logInfo(`--- [${idx + 1}/${items.length}] Usulan #${item.usulan_id} | NIK ${maskedNik} | ${item.nama} (${item.siks_program_target}) ---`);

    try {
      if (!siksPage || siksPage.isClosed()) {
        siksPage = await filler.ensureUsulanBansosPage(context);
      }

      const res = await filler.processItem(siksPage, item, { dryRun: config.dryRun });

      if (res.outcome === 'dry_run_ok') {
        appendUsulanBansosCsv({
          usulan_id: item.usulan_id,
          nik: item.nik,
          no_kk: item.no_kk,
          nama: item.nama,
          program: item.siks_program_target,
          mode: modeLabel,
          status: 'dry_run_ok',
          result_code: res.code,
          note: res.note,
          screenshot: res.screenshot || '',
        });
        logInfo(`[DRY-RUN] Selesai aman untuk Usulan Bansos #${item.usulan_id} (${maskedNik}).`);
      } else if (res.outcome === 'synced') {
        const compRes = await sinden.completeUsulanBansos(item.usulan_id, res.note, res.code);
        appendUsulanBansosCsv({
          usulan_id: item.usulan_id,
          nik: item.nik,
          no_kk: item.no_kk,
          nama: item.nama,
          program: item.siks_program_target,
          mode: modeLabel,
          status: 'synced',
          result_code: res.code,
          note: res.note,
          screenshot: res.screenshot || '',
        });
        logInfo(
          `Selesai Usulan Bansos #${item.usulan_id} (${maskedNik}) status=synced | code=${res.code} | verified=true | wa=${compRes?.wa_notified ? 'sent' : 'skip'}`
        );
      } else if (res.outcome === 'rejected') {
        const rejRes = await sinden.rejectUsulanBansos(item.usulan_id, res.alasan || res.note, res.note, res.code);
        appendUsulanBansosCsv({
          usulan_id: item.usulan_id,
          nik: item.nik,
          no_kk: item.no_kk,
          nama: item.nama,
          program: item.siks_program_target,
          mode: modeLabel,
          status: 'rejected',
          result_code: res.code,
          note: res.note,
          screenshot: res.screenshot || '',
        });
        logWarn(
          `Selesai Usulan Bansos #${item.usulan_id} (${maskedNik}) status=rejected | code=${res.code} | ditolak=true | wa=${rejRes?.wa_notified ? 'sent' : 'skip'}`
        );
      } else {
        await sinden.updateUsulanBansosStatus(item.usulan_id, 'hold_manual', res.note).catch(() => {});
        appendUsulanBansosCsv({
          usulan_id: item.usulan_id,
          nik: item.nik,
          no_kk: item.no_kk,
          nama: item.nama,
          program: item.siks_program_target,
          mode: modeLabel,
          status: 'hold_manual',
          result_code: res.code,
          note: res.note,
          screenshot: res.screenshot || '',
        });
        logWarn(`Usulan #${item.usulan_id} (${maskedNik}) ditandai hold_manual: ${res.note}`);
      }
    } catch (err) {
      if (err instanceof UsulanBansosHoldError) {
        const shot =
          err.screenshot ||
          (await saveScreenshot(siksPage, `usulan_bansos_hold_${item.nik || item.usulan_id}`).catch(() => ''));
        await sinden.updateUsulanBansosStatus(item.usulan_id, 'hold_manual', err.message).catch(() => {});
        appendUsulanBansosCsv({
          usulan_id: item.usulan_id,
          nik: item.nik,
          no_kk: item.no_kk,
          nama: item.nama,
          program: item.siks_program_target,
          mode: modeLabel,
          status: 'hold_manual',
          result_code: 'HOLD_MANUAL',
          note: err.message,
          screenshot: shot,
        });
        logWarn(`Usulan #${item.usulan_id} (${maskedNik}) ditandai hold_manual: ${err.message}`);
      } else {
        const humanMsg = formatHumanError(err.message || String(err));
        const shot = await saveScreenshot(siksPage, `usulan_bansos_error_${item.nik || item.usulan_id}`).catch(() => '');
        await sinden.updateUsulanBansosStatus(item.usulan_id, 'error', humanMsg).catch(() => {});
        appendUsulanBansosCsv({
          usulan_id: item.usulan_id,
          nik: item.nik,
          no_kk: item.no_kk,
          nama: item.nama,
          program: item.siks_program_target,
          mode: modeLabel,
          status: 'error',
          result_code: 'ERROR',
          note: humanMsg,
          screenshot: shot,
        });
        logError(`Usulan #${item.usulan_id} (${maskedNik}) ditandai error: ${humanMsg}`);
      }
    }

    if (idx < items.length - 1) {
      const waitMs = randomBetween(
        Math.min(1800, config.betweenKkDelayMs),
        Math.max(2500, config.betweenKkDelayMs)
      );
      await new Promise((r) => setTimeout(r, waitMs));
    }
  }

  logInfo('Seluruh antrean pada sesi ini selesai diproses.');
  process.exit(0);
}

main().catch((err) => {
  logError(`Fatal error Usulan Bansos runner: ${err.message}`);
  process.exit(1);
});
