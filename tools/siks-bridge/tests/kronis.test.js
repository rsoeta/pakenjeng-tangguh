import test from 'node:test';
import assert from 'node:assert/strict';
import {
  collectBpsValidationAlerts,
  FailSafeError,
  resolveKepalaKeluargaMember,
  selectKronisInCard,
} from '../src/bpsFormFiller.js';

function createLiveBpsKronisMock({
  initialOuterChecked = ['Tidak Ada'],
  initialModalActive = [],
  failActivationFor = [],
  delayOuterRenderMs = 0,
} = {}) {
  const outerCheckedSet = new Set(initialOuterChecked);
  const modalActiveSet = new Set(initialModalActive);
  const failActivationSet = new Set(failActivationFor);
  const events = [];
  let modalOpen = false;
  let searchQuery = '';

  const baseOuterLabels = [
    { text: 'Tidak Ada', id: '234-1', isTrigger: false },
    { text: 'Hipertensi (tekanan darah tinggi)', id: '234-2', isTrigger: false },
    { text: 'Rematik', id: '234-3', isTrigger: false },
    { text: 'Asma', id: '234-4', isTrigger: false },
    { text: 'Masalah jantung', id: '234-5', isTrigger: false },
  ];

  const modalItems = [
    { text: 'Diabetes (kencing manis)', id: '234-sel-6' },
    { text: 'Tuberculosis (TBC)', id: '234-sel-7' },
    { text: 'Stroke', id: '234-sel-8' },
    { text: 'Kanker atau tumor ganas', id: '234-sel-9' },
    { text: 'Gagal ginjal', id: '234-sel-10' },
    { text: 'Haemophilia', id: '234-sel-11' },
    { text: 'HIV/AIDS', id: '234-sel-12' },
    { text: 'Kolesterol', id: '234-sel-13' },
    { text: 'Sirosis Hati', id: '234-sel-14' },
    { text: 'Thalasemia', id: '234-sel-15' },
    { text: 'Leukimia', id: '234-sel-16' },
    { text: 'Alzheimer', id: '234-sel-17' },
    { text: 'Lainnya', id: '234-sel-18' },
  ];

  // Menyimpan pil modal yang sudah dirender ke kartu luar (seperti v-if slot di BPS)
  const renderedModalOuterPills = new Set(
    modalItems.filter((item) => outerCheckedSet.has(item.text)).map((item) => item.text)
  );

  const getCurrentOuterLabels = () => {
    const dynamic = modalItems
      .filter((item) => renderedModalOuterPills.has(item.text))
      .map((item) => ({ text: item.text, id: item.id, isTrigger: false }));
    const trigger = { text: 'Lainnya', id: '', isTrigger: true };
    return [...baseOuterLabels, ...dynamic, trigger];
  };

  const makeModalOptionsLocator = () => {
    const filtered = () =>
      modalItems.filter((item) => !searchQuery || item.text.toLowerCase().includes(searchQuery.toLowerCase()));

    return {
      count: async () => (modalOpen ? filtered().length : 0),
      nth: (i) => {
        const item = filtered()[i];
        const name = item?.text || '';
        return {
          isVisible: async () => modalOpen && Boolean(name),
          innerText: async () => name,
          scrollIntoViewIfNeeded: async () => {},
          getAttribute: async (attr) => {
            if (attr === 'for') return null; // Persis DOM BPS: label modal tidak memiliki for
            if (attr === 'class') return modalActiveSet.has(name) ? 'options-active' : 'options';
            return null;
          },
          click: async () => {
            events.push(`modal_click:${name}`);
            if (failActivationSet.has(name)) return;
            if (modalActiveSet.has(name)) modalActiveSet.delete(name);
            else modalActiveSet.add(name);
          },
          evaluate: async () => {
            events.push(`modal_eval_click:${name}`);
            if (failActivationSet.has(name)) return;
            if (modalActiveSet.has(name)) modalActiveSet.delete(name);
            else modalActiveSet.add(name);
          },
          locator: () => ({
            first: () => ({
              count: async () => 0, // Persis DOM BPS: tidak ada nested <input> di label modal
              isChecked: async () => {
                throw new Error('isChecked called without nested input');
              },
            }),
          }),
        };
      },
    };
  };

  const modalLocator = {
    first() {
      return this;
    },
    waitFor: async ({ state }) => {
      if (state === 'visible' && !modalOpen) throw new Error('modal not visible');
      if (state === 'hidden' && modalOpen) throw new Error('modal still open');
    },
    locator: (sel) => {
      if (sel.startsWith('input[placeholder^="Cari"]')) {
        return {
          first: () => ({
            isVisible: async () => modalOpen,
            click: async () => events.push('modal_search_click'),
            fill: async (v) => {
              searchQuery = v;
              events.push(`modal_search_fill:${v}`);
            },
            pressSequentially: async (v) => {
              searchQuery = v;
              events.push(`modal_search:${v}`);
            },
            dispatchEvent: async () => {},
          }),
        };
      }
      if (sel.includes('Pilih')) {
        const commitPilih = () => {
          const applyRender = () => {
            for (const item of modalItems) {
              if (modalActiveSet.has(item.text)) {
                renderedModalOuterPills.add(item.text);
                outerCheckedSet.add(item.text);
              }
            }
          };
          modalOpen = false;
          searchQuery = '';
          if (delayOuterRenderMs > 0) {
            setTimeout(applyRender, delayOuterRenderMs);
          } else {
            applyRender();
          }
        };
        const btn = {
          waitFor: async () => {},
          scrollIntoViewIfNeeded: async () => {},
          isVisible: async () => modalOpen,
          click: async () => {
            events.push('modal_pilih');
            commitPilih();
          },
          evaluate: async () => {
            events.push('modal_pilih_eval');
            commitPilih();
          },
        };
        return { first: () => btn, last: () => btn };
      }
      if (sel.includes('kembali')) {
        return {
          first: () => ({
            isVisible: async () => modalOpen,
            click: async () => {
              events.push('modal_kembali');
              modalOpen = false;
              searchQuery = '';
            },
          }),
        };
      }
      if (sel.includes('label') || sel.includes('.options')) {
        return makeModalOptionsLocator();
      }
      return { count: async () => 0, nth: () => ({}) };
    },
  };

  const page = {
    waitForTimeout: async (ms) => new Promise((r) => setTimeout(r, Math.min(ms, 30))),
    locator: (sel) => {
      if (sel === '.modal.fade.show') return modalLocator;
      const m = sel.match(/^\[id="(.+)"\]$/);
      if (m) {
        const id = m[1];
        const found = getCurrentOuterLabels().find((o) => o.id === id);
        return {
          first: () => ({
            count: async () => (found ? 1 : 0),
            isChecked: async () => (found ? outerCheckedSet.has(found.text) : false),
          }),
        };
      }
      return { count: async () => 0 };
    },
  };

  const kronisCard = {
    evaluate: async () => {},
    locator: (sel) => {
      if (sel === 'label') {
        return {
          count: async () => getCurrentOuterLabels().length,
          nth: (i) => {
            const o = getCurrentOuterLabels()[i];
            return {
              isVisible: async () => Boolean(o),
              innerText: async () => o?.text || '',
              getAttribute: async (attr) => (attr === 'for' ? o?.id || null : null),
              locator: (childSel) => ({
                count: async () => (o?.isTrigger && childSel.includes('chevron-down') ? 1 : 0),
              }),
              click: async () => {
                if (!o) return;
                events.push(`outer_click:${o.text}${o.isTrigger ? '[trigger]' : ''}`);
                if (o.isTrigger) {
                  modalOpen = true;
                  events.push('modal_opened');
                } else if (outerCheckedSet.has(o.text)) {
                  outerCheckedSet.delete(o.text);
                } else {
                  outerCheckedSet.add(o.text);
                }
              },
            };
          },
        };
      }
      if (sel === 'label:has-text("Lainnya")') {
        return {
          last: () => ({
            isVisible: async () => true,
            click: async () => {
              events.push('trigger_lainnya_click');
              modalOpen = true;
              events.push('modal_opened');
            },
          }),
        };
      }
      if (sel === 'input[type="checkbox"]:checked') {
        return { count: async () => outerCheckedSet.size };
      }
      return { count: async () => 0 };
    },
  };

  return { page, kronisCard, outerCheckedSet, modalActiveSet, events, isModalOpen: () => modalOpen };
}

