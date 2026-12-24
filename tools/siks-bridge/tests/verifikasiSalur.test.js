import test from 'node:test';
import assert from 'node:assert/strict';
import { parseConfig } from '../src/config.js';
import {
  applyLogLineToProgress,
  createBridgeProgress,
  matchVerifikasiSalurRow,
  parseSiksPeriodeToTahap,
  planHybridSearchBatches,
  tahapToSiksPeriodeHints,
  verifyModalMatchesItem,
} from '../src/mapper.js';
import {
  buildPageSignature,
  selectVerifikasiSalurPage,
  VerifikasiSalurFiller,
} from '../src/verifikasiSalurFiller.js';

function createMockVerifikasiPage({
  modalText = 'Verifikasi Transaksi Salur Bansos APIP SUPRIATNA | 3205331310780003 PROGRAM SEMBAKO Perlu Verifikasi Apakah PM sudah transaksi? Ya Tidak Batal Simpan Verifikasi',
  responseSequence = [
    'check_circle Berhasil Berhasil Melakukan Verifikasi Data 23/12/2026, 11.00 WIB Tutup',
    'report_problem Peringatan Silahkan muat ulang captcha Kode: 222 23/12/2026, 11.01 WIB Tutup',
  ],
  tabsRemainVisibleAfterClose = true,
} = {}) {
  let modalOpen = false;
  let confirmOpen = false;
  let yaChecked = false;
  let activeResponses = [];
  const events = [];

  const makeBtn = (label, scope = 'page') => {
    const isVis = () => {
      if (label === 'Batal') return modalOpen;
      if (label === 'Simpan Verifikasi') return modalOpen;
      if (label === 'Ya, lanjutkan') return confirmOpen;
      if (label === 'Tutup') return activeResponses.length > 0;
      if (label === 'Daftar Belum Verifikasi' || label === 'Daftar Sudah Verifikasi') {
        return tabsRemainVisibleAfterClose;
      }
      return false;
    };
    const isDis = () => label === 'Simpan Verifikasi' && !yaChecked;
    const obj = {
      isVisible: async () => isVis(),
      isDisabled: async () => isDis(),
      scrollIntoViewIfNeeded: async () => {},
      click: async () => {
        events.push(`btn:${scope}:${label}`);
        if (label === 'Verifikasi Data') {
          modalOpen = true;
        } else if (label === 'Batal') {
          modalOpen = false;
        } else if (label === 'Simpan Verifikasi') {
          confirmOpen = true;
        } else if (label === 'Ya, lanjutkan') {
          confirmOpen = false;
          modalOpen = false;
          activeResponses = [...responseSequence];
        } else if (label === 'Tutup') {
          if (activeResponses.length > 0) activeResponses.shift();
        }
      },
      first: () => obj,
      last: () => obj,
    };
    return obj;
  };

  const makeDialogs = (filterRe = null) => {
    const list = [];
    if (modalOpen) list.push({ kind: 'main', text: modalText });
    if (confirmOpen) list.push({ kind: 'confirm', text: 'info Konfirmasi Apakah anda yakin ingin melanjutkan? Kembali Ya, lanjutkan' });
    for (const r of activeResponses) {
      list.push({ kind: 'resp', text: r });
    }
    const matches = filterRe ? list.filter((d) => filterRe.test(d.text)) : list;

    const wrapNode = (d) => ({
      isVisible: async () => Boolean(d),
      waitFor: async ({ state } = {}) => {
        if (state === 'visible' && !d) throw new Error('dialog not visible');
      },
      innerText: async () => (d ? d.text : ''),
      locator: (sel, opts) => {
        if (sel === 'input[type="radio"][value="1"]') {
          const r = {
            count: async () => (modalOpen ? 1 : 0),
            check: async () => {
              yaChecked = true;
              events.push('radio:Ya');
            },
            click: async () => {
              yaChecked = true;
              events.push('radio:Ya');
            },
            first: () => r,
          };
          return r;
        }
        const bm = sel.match(/button:has-text\("([^"]+)"\)/);
        if (bm) return makeBtn(bm[1], d?.kind || 'dialog');
        return { count: async () => 0, first: () => ({ count: async () => 0, isVisible: async () => false }), last: () => ({ count: async () => 0, isVisible: async () => false }) };
      },
    });

    return {
      count: async () => matches.length,
      nth: (i) => wrapNode(matches[i]),
      first: () => wrapNode(matches[0]),
      last: () => wrapNode(matches[Math.max(0, matches.length - 1)]),
      filter: ({ hasText }) => makeDialogs(hasText),
    };
  };

  const mockRow = {
    nikPrefix12: '320533131078',
    nama: 'APIP SUPRIATNA',
    pkhYa: false,
    sembakoYa: true,
    periode: 'SEMBAKO OKT - DES 2026',
    verifBtn: makeBtn('Verifikasi Data', 'row'),
  };

  const page = {
    _events: events,
    _state: () => ({ modalOpen, confirmOpen, yaChecked, activeResponses }),
    waitForTimeout: async () => {},
    screenshot: async () => {},
    isClosed: () => false,
    locator: (sel, opts) => {
      if (sel === '.MuiDialog-root') return makeDialogs(null);
      if (sel === '.MuiDialog-root button:has-text("Tutup")') return makeBtn('Tutup', 'pageDialog');
      if (sel.includes('Daftar Belum Verifikasi')) return makeBtn('Daftar Belum Verifikasi', 'tab');
      if (sel.includes('Daftar Sudah Verifikasi')) return makeBtn('Daftar Sudah Verifikasi', 'tab');
      return {
        count: async () => 0,
        isVisible: async () => false,
        first: () => ({ count: async () => 0, isVisible: async () => false }),
        last: () => ({ count: async () => 0, isVisible: async () => false }),
      };
    },
  };

  return { page, mockRow };
}

