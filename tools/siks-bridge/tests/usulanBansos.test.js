import test from 'node:test';
import assert from 'node:assert/strict';
import {
  applyLogLineToProgress,
  createBridgeProgress,
  mapProgramUsulanBansos,
  matchUsulanBansosModalRow,
} from '../src/mapper.js';
import {
  classifySiksUsulanResponse,
  selectUsulanBansosPage,
  UsulanBansosFiller,
  UsulanBansosHoldError,
} from '../src/usulanBansosFiller.js';

function createMockSiksUsulanPage({
  validSearch = true,
  searchErrorDialog = '',
  modalRows = [
    {
      nama: 'SULAEMAN',
      nikText: '320533180151******',
      hubungan: 'Kepala Keluarga',
      tglLahir: '18-01-1951',
      disabled: false,
    },
    {
      nama: 'KAESIH',
      nikText: '320533410758******',
      hubungan: 'Istri/suami',
      tglLahir: '01-07-1958',
      disabled: false,
    },
  ],
  disabledPrograms = [],
  responseSequence = [
    'check_circle Berhasil Data berhasil diusulkan 5/12/2026, 14.50 WIB Tutup',
    'check_circle Berhasil Data berhasil diusulkan 5/12/2026, 14.51 WIB Tutup',
  ],
} = {}) {
  let nikValue = '';
  let searched = false;
  let usulkanAvailable = false;
  let mainModalOpen = false;
  let confirmDialogOpen = false;
  let activeResponses = [];
  const checkedMembers = new Set();
  const checkedPrograms = new Set();
  const disabledProgSet = new Set(disabledPrograms);
  const events = [];

  const isSubmitEnabled = () => checkedMembers.size > 0 && checkedPrograms.size > 0;

  const makeDialogList = () => {
    const list = [];
    if (mainModalOpen) list.push({ kind: 'main' });
    if (confirmDialogOpen) list.push({ kind: 'confirm' });
    for (let i = 0; i < activeResponses.length; i++) {
      list.push({ kind: 'resp', text: activeResponses[i], respIdx: i });
    }
    return list;
  };

  const makeButtonLoc = (labelText, scopeKind = 'page') => {
    const isVisible = () => {
      if (labelText === 'Cari') return true;
      if (labelText === 'Reset') return searched;
      if (labelText === 'Usulkan') {
        if (scopeKind === 'mainDialog') return mainModalOpen;
        return usulkanAvailable && !mainModalOpen;
      }
      if (labelText === 'Batal') return mainModalOpen;
      if (labelText === 'Kembali') return confirmDialogOpen;
      if (labelText === 'Ya, lanjutkan') return confirmDialogOpen;
      if (labelText === 'Tutup') return activeResponses.length > 0;
      return false;
    };

    const isDisabled = () => {
      if (labelText === 'Usulkan' && scopeKind === 'mainDialog') {
        return !isSubmitEnabled();
      }
      return false;
    };

    const doClick = async () => {
      events.push(`btn:${scopeKind}:${labelText}`);
      if (labelText === 'Cari') {
        searched = true;
        if (searchErrorDialog) {
          activeResponses = [searchErrorDialog];
          usulkanAvailable = false;
        } else {
          usulkanAvailable = Boolean(validSearch);
        }
      } else if (labelText === 'Reset') {
        searched = false;
        usulkanAvailable = false;
        nikValue = '';
      } else if (labelText === 'Usulkan' && scopeKind !== 'mainDialog') {
        mainModalOpen = true;
      } else if (labelText === 'Usulkan' && scopeKind === 'mainDialog') {
        confirmDialogOpen = true;
      } else if (labelText === 'Batal') {
        mainModalOpen = false;
        checkedMembers.clear();
        checkedPrograms.clear();
      } else if (labelText === 'Kembali') {
        confirmDialogOpen = false;
      } else if (labelText === 'Ya, lanjutkan') {
        confirmDialogOpen = false;
        activeResponses = [...responseSequence];
      } else if (labelText === 'Tutup') {
        if (activeResponses.length > 0) {
          activeResponses.pop();
        }
      }
    };

    const obj = {
      isVisible: async () => isVisible(),
      isDisabled: async () => isDisabled(),
      waitFor: async ({ state } = {}) => {
        if (state === 'visible' && !isVisible()) throw new Error(`${labelText} not visible`);
      },
      click: doClick,
      first: () => obj,
      last: () => obj,
    };
    return obj;
  };

  const makeDialogLocator = (filterRegex = null) => {
    const getMatches = () => {
      const all = makeDialogList();
      if (!filterRegex) return all;
      return all.filter((d) => {
        if (d.kind === 'main') return filterRegex.test('Pengusulan Bansos Daftar Anggota Keluarga PILIH PERWAKILAN BANSOS');
        if (d.kind === 'confirm') return filterRegex.test('info Konfirmasi Saya bertanggung jawab atas pengusulan bansos ini! Kembali Ya, lanjutkan');
        return filterRegex.test(d.text);
      });
    };

    const makeTrLocator = () => ({
      count: async () => (mainModalOpen ? modalRows.length : 0),
      nth: (i) => {
        const r = modalRows[i];
        const rowStr = `${r.nama} ${r.nikText} ${r.hubungan} ${r.tglLahir} GARUT`;
        const chk = {
          count: async () => 1,
          isDisabled: async () => Boolean(r.disabled),
          isChecked: async () => checkedMembers.has(i),
          scrollIntoViewIfNeeded: async () => {},
          check: async () => {
            if (r.disabled) throw new Error('disabled');
            checkedMembers.add(i);
            events.push(`member_check:${r.nama}`);
          },
          click: async () => {
            if (!r.disabled) checkedMembers.add(i);
          },
          first: () => chk,
        };
        return {
          innerText: async () => rowStr,
          locator: (sel) => {
            if (sel === 'td') {
              const cells = ['', r.nama, r.nikText, r.hubungan, r.tglLahir];
              return {
                count: async () => cells.length,
                nth: (cIdx) => ({ innerText: async () => cells[cIdx] || '' }),
              };
            }
            if (sel === 'input[type="checkbox"]') return chk;
            return { count: async () => 0 };
          },
        };
      },
    });

    const nodeFor = (idx) => {
      const dlg = getMatches()[idx];
      const text = !dlg
        ? ''
        : dlg.kind === 'main'
          ? 'Pengusulan Bansos Daftar Anggota Keluarga PILIH PERWAKILAN BANSOS Batal Usulkan'
          : dlg.kind === 'confirm'
            ? 'Konfirmasi Saya bertanggung jawab atas pengusulan bansos ini! Kembali Ya, lanjutkan'
            : dlg.text;
      return {
        isVisible: async () => Boolean(dlg),
        waitFor: async ({ state } = {}) => {
          if (state === 'visible' && !dlg) throw new Error('dialog not visible');
        },
        innerText: async () => text,
        locator: (sel) => {
          if (sel === 'table tbody tr') return makeTrLocator();
          if (sel === '.MuiFormControlLabel-root') {
            return {
              filter: ({ hasText }) => {
                const prog = hasText.test('PKH') ? 'PKH' : hasText.test('SEMBAKO') ? 'SEMBAKO' : '';
                const exists = mainModalOpen && Boolean(prog);
                const chk = {
                  count: async () => (exists ? 1 : 0),
                  isDisabled: async () => disabledProgSet.has(prog),
                  isChecked: async () => checkedPrograms.has(prog),
                  scrollIntoViewIfNeeded: async () => {},
                  check: async () => {
                    checkedPrograms.add(prog);
                    events.push(`program_check:${prog}`);
                  },
                  first: () => chk,
                };
                return { first: () => ({ locator: () => chk }) };
              },
            };
          }
          const btnMatch = sel.match(/button:has-text\("([^"]+)"\)/);
          if (btnMatch) {
            return makeButtonLoc(btnMatch[1], dlg?.kind === 'main' ? 'mainDialog' : dlg?.kind || 'dialog');
          }
          return { count: async () => 0, first: () => ({ count: async () => 0 }) };
        },
      };
    };

    return {
      count: async () => getMatches().length,
      nth: (i) => nodeFor(i),
      first: () => nodeFor(0),
      last: () => nodeFor(Math.max(0, getMatches().length - 1)),
      filter: ({ hasText }) => makeDialogLocator(hasText),
    };
  };

  const page = {
    _events: events,
    _state: () => ({ nikValue, searched, usulkanAvailable, mainModalOpen, confirmDialogOpen, activeResponses }),
    waitForTimeout: async () => {},
    screenshot: async () => {},
    isClosed: () => false,
    locator: (sel) => {
      if (sel === '.MuiFormControl-root') {
        return {
          filter: ({ has }) => {
            const inp = {
              isVisible: async () => true,
              click: async () => {},
              fill: async (v) => {
                nikValue = v;
                events.push(`nik_fill:${v}`);
              },
              first: () => inp,
            };
            return { first: () => ({ locator: () => inp }) };
          },
        };
      }
      if (sel === '.MuiDialog-root') {
        return makeDialogLocator(null);
      }
      const btnMatch = sel.match(/button:has-text\("([^"]+)"\)/);
      if (btnMatch) {
        return makeButtonLoc(btnMatch[1], 'page');
      }
      return { count: async () => 0 };
    },
  };

  return page;
}