test('Case 1: memilih Lainnya dari modal tanpa mengetik Cari & langsung jadi options-active lalu tersimpan', async () => {
  const env = createLiveBpsKronisMock({
    initialOuterChecked: ['Tidak Ada'],
    delayOuterRenderMs: 40,
  });

  await selectKronisInCard(env.page, env.kronisCard, ['Lainnya'], 10, 'TEDI');

  assert.equal(env.isModalOpen(), false);
  assert.ok(env.events.includes('trigger_lainnya_click'));
  assert.ok(!env.events.some((e) => e.startsWith('modal_search:')), 'Tidak perlu mengetik Cari jika opsi sudah terlihat');
  assert.ok(env.events.includes('modal_click:Lainnya'));
  assert.ok(env.events.includes('modal_pilih'));
  assert.equal(env.outerCheckedSet.has('Lainnya'), true);
  assert.equal(env.outerCheckedSet.has('Tidak Ada'), false);
});

test('Case 2: pil Lainnya yang sudah tercentang di kartu luar tidak membuka modal ulang', async () => {
  const env = createLiveBpsKronisMock({
    initialOuterChecked: ['Lainnya'],
  });

  await selectKronisInCard(env.page, env.kronisCard, ['Lainnya'], 10, 'TEDI');

  assert.equal(env.isModalOpen(), false);
  assert.deepEqual(env.events, []);
  assert.equal(env.outerCheckedSet.has('Lainnya'), true);
});