test('parseSiksPeriodeToTahap mengonversi periode SIKS-NG ke format Tahap SINDEN', () => {
  assert.equal(parseSiksPeriodeToTahap('SEMBAKO OKT - DES 2026'), 'Tahap 4 Tahun 2026');
  assert.equal(parseSiksPeriodeToTahap('PKH JUL - SEP 2026'), 'Tahap 3 Tahun 2026');
  assert.equal(parseSiksPeriodeToTahap('PKH TAHAP 2 2026'), 'Tahap 2 Tahun 2026');
  assert.equal(parseSiksPeriodeToTahap('SEMBAKO JAN - MAR 2026'), 'Tahap 1 Tahun 2026');
  assert.equal(parseSiksPeriodeToTahap(''), '');
});

test('matchVerifikasiSalurRow mencocokkan NIK prefix 12 + Nama + Program + Tahap secara presisi', () => {
  const queue = [
    { id: 10, nik: '3205331310780003', nama: 'APIP SUPRIATNA', jenis_bansos: 'PKH + SEMBAKO', programs: ['PKH', 'SEMBAKO'], tahap_salur: 'Tahap 4 Tahun 2026' },
    { id: 11, nik: '3201146805970001', nama: 'ALFIAH', jenis_bansos: 'PKH', programs: ['PKH'], tahap_salur: 'Tahap 4 Tahun 2026' },
  ];

  const m1 = matchVerifikasiSalurRow(
    { nikPrefix12: '320533131078', nama: 'APIP SUPRIATNA', pkhYa: false, sembakoYa: true, periode: 'SEMBAKO OKT - DES 2026' },
    queue
  );
  assert.ok(m1);
  assert.equal(m1.item.id, 10);
  assert.equal(m1.program, 'SEMBAKO');

  // Program tidak cocok (ALFIAH di SINDEN PKH, di baris SIKS-NG hanya SEMBAKO = Ya) -> harus null
  const m2 = matchVerifikasiSalurRow(
    { nikPrefix12: '320114680597', nama: 'ALFIAH', pkhYa: false, sembakoYa: true, periode: 'SEMBAKO OKT - DES 2026' },
    queue
  );
  assert.equal(m2, null);
});

test('verifyModalMatchesItem wajib mencocokkan 16 digit NIK utuh dan Program di modal', () => {
  const modalText = 'Verifikasi Transaksi Salur Bansos APIP SUPRIATNA | 3205331310780003 PROGRAM SEMBAKO Perlu Verifikasi';
  assert.equal(verifyModalMatchesItem(modalText, { nik: '3205331310780003' }, 'SEMBAKO').ok, true);
  assert.equal(verifyModalMatchesItem(modalText, { nik: '3205331310780099' }, 'SEMBAKO').ok, false);
  assert.equal(verifyModalMatchesItem(modalText, { nik: '3205331310780003' }, 'PKH').ok, false);
});

test('selectVerifikasiSalurPage tidak pernah memilih tab SINDEN /bansos-kks', () => {
  const sindenTab = { url: () => 'https://sinden.pasirlangu.desa.id/bansos-kks', isClosed: () => false };
  const siksOtherTab = { url: () => 'https://siks.kemensos.go.id/usulan-bansos', isClosed: () => false };
  const siksTargetTab = { url: () => 'https://siks.kemensos.go.id/verifikasi-transaksi-sudah-salur-bansos', isClosed: () => false };

  assert.equal(selectVerifikasiSalurPage([sindenTab]).page, null);
  assert.equal(selectVerifikasiSalurPage([sindenTab, siksOtherTab]).page, siksOtherTab);
  assert.equal(selectVerifikasiSalurPage([sindenTab, siksOtherTab]).needsGoto, true);
  assert.equal(selectVerifikasiSalurPage([sindenTab, siksTargetTab]).page, siksTargetTab);
  assert.equal(selectVerifikasiSalurPage([sindenTab, siksTargetTab]).needsGoto, false);
});

test('VerifikasiSalurFiller.verifyRowInModal Dry-Run berhenti di Batal dan Auto-Submit menutup alert Berhasil + Kode 222', async () => {
  const filler = new VerifikasiSalurFiller({ stepTimeoutMs: 5000 });
  const item = { id: 10, nik: '3205331310780003', nama: 'APIP SUPRIATNA', jenis_bansos: 'SEMBAKO' };

  const dry = createMockVerifikasiPage();
  const dryRes = await filler.verifyRowInModal(dry.page, dry.mockRow, item, 'SEMBAKO', verifyModalMatchesItem, { dryRun: true });
  assert.equal(dryRes.outcome, 'dry_run_ok');
  assert.ok(dry.page._events.includes('radio:Ya'));
  assert.ok(dry.page._events.some((e) => e.endsWith(':Batal')));
  assert.ok(!dry.page._events.some((e) => e.includes('Ya, lanjutkan')));

  const auto = createMockVerifikasiPage({ tabsRemainVisibleAfterClose: true });
  const autoRes = await filler.verifyRowInModal(auto.page, auto.mockRow, item, 'SEMBAKO', verifyModalMatchesItem, { dryRun: false });
  assert.equal(autoRes.outcome, 'synced');
  assert.equal(autoRes.needCaptchaReload, false);
  assert.equal(auto.page._state().activeResponses.length, 0);

  const autoClosed = createMockVerifikasiPage({ tabsRemainVisibleAfterClose: false });
  const autoClosedRes = await filler.verifyRowInModal(autoClosed.page, autoClosed.mockRow, item, 'SEMBAKO', verifyModalMatchesItem, { dryRun: false });
  assert.equal(autoClosedRes.outcome, 'synced');
  assert.equal(autoClosedRes.needCaptchaReload, true);
  assert.equal(autoClosed.page._state().activeResponses.length, 0);
});

test('VerifikasiSalurFiller.verifyRowInModal menolak modal jika 16 digit NIK tidak cocok', async () => {
  const filler = new VerifikasiSalurFiller({ stepTimeoutMs: 5000 });
  const mismatch = createMockVerifikasiPage();
  const res = await filler.verifyRowInModal(
    mismatch.page,
    mismatch.mockRow,
    { id: 99, nik: '3205331310780099', nama: 'APIP SUPRIATNA' },
    'SEMBAKO',
    verifyModalMatchesItem,
    { dryRun: false }
  );
  assert.equal(res.outcome, 'mismatch');
  assert.ok(mismatch.page._events.some((e) => e.endsWith(':Batal')));
  assert.ok(!mismatch.page._events.includes('radio:Ya'));
});

