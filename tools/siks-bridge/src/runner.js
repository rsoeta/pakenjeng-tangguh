import { chromium } from 'playwright-core';
import { ensureRuntimeDirs, parseConfig, printHelp } from './config.js';
import { appendRunCsv, formatHumanError, logError, logInfo, logWarn, maskKkForConsole, saveScreenshot } from './logger.js';
import { decideDesilAction, formatMemberSyncSummary, parseSiksPeriode } from './mapper.js';
import { SindenClient } from './sindenClient.js';
import { SiksAlreadySubmittedError, SiksBlockedError, SiksNavigator } from './siksNavigator.js';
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
    let desilPeriode = '';

    try {
      photoSession = await sinden.downloadPhotosToTmp(item.usulan_id, item.foto_urls);
      siksNav.lastSiksPage = null;
      const navRes = await siksNav.searchAndOpenForm(item.no_kk);
      siksPage = navRes.siksPage;
      bpsPage = navRes.bpsPage;
      desilSiks = navRes.desilSiks;
      desilPeriode = navRes.desilPeriode || '';
      const isNewFamily = Boolean(navRes.isNewFamily);

      const fillRes = await filler.fillAllSteps(bpsPage, item, photoSession.files, {
        dryRun: config.dryRun,
        isNewFamily,
      });
      const memberSyncs = Array.isArray(fillRes?.memberSyncs) ? fillRes.memberSyncs : [];
      const syncSummaryLog = formatMemberSyncSummary(memberSyncs, { maskNik: true });

      if (config.dryRun) {
        const desilPlan = decideDesilAction(desilSiks, item.kategori_desil_sinden);
        if (syncSummaryLog) {
          logInfo(`[DRY-RUN] ${syncSummaryLog}`);
        }
        const dryNote = `Dry-run lolos hingga /ringkasan (${isNewFamily ? 'Usulan Keluarga Baru, ' : ''}rencana desil: ${desilPlan})${syncSummaryLog ? ` | ${syncSummaryLog}` : ''}`;
        appendRunCsv({
          usulan_id: item.usulan_id,
          no_kk: item.no_kk,
          kepala_keluarga: item.kepala_keluarga,
          mode: modeLabel,
          status: 'dry_run_ok',
          desil_sinden: item.kategori_desil_sinden ?? '',
          desil_siks: desilSiks ?? '',
          desil_action: desilPlan,
          note: dryNote,
          screenshot: fillRes.screenshot || '',
        });
        logInfo(`[DRY-RUN] Selesai aman untuk KK ${maskedKk}. Tab BPS dibiarkan terbuka untuk inspeksi.`);
        await siksNav.closeAfterSubmit(siksPage, bpsPage, {
          keepBpsOpen: idx === items.length - 1,
        });
        continue;
      }

      // Full mode sukses: tutup popup tab BPS & modal SIKS, lalu apply + sinkronisasi Desil di SINDEN
      await siksNav.closeAfterSubmit(siksPage, bpsPage);

      const completeRes = await sinden.completeUsulan(
        item.usulan_id,
        desilSiks,
        `${isNewFamily ? 'Auto-submit Usulan Keluarga Baru BPS' : 'Auto-submit BPS'} berhasil (${new Date().toISOString()})`,
        parseSiksPeriode(desilPeriode),
        memberSyncs
      );
      if (completeRes?.member_sync_summary) {
        logInfo(`Auto-Padan SINDEN KK ${maskedKk}: ${completeRes.member_sync_summary}`);
      }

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
      const resolvedSiksPage =
        siksPage && !siksPage.isClosed()
          ? siksPage
          : siksNav.lastSiksPage && !siksNav.lastSiksPage.isClosed()
            ? siksNav.lastSiksPage
            : null;

      if (err instanceof SiksAlreadySubmittedError) {
        desilSiks = err.desilSiks ?? desilSiks;
        desilPeriode = err.desilPeriode || desilPeriode;
        logWarn(
          `KK ${maskedKk} sudah dikerjakan di SIKS-NG (${err.code}). Menjalankan Terapkan Data & Update Desil di SINDEN (desil_siks=${desilSiks ?? 'tidak terbaca'})...`
        );

        if (config.dryRun) {
          const desilPlan = decideDesilAction(desilSiks, item.kategori_desil_sinden);
          appendRunCsv({
            usulan_id: item.usulan_id,
            no_kk: item.no_kk,
            kepala_keluarga: item.kepala_keluarga,
            mode: modeLabel,
            status: 'dry_run_already_submitted',
            desil_sinden: item.kategori_desil_sinden ?? '',
            desil_siks: desilSiks ?? '',
            desil_action: desilPlan,
            note: `${err.message} | rencana=${desilPlan}`,
            screenshot: '',
          });
          logInfo(`[DRY-RUN] Melewati Apply SINDEN untuk ${maskedKk}; pada mode penuh akan Apply & ${desilPlan}.`);
        } else {
          try {
            const completeRes = await sinden.completeUsulan(
              item.usulan_id,
              desilSiks,
              `Sudah dikerjakan pada periode aktif SIKS-NG (${err.code}) — Terapkan Data & Update Desil otomatis`,
              parseSiksPeriode(desilPeriode)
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
              note: completeRes?.note || err.message,
              screenshot: '',
            });

            logInfo(
              `Selesai KK ${maskedKk} (${err.code}): status=synced | desil_sinden=${item.kategori_desil_sinden ?? '-'} | desil_siks=${desilSiks ?? '-'} | action=${completeRes?.desil_action}`
            );
          } catch (completeErr) {
            logError(`Gagal menyelesaikan Apply/Desil untuk ${maskedKk} (${err.code}): ${completeErr.message}`);
            await sinden
              .updateStatus(
                item.usulan_id,
                'error',
                `${err.message} | Gagal Terapkan Data/Desil: ${completeErr.message}`,
                desilSiks
              )
              .catch(() => {});
          }
        }

        if (idx < items.length - 1) {
          await siksNav.closeAfterSubmit(resolvedSiksPage, bpsPage);
          await new Promise((r) => setTimeout(r, Math.min(1200, config.betweenKkDelayMs)));
        } else {
          await siksNav.closeAfterSubmit(resolvedSiksPage, bpsPage);
        }
        continue;
      }

      const isHold = err instanceof FailSafeError;
      const errStatus = isHold ? 'hold_manual' : 'error';
      const activePage = bpsPage && !bpsPage.isClosed() ? bpsPage : resolvedSiksPage;
      const shot = await saveScreenshot(activePage, `${errStatus}_${item.no_kk}`);
      const friendlyNote = formatHumanError(err.message);

      logWarn(`KK ${maskedKk} ditandai ${errStatus}: ${err.message}`);

      try {
        await sinden.updateStatus(item.usulan_id, errStatus, friendlyNote, desilSiks);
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
        note: friendlyNote,
        screenshot: shot,
      });

      if (err instanceof SiksBlockedError) {
        await sinden.bumpToBottomViaUi(item.usulan_id);
        await siksNav.closeAfterSubmit(resolvedSiksPage, bpsPage);
      } else {
        await siksNav.closeAfterSubmit(resolvedSiksPage, bpsPage);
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

main()
  .then(() => {
    setTimeout(() => process.exit(0), 150);
  })
  .catch((err) => {
    logError(`Fatal runner error: ${err.stack || err.message}`);
    setTimeout(() => process.exit(1), 150);
  });