test('Case 3: opsi Lainnya yang sudah options-active di modal tidak ikut diklik ulang (tidak toggle OFF)', async () => {
  const env = createLiveBpsKronisMock({
    initialOuterChecked: ['Tidak Ada'],
    initialModalActive: ['Lainnya'],
  });

  await selectKronisInCard(env.page, env.kronisCard, ['Lainnya'], 10, 'TEDI');

  assert.equal(env.isModalOpen(), false);
  assert.ok(!env.events.includes('modal_click:Lainnya'), 'Jangan klik ulang jika sudah options-active');
  assert.ok(env.events.includes('modal_pilih'));
  assert.equal(env.outerCheckedSet.has('Lainnya'), true);
  assert.equal(env.outerCheckedSet.has('Tidak Ada'), false);
});

test('Case 4: multi-select campuran pil luar + beberapa opsi modal termasuk Lainnya tersimpan bersama', async () => {
  const env = createLiveBpsKronisMock({
    initialOuterChecked: ['Tidak Ada'],
  });

  await selectKronisInCard(
    env.page,
    env.kronisCard,
    ['Hipertensi (tekanan darah tinggi)', 'Diabetes (kencing manis)', 'Lainnya'],
    10,
    'DUDI'
  );

  assert.equal(env.isModalOpen(), false);
  assert.equal(env.modalActiveSet.has('Diabetes (kencing manis)'), true);
  assert.equal(env.modalActiveSet.has('Lainnya'), true);
  assert.equal(env.outerCheckedSet.has('Hipertensi (tekanan darah tinggi)'), true);
  assert.equal(env.outerCheckedSet.has('Diabetes (kencing manis)'), true);
  assert.equal(env.outerCheckedSet.has('Lainnya'), true);
  assert.equal(env.outerCheckedSet.has('Tidak Ada'), false);
});

test('Case 5: jika opsi modal gagal berubah ke options-active, tutup via kembali (bukan Pilih) dan Tidak Ada tetap aman', async () => {
  const env = createLiveBpsKronisMock({
    initialOuterChecked: ['Tidak Ada'],
    failActivationFor: ['Lainnya'],
  });

  await assert.rejects(
    () => selectKronisInCard(env.page, env.kronisCard, ['Lainnya'], 10, 'TEDI'),
    (err) => {
      assert.ok(err instanceof FailSafeError);
      assert.match(err.message, /gagal menjadi aktif/);
      return true;
    }
  );

  assert.equal(env.isModalOpen(), false);
  assert.ok(env.events.includes('modal_click:Lainnya'));
  assert.ok(env.events.includes('modal_eval_click:Lainnya'));
  assert.ok(!env.events.includes('modal_pilih'), 'Tidak boleh klik Pilih bila opsi gagal aktif');
  assert.ok(env.events.includes('modal_kembali'));
  assert.equal(env.outerCheckedSet.has('Tidak Ada'), true, 'Tidak Ada tidak boleh terhapus');
});

test('Case 6: pilihan ["Tidak Ada"] saja tidak membuka modal', async () => {
  const env = createLiveBpsKronisMock({
    initialOuterChecked: ['Tidak Ada'],
  });

  await selectKronisInCard(env.page, env.kronisCard, ['Tidak Ada'], 10, 'SEHAT');

  assert.equal(env.isModalOpen(), false);
  assert.deepEqual(env.events, []);
  assert.equal(env.outerCheckedSet.has('Tidak Ada'), true);
});