test('applyLogLineToProgress melacak baris log Verifikasi Salur dan status jeda Captcha', () => {
  const prog = createBridgeProgress(5);
  applyLogLineToProgress(prog, '[2026-12-23T04:00:00Z] INFO  Antrean SINDEN ditemukan: 3 Dokumentasi Bansos');
  assert.equal(prog.total, 3);
  applyLogLineToProgress(prog, '[2026-12-23T04:00:01Z] WARN  [Verifikasi Salur] Menunggu operator memilih filter, mengisi Captcha, lalu klik Cari di browser Edge...');
  assert.equal(prog.currentStep, 'Menunggu Captcha (Edge)');
  applyLogLineToProgress(prog, '[2026-12-23T04:00:10Z] INFO  Selesai Verifikasi Salur #10 (320533******0003) status=synced | locked=true');
  assert.equal(prog.succeeded, 1);
  assert.equal(prog.completed, 1);
  assert.equal(prog.remaining, 2);
  applyLogLineToProgress(prog, '[2026-12-23T04:00:12Z] WARN  Data #11 (320114******0001 | ALFIAH) diturunkan ke urutan bawah (by updated_at).');
  assert.equal(prog.holdManual, 1);
  assert.equal(prog.completed, 2);
  assert.equal(prog.remaining, 1);
});

test('VerifikasiSalurFiller.extractTableRows membaca MUI DataGrid v6 role="gridcell" dan fallback rawText saat cCount < 3', async () => {
  const filler = new VerifikasiSalurFiller();

  const headerTexts = ['NIK', 'NAMA', 'KELURAHAN', 'ALAMAT', 'RW', 'RT', 'BANSOS PKH', 'BANSOS SEMBAKO', 'PERIODE', 'AKSI'];
  const gridCells = [
    '320533460455****** content_copy',
    'OON',
    'Pasirlangu',
    'KP. NAGRAK',
    '3',
    '1',
    'Ya',
    'Tidak',
    'PKH OKT - DES 2026',
    'Verifikasi Data',
  ];

  const makeRow = (rawText, cellTexts, hasVerifBtn = true) => ({
    isVisible: async () => true,
    innerText: async () => rawText,
    locator: (sel, opts) => {
      if (sel.includes('[role="gridcell"]') && sel.includes('.MuiDataGrid-cell')) {
        return {
          count: async () => cellTexts.length,
          nth: (i) => ({ innerText: async () => cellTexts[i] || '' }),
        };
      }
      if (sel === 'button:has-text("Verifikasi Data")') {
        const b = { count: async () => (hasVerifBtn ? 1 : 0), first: () => b };
        return b;
      }
      return { count: async () => 0, first: () => ({ count: async () => 0 }) };
    },
  });

  const rowsData = [
    makeRow(
      '320533460455****** content_copy OON Pasirlangu KP. NAGRAK 3 1 Ya Tidak PKH OKT - DES 2026 Verifikasi Data',
      gridCells,
      true
    ),
    makeRow(
      '320114680597****** content_copy ALFIAH Pasirlangu KP. MEKARWANGI 1 6 Tidak Ya SEMBAKO OKT - DES 2026 Verifikasi Data',
      ['320114680597****** content_copy ALFIAH Pasirlangu KP. MEKARWANGI 1 6 Tidak Ya SEMBAKO OKT - DES 2026 Verifikasi Data'],
      true
    ),
  ];

  const page = {
    locator: (sel, opts) => {
      if (sel === 'table thead th, [role="columnheader"]') {
        return {
          count: async () => headerTexts.length,
          nth: (i) => ({ innerText: async () => headerTexts[i] }),
        };
      }
      if (sel === 'table tbody tr, .MuiDataGrid-row, [role="row"]') {
        return {
          count: async () => rowsData.length,
          nth: (i) => rowsData[i],
        };
      }
      return { count: async () => 0 };
    },
  };

  const rows = await filler.extractTableRows(page);
  assert.equal(rows.length, 2);

  // Row 1: MUI DataGrid v6 role="gridcell"
  assert.equal(rows[0].nikPrefix12, '320533460455');
  assert.equal(rows[0].nama, 'OON');
  assert.equal(rows[0].pkhYa, true);
  assert.equal(rows[0].sembakoYa, false);
  assert.equal(rows[0].periode, 'PKH OKT - DES 2026');
  assert.ok(rows[0].verifBtn);

  // Row 2: rawText fallback when cCount < 3
  assert.equal(rows[1].nikPrefix12, '320114680597');
  assert.equal(rows[1].pkhYa, false);
  assert.equal(rows[1].sembakoYa, true);
  assert.equal(rows[1].periode, 'SEMBAKO OKT - DES 2026');
  assert.ok(rows[1].verifBtn);
});

test('VerifikasiSalurFiller.waitForTableRowsLoaded menunggu polling async hingga baris muncul pada poll ke-3', async () => {
  const filler = new VerifikasiSalurFiller();
  let calls = 0;

  filler.extractTableRows = async () => {
    calls += 1;
    if (calls < 3) return [];
    return [{ nikPrefix12: '320533460455', nama: 'OON', pkhYa: true, sembakoYa: false, periode: 'PKH OKT - DES 2026' }];
  };
  filler.isTableLoading = async () => calls < 3;

  const page = {
    waitForTimeout: async () => {},
  };

  const rows = await filler.waitForTableRowsLoaded(page, 5000);
  assert.equal(calls, 3);
  assert.equal(rows.length, 1);
  assert.equal(rows[0].nama, 'OON');
});

test('VerifikasiSalurFiller.diagnoseEmptyTable menangani page tanpa evaluate dan dengan evaluate', async () => {
  const filler = new VerifikasiSalurFiller();

  const noEval = await filler.diagnoseEmptyTable({
    url: () => 'https://siks.kemensos.go.id/verifikasi-transaksi-sudah-salur-bansos',
  });
  assert.equal(noEval.note, 'evaluate_unavailable');
  assert.equal(noEval.url, 'https://siks.kemensos.go.id/verifikasi-transaksi-sudah-salur-bansos');

  const expectedDiag = {
    url: 'https://siks.kemensos.go.id/verifikasi-transaksi-sudah-salur-bansos',
    tabs: [{ text: 'Daftar Belum Verifikasi', selected: 'true', visible: true }],
    trCount: 0,
    gridRowCount: 0,
    roleRowCount: 1,
    iframeCount: 0,
    dialogs: [],
    alerts: ['Silahkan muat ulang captcha'],
    sampleRows: [],
    emptyHint: 'Silahkan muat ulang captcha',
  };
  const withEval = await filler.diagnoseEmptyTable({
    url: () => expectedDiag.url,
    evaluate: async () => expectedDiag,
  });
  assert.deepEqual(withEval, expectedDiag);
});

