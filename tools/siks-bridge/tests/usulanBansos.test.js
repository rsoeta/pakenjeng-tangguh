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
  formatSiksApu18Reason,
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

test('classifySiksUsulanResponse memetakan Berhasil & SV-DTSENBE-APU-19 ke synced, SV-DTSENBE-APU-18 ke rejected, lainnya hold_manual', () => {
  assert.deepEqual(
    classifySiksUsulanResponse('check_circle Berhasil Data berhasil diusulkan 5/12/2026, 14.50 WIB Tutup').outcome,
    'synced'
  );
  const r19 = classifySiksUsulanResponse('report_problem Peringatan Data sudah diusulkan pada periode ini Kode: SV-DTSENBE-APU-19 Tutup');
  assert.equal(r19.outcome, 'synced');
  assert.equal(r19.code, 'SV-DTSENBE-APU-19');

  const r18 = classifySiksUsulanResponse('report_problem Peringatan NOKK 3205331612071667 masih penerima aktif PKH Kode: SV-DTSENBE-APU-18 Tutup');
  assert.equal(r18.outcome, 'rejected');
  assert.equal(r18.code, 'SV-DTSENBE-APU-18');

  const warn = classifySiksUsulanResponse('report_problem Peringatan NIK tidak padan Dukcapil Kode: SV-DTSENBE-APU-99 Tutup');
  assert.equal(warn.outcome, 'hold_manual');
  assert.equal(warn.code, 'SV-DTSENBE-APU-99');
});

test('formatSiksApu18Reason membentuk alasan penolakan dengan detail No. KK dan program aktif dari SIKS-NG', () => {
  assert.equal(
    formatSiksApu18Reason('Peringatan NOKK 3205331812070587 masih penerima aktif PKH Kode: SV-DTSENBE-APU-18 5/12/2026, 16.24 WIB Tutup'),
    '(No. KK 3205331812070587) Masih penerima aktif PKH di SIKS-NG'
  );
  assert.equal(
    formatSiksApu18Reason('Peringatan masih penerima aktif SEMBAKO Kode: SV-DTSENBE-APU-18', '3205332004090001', 'PKH'),
    '(No. KK 3205332004090001) Masih penerima aktif SEMBAKO di SIKS-NG'
  );
  assert.equal(
    formatSiksApu18Reason('Peringatan masih penerima aktif Kode: SV-DTSENBE-APU-18', '', 'PKH'),
    'Masih penerima aktif PKH di SIKS-NG'
  );
});

