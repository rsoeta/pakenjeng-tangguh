import { chromium } from 'playwright-core';
import { ensureRuntimeDirs, parseConfig, printHelp } from './config.js';
import { appendRunCsv, logError, logInfo, logWarn, maskKkForConsole, saveScreenshot } from './logger.js';
import { decideDesilAction } from './mapper.js';
import { SindenClient } from './sindenClient.js';
import { SiksBlockedError, SiksNavigator } from './siksNavigator.js';
import { BpsFormFiller, FailSafeError } from './bpsFormFiller.js';

async function main() {
  const config = parseConfig();
  if (config.help) {
    printHelp();
    process.exit(0);
  }

  ensureRuntimeDirs();

  logInfo(`Menghubungkan ke browser CDP: ${config.cdpUrl}`);
  logInfo(`Mode: ${config.dryRun ? 'DRY-RUN (STOP di /ringkasan sebelum Kirim)' : 'AUTO-SUBMIT FULL + APPLY SINDEN'}`);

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
  const siksNav = new SiksNavigator(context, config);
  const filler = new BpsFormFiller(config);

  const queueRes = await sinden.fetchQueue();
  const items = queueRes?.items || [];
  logInfo(`Antrean SINDEN ditemukan: ${items.length} KK (periode aktif: ${queueRes?.periode?.label || '-'})`);

  if (items.length === 0) {
    logInfo('Tidak ada antrean yang perlu diproses. Selesai.');
    process.exit(0);
  }

  for (let idx = 0; idx < items.length; idx++) {
    const item = items[idx];
    const modeLabel = config.dryRun ? 'dry-run' : 'auto-submit';
    const maskedKk = maskKkForConsole(item.no_kk);
    logInfo(`--- [${idx + 1}/${items.length}] Usulan #${item.usulan_id} | KK ${maskedKk} | ${item.kepala_keluarga} ---`);

    let photoSession = null;
    let siksPage = null;
    let bpsPage = null;
    let desilSiks = null;

    try {
      photoSession = await sinden.downloadPhotosToTmp(item.usulan_id, item.foto_urls);
      const navRes = await siksNav.searchAndOpenForm(item.no_kk);
      siksPage = navRes.siksPage;
      bpsPage = navRes.bpsPage;
      desilSiks = navRes.desilSiks;

      const fillRes = await filler.fillAllSteps(bpsPage, item, photoSession.files, {
        dryRun: config.dryRun,
      });

      if (config.dryRun) {
        const desilPlan = decideDesilAction(desilSiks, item.kategori_desil_sinden);
        appendRunCsv({
          usulan_id: item.usulan_id,
          no_kk: item.no_kk,
          kepala_keluarga: item.kepala_keluarga,
          mode: modeLabel,
          status: 'dry_run_ok',
          desil_sinden: item.kategori_desil_sinden ?? '',
          desil_siks: desilSiks ?? '',
          desil_action: desilPlan,
          note: `Dry-run lolos hingga /ringkasan (rencana desil: ${desilPlan})`,
          screenshot: fillRes.screenshot || '',
        });
        logInfo(`[DRY-RUN] Selesai aman untuk KK ${maskedKk}. Tab BPS dibiarkan terbuka untuk inspeksi.`);
        continue;
      }

      // Full mode sukses: tutup popup tab BPS & modal SIKS, lalu apply + sinkronisasi Desil di SINDEN
      await siksNav.closeAfterSubmit(siksPage, bpsPage);

      const completeRes = await sinden.completeUsulan(
        item.usulan_id,
        desilSiks,
        `Auto-submit BPS berhasil (${new Date().toISOString()})`
      );

      appendRunCsv({
        usulan_id: item.usulan_id,
        no_kk: item.no_kk,
        kepala_keluarga: item.kepala_keluarga,
        mode: modeLabel,
        status: 'synced',
        desil_sinden: item.kategori_desil_sinden ?? '',
        desil_siks: desilSiks ?? '',
        desil_action: completeRes?.desil_action || '',
        note: completeRes?.note || 'Berhasil submit BPS & Terapkan Data SINDEN',
        screenshot: fillRes.screenshot || '',
      });

      logInfo(
        `Selesai KK ${maskedKk}: status=synced | desil_sinden=${item.kategori_desil_sinden ?? '-'} | desil_siks=${desilSiks ?? '-'} | action=${completeRes?.desil_action}`
      );
    } catch (err) {
      const isHold = err instanceof FailSafeError;
      const errStatus = isHold ? 'hold_manual' : 'error';
      const activePage = bpsPage && !bpsPage.isClosed() ? bpsPage : siksPage;
      const shot = await saveScreenshot(activePage, `${errStatus}_${item.no_kk}`);

      logWarn(`KK ${maskedKk} ditandai ${errStatus}: ${err.message}`);

      try {
        await sinden.updateStatus(item.usulan_id, errStatus, err.message, desilSiks);
      } catch (statusErr) {
        logError(`Gagal mencatat status ${errStatus} ke SINDEN: ${statusErr.message}`);
      }

      appendRunCsv({
        usulan_id: item.usulan_id,
        no_kk: item.no_kk,
        kepala_keluarga: item.kepala_keluarga,
        mode: modeLabel,
        status: errStatus,
        desil_sinden: item.kategori_desil_sinden ?? '',
        desil_siks: desilSiks ?? '',
        desil_action: '',
        note: err.message,
        screenshot: shot,
      });

      if (err instanceof SiksBlockedError) {
        await sinden.bumpToBottomViaUi(item.usulan_id);
        if (siksPage) await siksNav.dismissAnyOpenDialog(siksPage);
      } else if (!config.dryRun && items.length > 1) {
        await siksNav.closeAfterSubmit(siksPage, bpsPage);
      }
    } finally {
      if (photoSession) photoSession.cleanup();
    }

    if (idx < items.length - 1) {
      await new Promise((r) => setTimeout(r, config.betweenKkDelayMs));
    }
  }

  logInfo('Seluruh antrean pada sesi ini selesai diproses.');
}

main().catch((err) => {
  logError(`Fatal runner error: ${err.stack || err.message}`);
  process.exit(1);
});