test('VerifikasiSalurFiller.goToNextTablePage menunggu baris berubah dan mendeteksi Captcha kedaluwarsa', async () => {
  const filler = new VerifikasiSalurFiller();
  const staleRows = [{ nikPrefix12: '320533030758', nama: 'RODI', periode: 'SEMBAKO OKT - DES 2026' }];
  const nextRows = [{ nikPrefix12: '320533130568', nama: 'IDON', periode: 'SEMBAKO OKT - DES 2026' }];
  const prevSig = buildPageSignature(staleRows);

  // Skenario 1: menunggu 2 poll data lama lalu berubah ke halaman baru
  let pollCount = 0;
  let clicked = false;
  filler.resetTableVerticalScroll = async () => {};
  filler.isResultTabsVisible = async () => true;
  filler.isTableLoading = async () => false;
  filler.extractTableRows = async () => {
    pollCount += 1;
    return pollCount < 3 ? staleRows : nextRows;
  };

  const pageOk = {
    waitForTimeout: async () => {},
    locator: () => {
      const btn = {
        isVisible: async () => true,
        isDisabled: async () => false,
        click: async () => { clicked = true; },
      };
      return { count: async () => 1, nth: () => btn };
    },
  };

  const resOk = await filler.goToNextTablePage(pageOk, prevSig);
  assert.equal(clicked, true);
  assert.equal(pollCount, 3);
  assert.deepEqual(resOk, { moved: true, captchaExpired: false });

  // Skenario 2: tab hasil menghilang saat pindah halaman -> captchaExpired: true
  filler.isResultTabsVisible = async () => false;
  const resExpired = await filler.goToNextTablePage(pageOk, prevSig);
  assert.deepEqual(resExpired, { moved: false, captchaExpired: true });
});

test('VerifikasiSalurFiller.maximizeRowsPerPage membuka MUI select, memilih 100, dan menunggu baris bertambah', async () => {
  const filler = new VerifikasiSalurFiller();
  const events = [];
  let rowPollCalls = 0;
  filler.isTableLoading = async () => rowPollCalls === 1;
  filler.extractTableRows = async () => {
    rowPollCalls += 1;
    // Call 1 = beforeCount (10 baris)
    // Call 2 = masih 10 baris saat loading (isTableLoading dipanggil saat rowPollCalls === 1)
    // Call 3 = sudah 25 baris setelah XHR selesai
    const len = rowPollCalls >= 3 ? 25 : 10;
    return Array.from({ length: len }, (_, i) => ({ nikPrefix12: `32053300000${i}` }));
  };

  const optionLabels = ['10', '25', '50', '100'];
  const page = {
    waitForTimeout: async () => {},
    keyboard: { press: async () => {} },
    locator: (sel, opts) => {
      if (sel === '.MuiTablePagination-select') {
        const el = {
          isVisible: async () => true,
          evaluate: async () => 'DIV',
          innerText: async () => '10',
          click: async () => { events.push('open_select'); },
        };
        return { count: async () => 1, nth: () => el };
      }
      if (sel.includes('[role="option"]')) {
        return {
          count: async () => optionLabels.length,
          nth: (i) => ({
            isVisible: async () => true,
            innerText: async () => optionLabels[i],
            click: async () => { events.push(`pick_${optionLabels[i]}`); },
          }),
        };
      }
      return { count: async () => 0 };
    },
  };

  const changed = await filler.maximizeRowsPerPage(page);
  assert.equal(changed, true);
  assert.equal(rowPollCalls, 3);
  assert.deepEqual(events, ['open_select', 'pick_100']);
});

test('buildPageSignature mengabaikan fluktuasi jumlah baris terlihat namun berubah saat baris pertama berubah', () => {
  const mkRows = (firstNik, firstNama, total) =>
    Array.from({ length: total }, (_, i) => ({
      nikPrefix12: i === 0 ? firstNik : `3205330000${String(i).padStart(2, '0')}`,
      nama: i === 0 ? firstNama : `WARGA ${i}`,
      periode: 'PKH OKT - DES 2026',
    }));

  const sig14 = buildPageSignature(mkRows('320428600787', 'TITIN RUSMIATI', 14));
  const sig13 = buildPageSignature(mkRows('320428600787', 'TITIN RUSMIATI', 13));
  const sigNext = buildPageSignature(mkRows('320533130568', 'IDON', 14));

  assert.equal(sig14, sig13);
  assert.notEqual(sig14, sigNext);
});

test('matchVerifikasiSalurRow menolak prefix 12 sama jika nama benar-benar berbeda dan menerima nama cocok/serupa', () => {
  const queue = [
    { id: 3001, nik: '3205334107800121', nama: 'SITI SAODAH', jenis_bansos: 'PKH', programs: ['PKH'], tahap_salur: 'Tahap 4 Tahun 2026' },
  ];

  // Nama sangat berbeda walau prefix 12 digit NIK sama -> wajib null
  const diffName = matchVerifikasiSalurRow(
    { nikPrefix12: '320533410780', nama: 'AMINAH', pkhYa: true, sembakoYa: false, periode: 'PKH OKT - DES 2026' },
    queue
  );
  assert.equal(diffName, null);

  // Nama persis -> cocok
  const exactName = matchVerifikasiSalurRow(
    { nikPrefix12: '320533410780', nama: 'SITI SAODAH', pkhYa: true, sembakoYa: false, periode: 'PKH OKT - DES 2026' },
    queue
  );
  assert.ok(exactName);
  assert.equal(exactName.item.id, 3001);

  // Nama berbagi token >= 3 huruf -> tetap cocok
  const overlapName = matchVerifikasiSalurRow(
    { nikPrefix12: '320533410780', nama: 'SITI SAODAH BINTI UDIN', pkhYa: true, sembakoYa: false, periode: 'PKH OKT - DES 2026' },
    queue
  );
  assert.ok(overlapName);
  assert.equal(overlapName.item.id, 3001);
});

