import { chromium } from 'playwright-core';
import { ensureRuntimeDirs, parseConfig, printHelp } from './config.js';
import {
  appendVerifikasiSalurCsv,
  formatHumanError,
  logError,
  logInfo,
  logWarn,
  maskKkForConsole,
} from './logger.js';
import { matchVerifikasiSalurRow, planHybridSearchBatches, verifyModalMatchesItem } from './mapper.js';
import { SindenClient } from './sindenClient.js';
import { buildPageSignature, VerifikasiSalurFiller } from './verifikasiSalurFiller.js';

async function main() {
  const config = parseConfig();
  if (config.help) {
    printHelp();
    process.exit(0);
  }

  ensureRuntimeDirs();
  const modeLabel = config.dryRun ? 'dry-run' : 'auto';

  logInfo(`[Verifikasi Salur] Menghubungkan ke browser CDP: ${config.cdpUrl}`);
  logInfo(
    `Mode: ${config.dryRun ? 'DRY-RUN (STOP sebelum klik Ya, lanjutkan)' : 'AUTO VERIFIKASI SIKS-NG + KUNCI DATA SINDEN'}`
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
  const filler = new VerifikasiSalurFiller(config);

  const queueRes = await sinden.fetchBansosKksQueue();
  const items = queueRes?.items || [];
  logInfo(`Antrean SINDEN ditemukan: ${items.length} Dokumentasi Bansos`);

  if (items.length === 0) {
    logInfo('Tidak ada antrean yang perlu diproses. Selesai.');
    process.exit(0);
  }

  const firstItem = items[0];
  logInfo(
    `[Verifikasi Salur] Sampel target SINDEN: ${String(firstItem.nik || '').slice(0, 12)} | ${firstItem.nama} | ${(firstItem.programs || []).join('+') || firstItem.jenis_bansos} | ${firstItem.tahap_salur || '-'}`
  );

  const progCounts = new Map();
  const tahapSet = new Set();
  for (const it of items) {
    const progs = Array.isArray(it.programs) && it.programs.length > 0
      ? it.programs.map((p) => String(p).toUpperCase())
      : [String(it.jenis_bansos || 'UNKNOWN').toUpperCase()];
    for (const p of progs) {
      progCounts.set(p, (progCounts.get(p) || 0) + 1);
    }
    if (it.tahap_salur) tahapSet.add(it.tahap_salur);
  }
  const progSummary = Array.from(progCounts.entries())
    .map(([k, v]) => `${k} (${v})`)
    .join(', ');
  const tahapSummary = Array.from(tahapSet).join(', ') || '-';
  logInfo(
    `[Verifikasi Salur] Target antrean SINDEN: ${progSummary} | Tahap: ${tahapSummary} — pastikan filter Bansos/Periode di SIKS-NG sesuai sebelum klik Cari.`
  );

  const siksPage = await filler.ensurePage(context);

  const remainingMap = new Map();
  for (const item of items) {
    remainingMap.set(item.id, item);
  }

  const isBatchDone = (batchTargetIds) => {
    if (!batchTargetIds) return remainingMap.size === 0;
    for (const id of batchTargetIds) {
      if (remainingMap.has(id)) return false;
    }
    return true;
  };

  const logNearMiss = (loggedSet, row, remainingItems) => {
    const samePrefix = remainingItems.filter(
      (it) => String(it?.nik || '').replace(/\D+/g, '').slice(0, 12) === row.nikPrefix12
    );
    for (const it of samePrefix) {
      const nmKey = `${it.id}|${row.nikPrefix12}|${row.nama}|${row.pkhYa ? 'P' : ''}${row.sembakoYa ? 'S' : ''}|${row.periode}`;
      if (!loggedSet.has(nmKey)) {
        loggedSet.add(nmKey);
        logWarn(
          `[Verifikasi Salur] Near-miss #${it.id} (${row.nikPrefix12} | ${it.nama}): SIKS-NG [Nama="${row.nama}", PKH=${row.pkhYa ? 'Ya' : 'Tidak'}, SEMBAKO=${row.sembakoYa ? 'Ya' : 'Tidak'}, Periode="${row.periode}"] vs SINDEN [${(it.programs || []).join('+') || it.jenis_bansos} | ${it.tahap_salur || '-'}]`
        );
      }
    }
  };

  async function scanAlreadyVerifiedTab(passLabel, { batchTargetIds = null, skipMaximize = false } = {}) {
    logInfo(`[Verifikasi Salur] ${passLabel}: Memindai tab Daftar Sudah Verifikasi...`);
    const switched = await filler.switchTab(siksPage, 'Daftar Sudah Verifikasi', {
      fastEmptyMs: skipMaximize ? 1400 : 0,
    });
    if (!switched) {
      const diag = await filler.diagnoseEmptyTable(siksPage);
      logWarn(`[Verifikasi Salur] Tab Daftar Sudah Verifikasi tidak ditemukan/tersembunyi. Diagnostik DOM: ${JSON.stringify(diag)}`);
      return;
    }

    const initialRows = await filler.waitForTableRowsLoaded(siksPage, 12000, {
      idleEmptyMs: skipMaximize ? 1200 : 2500,
    });
    if (initialRows.length === 0) {
      logWarn(`[Verifikasi Salur] ${passLabel} hal 1: 0 baris terbaca pada tabel Daftar Sudah Verifikasi.`);
      const diag = await filler.diagnoseEmptyTable(siksPage);
      logWarn(`[Verifikasi Salur] Diagnostik DOM ${passLabel}: ${JSON.stringify(diag)}`);
      return;
    }
    if (!skipMaximize) {
      await filler.maximizeRowsPerPage(siksPage);
    }
    let pageGuard = 0;
    let completedPagesOnTab = 0;
    const loggedNearMiss = new Set();

    while (!isBatchDone(batchTargetIds) && pageGuard < 200) {
      pageGuard++;
      await filler.resetTableVerticalScroll(siksPage);
      const seenKeysOnPage = new Set();
      let sampleLoggedOnPage = false;
      let firstRowLabel = '';
      let lastRowLabel = '';
      let pageSignature = '';
      let scrollGuard = 0;

      while (!isBatchDone(batchTargetIds) && scrollGuard < 40) {
        scrollGuard++;
        const rows =
          pageGuard === 1 && scrollGuard === 1 && skipMaximize
            ? initialRows
            : scrollGuard === 1
              ? await filler.waitForTableRowsLoaded(siksPage, 12000, {
                  idleEmptyMs: skipMaximize ? 1200 : 2500,
                })
              : await filler.extractTableRows(siksPage);
        if (rows.length === 0) {
          if (scrollGuard === 1) {
            logWarn(`[Verifikasi Salur] ${passLabel} hal ${pageGuard}: 0 baris terbaca pada tabel Daftar Sudah Verifikasi.`);
            const diag = await filler.diagnoseEmptyTable(siksPage);
            logWarn(`[Verifikasi Salur] Diagnostik DOM ${passLabel}: ${JSON.stringify(diag)}`);
          }
          break;
        }

        if (!pageSignature) {
          pageSignature = buildPageSignature(rows);
        }
        for (const r of rows) {
          const lbl = `${r.nikPrefix12} ${r.nama}`;
          if (!firstRowLabel) firstRowLabel = lbl;
          lastRowLabel = lbl;
          seenKeysOnPage.add(`${r.nikPrefix12}|${r.nama}|${r.pkhYa ? 'P' : ''}${r.sembakoYa ? 'S' : ''}|${r.periode}`);
        }
        if (!sampleLoggedOnPage) {
          const s = rows[0];
          logInfo(
            `[Verifikasi Salur] ${passLabel} hal ${pageGuard}: terbaca ${rows.length} baris terlihat. Sampel: ${s.nikPrefix12} | ${s.nama} | PKH=${s.pkhYa ? 'Ya' : 'Tidak'} SEMBAKO=${s.sembakoYa ? 'Ya' : 'Tidak'} | ${s.periode}`
          );
          sampleLoggedOnPage = true;
        }

        for (const row of rows) {
          const remainingItems = Array.from(remainingMap.values());
          const matched = matchVerifikasiSalurRow(row, remainingItems);
          if (!matched) {
            logNearMiss(loggedNearMiss, row, remainingItems);
            continue;
          }

          const { item, program } = matched;
          const maskedNik = maskKkForConsole(item.nik);
          const note = `Sudah terverifikasi di SIKS-NG (Tab Daftar Sudah Verifikasi - ${program}) — Otomatis dikunci.`;
          if (config.dryRun) {
            appendVerifikasiSalurCsv({
              id: item.id,
              nik: item.nik,
              nama: item.nama,
              program,
              tahap_salur: item.tahap_salur,
              mode: modeLabel,
              status: 'dry_run_already_verified',
              note,
              screenshot: '',
            });
            logInfo(`[DRY-RUN] Selesai aman untuk Verifikasi Salur #${item.id} (${maskedNik}) [sudah ada di Daftar Sudah Verifikasi].`);
          } else {
            await sinden.completeBansosKks(item.id, note, 'already_verified');
            appendVerifikasiSalurCsv({
              id: item.id,
              nik: item.nik,
              nama: item.nama,
              program,
              tahap_salur: item.tahap_salur,
              mode: modeLabel,
              status: 'synced',
              note,
              screenshot: '',
            });
            logInfo(`Selesai Verifikasi Salur #${item.id} (${maskedNik}) status=synced | source=already_verified | locked=true`);
          }
          remainingMap.delete(item.id);
        }

        const scrolled = await filler.scrollTableVerticallyStep(siksPage);
        if (!scrolled) break;
      }

      if (sampleLoggedOnPage) {
        completedPagesOnTab += 1;
        logInfo(
          `[Verifikasi Salur] ${passLabel} hal ${pageGuard} selesai: ${seenKeysOnPage.size} baris unik dipindai (${firstRowLabel} .. ${lastRowLabel}).`
        );
      }

      const { moved, captchaExpired } = await filler.goToNextTablePage(siksPage, pageSignature);
      if (captchaExpired) {
        logWarn(
          `[Verifikasi Salur] Tabel SIKS-NG tertutup di tengah pemindaian ${passLabel} (kemungkinan Captcha kedaluwarsa). Menunggu operator isi ulang Captcha...`
        );
        await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000);
        await filler.switchTab(siksPage, 'Daftar Sudah Verifikasi');
        await filler.waitForTableRowsLoaded(siksPage, 12000);
        await filler.maximizeRowsPerPage(siksPage);
        if (completedPagesOnTab > 0) {
          const ff = await filler.fastForwardPages(siksPage, completedPagesOnTab);
          if (ff.captchaExpired) {
            logWarn('[Verifikasi Salur] Captcha kembali kedaluwarsa saat melompati halaman. Menunggu ulang...');
            await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000);
            await filler.switchTab(siksPage, 'Daftar Sudah Verifikasi');
            await filler.waitForTableRowsLoaded(siksPage, 12000);
            await filler.maximizeRowsPerPage(siksPage);
            continue;
          }
          if (!ff.ok) break;
        }
        continue;
      }
      if (!moved) break;
    }
  }

  async function scanPendingVerificationTab(passLabel, { batchTargetIds = null, skipMaximize = false } = {}) {
    logInfo(`[Verifikasi Salur] ${passLabel}: Memindai tab Daftar Belum Verifikasi (sisa ${remainingMap.size} data)...`);
    const switched = await filler.switchTab(siksPage, 'Daftar Belum Verifikasi', {
      fastEmptyMs: skipMaximize ? 1400 : 0,
    });
    if (!switched) {
      const diag = await filler.diagnoseEmptyTable(siksPage);
      logWarn(`[Verifikasi Salur] Tab Daftar Belum Verifikasi tidak ditemukan/tersembunyi. Diagnostik DOM: ${JSON.stringify(diag)}`);
      return;
    }

    const initialRows = await filler.waitForTableRowsLoaded(siksPage, 12000, {
      idleEmptyMs: skipMaximize ? 1200 : 2500,
    });
    if (initialRows.length === 0) {
      logWarn(`[Verifikasi Salur] ${passLabel} hal 1: 0 baris terbaca pada tabel Daftar Belum Verifikasi.`);
      const diag = await filler.diagnoseEmptyTable(siksPage);
      logWarn(`[Verifikasi Salur] Diagnostik DOM ${passLabel}: ${JSON.stringify(diag)}`);
      return;
    }
    if (!skipMaximize) {
      await filler.maximizeRowsPerPage(siksPage);
    }

    let pageGuard = 0;
    let completedPagesOnTab = 0;
    const loggedNearMiss = new Set();

    const resumePendingAfterCaptcha = async () => {
      await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000);
      await filler.switchTab(siksPage, 'Daftar Belum Verifikasi', {
        fastEmptyMs: skipMaximize ? 1400 : 0,
      });
      await filler.waitForTableRowsLoaded(siksPage, 12000, {
        idleEmptyMs: skipMaximize ? 1200 : 2500,
      });
      if (!skipMaximize) {
        await filler.maximizeRowsPerPage(siksPage);
      }
      if (completedPagesOnTab > 0) {
        return await filler.fastForwardPages(siksPage, completedPagesOnTab);
      }
      return { ok: true, captchaExpired: false };
    };

    while (!isBatchDone(batchTargetIds) && pageGuard < 200) {
      pageGuard++;
      await filler.resetTableVerticalScroll(siksPage);
      const seenKeysOnPage = new Set();
      const skippedRowKeys = new Set();
      let sampleLoggedOnPage = false;
      let firstRowLabel = '';
      let lastRowLabel = '';
      let pageSignature = '';
      let needsFullPageRestart = false;
      let scrollGuard = 0;

      while (!isBatchDone(batchTargetIds) && scrollGuard < 40) {
        scrollGuard++;
        let viewportGuard = 0;

        // Loop in-place pada posisi scroll saat ini agar setelah 1 KPM terverifikasi
        // (dan barisnya hilang dari tabel) kita langsung lanjut ke baris berikutnya
        // tanpa reset scroll ke atas.
        while (!isBatchDone(batchTargetIds) && viewportGuard < 30) {
          viewportGuard++;
          const rows =
            pageGuard === 1 && scrollGuard === 1 && viewportGuard === 1 && skipMaximize
              ? initialRows
              : scrollGuard === 1 && viewportGuard === 1
                ? await filler.waitForTableRowsLoaded(siksPage, 12000, {
                    idleEmptyMs: skipMaximize ? 1200 : 2500,
                  })
                : await filler.extractTableRows(siksPage);

          if (rows.length === 0) {
            if (scrollGuard === 1 && viewportGuard === 1) {
              logWarn(`[Verifikasi Salur] ${passLabel} hal ${pageGuard}: 0 baris terbaca pada tabel Daftar Belum Verifikasi.`);
              const diag = await filler.diagnoseEmptyTable(siksPage);
              logWarn(`[Verifikasi Salur] Diagnostik DOM ${passLabel}: ${JSON.stringify(diag)}`);
            }
            break;
          }

          if (!pageSignature) {
            pageSignature = buildPageSignature(rows);
          }
          for (const r of rows) {
            const lbl = `${r.nikPrefix12} ${r.nama}`;
            if (!firstRowLabel) firstRowLabel = lbl;
            lastRowLabel = lbl;
            seenKeysOnPage.add(`${r.nikPrefix12}|${r.nama}|${r.pkhYa ? 'P' : ''}${r.sembakoYa ? 'S' : ''}|${r.periode}`);
          }
          if (!sampleLoggedOnPage) {
            const s = rows[0];
            logInfo(
              `[Verifikasi Salur] ${passLabel} hal ${pageGuard}: terbaca ${rows.length} baris terlihat. Sampel: ${s.nikPrefix12} | ${s.nama} | PKH=${s.pkhYa ? 'Ya' : 'Tidak'} SEMBAKO=${s.sembakoYa ? 'Ya' : 'Tidak'} | ${s.periode}`
            );
            sampleLoggedOnPage = true;
          }

          const remainingItems = Array.from(remainingMap.values());
          let targetRow = null;
          let targetRowKey = '';
          let targetMatched = null;

          for (const row of rows) {
            const rowKey = `${row.nikPrefix12}|${row.nama}|${row.periode}`;
            if (skippedRowKeys.has(rowKey)) continue;
            const matched = matchVerifikasiSalurRow(row, remainingItems);
            if (!matched) {
              logNearMiss(loggedNearMiss, row, remainingItems);
              continue;
            }
            targetRow = row;
            targetRowKey = rowKey;
            targetMatched = matched;
            break;
          }

          if (!targetRow || !targetMatched) {
            break; // Tidak ada lagi baris cocok di posisi scroll ini -> lanjut scroll bawah
          }

          const { item, program } = targetMatched;
          const maskedNik = maskKkForConsole(item.nik);
          logInfo(`--- Cocok [${program}] ID #${item.id} | NIK ${maskedNik} | ${item.nama} ---`);

          try {
            const res = await filler.verifyRowInModal(
              siksPage,
              targetRow,
              item,
              program,
              verifyModalMatchesItem,
              { dryRun: config.dryRun }
            );

            if (res.outcome === 'captcha_expired') {
              logWarn('[Verifikasi Salur] Captcha kedaluwarsa (tabel tertutup). Menunggu operator isi ulang Captcha...');
              const ff = await resumePendingAfterCaptcha();
              if (!ff.ok && !ff.captchaExpired) {
                remainingMap.clear();
              }
              needsFullPageRestart = true;
              break;
            }

            if (res.outcome === 'dry_run_ok') {
              appendVerifikasiSalurCsv({
                id: item.id,
                nik: item.nik,
                nama: item.nama,
                program,
                tahap_salur: item.tahap_salur,
                mode: modeLabel,
                status: 'dry_run_ok',
                note: res.note,
                screenshot: res.screenshot || '',
              });
              remainingMap.delete(item.id);
              logInfo(`[DRY-RUN] Selesai aman untuk Verifikasi Salur #${item.id} (${maskedNik}).`);
              continue;
            }

            if (res.outcome === 'synced') {
              await sinden.completeBansosKks(item.id, res.note, 'verified_form');
              appendVerifikasiSalurCsv({
                id: item.id,
                nik: item.nik,
                nama: item.nama,
                program,
                tahap_salur: item.tahap_salur,
                mode: modeLabel,
                status: 'synced',
                note: res.note,
                screenshot: res.screenshot || '',
              });
              remainingMap.delete(item.id);
              logInfo(`Selesai Verifikasi Salur #${item.id} (${maskedNik}) status=synced | locked=true`);

              if (res.needCaptchaReload) {
                logWarn('[Verifikasi Salur] Tabel hasil tertutup setelah verifikasi. Menunggu operator isi ulang Captcha...');
                await resumePendingAfterCaptcha();
                needsFullPageRestart = true;
                break;
              }
              continue; // Tetap di posisi scroll saat ini!
            }

            if (res.outcome === 'mismatch') {
              skippedRowKeys.add(targetRowKey);
              logWarn(`Lewati #${item.id} (${maskedNik}): ${res.note}`);
              continue;
            }

            // hold_manual / error
            const noteMsg = res.note || 'Gagal memproses modal Verifikasi Data.';
            if (!config.dryRun) {
              await sinden.updateBansosKksStatus(item.id, 'hold_manual', noteMsg).catch(() => {});
            }
            appendVerifikasiSalurCsv({
              id: item.id,
              nik: item.nik,
              nama: item.nama,
              program,
              tahap_salur: item.tahap_salur,
              mode: modeLabel,
              status: 'hold_manual',
              note: noteMsg,
              screenshot: res.screenshot || '',
            });
            remainingMap.delete(item.id);
            logWarn(`Verifikasi Salur #${item.id} (${maskedNik}) ditandai hold_manual: ${noteMsg}`);
          } catch (err) {
            const humanMsg = formatHumanError(err.message || String(err));
            if (!config.dryRun) {
              await sinden.updateBansosKksStatus(item.id, 'error', humanMsg).catch(() => {});
            }
            appendVerifikasiSalurCsv({
              id: item.id,
              nik: item.nik,
              nama: item.nama,
              program,
              tahap_salur: item.tahap_salur,
              mode: modeLabel,
              status: 'error',
              note: humanMsg,
              screenshot: '',
            });
            remainingMap.delete(item.id);
            logError(`Verifikasi Salur #${item.id} (${maskedNik}) ditandai error: ${humanMsg}`);
          }
        }

        if (needsFullPageRestart) {
          break;
        }

        const scrolled = await filler.scrollTableVerticallyStep(siksPage);
        if (!scrolled) break;
      }

      if (sampleLoggedOnPage && !needsFullPageRestart) {
        completedPagesOnTab += 1;
        logInfo(
          `[Verifikasi Salur] ${passLabel} hal ${pageGuard} selesai: ${seenKeysOnPage.size} baris unik dipindai (${firstRowLabel} .. ${lastRowLabel}).`
        );
      }

      if (needsFullPageRestart) {
        continue;
      }

      const { moved, captchaExpired } = await filler.goToNextTablePage(siksPage, pageSignature);
      if (captchaExpired) {
        logWarn(
          `[Verifikasi Salur] Tabel SIKS-NG tertutup di tengah pemindaian ${passLabel} (kemungkinan Captcha kedaluwarsa). Menunggu operator isi ulang Captcha...`
        );
        const ff = await resumePendingAfterCaptcha();
        if (!ff.ok && !ff.captchaExpired) break;
        continue;
      }
      if (!moved) break;
    }
  }

  // Selalu mulai dari tab Daftar Belum Verifikasi (tab default aktif SIKS-NG).
  // Pass 2 (Daftar Sudah Verifikasi) dilewati secara default agar waktu Captcha
  // tidak habis berpindah tab — rekonsiliasi Sudah Verifikasi cukup lewat Impor CSV.
  if (config.searchMode === 'table') {
    await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000);
    await scanPendingVerificationTab('Pass 1');
    if (config.checkAlreadyVerified && remainingMap.size > 0) {
      await scanAlreadyVerifiedTab('Pass 2');
    }
  } else {
    const batches = planHybridSearchBatches(items, { searchMode: config.searchMode });
    const nameCount = batches.filter((b) => b.kind === 'name_token').length;
    const nikCount = batches.filter((b) => b.kind === 'nik').length;
    logInfo(
      `[Verifikasi Salur] Rencana pencarian (mode=${config.searchMode}): ${nameCount} batch Nama (2 huruf) + ${nikCount} batch NIK untuk ${items.length} KPM.`
    );

    for (let i = 0; i < batches.length; i++) {
      const batch = batches[i];
      const batchTargetIds = new Set(
        batch.items.map((it) => it.id).filter((id) => remainingMap.has(id))
      );
      if (batchTargetIds.size === 0) continue;

      const batchTag = `Batch [${i + 1}/${batches.length}]`;
      const isNikBatch = batch.kind === 'nik';
      const targetDesc = isNikBatch
        ? `NIK ${maskKkForConsole(batch.query)} (${batch.items[0]?.nama || '-'})`
        : `Nama="${batch.query}" (${batchTargetIds.size} KPM)`;

      logInfo(
        `[Verifikasi Salur] ${batchTag} Menyiapkan filter: ${targetDesc} | Bansos=${batch.program || '-'} | Tahap=${batch.tahap || '-'}`
      );

      const prep = await filler.prepareSearchForm(siksPage, {
        nama: batch.kind === 'name_token' ? batch.query : '',
        nik: isNikBatch ? batch.query : '',
        program: batch.program,
        tahap: batch.tahap,
      });

      const promptMsg = `[Verifikasi Salur] Menunggu operator ${batchTag} (${targetDesc} | ${batch.program || '-'}): silakan isi Captcha & klik Cari di browser Edge!`;
      await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000, promptMsg, {
        expectFreshSearch: !prep?.tabsCleared,
        prevSignature: prep?.prevSignature || '',
        expectedNikPrefix12: isNikBatch ? String(batch.query || '').slice(0, 12) : '',
      });

      const scanOpts = { batchTargetIds, skipMaximize: isNikBatch };
      await scanPendingVerificationTab(`${batchTag} Pass 1`, scanOpts);
      if ((isNikBatch || config.checkAlreadyVerified) && !isBatchDone(batchTargetIds)) {
        await scanAlreadyVerifiedTab(`${batchTag} Pass 2`, scanOpts);
      }

      // Immediate defer untuk batch NIK yang tidak ditemukan di kedua tab agar antrean
      // SINDEN langsung turun seketika & aman bila operator menekan Hentikan di tengah jalan.
      if (isNikBatch && !isBatchDone(batchTargetIds)) {
        for (const id of batchTargetIds) {
          if (!remainingMap.has(id)) continue;
          const item = remainingMap.get(id);
          const maskedNik = maskKkForConsole(item.nik);
          if (config.dryRun) {
            logWarn(`[DRY-RUN] Data #${item.id} (${maskedNik} | ${item.nama}) belum ditemukan di kedua tab SIKS-NG.`);
          } else {
            const note = 'Belum ditemukan di Daftar Belum/Sudah Verifikasi SIKS-NG — diturunkan ke urutan bawah.';
            await sinden.deferBansosKks(item.id, note).catch(() => {});
            appendVerifikasiSalurCsv({
              id: item.id,
              nik: item.nik,
              nama: item.nama,
              program: item.jenis_bansos,
              tahap_salur: item.tahap_salur,
              mode: modeLabel,
              status: 'deferred',
              note,
              screenshot: '',
            });
            logWarn(`Data #${item.id} (${maskedNik} | ${item.nama}) diturunkan ke urutan bawah (by updated_at).`);
          }
          remainingMap.delete(id);
        }
      }
    }
  }

  // PASS 3: Turunkan antrean (by updated_at) untuk sisa yang tidak ditemukan
  if (remainingMap.size > 0) {
    const checkedBothTabs = Boolean(config.checkAlreadyVerified || config.searchMode === 'nik');
    const scopeLabel = checkedBothTabs
      ? 'kedua tab SIKS-NG'
      : 'Daftar Belum Verifikasi SIKS-NG';
    logInfo(`[Verifikasi Salur] Pass 3: ${remainingMap.size} data belum ditemukan di ${scopeLabel}.`);
    if (config.dryRun) {
      const remainingItems = Array.from(remainingMap.values());
      const preview = remainingItems.slice(0, 10);
      for (const item of preview) {
        const maskedNik = maskKkForConsole(item.nik);
        logWarn(`[DRY-RUN] Data #${item.id} (${maskedNik} | ${item.nama}) belum terlihat di tabel SIKS-NG saat ini.`);
      }
      if (remainingItems.length > 10) {
        logWarn(
          `[DRY-RUN] ... dan ${remainingItems.length - 10} data lainnya belum terlihat di tabel SIKS-NG saat ini.`
        );
      }
    } else {
      for (const item of remainingMap.values()) {
        const maskedNik = maskKkForConsole(item.nik);
        const note = checkedBothTabs
          ? 'Belum ditemukan di Daftar Belum/Sudah Verifikasi SIKS-NG — diturunkan ke urutan bawah.'
          : 'Belum ditemukan di Daftar Belum Verifikasi SIKS-NG — diturunkan ke urutan bawah.';
        await sinden.deferBansosKks(item.id, note).catch(() => {});
        appendVerifikasiSalurCsv({
          id: item.id,
          nik: item.nik,
          nama: item.nama,
          program: item.jenis_bansos,
          tahap_salur: item.tahap_salur,
          mode: modeLabel,
          status: 'deferred',
          note,
          screenshot: '',
        });
        logWarn(`Data #${item.id} (${maskedNik} | ${item.nama}) diturunkan ke urutan bawah (by updated_at).`);
      }
    }
  }

  logInfo('Seluruh antrean pada sesi ini selesai diproses.');
  process.exit(0);
}

main().catch((err) => {
  logError(`Fatal error Verifikasi Salur runner: ${err.message}`);
  process.exit(1);
});
