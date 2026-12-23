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
import { matchVerifikasiSalurRow, verifyModalMatchesItem } from './mapper.js';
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
  await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000);

  const remainingMap = new Map();
  for (const item of items) {
    remainingMap.set(item.id, item);
  }

  // PASS 1: Tab Daftar Sudah Verifikasi (read-only, cepat, bebas modal & Kode: 222)
  logInfo('[Verifikasi Salur] Pass 1: Memindai tab Daftar Sudah Verifikasi...');
  const switchedPass1 = await filler.switchTab(siksPage, 'Daftar Sudah Verifikasi');
  if (!switchedPass1) {
    const diag = await filler.diagnoseEmptyTable(siksPage);
    logWarn(`[Verifikasi Salur] Tab Daftar Sudah Verifikasi tidak ditemukan/tersembunyi. Diagnostik DOM: ${JSON.stringify(diag)}`);
  } else {
    await filler.waitForTableRowsLoaded(siksPage, 12000);
    await filler.maximizeRowsPerPage(siksPage);
    let pageGuard = 0;
    const loggedNearMissPass1 = new Set();
    while (remainingMap.size > 0 && pageGuard < 200) {
      pageGuard++;
      await filler.resetTableVerticalScroll(siksPage);
      const seenKeysOnPage = new Set();
      let sampleLoggedOnPage = false;
      let firstRowLabel = '';
      let lastRowLabel = '';
      let pageSignature = '';
      let scrollGuard = 0;

      while (remainingMap.size > 0 && scrollGuard < 40) {
        scrollGuard++;
        const rows =
          scrollGuard === 1
            ? await filler.waitForTableRowsLoaded(siksPage, 12000)
            : await filler.extractTableRows(siksPage);
        if (rows.length === 0) {
          if (scrollGuard === 1) {
            logWarn(`[Verifikasi Salur] Pass 1 hal ${pageGuard}: 0 baris terbaca pada tabel Daftar Sudah Verifikasi.`);
            const diag = await filler.diagnoseEmptyTable(siksPage);
            logWarn(`[Verifikasi Salur] Diagnostik DOM Pass 1: ${JSON.stringify(diag)}`);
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
            `[Verifikasi Salur] Pass 1 hal ${pageGuard}: terbaca ${rows.length} baris terlihat. Sampel: ${s.nikPrefix12} | ${s.nama} | PKH=${s.pkhYa ? 'Ya' : 'Tidak'} SEMBAKO=${s.sembakoYa ? 'Ya' : 'Tidak'} | ${s.periode}`
          );
          sampleLoggedOnPage = true;
        }

        for (const row of rows) {
          const remainingItems = Array.from(remainingMap.values());
          const matched = matchVerifikasiSalurRow(row, remainingItems);
          if (!matched) {
            const samePrefix = remainingItems.filter(
              (it) => String(it?.nik || '').replace(/\D+/g, '').slice(0, 12) === row.nikPrefix12
            );
            for (const it of samePrefix) {
              const nmKey = `${it.id}|${row.nikPrefix12}|${row.pkhYa ? 'P' : ''}${row.sembakoYa ? 'S' : ''}|${row.periode}`;
              if (!loggedNearMissPass1.has(nmKey)) {
                loggedNearMissPass1.add(nmKey);
                logWarn(
                  `[Verifikasi Salur] Near-miss #${it.id} (${row.nikPrefix12} | ${it.nama}): SIKS-NG [PKH=${row.pkhYa ? 'Ya' : 'Tidak'}, SEMBAKO=${row.sembakoYa ? 'Ya' : 'Tidak'}, Periode="${row.periode}"] vs SINDEN [${(it.programs || []).join('+') || it.jenis_bansos} | ${it.tahap_salur || '-'}]`
                );
              }
            }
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
        logInfo(
          `[Verifikasi Salur] Pass 1 hal ${pageGuard} selesai: ${seenKeysOnPage.size} baris unik dipindai (${firstRowLabel} .. ${lastRowLabel}).`
        );
      }

      const { moved, captchaExpired } = await filler.goToNextTablePage(siksPage, pageSignature);
      if (captchaExpired) {
        logWarn(
          '[Verifikasi Salur] Tabel SIKS-NG tertutup di tengah pemindaian Pass 1 (kemungkinan Captcha kedaluwarsa). Menunggu operator isi ulang Captcha...'
        );
        await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000);
        await filler.switchTab(siksPage, 'Daftar Sudah Verifikasi');
        await filler.waitForTableRowsLoaded(siksPage, 12000);
        await filler.maximizeRowsPerPage(siksPage);
        continue;
      }
      if (!moved) break;
    }
  }

  // PASS 2: Tab Daftar Belum Verifikasi (hanya untuk sisa yang belum ketemu di Pass 1)
  if (remainingMap.size > 0) {
    logInfo(`[Verifikasi Salur] Pass 2: Memindai tab Daftar Belum Verifikasi (sisa ${remainingMap.size} data)...`);
    const switchedPass2 = await filler.switchTab(siksPage, 'Daftar Belum Verifikasi');
    if (!switchedPass2) {
      const diag = await filler.diagnoseEmptyTable(siksPage);
      logWarn(`[Verifikasi Salur] Tab Daftar Belum Verifikasi tidak ditemukan/tersembunyi. Diagnostik DOM: ${JSON.stringify(diag)}`);
    } else {
      await filler.waitForTableRowsLoaded(siksPage, 12000);
      await filler.maximizeRowsPerPage(siksPage);

      let guard2 = 0;
      const loggedNearMissPass2 = new Set();
      while (remainingMap.size > 0 && guard2 < 200) {
        guard2++;
        await filler.resetTableVerticalScroll(siksPage);
        const seenKeysPage2 = new Set();
        const skippedRowKeys = new Set();
        let sampleLoggedPage2 = false;
        let firstRowLabel2 = '';
        let lastRowLabel2 = '';
        let pageSignature2 = '';
        let handledInCurrentPage = false;
        let scrollGuard2 = 0;

        while (remainingMap.size > 0 && scrollGuard2 < 40) {
          scrollGuard2++;
          const rows =
            scrollGuard2 === 1
              ? await filler.waitForTableRowsLoaded(siksPage, 12000)
              : await filler.extractTableRows(siksPage);
          if (rows.length === 0) {
            if (scrollGuard2 === 1) {
              logWarn(`[Verifikasi Salur] Pass 2 hal ${guard2}: 0 baris terbaca pada tabel Daftar Belum Verifikasi.`);
              const diag = await filler.diagnoseEmptyTable(siksPage);
              logWarn(`[Verifikasi Salur] Diagnostik DOM Pass 2: ${JSON.stringify(diag)}`);
            }
            break;
          }

          if (!pageSignature2) {
            pageSignature2 = buildPageSignature(rows);
          }
          for (const r of rows) {
            const lbl = `${r.nikPrefix12} ${r.nama}`;
            if (!firstRowLabel2) firstRowLabel2 = lbl;
            lastRowLabel2 = lbl;
            seenKeysPage2.add(`${r.nikPrefix12}|${r.nama}|${r.pkhYa ? 'P' : ''}${r.sembakoYa ? 'S' : ''}|${r.periode}`);
          }
          if (!sampleLoggedPage2) {
            const s = rows[0];
            logInfo(
              `[Verifikasi Salur] Pass 2 hal ${guard2}: terbaca ${rows.length} baris terlihat. Sampel: ${s.nikPrefix12} | ${s.nama} | PKH=${s.pkhYa ? 'Ya' : 'Tidak'} SEMBAKO=${s.sembakoYa ? 'Ya' : 'Tidak'} | ${s.periode}`
            );
            sampleLoggedPage2 = true;
          }

          for (const row of rows) {
            const rowKey = `${row.nikPrefix12}|${row.nama}|${row.periode}`;
            if (skippedRowKeys.has(rowKey)) continue;
            const remainingItems = Array.from(remainingMap.values());
            const matched = matchVerifikasiSalurRow(row, remainingItems);
            if (!matched) {
              const samePrefix = remainingItems.filter(
                (it) => String(it?.nik || '').replace(/\D+/g, '').slice(0, 12) === row.nikPrefix12
              );
              for (const it of samePrefix) {
                const nmKey = `${it.id}|${row.nikPrefix12}|${row.pkhYa ? 'P' : ''}${row.sembakoYa ? 'S' : ''}|${row.periode}`;
                if (!loggedNearMissPass2.has(nmKey)) {
                  loggedNearMissPass2.add(nmKey);
                  logWarn(
                    `[Verifikasi Salur] Near-miss #${it.id} (${row.nikPrefix12} | ${it.nama}): SIKS-NG [PKH=${row.pkhYa ? 'Ya' : 'Tidak'}, SEMBAKO=${row.sembakoYa ? 'Ya' : 'Tidak'}, Periode="${row.periode}"] vs SINDEN [${(it.programs || []).join('+') || it.jenis_bansos} | ${it.tahap_salur || '-'}]`
                  );
                }
              }
              continue;
            }

            const { item, program } = matched;
            const maskedNik = maskKkForConsole(item.nik);
            logInfo(`--- Cocok [${program}] ID #${item.id} | NIK ${maskedNik} | ${item.nama} ---`);

            try {
              const res = await filler.verifyRowInModal(
                siksPage,
                row,
                item,
                program,
                verifyModalMatchesItem,
                { dryRun: config.dryRun }
              );

              if (res.outcome === 'captcha_expired') {
                logWarn('[Verifikasi Salur] Captcha kadaluarsa (Kode: 222). Menunggu operator isi ulang Captcha...');
                await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000);
                await filler.switchTab(siksPage, 'Daftar Belum Verifikasi');
                handledInCurrentPage = true;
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
                  await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000);
                  await filler.switchTab(siksPage, 'Daftar Belum Verifikasi');
                }
                handledInCurrentPage = true;
                break; // Re-scan halaman karena baris terverifikasi hilang dari tabel
              }

              if (res.outcome === 'mismatch') {
                skippedRowKeys.add(rowKey);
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

          if (handledInCurrentPage) {
            break;
          }

          const scrolled = await filler.scrollTableVerticallyStep(siksPage);
          if (!scrolled) break;
        }

        if (sampleLoggedPage2 && !handledInCurrentPage) {
          logInfo(
            `[Verifikasi Salur] Pass 2 hal ${guard2} selesai: ${seenKeysPage2.size} baris unik dipindai (${firstRowLabel2} .. ${lastRowLabel2}).`
          );
        }

        if (handledInCurrentPage) {
          continue;
        }

        const { moved, captchaExpired } = await filler.goToNextTablePage(siksPage, pageSignature2);
        if (captchaExpired) {
          logWarn(
            '[Verifikasi Salur] Tabel SIKS-NG tertutup di tengah pemindaian Pass 2 (kemungkinan Captcha kedaluwarsa). Menunggu operator isi ulang Captcha...'
          );
          await filler.waitForSearchTableReady(siksPage, config.captchaWaitMs || 300000);
          await filler.switchTab(siksPage, 'Daftar Belum Verifikasi');
          await filler.waitForTableRowsLoaded(siksPage, 12000);
          await filler.maximizeRowsPerPage(siksPage);
          continue;
        }
        if (!moved) break;
      }
    }
  }

  // PASS 3: Turunkan antrean (by updated_at) untuk sisa yang tidak ditemukan di kedua tab
  if (remainingMap.size > 0) {
    logInfo(`[Verifikasi Salur] Pass 3: ${remainingMap.size} data belum ditemukan di kedua tab SIKS-NG.`);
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
    }
  }

  logInfo('Seluruh antrean pada sesi ini selesai diproses.');
  process.exit(0);
}

main().catch((err) => {
  logError(`Fatal error Verifikasi Salur runner: ${err.message}`);
  process.exit(1);
});