test('VerifikasiSalurFiller.switchTab menunggu aria-selected true dan baris tabel berganti dari TITIN RUSMIATI ke ANI SUMARNI', async () => {
  const filler = new VerifikasiSalurFiller();
  let clicked = false;
  let loadPoll = 0;
  let rowPoll = 0;

  filler.isTableLoading = async () => {
    if (!clicked) return false;
    loadPoll += 1;
    return loadPoll === 1;
  };
  filler.extractTableRows = async () => {
    if (!clicked) {
      return [{ nikPrefix12: '320428600787', nama: 'TITIN RUSMIATI', periode: 'PKH OKT - DES 2026' }];
    }
    rowPoll += 1;
    if (rowPoll < 2) {
      return [{ nikPrefix12: '320428600787', nama: 'TITIN RUSMIATI', periode: 'PKH OKT - DES 2026' }];
    }
    return [{ nikPrefix12: '320406571188', nama: 'ANI SUMARNI', periode: 'PKH OKT - DES 2026' }];
  };

  const tabEl = {
    isVisible: async () => true,
    getAttribute: async (attr) => {
      if (attr === 'aria-selected') return clicked && loadPoll >= 2 ? 'true' : 'false';
      return '';
    },
    click: async () => { clicked = true; },
    first: () => tabEl,
  };

  const page = {
    waitForTimeout: async () => {},
    locator: () => tabEl,
  };

  const ok = await filler.switchTab(page, 'Daftar Sudah Verifikasi');
  assert.equal(ok, true);
  assert.equal(clicked, true);
  assert.equal(loadPoll, 3);
  assert.equal(rowPoll, 2);
});

test('parseConfig mengenali flag --only-ready untuk Kelompok B hasil CSV', () => {
  assert.equal(parseConfig([]).onlyReady, false);
  assert.equal(parseConfig(['--only-ready']).onlyReady, true);
});

test('VerifikasiSalurFiller.extractTableRows fast path via page.evaluate() mengembalikan baris + lazy verifBtn', async () => {
  const filler = new VerifikasiSalurFiller();
  const mockBtn = { id: 'verif-btn-0' };
  const page = {
    evaluate: async () => [
      {
        index: 0,
        rawText: '320533131078****** APIP SUPRIATNA Tidak Ya SEMBAKO OKT - DES 2026 Verifikasi Data',
        nikPrefix12: '320533131078',
        nama: 'APIP SUPRIATNA',
        pkhYa: false,
        sembakoYa: true,
        periode: 'SEMBAKO OKT - DES 2026',
        hasVerifBtn: true,
      },
    ],
    locator: (sel, opts) => {
      assert.equal(sel, 'table tbody tr, .MuiDataGrid-row, [role="row"]');
      return {
        nth: (i) => ({
          rowIdx: i,
          locator: (bSel) => {
            assert.equal(bSel, 'button:has-text("Verifikasi Data")');
            return { first: () => mockBtn };
          },
        }),
      };
    },
  };

  const rows = await filler.extractTableRows(page);
  assert.equal(rows.length, 1);
  assert.equal(rows[0].nikPrefix12, '320533131078');
  assert.equal(rows[0].nama, 'APIP SUPRIATNA');
  assert.equal(rows[0].sembakoYa, true);
  assert.equal(rows[0].verifBtn, mockBtn);
});

test('VerifikasiSalurFiller.fastForwardPages melompati N halaman dan berhenti bila Captcha kedaluwarsa', async () => {
  const filler = new VerifikasiSalurFiller();
  let calls = 0;
  filler.extractTableRows = async () => [{ nikPrefix12: `32053300000${calls}`, nama: `N${calls}`, periode: 'SEMBAKO OKT - DES 2026' }];
  filler.goToNextTablePage = async () => {
    calls += 1;
    return { moved: true, captchaExpired: false };
  };

  const okRes = await filler.fastForwardPages({}, 3);
  assert.deepEqual(okRes, { ok: true, captchaExpired: false });
  assert.equal(calls, 3);

  // Stop awal saat captchaExpired
  calls = 0;
  filler.goToNextTablePage = async () => {
    calls += 1;
    if (calls === 2) return { moved: false, captchaExpired: true };
    return { moved: true, captchaExpired: false };
  };
  const expRes = await filler.fastForwardPages({}, 5);
  assert.deepEqual(expRes, { ok: false, captchaExpired: true });
  assert.equal(calls, 2);
});

test('tahapToSiksPeriodeHints menghasilkan regex bulan & tahun untuk Tahap 1-4', () => {
  const h1 = tahapToSiksPeriodeHints('Tahap 1 Tahun 2026');
  assert.equal(h1.tahun, '2026');
  assert.equal(h1.tahapNum, 1);
  assert.ok(h1.monthsRe.test('PKH JAN - MAR 2026'));

  const h4 = tahapToSiksPeriodeHints('Tahap 4 Tahun 2026');
  assert.equal(h4.tahun, '2026');
  assert.equal(h4.tahapNum, 4);
  assert.ok(h4.monthsRe.test('SEMBAKO OKT - DES 2026'));
  assert.ok(!h4.monthsRe.test('PKH JUL - SEPT 2026'));
});