test('resolveKepalaKeluargaMember memprioritaskan Tab Keluarga SINDEN & fallback ke anggota Kepala Keluarga', () => {
  const fromPerum = resolveKepalaKeluargaMember({
    kepala_keluarga: 'IDIM',
    perumahan: {
      kepala_keluarga: 'IDIM',
      nik_kepala_keluarga: '3205330101700001',
    },
    anggota: [
      { nama: 'AROH', nik: '3205334110750004', hubungan: 'Kepala Keluarga' },
      { nama: 'IDIM', nik: '3205330101700002', hubungan: 'Istri/suami' },
    ],
  });
  assert.equal(fromPerum.nama, 'IDIM');
  assert.equal(fromPerum.nik, '3205330101700001');

  const fallbackAnggota = resolveKepalaKeluargaMember({
    kepala_keluarga: '-',
    perumahan: {
      kepala_keluarga: '-',
      nik_kepala_keluarga: '',
    },
    anggota: [
      { nama: 'RISKA AMELIA PUTRI', nik: '3205336005120008', hubungan: 'Anak' },
      { nama: 'IDIM', nik: '3205330101700001', hubungan: 'Kepala Keluarga' },
    ],
  });
  assert.equal(fallbackAnggota.nama, 'IDIM');
  assert.equal(fallbackAnggota.nik, '3205330101700001');
});

test('collectBpsValidationAlerts({ scopeCard }) mengabaikan .invalid-feedback kartu lain namun tetap menangkap error kartu aktif & modal/toast Capil global', async () => {
  const makeListLoc = (items) => ({
    count: async () => items.length,
    nth: (i) => ({
      isVisible: async () => items[i].visible !== false,
      innerText: async () => items[i].text,
      locator: (subSel) => {
        if (subSel === '.modal-body') {
          return { first: () => ({ innerText: async () => items[i].modalBody || '' }) };
        }
        if (subSel === '.modal-content') {
          return { first: () => ({ innerText: async () => items[i].modalContent || '' }) };
        }
        return makeListLoc([]);
      },
    }),
  });

  const makeMockPage = ({ scopeCardFeedbacks = [], globalAlerts = [], modals = [] } = {}) => {
    const pageFeedbacks = [
      ...scopeCardFeedbacks,
      { text: 'mohon pilih ulang provinsi untuk konfirmasi' },
      { text: 'mohon pilih ulang kabupaten/kota untuk konfirmasi' },
      { text: 'mohon pilih ulang kecamatan untuk konfirmasi' },
    ];
    return {
      locator: (sel) => {
        if (sel === '.invalid-feedback') return makeListLoc(pageFeedbacks);
        if (sel.includes('.toast.show')) return makeListLoc(globalAlerts);
        if (sel === '.modal.fade.show') return makeListLoc(modals);
        return makeListLoc([]);
      },
    };
  };

  const makeScopeCard = ({ feedbacks = [], inlineAlerts = [] } = {}) => ({
    locator: (sel) => {
      if (sel === '.invalid-feedback') return makeListLoc(feedbacks);
      if (sel.includes('.text-danger')) return makeListLoc(inlineAlerts);
      return makeListLoc([]);
    },
  });

  // 1. Kartu aktif bersih + tidak ada toast global -> abaikan error konfirmasi wilayah di kartu lain
  const cleanScope = makeScopeCard();
  const pageWithOtherErrors = makeMockPage();
  const scopedEmpty = await collectBpsValidationAlerts(pageWithOtherErrors, { scopeCard: cleanScope });
  assert.deepEqual(scopedEmpty, []);

  // 2. Tanpa scopeCard -> seluruh .invalid-feedback halaman tertangkap (cek akhir Step 1)
  const fullPageErrs = await collectBpsValidationAlerts(pageWithOtherErrors);
  assert.equal(fullPageErrs.length, 3);
  assert.ok(fullPageErrs.includes('mohon pilih ulang provinsi untuk konfirmasi'));

  // 3. Error di dalam scopeCard sendiri tetap tertangkap
  const dirtyScope = makeScopeCard({
    feedbacks: [{ text: 'Nama Kepala Keluarga wajib diisi' }],
  });
  const scopedDirty = await collectBpsValidationAlerts(pageWithOtherErrors, { scopeCard: dirtyScope });
  assert.deepEqual(scopedDirty, ['Nama Kepala Keluarga wajib diisi']);

  // 4. Toast/Modal Capil global di level page tetap tertangkap meski memakai scopeCard bersih
  const pageWithCapil = makeMockPage({
    globalAlerts: [{ text: 'Nomor Induk Kependudukan tidak ditemukan di Capil' }],
    modals: [{ modalBody: 'Data Dukcapil tidak sesuai dengan Nomor KK' }],
  });
  const scopedGlobal = await collectBpsValidationAlerts(pageWithCapil, { scopeCard: cleanScope });
  assert.deepEqual(scopedGlobal, [
    'Nomor Induk Kependudukan tidak ditemukan di Capil',
    'Data Dukcapil tidak sesuai dengan Nomor KK',
  ]);
});