test('mapProgramUsulanBansos hanya memetakan PKH & SEMBAKO/BPNT, menolak PBI-JK', () => {
  assert.equal(mapProgramUsulanBansos('PKH', 1), 'PKH');
  assert.equal(mapProgramUsulanBansos('Program Keluarga Harapan (PKH)', 0), 'PKH');
  assert.equal(mapProgramUsulanBansos('SEMBAKO / BPNT', 2), 'SEMBAKO');
  assert.equal(mapProgramUsulanBansos('BPNT', 0), 'SEMBAKO');
  assert.equal(mapProgramUsulanBansos('PBI-JK', 5), '');
  assert.equal(mapProgramUsulanBansos('PBI JKN KIS', 0), '');
});

test('matchUsulanBansosModalRow mencocokkan NIK masking 12 digit + Nama serta mendeteksi disabled', () => {
  const rows = [
    { index: 0, text: 'SULAEMAN 320533180151****** Kepala Keluarga 18-01-1951', nama: 'SULAEMAN', nikPrefix12: '320533180151', tglLahir: '18-01-1951', disabled: true },
    { index: 1, text: 'KAESIH 320533410758****** Istri/suami 01-07-1958', nama: 'KAESIH', nikPrefix12: '320533410758', tglLahir: '01-07-1958', disabled: false },
  ];

  const m1 = matchUsulanBansosModalRow(rows, {
    nik: '3205334107580012',
    nama: 'Kaesih',
    tanggal_lahir: '1958-07-01',
  });
  assert.equal(m1.matched?.index, 1);
  assert.equal(m1.matched?.disabled, false);

  const m2 = matchUsulanBansosModalRow(rows, {
    nik: '3205331801510001',
    nama: 'SULAEMAN',
  });
  assert.equal(m2.matched?.index, 0);
  assert.equal(m2.matched?.disabled, true);

  const m3 = matchUsulanBansosModalRow(rows, {
    nik: '3205339999990001',
    nama: 'TIDAK ADA',
  });
  assert.equal(m3.matched, null);
});