test('planHybridSearchBatches mengelompokkan nama via bigram, fallback ke NIK, dan mendukung mode nik murni', () => {
  const sample = [
    { id: 1, nik: '3205330101010001', nama: 'KOMARIAH', jenis_bansos: 'SEMBAKO', programs: ['SEMBAKO'], tahap_salur: 'Tahap 4 Tahun 2026' },
    { id: 2, nik: '3205330101010002', nama: 'HODIJAH', jenis_bansos: 'SEMBAKO', programs: ['SEMBAKO'], tahap_salur: 'Tahap 4 Tahun 2026' },
    { id: 3, nik: '3205330101010003', nama: 'MAEMUNAH', jenis_bansos: 'SEMBAKO', programs: ['SEMBAKO'], tahap_salur: 'Tahap 4 Tahun 2026' },
    { id: 4, nik: '3205330101010004', nama: 'MARIAH', jenis_bansos: 'SEMBAKO', programs: ['SEMBAKO'], tahap_salur: 'Tahap 4 Tahun 2026' },
    { id: 5, nik: '3205330101010005', nama: 'OON', jenis_bansos: 'SEMBAKO', programs: ['SEMBAKO'], tahap_salur: 'Tahap 4 Tahun 2026' },
  ];

  // Mode hybrid: 4 nama berakhiran AH -> 1 batch name_token "AH", 1 sisa "OON" -> batch nik
  const hybrid = planHybridSearchBatches(sample, { searchMode: 'hybrid' });
  assert.equal(hybrid.length, 2);
  assert.equal(hybrid[0].kind, 'name_token');
  assert.equal(hybrid[0].query, 'AH');
  assert.equal(hybrid[0].items.length, 4);
  assert.equal(hybrid[1].kind, 'nik');
  assert.equal(hybrid[1].query, '3205330101010005');

  // <= 3 item -> langsung mode NIK per item
  const small = planHybridSearchBatches(sample.slice(0, 3), { searchMode: 'hybrid' });
  assert.equal(small.length, 3);
  assert.ok(small.every((b) => b.kind === 'nik'));

  // Mode nik murni -> selalu 1 batch per KPM
  const nikOnly = planHybridSearchBatches(sample, { searchMode: 'nik' });
  assert.equal(nikOnly.length, 5);
  assert.ok(nikOnly.every((b) => b.kind === 'nik'));
});

test('VerifikasiSalurFiller.prepareSearchForm mereset, mengisi Nama/NIK + Bansos + Periode tanpa menyentuh Captcha atau Cari', async () => {
  const filler = new VerifikasiSalurFiller();
  const events = [];
  let tabsVisible = true;

  filler.closeResponseDialogs = async () => false;
  filler.isResultTabsVisible = async () => tabsVisible;

  const makeInput = (name) => ({
    isVisible: async () => true,
    fill: async (val) => { events.push(`fill:${name}:${val}`); },
    first: function () { return this; },
  });

  const makeCombo = (name) => ({
    isVisible: async () => true,
    getAttribute: async (attr) => (attr === 'aria-disabled' ? 'false' : ''),
    click: async () => { events.push(`open:${name}`); },
    first: function () { return this; },
  });

  const page = {
    waitForTimeout: async () => {},
    keyboard: { press: async (k) => events.push(`key:${k}`) },
    locator: (sel, opts) => {
      if (sel === 'button:has-text("Reset")') {
        const b = {
          isVisible: async () => true,
          isDisabled: async () => false,
          click: async () => { events.push('click:Reset'); tabsVisible = false; },
          first: () => b,
        };
        return b;
      }
      if (sel === 'label') {
        return { _labelRe: opts?.hasText };
      }
      if (sel === '.MuiFormControl-root') {
        return {
          filter: ({ has, hasText }) => {
            const re = has?._labelRe || hasText;
            const label = re.test('Nama') ? 'Nama' : re.test('NIK') ? 'NIK' : re.test('Bansos') ? 'Bansos' : 'Periode';
            return {
              first: () => ({
                count: async () => 1,
                locator: (inner) => (inner === 'input' ? makeInput(label) : makeCombo(label)),
              }),
            };
          },
        };
      }
      if (sel.includes('[role="option"]')) {
        const opts = ['PKH', 'SEMBAKO', 'SEMBAKO OKT - DES 2026'];
        return {
          count: async () => opts.length,
          nth: (i) => ({
            innerText: async () => opts[i],
            click: async () => { events.push(`pick:${opts[i]}`); },
          }),
        };
      }
      if (sel === '.MuiTextField-root input') {
        const ci = {
          isVisible: async () => true,
          scrollIntoViewIfNeeded: async () => { events.push('scroll:captchaArea'); },
          focus: async () => { events.push('focus:captchaInput'); },
          fill: async () => { throw new Error('DILARANG mengisi Captcha!'); },
          last: () => ci,
        };
        return ci;
      }
      if (sel.includes('Cari')) {
        throw new Error('DILARANG menekan tombol Cari!');
      }
      return { count: async () => 0, isVisible: async () => false, first: () => ({ isVisible: async () => false }) };
    },
  };

  const prepRes = await filler.prepareSearchForm(page, {
    nama: 'AH',
    nik: '',
    program: 'SEMBAKO',
    tahap: 'Tahap 4 Tahun 2026',
  });

  assert.equal(prepRes.filled.namaOk, true);
  assert.equal(prepRes.filled.nikOk, true);
  assert.equal(prepRes.filled.bansosPicked, 'SEMBAKO');
  assert.equal(prepRes.filled.periodePicked, 'SEMBAKO OKT - DES 2026');

  assert.ok(events.includes('click:Reset'));
  assert.ok(events.includes('fill:Nama:AH'));
  assert.ok(events.includes('fill:NIK:'));
  assert.ok(events.includes('pick:SEMBAKO'));
  assert.ok(events.includes('pick:SEMBAKO OKT - DES 2026'));
  assert.ok(events.includes('scroll:captchaArea'));
  assert.ok(events.includes('focus:captchaInput'));
});

test('parseConfig mengenali --search-mode=hybrid|nik|table dan --check-already-verified', () => {
  assert.equal(parseConfig([]).searchMode, 'hybrid');
  assert.equal(parseConfig([]).checkAlreadyVerified, false);
  assert.equal(parseConfig(['--search-mode=nik']).searchMode, 'nik');
  assert.equal(parseConfig(['--search-mode=table']).searchMode, 'table');
  assert.equal(parseConfig(['--search-mode=invalid']).searchMode, 'hybrid');
  assert.equal(parseConfig(['--check-already-verified']).checkAlreadyVerified, true);
});