test('applyLogLineToProgress melacak baris log Usulan Bansos dengan benar', () => {
  const prog = createBridgeProgress(3);
  applyLogLineToProgress(prog, '[2026-12-05T08:00:00Z] INFO  Antrean SINDEN ditemukan: 3 Usulan Bansos (periode: 12/2026)');
  assert.equal(prog.total, 3);
  applyLogLineToProgress(prog, '[2026-12-05T08:00:01Z] INFO  --- [1/3] Usulan #77 | NIK 320533******0012 | KAESIH (PKH) ---');
  assert.equal(prog.currentIndex, 1);
  assert.equal(prog.currentNama, 'KAESIH (PKH)');
  applyLogLineToProgress(prog, '[2026-12-05T08:00:05Z] INFO  Selesai Usulan Bansos #77 (320533******0012) status=synced | code=OK');
  assert.equal(prog.succeeded, 1);
  assert.equal(prog.completed, 1);
  assert.equal(prog.remaining, 2);
  applyLogLineToProgress(prog, '[2026-12-05T08:00:09Z] WARN  Selesai Usulan Bansos #78 (320533******0001) status=rejected | code=SV-DTSENBE-APU-18 | ditolak=true | wa=sent');
  assert.equal(prog.holdManual, 1);
  assert.equal(prog.completed, 2);
  assert.equal(prog.remaining, 1);
  assert.equal(prog.currentStep, 'Ditolak SIKS-NG');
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

test('UsulanBansosFiller SV-DTSENBE-APU-19 mengembalikan outcome synced & SV-DTSENBE-APU-18 mengembalikan outcome rejected', async () => {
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
    { usulan_id: 4, nik: '3205334107580012', no_kk: '3205331612071667', nama: 'KAESIH', siks_program_target: 'SEMBAKO' }
  );
  assert.equal(res18.outcome, 'rejected');
  assert.equal(res18.code, 'SV-DTSENBE-APU-18');
  assert.equal(res18.alasan, '(No. KK 3205331612071667) Masih penerima aktif PKH di SIKS-NG');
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

test('extractModalMemberRows membaca tabel 9 kolom SIKS-NG dengan PERWAKILAN BANSOS terisi & memproses IIT hingga sukses', async () => {
  const headers = [
    'PILIH',
    'PERWAKILAN BANSOS',
    'NAMA PENERIMA',
    'NIK',
    'HUBUNGAN KELUARGA',
    'TGL LAHIR',
    'TEMPAT LAHIR',
    'USIA',
    'PEKERJAAN',
  ];
  const filler = new UsulanBansosFiller({ stepTimeoutMs: 5000 });
  const basePage = createMockSiksUsulanPage();
  const baseDlgLocator = basePage.locator('.MuiDialog-root');

  let checkedIit = false;
  const trNode = {
    innerText: async () => 'SEMBAKO IIT 320533540261****** content_copy Kepala Keluarga 14-02-1961 GARUT 65 Tahun Belum ditentukan',
    locator: (sel) => {
      if (sel === 'td') {
        const cells = [
          '',
          'SEMBAKO',
          'IIT',
          '320533540261****** content_copy',
          'Kepala Keluarga',
          '14-02-1961',
          'GARUT',
          '65 Tahun',
          'Belum ditentukan',
        ];
        return {
          count: async () => cells.length,
          nth: (idx) => ({ innerText: async () => cells[idx] || '' }),
        };
      }
      if (sel === 'input[type="checkbox"]') {
        const chk = {
          count: async () => 1,
          isDisabled: async () => false,
          isChecked: async () => checkedIit,
          scrollIntoViewIfNeeded: async () => {},
          check: async () => {
            checkedIit = true;
            basePage._events.push('member_check:IIT');
          },
          click: async () => {
            checkedIit = true;
          },
          first: () => chk,
        };
        return chk;
      }
      return { count: async () => 0 };
    },
  };

  const mockDialog9Cols = {
    locator: (sel) => {
      if (sel === 'table thead th') {
        return {
          count: async () => headers.length,
          nth: (h) => ({ innerText: async () => headers[h] }),
        };
      }
      if (sel === 'table tbody tr') {
        return {
          count: async () => 1,
          nth: () => trNode,
        };
      }
      return baseDlgLocator.first().locator(sel);
    },
  };

  const extracted = await filler.extractModalMemberRows(mockDialog9Cols);
  assert.equal(extracted.length, 1);
  assert.equal(extracted[0].nama, 'IIT');
  assert.equal(extracted[0].nikPrefix12, '320533540261');
  assert.equal(extracted[0].tglLahir, '14-02-1961');

  // Pastikan juga jalan penuh via processItem
  let searched = false;
  let usulkanAvail = false;
  let modalOpen = false;
  let checkedProg = false;
  const fullPage = {
    waitForTimeout: async () => {},
    screenshot: async () => {},
    isClosed: () => false,
    locator: (sel) => {
      if (sel === '.MuiFormControl-root') {
        const inp = { isVisible: async () => true, click: async () => {}, fill: async () => {}, first: () => inp };
        return { filter: () => ({ first: () => ({ locator: () => inp }) }) };
      }
      if (sel === '.MuiDialog-root') {
        const makeNode = (kind) => ({
          isVisible: async () => (kind === 'main' ? modalOpen : false),
          waitFor: async ({ state } = {}) => {
            if (state === 'visible' && !modalOpen) throw new Error('not visible');
          },
          innerText: async () => (kind === 'main' ? 'Pengusulan Bansos Daftar Anggota Keluarga PILIH PERWAKILAN BANSOS' : ''),
          locator: (innerSel) => {
            if (innerSel === 'table thead th') {
              return { count: async () => headers.length, nth: (h) => ({ innerText: async () => headers[h] }) };
            }
            if (innerSel === 'table tbody tr') {
              return { count: async () => (modalOpen ? 1 : 0), nth: () => trNode };
            }
            if (innerSel === '.MuiFormControlLabel-root') {
              const chk = {
                count: async () => 1,
                isDisabled: async () => false,
                isChecked: async () => checkedProg,
                scrollIntoViewIfNeeded: async () => {},
                check: async () => {
                  checkedProg = true;
                },
                first: () => chk,
              };
              return { filter: () => ({ first: () => ({ locator: () => chk }) }) };
            }
            if (/button:has-text\("Usulkan"\)/.test(innerSel)) {
              const btn = {
                isVisible: async () => modalOpen,
                isDisabled: async () => !(checkedIit && checkedProg),
                click: async () => {},
                first: () => btn,
                last: () => btn,
              };
              return btn;
            }
            if (/button:has-text\("Batal"\)/.test(innerSel)) {
              const btn = {
                isVisible: async () => modalOpen,
                click: async () => {
                  modalOpen = false;
                },
                first: () => btn,
                last: () => btn,
              };
              return btn;
            }
            return {
              isVisible: async () => false,
              count: async () => 0,
              first: () => ({ isVisible: async () => false, count: async () => 0 }),
              last: () => ({ isVisible: async () => false, count: async () => 0 }),
            };
          },
        });
        const dlgs = {
          count: async () => (modalOpen ? 1 : 0),
          nth: () => makeNode('main'),
          first: () => makeNode('main'),
          last: () => makeNode('main'),
          filter: ({ hasText }) => {
            const match = modalOpen && hasText.test('Pengusulan Bansos Daftar Anggota Keluarga PILIH PERWAKILAN BANSOS');
            return {
              count: async () => (match ? 1 : 0),
              first: () => (match ? makeNode('main') : makeNode('none')),
              last: () => (match ? makeNode('main') : makeNode('none')),
            };
          },
        };
        return dlgs;
      }
      if (/button:has-text\("Cari"\)/.test(sel)) {
        const b = {
          isVisible: async () => true,
          isDisabled: async () => false,
          waitFor: async () => {},
          click: async () => {
            searched = true;
            usulkanAvail = true;
          },
          first: () => b,
        };
        return b;
      }
      if (/button:has-text\("Usulkan"\)/.test(sel)) {
        const b = {
          isVisible: async () => usulkanAvail && !modalOpen,
          click: async () => {
            modalOpen = true;
          },
          first: () => b,
        };
        return b;
      }
      if (/button:has-text\("Reset"\)/.test(sel)) {
        const b = {
          isVisible: async () => searched,
          click: async () => {
            searched = false;
            usulkanAvail = false;
          },
          first: () => b,
        };
        return b;
      }
      return {
        count: async () => 0,
        isVisible: async () => false,
        first: () => ({ isVisible: async () => false, count: async () => 0 }),
        last: () => ({ isVisible: async () => false, count: async () => 0 }),
      };
    },
  };

  const res = await filler.processItem(
    fullPage,
    { usulan_id: 2142, nik: '3205335402610001', nama: 'IIT', tanggal_lahir: '1961-02-14', siks_program_target: 'PKH' },
    { dryRun: true }
  );
  assert.equal(res.outcome, 'dry_run_ok');
  assert.equal(checkedIit, true);
  assert.equal(checkedProg, true);
});

test('waitForModalMemberRows mengabaikan baris loading dan menunggu data IIT muncul asinkron', async () => {
  const filler = new UsulanBansosFiller({ stepTimeoutMs: 5000 });
  let pollCalls = 0;

  const loadingTr = {
    innerText: async () => 'Memuat data...',
    locator: (sel) => {
      if (sel === 'td') {
        return { count: async () => 1, nth: () => ({ innerText: async () => 'Memuat data...' }) };
      }
      return { count: async () => 0, first: () => ({ count: async () => 0 }) };
    },
  };

  const readyTr = {
    innerText: async () => 'IIT 320533540261****** Kepala Keluarga 14-02-1961 GARUT',
    locator: (sel) => {
      if (sel === 'td') {
        const cells = ['', '', 'IIT', '320533540261****** content_copy', 'Kepala Keluarga', '14-02-1961'];
        return { count: async () => cells.length, nth: (idx) => ({ innerText: async () => cells[idx] || '' }) };
      }
      if (sel === 'input[type="checkbox"]') {
        const chk = { count: async () => 1, isDisabled: async () => false, first: () => chk };
        return chk;
      }
      return { count: async () => 0 };
    },
  };

  const modalDialog = {
    locator: (sel) => {
      if (sel === 'table thead th') return { count: async () => 0 };
      if (sel === 'table tbody tr') {
        pollCalls++;
        const loaded = pollCalls >= 3;
        return {
          count: async () => 1,
          nth: () => (loaded ? readyTr : loadingTr),
        };
      }
      return { count: async () => 0 };
    },
  };

  const rows = await filler.waitForModalMemberRows(modalDialog, { waitForTimeout: async () => {} }, 3000);
  assert.equal(pollCalls, 3);
  assert.equal(rows.length, 1);
  assert.equal(rows[0].nama, 'IIT');
  assert.equal(rows[0].nikPrefix12, '320533540261');
});

test('processItem memanggil scroll horizontal DataGrid agar tombol Usulkan terlihat di layar sempit', async () => {
  const filler = new UsulanBansosFiller({ stepTimeoutMs: 5000 });
  const basePage = createMockSiksUsulanPage();
  let scrolledRight = false;
  let evaluateCalls = 0;

  const narrowPage = {
    ...basePage,
    evaluate: async () => {
      evaluateCalls++;
      scrolledRight = true;
    },
    locator: (sel) => {
      if (sel === 'button:has-text("Usulkan")') {
        const orig = basePage.locator(sel);
        return {
          ...orig,
          isVisible: async () => (scrolledRight ? orig.isVisible() : false),
          first: () => ({
            ...orig.first(),
            isVisible: async () => (scrolledRight ? orig.first().isVisible() : false),
          }),
        };
      }
      return basePage.locator(sel);
    },
  };

  const res = await filler.processItem(
    narrowPage,
    { usulan_id: 2146, nik: '3205334107580012', nama: 'KAESIH', siks_program_target: 'PKH' },
    { dryRun: true }
  );

  assert.ok(evaluateCalls >= 1, 'Harus memanggil page.evaluate untuk menggeser DataGrid ke kanan');
  assert.equal(scrolledRight, true);
  assert.equal(res.outcome, 'dry_run_ok');
});

test('waitForModalMemberMatch menunggu data KK lama (stale) terganti menjadi warga target (AI DARLIAH -> MITA LUSIANI)', async () => {
  const filler = new UsulanBansosFiller({ stepTimeoutMs: 5000 });
  let pollCalls = 0;

  const makeTr = (nama, nikText, hubungan, tglLahir) => ({
    innerText: async () => `${nama} ${nikText} content_copy ${hubungan} ${tglLahir} GARUT`,
    locator: (sel) => {
      if (sel === 'td') {
        const cells = ['', '', nama, `${nikText} content_copy`, hubungan, tglLahir];
        return { count: async () => cells.length, nth: (idx) => ({ innerText: async () => cells[idx] || '' }) };
      }
      if (sel === 'input[type="checkbox"]') {
        const chk = { count: async () => 1, isDisabled: async () => false, first: () => chk };
        return chk;
      }
      return { count: async () => 0 };
    },
  });

  const staleRows = [
    makeTr('AI DARLIAH', '320533710303******', 'Istri/suami', '31-03-2003'),
    makeTr('ALDI ROY', '320533240400******', 'Kepala Keluarga', '24-04-2000'),
  ];
  const freshRows = [
    makeTr('MITA LUSIANI', '320533490304******', 'Istri/suami', '28-06-2000'),
    makeTr('ROSADI', '320533010799******', 'Kepala Keluarga', '01-07-1999'),
  ];

  const modalDialog = {
    locator: (sel) => {
      if (sel === 'table thead th') return { count: async () => 0 };
      if (sel === 'table tbody tr') {
        pollCalls++;
        const activeRows = pollCalls >= 3 ? freshRows : staleRows;
        return {
          count: async () => activeRows.length,
          nth: (i) => activeRows[i],
        };
      }
      return { count: async () => 0 };
    },
  };

  const result = await filler.waitForModalMemberMatch(
    modalDialog,
    { waitForTimeout: async () => {} },
    { usulan_id: 2145, nik: '3205334903040001', nama: 'MITA LUSIANI', tanggal_lahir: '2000-06-28' },
    3000
  );

  assert.equal(pollCalls, 3);
  assert.ok(result.matched, 'Harus menemukan MITA LUSIANI setelah modal mengganti data stale');
  assert.equal(result.matched.nama, 'mita lusiani');
  assert.equal(result.reason, 'nik12+nama');
});

test('processItem menutup modal stale (Batal) lalu membuka ulang Usulkan saat SIKS-NG off-by-one', async () => {
  const filler = new UsulanBansosFiller({ stepTimeoutMs: 500 });
  let searched = false;
  let usulkanAvail = false;
  let mainModalOpen = false;
  let mainUsulkanClicks = 0;
  let batalClicks = 0;
  let checkedMita = false;
  let checkedPkh = false;
  let datagridRowSelected = false;

  const makeTr = (nama, nikText, hubungan, tglLahir, onCheck) => ({
    innerText: async () => `${nama} ${nikText} content_copy ${hubungan} ${tglLahir} GARUT`,
    locator: (sel) => {
      if (sel === 'td') {
        const cells = ['', '', nama, `${nikText} content_copy`, hubungan, tglLahir];
        return { count: async () => cells.length, nth: (idx) => ({ innerText: async () => cells[idx] || '' }) };
      }
      if (sel === 'input[type="checkbox"]') {
        const chk = {
          count: async () => 1,
          isDisabled: async () => false,
          isChecked: async () => (onCheck ? onCheck.checked : false),
          scrollIntoViewIfNeeded: async () => {},
          check: async () => {
            if (onCheck) onCheck.checked = true;
          },
          click: async () => {
            if (onCheck) onCheck.checked = true;
          },
          first: () => chk,
        };
        return chk;
      }
      return { count: async () => 0 };
    },
  });

  const mitaCheckState = {
    get checked() {
      return checkedMita;
    },
    set checked(v) {
      checkedMita = v;
    },
  };

  const staleTr = makeTr('AI DARLIAH', '320533710303******', 'Istri/suami', '31-03-2003');
  const freshTr = makeTr('MITA LUSIANI', '320533490304******', 'Istri/suami', '28-06-2000', mitaCheckState);

  const page = {
    waitForTimeout: async () => {},
    screenshot: async () => {},
    evaluate: async () => {},
    isClosed: () => false,
    locator: (sel) => {
      if (sel === '.MuiFormControl-root') {
        const inp = { isVisible: async () => true, click: async () => {}, fill: async () => {}, first: () => inp };
        return { filter: () => ({ first: () => ({ locator: () => inp }) }) };
      }
      if (sel.includes('.MuiDataGrid-cell')) {
        const cell = {
          isVisible: async () => searched,
          click: async () => {
            datagridRowSelected = true;
          },
          first: () => cell,
        };
        return cell;
      }
      if (sel === '.MuiDialog-root') {
        const node = {
          isVisible: async () => mainModalOpen,
          waitFor: async ({ state } = {}) => {
            if (state === 'visible' && !mainModalOpen) throw new Error('modal not visible');
          },
          innerText: async () => (mainModalOpen ? 'Pengusulan Bansos Daftar Anggota Keluarga' : ''),
          locator: (innerSel) => {
            if (innerSel === 'table thead th') return { count: async () => 0 };
            if (innerSel === 'table tbody tr') {
              const activeTr = mainUsulkanClicks >= 2 ? freshTr : staleTr;
              return { count: async () => (mainModalOpen ? 1 : 0), nth: () => activeTr };
            }
            if (innerSel === '.MuiFormControlLabel-root') {
              const chk = {
                count: async () => 1,
                isDisabled: async () => false,
                isChecked: async () => checkedPkh,
                scrollIntoViewIfNeeded: async () => {},
                check: async () => {
                  checkedPkh = true;
                },
                first: () => chk,
              };
              return { filter: () => ({ first: () => ({ locator: () => chk }) }) };
            }
            if (/button:has-text\("Batal"\)/.test(innerSel)) {
              const b = {
                isVisible: async () => mainModalOpen,
                click: async () => {
                  batalClicks++;
                  mainModalOpen = false;
                },
                first: () => b,
                last: () => b,
              };
              return b;
            }
            if (/button:has-text\("Usulkan"\)/.test(innerSel)) {
              const b = {
                isVisible: async () => mainModalOpen,
                isDisabled: async () => !(checkedMita && checkedPkh),
                click: async () => {},
                first: () => b,
                last: () => b,
              };
              return b;
            }
            return {
              count: async () => 0,
              isVisible: async () => false,
              first: () => ({ count: async () => 0, isVisible: async () => false }),
              last: () => ({ count: async () => 0, isVisible: async () => false }),
            };
          },
        };
        return {
          count: async () => (mainModalOpen ? 1 : 0),
          nth: () => node,
          first: () => node,
          last: () => node,
          filter: () => ({ count: async () => (mainModalOpen ? 1 : 0), first: () => node, last: () => node }),
        };
      }
      if (/button:has-text\("Cari"\)/.test(sel)) {
        const b = { isVisible: async () => true, isDisabled: async () => false, waitFor: async () => {}, click: async () => { searched = true; usulkanAvail = true; }, first: () => b };
        return b;
      }
      if (/button:has-text\("Usulkan"\)/.test(sel)) {
        const b = {
          isVisible: async () => usulkanAvail && !mainModalOpen,
          waitFor: async () => {},
          click: async () => {
            mainUsulkanClicks++;
            mainModalOpen = true;
          },
          first: () => b,
        };
        return b;
      }
      if (/button:has-text\("Batal"\)/.test(sel)) {
        const b = {
          isVisible: async () => mainModalOpen,
          click: async () => {
            batalClicks++;
            mainModalOpen = false;
          },
          first: () => b,
          last: () => b,
        };
        return b;
      }
      if (/button:has-text\("Reset"\)/.test(sel)) {
        const b = { isVisible: async () => searched, click: async () => { searched = false; usulkanAvail = false; }, first: () => b };
        return b;
      }
      return {
        count: async () => 0,
        isVisible: async () => false,
        first: () => ({ count: async () => 0, isVisible: async () => false }),
        last: () => ({ count: async () => 0, isVisible: async () => false }),
      };
    },
  };

  const res = await filler.processItem(
    page,
    { usulan_id: 2145, nik: '3205334903040001', nama: 'MITA LUSIANI', tanggal_lahir: '2000-06-28', siks_program_target: 'PKH' },
    { dryRun: true }
  );

  assert.equal(datagridRowSelected, true);
  assert.equal(mainUsulkanClicks, 2, 'Harus membuka ulang tombol Usulkan ke-2 setelah modal ke-1 stale');
  assert.equal(batalClicks, 2, 'Batal ke-1 untuk tutup modal stale, Batal ke-2 untuk akhiri dry-run');
  assert.equal(checkedMita, true);
  assert.equal(checkedPkh, true);
  assert.equal(res.outcome, 'dry_run_ok');
});