test('classifySiksUsulanResponse memetakan Berhasil, SV-DTSENBE-APU-19 & SV-DTSENBE-APU-18 ke synced, lainnya hold_manual', () => {
  assert.deepEqual(
    classifySiksUsulanResponse('check_circle Berhasil Data berhasil diusulkan 5/12/2026, 14.50 WIB Tutup').outcome,
    'synced'
  );
  const r19 = classifySiksUsulanResponse('report_problem Peringatan Data sudah diusulkan pada periode ini Kode: SV-DTSENBE-APU-19 Tutup');
  assert.equal(r19.outcome, 'synced');
  assert.equal(r19.code, 'SV-DTSENBE-APU-19');

  const r18 = classifySiksUsulanResponse('report_problem Peringatan NOKK 3205331612071667 masih penerima aktif PKH Kode: SV-DTSENBE-APU-18 Tutup');
  assert.equal(r18.outcome, 'synced');
  assert.equal(r18.code, 'SV-DTSENBE-APU-18');

  const warn = classifySiksUsulanResponse('report_problem Peringatan NIK tidak padan Dukcapil Kode: SV-DTSENBE-APU-99 Tutup');
  assert.equal(warn.outcome, 'hold_manual');
  assert.equal(warn.code, 'SV-DTSENBE-APU-99');
});