test('VerifikasiSalurFiller.closeResponseDialogs menutup dialog bertumpuk dan fallback force click bila terhalang', async () => {
  const filler = new VerifikasiSalurFiller();
  let remaining = 2;
  let normalAttempts = 0;
  let forceAttempts = 0;

  const tutupBtn = {
    isVisible: async () => remaining > 0,
    click: async (opts = {}) => {
      if (remaining === 2 && !opts.force) {
        normalAttempts += 1;
        throw new Error('Timeout 2000ms exceeded: intercepted by backdrop');
      }
      if (opts.force) forceAttempts += 1;
      remaining -= 1;
    },
    last: () => tutupBtn,
  };

  const captchaDlg = {
    isVisible: async () => remaining === 1,
    last: () => captchaDlg,
  };

  const page = {
    waitForTimeout: async () => {},
    locator: (sel) => {
      if (sel === '.MuiDialog-root') {
        return { filter: () => captchaDlg };
      }
      if (sel === '.MuiDialog-root button:has-text("Tutup")') {
        return tutupBtn;
      }
      return { isVisible: async () => false, last: () => ({ isVisible: async () => false }) };
    },
  };

  const sawCaptcha = await filler.closeResponseDialogs(page);
  assert.equal(sawCaptcha, true);
  assert.equal(remaining, 0);
  assert.equal(normalAttempts, 1);
  assert.equal(forceAttempts, 1);
});

test('VerifikasiSalurFiller.dismissCaptchaReloadDialog menutup alert salah Captcha dan memfokuskan ulang kolom Captcha', async () => {
  const filler = new VerifikasiSalurFiller();
  let dialogOpen = true;
  const events = [];

  const tutupBtn = {
    isVisible: async () => dialogOpen,
    click: async () => {
      events.push('click:Tutup');
      dialogOpen = false;
    },
    last: () => tutupBtn,
  };

  const dlgNode = {
    isVisible: async () => dialogOpen,
    innerText: async () => 'report_problem Peringatan Captcha tidak sesuai, silakan coba lagi Tutup',
    locator: (sel) => (sel === 'button:has-text("Tutup")' ? tutupBtn : { isVisible: async () => false, last: () => ({ isVisible: async () => false }) }),
  };

  const captchaInput = {
    isVisible: async () => true,
    scrollIntoViewIfNeeded: async () => { events.push('scroll:captcha'); },
    focus: async () => { events.push('focus:captcha'); },
    evaluate: async () => { events.push('select:captcha'); },
    last: () => captchaInput,
  };

  const page = {
    waitForTimeout: async () => {},
    locator: (sel) => {
      if (sel === '.MuiDialog-root') {
        return { count: async () => (dialogOpen ? 1 : 0), nth: () => dlgNode };
      }
      if (sel === '.MuiTextField-root input') {
        return captchaInput;
      }
      return { count: async () => 0, isVisible: async () => false };
    },
  };

  const closed = await filler.dismissCaptchaReloadDialog(page);
  assert.equal(closed, true);
  assert.equal(dialogOpen, false);
  assert.ok(events.includes('click:Tutup'));
  assert.ok(events.includes('focus:captcha'));
  assert.ok(events.includes('select:captcha'));
});

test('VerifikasiSalurFiller.waitForSearchTableReady menolak hasil stale saat expectFreshSearch true dan menutup salah Captcha', async () => {
  const filler = new VerifikasiSalurFiller();
  const staleRows = [{ nikPrefix12: '320533010101', nama: 'LAMA', periode: 'SEMBAKO OKT - DES 2026' }];
  const freshRows = [{ nikPrefix12: '320533999999', nama: 'BARU', periode: 'SEMBAKO OKT - DES 2026' }];
  const prevSig = buildPageSignature(staleRows);

  let step = 0;
  let dismissedCount = 0;

  filler.isResultTabsVisible = async () => true;
  filler.isTableLoading = async () => false;
  filler.dismissCaptchaReloadDialog = async () => {
    step += 1;
    if (step === 2) {
      dismissedCount += 1;
      return true;
    }
    return false;
  };
  filler.extractTableRows = async () => (step < 3 ? staleRows : freshRows);

  const page = {
    url: () => 'https://siks.kemensos.go.id/verifikasi-transaksi-sudah-salur-bansos',
    waitForTimeout: async () => {},
  };

  const ok = await filler.waitForSearchTableReady(page, 5000, 'Tunggu hasil baru', {
    expectFreshSearch: true,
    prevSignature: prevSig,
    expectedNikPrefix12: '320533999999',
  });

  assert.equal(ok, true);
  assert.equal(dismissedCount, 1);
  assert.ok(step >= 3);
});

test('VerifikasiSalurFiller.waitForTableRowsLoaded menghormati opsi idleEmptyMs cepat saat tabel kosong', async () => {
  const filler = new VerifikasiSalurFiller();
  let calls = 0;
  filler.extractTableRows = async () => {
    calls += 1;
    return [];
  };
  filler.isTableLoading = async () => false;

  const page = {
    waitForTimeout: async (ms) => new Promise((r) => setTimeout(r, Math.min(ms, 40))),
  };

  const t0 = Date.now();
  const rows = await filler.waitForTableRowsLoaded(page, 5000, { idleEmptyMs: 200 });
  const elapsed = Date.now() - t0;

  assert.deepEqual(rows, []);
  assert.ok(calls >= 2);
  assert.ok(elapsed < 1500, `Harusnya selesai cepat (<1500ms), aktual ${elapsed}ms`);
});