test('applyLogLineToProgress melacak baris log Usulan Bansos dengan benar', () => {
  const prog = createBridgeProgress(3);
  applyLogLineToProgress(prog, '[2026-12-05T08:00:00Z] INFO  Antrean SINDEN ditemukan: 2 Usulan Bansos (periode: 12/2026)');
  assert.equal(prog.total, 2);
  applyLogLineToProgress(prog, '[2026-12-05T08:00:01Z] INFO  --- [1/2] Usulan #77 | NIK 320533******0012 | KAESIH (PKH) ---');
  assert.equal(prog.currentIndex, 1);
  assert.equal(prog.currentNama, 'KAESIH (PKH)');
  applyLogLineToProgress(prog, '[2026-12-05T08:00:05Z] INFO  Selesai Usulan Bansos #77 (320533******0012) status=synced | code=OK');
  assert.equal(prog.succeeded, 1);
  assert.equal(prog.completed, 1);
  assert.equal(prog.remaining, 1);
});

test('UsulanBansosFiller Dry-Run mencentang warga & program lalu Batal + Reset tanpa konfirmasi', async () => {
  const filler = new UsulanBansosFiller({ stepTimeoutMs: 5000 });
  const page = createMockSiksUsulanPage();
  const res = await filler.processItem(
    page,
    { usulan_id: 1, nik: '3205334107580012', nama: 'KAESIH', siks_program_target: 'PKH' },
    { dryRun: true }
  );

  assert.equal(res.outcome, 'dry_run_ok');
  assert.ok(page._events.includes('member_check:KAESIH'));
  assert.ok(page._events.includes('program_check:PKH'));
  assert.ok(!page._events.some((e) => e.includes('Ya, lanjutkan')), 'Dry-run tidak boleh klik Ya, lanjutkan');
  assert.ok(page._events.some((e) => e.endsWith(':Batal')));
  assert.ok(page._events.includes('btn:page:Reset'));
  assert.equal(page._state().mainModalOpen, false);
  assert.equal(page._state().searched, false);
});

test('UsulanBansosFiller Auto-Submit menutup 2x stacked alert Berhasil + Reset bersih', async () => {
  const filler = new UsulanBansosFiller({ stepTimeoutMs: 5000 });
  const page = createMockSiksUsulanPage({
    responseSequence: [
      'check_circle Berhasil Data berhasil diusulkan 5/12/2026, 14.50 WIB Tutup',
      'check_circle Berhasil Data berhasil diusulkan 5/12/2026, 14.51 WIB Tutup',
    ],
  });

  const res = await filler.processItem(
    page,
    { usulan_id: 2, nik: '3205334107580012', nama: 'KAESIH', siks_program_target: 'PKH' },
    { dryRun: false }
  );

  assert.equal(res.outcome, 'synced');
  assert.equal(res.code, 'OK');
  assert.equal(page._state().activeResponses.length, 0, 'Kedua alert Berhasil wajib ditutup');
  assert.equal(page._state().searched, false, 'Halaman wajib di-Reset');
});

test('UsulanBansosFiller SV-DTSENBE-APU-19 & SV-DTSENBE-APU-18 mengembalikan outcome synced', async () => {
  const filler = new UsulanBansosFiller({ stepTimeoutMs: 5000 });

  const page19 = createMockSiksUsulanPage({
    responseSequence: ['report_problem Peringatan Data sudah diusulkan pada periode ini Kode: SV-DTSENBE-APU-19 Tutup'],
  });
  const res19 = await filler.processItem(
    page19,
    { usulan_id: 3, nik: '3205334107580012', nama: 'KAESIH', siks_program_target: 'PKH' }
  );
  assert.equal(res19.outcome, 'synced');
  assert.equal(res19.code, 'SV-DTSENBE-APU-19');

  const page18 = createMockSiksUsulanPage({
    responseSequence: ['report_problem Peringatan NOKK 3205331612071667 masih penerima aktif PKH Kode: SV-DTSENBE-APU-18 Tutup'],
  });
  const res18 = await filler.processItem(
    page18,
    { usulan_id: 4, nik: '3205334107580012', nama: 'KAESIH', siks_program_target: 'SEMBAKO' }
  );
  assert.equal(res18.outcome, 'synced');
  assert.equal(res18.code, 'SV-DTSENBE-APU-18');
});