test('VerifikasiSalurFiller.verifyRowInModal mengulang klik radio Ya via label bila klik pertama belum mengaktifkan Simpan Verifikasi', async () => {
  const filler = new VerifikasiSalurFiller({ stepTimeoutMs: 5000 });
  let modalOpen = false;
  let yaChecked = false;
  let firstRadioAttemptIgnored = false;
  const events = [];

  const makeBtn = (label, scope = 'dialog') => {
    const obj = {
      isVisible: async () => modalOpen || label === 'Verifikasi Data',
      isDisabled: async () => label === 'Simpan Verifikasi' && !yaChecked,
      scrollIntoViewIfNeeded: async () => {},
      click: async () => {
        events.push(`btn:${scope}:${label}`);
        if (label === 'Verifikasi Data') modalOpen = true;
        if (label === 'Batal') modalOpen = false;
      },
      first: () => obj,
      last: () => obj,
    };
    return obj;
  };

  const yaRadio = {
    count: async () => (modalOpen ? 1 : 0),
    isChecked: async () => yaChecked,
    check: async () => {
      events.push('radio:check');
      // Klik pertama sengaja diabaikan (simulasi transisi dialog MUI belum selesai)
      if (!firstRadioAttemptIgnored) {
        firstRadioAttemptIgnored = true;
      }
    },
    click: async () => {
      events.push('radio:click');
    },
    first: () => yaRadio,
  };

  const yaLabel = {
    count: async () => (modalOpen ? 1 : 0),
    isVisible: async () => modalOpen,
    click: async () => {
      events.push('label:Ya');
      yaChecked = true;
    },
    first: () => yaLabel,
  };

  const modalText =
    'Verifikasi Transaksi Salur Bansos NISA | 3205336303790001 PROGRAM SEMBAKO Perlu Verifikasi Apakah PM sudah transaksi? Ya Tidak Batal Simpan Verifikasi';

  const modalNode = {
    isVisible: async () => modalOpen,
    waitFor: async () => {},
    innerText: async () => modalText,
    locator: (sel) => {
      if (sel === 'input[type="radio"][value="1"]') return yaRadio;
      if (sel === 'label') {
        return {
          filter: ({ hasText }) => (hasText.test('Ya') ? yaLabel : { count: async () => 0, isVisible: async () => false, first: () => ({ count: async () => 0, isVisible: async () => false }) }),
        };
      }
      const bm = sel.match(/button:has-text\("([^"]+)"\)/);
      if (bm) return makeBtn(bm[1], 'main');
      return { count: async () => 0, isVisible: async () => false, first: () => ({ count: async () => 0 }), last: () => ({ count: async () => 0 }) };
    },
  };

  const dialogs = {
    count: async () => (modalOpen ? 1 : 0),
    filter: () => dialogs,
    last: () => modalNode,
    first: () => modalNode,
  };

  const page = {
    waitForTimeout: async () => {},
    isClosed: () => false,
    screenshot: async () => {
      events.push('screenshot');
    },
    locator: (sel) => {
      if (sel === '.MuiDialog-root') return dialogs;
      return { count: async () => 0, isVisible: async () => false, first: () => ({ count: async () => 0 }), last: () => ({ count: async () => 0 }) };
    },
  };

  const row = { verifBtn: makeBtn('Verifikasi Data', 'row') };
  const item = { id: 3503, nik: '3205336303790001', nama: 'NISA', jenis_bansos: 'SEMBAKO' };

  const res = await filler.verifyRowInModal(page, row, item, 'SEMBAKO', verifyModalMatchesItem, {
    dryRun: true,
    radioEnableTimeoutMs: 2000,
  });

  assert.equal(res.outcome, 'dry_run_ok');
  assert.ok(events.includes('radio:check'));
  assert.ok(events.includes('label:Ya'));
  assert.equal(yaChecked, true);
  assert.ok(events.includes('btn:main:Batal'));
});

test('VerifikasiSalurFiller.verifyRowInModal mencatat screenshot dan pesan spesifik bila radio Ya tetap gagal terpilih', async () => {
  const filler = new VerifikasiSalurFiller({ stepTimeoutMs: 5000 });
  let modalOpen = false;
  const events = [];

  const makeBtn = (label, scope = 'dialog') => {
    const obj = {
      isVisible: async () => modalOpen || label === 'Verifikasi Data',
      isDisabled: async () => label === 'Simpan Verifikasi',
      scrollIntoViewIfNeeded: async () => {},
      click: async () => {
        events.push(`btn:${scope}:${label}`);
        if (label === 'Verifikasi Data') modalOpen = true;
        if (label === 'Batal') modalOpen = false;
      },
      first: () => obj,
      last: () => obj,
    };
    return obj;
  };

  const yaRadio = {
    count: async () => (modalOpen ? 1 : 0),
    isChecked: async () => false,
    check: async () => { events.push('radio:check'); },
    click: async () => { events.push('radio:click'); },
    evaluate: async () => { events.push('radio:eval'); },
    first: () => yaRadio,
  };

  const modalText =
    'Verifikasi Transaksi Salur Bansos NISA | 3205336303790001 PROGRAM SEMBAKO Perlu Verifikasi Apakah PM sudah transaksi? Ya Tidak Batal Simpan Verifikasi';

  const modalNode = {
    isVisible: async () => modalOpen,
    waitFor: async () => {},
    innerText: async () => modalText,
    locator: (sel) => {
      if (sel === 'input[type="radio"][value="1"]') return yaRadio;
      if (sel === 'label') {
        return {
          filter: () => ({
            count: async () => 1,
            isVisible: async () => modalOpen,
            click: async () => { events.push('label:Ya'); },
            first: function () { return this; },
          }),
        };
      }
      const bm = sel.match(/button:has-text\("([^"]+)"\)/);
      if (bm) return makeBtn(bm[1], 'main');
      return { count: async () => 0, isVisible: async () => false, first: () => ({ count: async () => 0 }), last: () => ({ count: async () => 0 }) };
    },
  };

  const dialogs = {
    count: async () => (modalOpen ? 1 : 0),
    filter: () => dialogs,
    last: () => modalNode,
  };

  const page = {
    waitForTimeout: async (ms) => new Promise((r) => setTimeout(r, Math.min(ms, 20))),
    isClosed: () => false,
    screenshot: async () => {
      events.push('screenshot');
    },
    locator: (sel) => {
      if (sel === '.MuiDialog-root') return dialogs;
      return { count: async () => 0, isVisible: async () => false };
    },
  };

  const row = { verifBtn: makeBtn('Verifikasi Data', 'row') };
  const item = { id: 3503, nik: '3205336303790001', nama: 'NISA', jenis_bansos: 'SEMBAKO' };

  const res = await filler.verifyRowInModal(page, row, item, 'SEMBAKO', verifyModalMatchesItem, {
    dryRun: false,
    radioEnableTimeoutMs: 120,
  });

  assert.equal(res.outcome, 'hold_manual');
  assert.match(res.note, /Radio "Ya" gagal terpilih/i);
  assert.ok(events.includes('screenshot'));
  assert.ok(events.includes('btn:main:Batal'));
  assert.ok(res.screenshot);
});