test('UsulanBansosFiller melempar UsulanBansosHoldError saat NIK invalid atau checkbox anggota disabled', async () => {
  const filler = new UsulanBansosFiller({ stepTimeoutMs: 5000 });

  const pageInvalid = createMockSiksUsulanPage({ validSearch: false });
  await assert.rejects(
    () =>
      filler.processItem(pageInvalid, {
        usulan_id: 5,
        nik: '3205334107580013',
        nama: 'KAESIH',
        siks_program_target: 'PKH',
      }),
    (err) => err instanceof UsulanBansosHoldError && /tidak ditemukan/i.test(err.message)
  );

  const pageDisabled = createMockSiksUsulanPage({
    modalRows: [
      {
        nama: 'KAESIH',
        nikText: '320533410758******',
        hubungan: 'Istri/suami',
        tglLahir: '01-07-1958',
        disabled: true,
      },
    ],
  });
  await assert.rejects(
    () =>
      filler.processItem(pageDisabled, {
        usulan_id: 6,
        nik: '3205334107580012',
        nama: 'KAESIH',
        siks_program_target: 'PKH',
      }),
    (err) => err instanceof UsulanBansosHoldError && /nonaktif/i.test(err.message)
  );
});

test('selectUsulanBansosPage tidak pernah memilih tab SINDEN /usulan-bansos', () => {
  const sindenTab = { url: () => 'https://sinden.pasirlangu.desa.id/usulan-bansos', isClosed: () => false };
  const siksOtherTab = { url: () => 'https://siks.kemensos.go.id/dtsen-list-pemutakhiran-bps-form', isClosed: () => false };
  const siksUsulanTab = { url: () => 'https://siks.kemensos.go.id/usulan-bansos', isClosed: () => false };

  const onlySinden = selectUsulanBansosPage([sindenTab]);
  assert.equal(onlySinden.page, null);
  assert.equal(onlySinden.needsGoto, true);

  const withSiksOther = selectUsulanBansosPage([sindenTab, siksOtherTab]);
  assert.equal(withSiksOther.page, siksOtherTab);
  assert.equal(withSiksOther.needsGoto, true);

  const withSiksUsulan = selectUsulanBansosPage([sindenTab, siksOtherTab, siksUsulanTab]);
  assert.equal(withSiksUsulan.page, siksUsulanTab);
  assert.equal(withSiksUsulan.needsGoto, false);
});

test('UsulanBansosFiller.ensureUsulanBansosPage membuka tab baru ke siks.kemensos.go.id saat hanya tab SINDEN yang terbuka', async () => {
  let sindenTouched = false;
  const sindenTab = {
    url: () => 'https://sinden.pasirlangu.desa.id/usulan-bansos',
    isClosed: () => false,
    goto: async () => {
      sindenTouched = true;
    },
    bringToFront: async () => {
      sindenTouched = true;
    },
  };

  let createdUrl = '';
  const gotoCalls = [];
  const newSiksPage = createMockSiksUsulanPage();
  newSiksPage.url = () => createdUrl || 'about:blank';
  newSiksPage.goto = async (url) => {
    gotoCalls.push(url);
    createdUrl = url;
  };
  newSiksPage.bringToFront = async () => {};

  let newPageCalls = 0;
  const mockContext = {
    pages: () => [sindenTab],
    newPage: async () => {
      newPageCalls++;
      return newSiksPage;
    },
  };

  const filler = new UsulanBansosFiller({
    stepTimeoutMs: 5000,
    siksUsulanBansosUrl: 'https://siks.kemensos.go.id/usulan-bansos',
  });

  const page = await filler.ensureUsulanBansosPage(mockContext);
  assert.equal(newPageCalls, 1);
  assert.deepEqual(gotoCalls, ['https://siks.kemensos.go.id/usulan-bansos']);
  assert.equal(page, newSiksPage);
  assert.equal(sindenTouched, false, 'Tab SINDEN tidak boleh dinavigasi atau diambil alih');
});
