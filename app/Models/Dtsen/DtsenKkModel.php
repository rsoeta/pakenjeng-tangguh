<?php

namespace App\Models\Dtsen;

use CodeIgniter\Model;
use App\Traits\WilayahFilterTrait;

class DtsenKkModel extends Model
{
    use WilayahFilterTrait; // ✅ panggil trait-nya

    protected $table            = 'dtsen_kk';
    protected $primaryKey       = 'id_kk';
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';

    protected $allowedFields    = [
        'id_rt',
        'no_kk',
        'kepala_keluarga',
        'nik_kepala_keluarga', // 🚀 ELEMEN BARU BPS
        'alamat',
        'kode_pos',            // 🚀 ELEMEN BARU BPS
        'nama_jalan',          // 🚀 ELEMEN BARU BPS
        'nomor_rumah',         // 🚀 ELEMEN BARU BPS
        'dusun',               // 🚀 ELEMEN BARU BPS
        'is_alamat_sesuai_kk', // 🚀 ELEMEN BARU BPS
        'status_kepemilikan_rumah',
        'jumlah_anggota',
        'program_bansos',
        'kategori_adat',
        'nama_suku',
        'foto_kk',
        'foto_rumah',
        'foto_rumah_dalam',
        'created_at',
        'updated_at',
        'created_by',
        'updated_by',
        'deleted_at',
        'delete_reason'
    ];
    protected $useTimestamps    = true;

    // 🔍 Ambil semua KK berdasarkan RT
    public function getByRt($id_rt)
    {
        return $this->where('id_rt', $id_rt)->findAll();
    }

    // 🧱 Ambil data keluarga (untuk datatables)
    public function get_datatables($filter1 = null, $filter2 = null, $filter3 = null, $filter4 = null, $filter0 = null, $filterKepala = null)
    {
        $db = db_connect();
        $builder = $db->table('dtsen_kk kk');
        $builder->select('kk.*, se.kategori_desil, se.status_kks, se.status_bpjs, se.status_kip');

        // join ke dtsen_se untuk ambil desil
        $builder->join('dtsen_se se', 'se.id_kk = kk.id_kk', 'left');

        // FIX WAJIB
        $builder->join('dtsen_rt rt', 'rt.id_rt = kk.id_rt', 'left');

        // filter berdasarkan wilayah (opsional)
        if (!empty($filter1)) $builder->where('kk.id_rt', $filter1);   // contoh filter RT
        if (!empty($filter2)) $builder->like('kk.alamat', $filter2);   // contoh filter alamat
        if (!empty($filter3)) $builder->where('kk.kategori_adat', $filter3);

        // filter hanya kepala keluarga
        if ($filterKepala) {
            $builder->join('dtsen_art art', 'art.id_kk = kk.id_kk AND art.hubungan_keluarga = "Kepala Keluarga"', 'left');
        }

        // pencarian DataTables
        if (!empty($_POST['search']['value'])) {
            $search = $_POST['search']['value'];
            $builder->groupStart()
                ->like('kk.no_kk', $search)
                ->orLike('kk.kepala_keluarga', $search)
                ->orLike('kk.alamat', $search)
                ->groupEnd();
        }

        // sorting
        if (isset($_POST['order'])) {
            $columnIndex = $_POST['order'][0]['column'];
            $sortDir = $_POST['order'][0]['dir'];
            $columns = ['kk.no_kk', 'kk.kepala_keluarga', 'kk.alamat', 'se.kategori_desil'];
            $builder->orderBy($columns[$columnIndex] ?? 'kk.id_kk', $sortDir);
        } else {
            $builder->orderBy('kk.id_kk', 'ASC');
        }

        // pagination
        if ($_POST['length'] != -1) {
            $builder->limit($_POST['length'], $_POST['start']);
        }

        return $builder->get()->getResultArray();
    }

    // 🔢 Hitung total data (untuk datatables)
    public function count_all()
    {
        return $this->countAllResults();
    }

    // 🔢 Hitung total dengan filter
    public function count_filtered($filter1 = null, $filter2 = null, $filter3 = null, $filter4 = null, $filter0 = null, $filterKepala = null)
    {
        $db = db_connect();
        $builder = $db->table('dtsen_kk kk');
        $builder->select('kk.id_kk');
        $builder->join('dtsen_se se', 'se.id_kk = kk.id_kk', 'left');

        // FIX WAJIB
        $builder->join('dtsen_rt rt', 'rt.id_rt = kk.id_rt', 'left');

        if (!empty($filter1)) $builder->where('kk.id_rt', $filter1);
        if ($filterKepala) {
            $builder->join('dtsen_art art', 'art.id_kk = kk.id_kk AND art.hubungan_keluarga = "Kepala Keluarga"', 'left');
        }

        if (!empty($_POST['search']['value'])) {
            $search = $_POST['search']['value'];
            $builder->groupStart()
                ->like('kk.no_kk', $search)
                ->orLike('kk.kepala_keluarga', $search)
                ->orLike('kk.alamat', $search)
                ->groupEnd();
        }

        return $builder->countAllResults();
    }

    public function getFilteredData(array $filter)
    {
        $db = $this->db;

        /**
         * ======================================================
         * 1️⃣ AMBIL DATA KK DASAR (TANPA CORRELATED SUBQUERY LAMBAT)
         * ======================================================
         */
        $builder = $db->table('dtsen_kk kk')
            ->select('
                kk.id_kk,
                kk.no_kk,
                kk.kepala_keluarga,
                kk.alamat,
                rt.rw,
                rt.rt,
                se.kategori_desil
            ')
            ->join('dtsen_rt rt', 'rt.id_rt = kk.id_rt', 'left')
            ->join('dtsen_se se', 'se.id_kk = kk.id_kk', 'left')
            // 🚀 PENTING: Penulisan baku CI4 untuk ngecek NULL (tanpa string IS NULL)
            ->groupStart()
            ->where('kk.deleted_at', null)
            // Tangani juga jaga-jaga kalau sistem lama menyimpan null sebagai 0000
            ->orWhere('kk.deleted_at', '0000-00-00 00:00:00')
            ->groupEnd();

        // 🔐 Filter desa
        if (!empty($filter['kode_desa'])) {
            $builder->where('rt.kode_desa', $filter['kode_desa']);
        }

        // 🔐 Filter wilayah tugas (LOGIKA LAMA — JANGAN DIUBAH)
        if (!empty($filter['wilayah_tugas'])) {
            $wilayahTugas = str_replace('RW:', '', trim($filter['wilayah_tugas']));
            $blokRW = preg_split('/[|;]/', $wilayahTugas);

            $builder->groupStart();
            foreach ($blokRW as $blok) {
                $blok = trim($blok);
                if (!$blok) continue;

                [$rw, $rtStr] = array_pad(explode(':', $blok), 2, null);
                $rtList = $rtStr ? explode(',', $rtStr) : [];

                $builder->orGroupStart()
                    ->groupStart()
                    ->where('rt.rw', $rw)
                    ->orWhere('rt.rw', str_pad($rw, 2, '0', STR_PAD_LEFT))
                    ->groupEnd();

                if (!empty($rtList)) {
                    $rtVariants = [];
                    foreach ($rtList as $rt) {
                        $rtVariants[] = $rt;
                        $rtVariants[] = str_pad($rt, 2, '0', STR_PAD_LEFT);
                    }
                    $builder->whereIn('rt.rt', $rtVariants);
                }

                $builder->groupEnd();
            }
            $builder->groupEnd();
        }

        // 🔐 Karantina tambahan WilayahFilterTrait (hanya aktif jika pemanggil mengirim 'role_id')
        //    - wilayah_tugas kosong tapi 'level' (RW) ada → kunci ke RW level tsb
        //    - wilayah_tugas & level kosong untuk role >= 4 → kunci aman (tidak ada data)
        $roleTarget = isset($filter['role_id']) ? (int) $filter['role_id'] : null;
        if ($roleTarget !== null && $roleTarget >= 4 && empty($filter['wilayah_tugas'])) {
            $levelUser = trim((string) ($filter['level'] ?? ''));
            if ($levelUser === '') {
                return [];
            }
            $builder->whereIn('rt.rw', self::getWilayahVariants($levelUser));
        }

        $keluarga = $builder->orderBy('kk.no_kk', 'ASC')->get()->getResultArray();
        if (empty($keluarga)) return [];

        /**
         * ======================================================
         * 2️⃣ AMBIL USULAN TERBARU (1x QUERY CEPAT)
         * ======================================================
         */
        $ids = array_column($keluarga, 'id_kk');
        $idSet = array_fill_keys($ids, true);

        $hasSiksCols = $db->fieldExists('siks_sync_status', 'dtsen_usulan');
        $usulanSelect = $hasSiksCols
            ? 'id, dtsen_kk_id, status, payload, siks_sync_status, siks_desil_last, siks_sync_note, siks_synced_at'
            : 'id, dtsen_kk_id, status, payload';

        $usulanBuilder = $db->table('dtsen_usulan')
            ->select($usulanSelect)
            ->whereIn('status', ['draft', 'submitted', 'verified', 'diverifikasi'])
            ->orderBy('id', 'DESC');

        if (count($ids) <= 500) {
            $usulanBuilder->whereIn('dtsen_kk_id', $ids);
        }

        $usulanRows = $usulanBuilder->get()->getResultArray();

        $usulanMap = [];
        foreach ($usulanRows as $u) {
            $kkId = $u['dtsen_kk_id'];
            if (isset($idSet[$kkId]) && !isset($usulanMap[$kkId])) {
                $usulanMap[$kkId] = $u;
            }
        }

        /**
         * ======================================================
         * 3️⃣ HITUNG STATUS FINAL (SMART MERGE & CASE-INSENSITIVE)
         * ======================================================
         */
        foreach ($keluarga as &$row) {
            $row['usulan_status'] = null;
            $row['is_submitted_ready'] = 0;
            $row['usulan_id'] = null;
            $row['siks_manual_desil_check'] = 0;
            $row['siks_sync_note'] = null;
            $row['siks_synced_at'] = null;

            if (!isset($usulanMap[$row['id_kk']])) continue;

            $u = $usulanMap[$row['id_kk']];

            // 🚀 KUNCI SAKTI: Paksa semua status dari DB jadi huruf kecil
            // agar PHP in_array() tidak kebingungan!
            $dbStatus = strtolower(trim($u['status']));
            $payload = json_decode($u['payload'], true) ?? [];
            $p = $payload['perumahan'] ?? [];

            // 🔥 OVERRIDE RW/RT (Normalkan ke format standar 3 digit jika numerik)
            if (!empty($p['rw'])) {
                $row['rw'] = is_numeric($p['rw']) ? str_pad($p['rw'], 3, '0', STR_PAD_LEFT) : $p['rw'];
            }
            if (!empty($p['rt'])) {
                $row['rt'] = is_numeric($p['rt']) ? str_pad($p['rt'], 3, '0', STR_PAD_LEFT) : $p['rt'];
            }

            // 🔥 TAMBAHKAN INI (FIX ALAMAT)
            if (!empty($p['alamat'])) {
                $row['alamat'] = $p['alamat'];
            }

            // Simpan status yang sudah dinormalkan ke array row
            $row['usulan_id'] = (int) $u['id'];
            $row['usulan_status'] = $dbStatus;
            if ($hasSiksCols) {
                $row['siks_sync_note'] = $u['siks_sync_note'] ?? null;
                $row['siks_synced_at'] = $u['siks_synced_at'] ?? null;
                $isManualCheck = ($u['siks_sync_status'] ?? '') === 'synced'
                    && ($u['siks_desil_last'] === null || $u['siks_desil_last'] === '');
                $row['siks_manual_desil_check'] = $isManualCheck ? 1 : 0;
            }

            // 🚀 PERBAIKAN: Evaluasi kelengkapan payload menggunakan status yang sudah dinormalkan
            if (in_array($dbStatus, ['draft', 'submitted'], true)) {
                if ($this->isPayloadLengkap($payload)) {
                    $row['is_submitted_ready'] = 1;
                }
            }
        }
        unset($row);

        /**
         * ======================================================
         * 3.5️⃣ FILTER RW / RT / DESIL (BARU)
         * ======================================================
         */
        $keluarga = array_values(array_filter($keluarga, function ($row) use ($filter, $roleTarget) {

            // 🔐 Karantina wilayah setelah override RW/RT dari payload usulan (WilayahFilterTrait)
            // Mencegah KK yang dipindah via usulan ke luar wilayah tugas tetap tampil ke petugas.
            if ($roleTarget !== null && $roleTarget >= 4) {
                $allowed = self::isRecordAllowed(
                    [
                        'kode_desa'     => $filter['kode_desa'] ?? '',
                        'wilayah_tugas' => $filter['wilayah_tugas'] ?? '',
                        'level'         => $filter['level'] ?? '',
                    ],
                    $roleTarget,
                    null,
                    (string) ($row['rw'] ?? ''),
                    (string) ($row['rt'] ?? '')
                );
                if (!$allowed) {
                    return false;
                }
            }

            // RW: Gunakan isset dan !== '' agar 0 (jika ada RW 0) tidak dianggap kosong (Normalkan 3 digit)
            if (isset($filter['rw']) && $filter['rw'] !== '' && $filter['rw'] !== 'all') {
                $filterRw = is_numeric($filter['rw']) ? str_pad($filter['rw'], 3, '0', STR_PAD_LEFT) : (string)$filter['rw'];
                $rowRw = is_numeric($row['rw']) ? str_pad($row['rw'], 3, '0', STR_PAD_LEFT) : (string)$row['rw'];
                if ($rowRw !== $filterRw) {
                    return false;
                }
            }

            // RT: Normalkan 3 digit
            if (isset($filter['rt']) && $filter['rt'] !== '' && $filter['rt'] !== 'all') {
                $filterRt = is_numeric($filter['rt']) ? str_pad($filter['rt'], 3, '0', STR_PAD_LEFT) : (string)$filter['rt'];
                $rowRt = is_numeric($row['rt']) ? str_pad($row['rt'], 3, '0', STR_PAD_LEFT) : (string)$row['rt'];
                if ($rowRt !== $filterRt) {
                    return false;
                }
            }

            // 🚀 PERBAIKAN DESIL: Jangan gunakan empty(), karena empty("0") itu TRUE!
            if (isset($filter['desil']) && $filter['desil'] !== '' && $filter['desil'] !== 'all') {

                // Jika user memilih filter "Belum"
                if ($filter['desil'] === 'belum' || $filter['desil'] === 'none') {
                    // Jika dia Punya desil (termasuk 0), maka singkirkan dari hasil filter "Belum"
                    if ($row['kategori_desil'] !== null && $row['kategori_desil'] !== '') {
                        return false;
                    }
                }
                // Jika user memfilter angka (0, 1, 2, dst)
                else {
                    // Pastikan datanya tidak null/kosong sebelum dicocokkan angkanya
                    if ($row['kategori_desil'] === null || $row['kategori_desil'] === '') {
                        return false;
                    }

                    if ((int)$row['kategori_desil'] !== (int)$filter['desil']) {
                        return false;
                    }
                }
            }

            return true;
        }));

        /**
         * ======================================================
         * 4️⃣ FILTER STATUS (SMART DOWNGRADE)
         * ======================================================
         */
        if (!empty($filter['status']) && $filter['status'] !== 'all') {

            $keluarga = array_values(array_filter($keluarga, function ($row) use ($filter) {

                $status = strtolower(trim($filter['status'])); // Jaga-jaga input dari frontend

                if ($status === 'none') {
                    return empty($row['usulan_status']);
                }

                if ($status === 'draft') {
                    return in_array($row['usulan_status'], ['draft', 'submitted'])
                        && (int)$row['is_submitted_ready'] === 0;
                }

                if ($status === 'submitted') {
                    return in_array($row['usulan_status'], ['draft', 'submitted'])
                        && (int)$row['is_submitted_ready'] === 1;
                }

                if ($status === 'verified') {
                    return in_array($row['usulan_status'], ['verified', 'diverifikasi']);
                }

                return true;
            }));
        }

        if (!empty($filter['cek_desil_manual']) && !in_array((string) $filter['cek_desil_manual'], ['0', 'false'], true)) {
            $keluarga = array_values(array_filter($keluarga, static function ($row) {
                return (int) ($row['siks_manual_desil_check'] ?? 0) === 1;
            }));
        }

        /**
         * ======================================================
         * 5️⃣ ISI ANGGOTA_SEARCH SECARA BATCH HANYA UNTUK KK HASIL FILTER
         * ======================================================
         */
        if (!empty($keluarga)) {
            $filteredIds = array_column($keluarga, 'id_kk');
            $filteredSet = array_fill_keys($filteredIds, true);
            $artSearchMap = [];

            if (count($filteredIds) <= 800) {
                $artRows = $db->table('dtsen_art')
                    ->select('id_kk, nik, nama')
                    ->whereIn('id_kk', $filteredIds)
                    ->where('deleted_at', null)
                    ->get()
                    ->getResultArray();
            } elseif (!empty($filter['kode_desa'])) {
                $artRows = $db->table('dtsen_art a')
                    ->select('a.id_kk, a.nik, a.nama')
                    ->join('dtsen_kk kk', 'kk.id_kk = a.id_kk', 'inner')
                    ->join('dtsen_rt rt', 'rt.id_rt = kk.id_rt', 'inner')
                    ->where('a.deleted_at', null)
                    ->where('rt.kode_desa', $filter['kode_desa'])
                    ->get()
                    ->getResultArray();
            } else {
                $artRows = $db->table('dtsen_art')
                    ->select('id_kk, nik, nama')
                    ->where('deleted_at', null)
                    ->get()
                    ->getResultArray();
            }

            foreach ($artRows as $ar) {
                $kkId = $ar['id_kk'];
                if (isset($filteredSet[$kkId])) {
                    $artSearchMap[$kkId][] = ($ar['nik'] ?? '') . ' ' . ($ar['nama'] ?? '');
                }
            }

            foreach ($keluarga as &$row) {
                $row['anggota_search'] = isset($artSearchMap[$row['id_kk']])
                    ? implode(' | ', $artSearchMap[$row['id_kk']])
                    : null;
            }
            unset($row);
        }

        return $keluarga;
    }

    // // 🚀 PERBAIKAN: Ubah private menjadi public
    // public function isPayloadLengkap(array $payload): bool
    // {
    //     return !empty($payload['perumahan']['no_kk'])
    //         && !empty($payload['perumahan']['kepala_keluarga'])
    //         && !empty($payload['perumahan']['alamat'])
    //         && !empty($payload['perumahan']['wilayah'])
    //         && !empty($payload['perumahan']['kondisi'])
    //         && !empty($payload['perumahan']['sanitasi'])
    //         && !empty($payload['foto']['ktp_kk'])
    //         && !empty($payload['foto']['depan'])
    //         && !empty($payload['foto']['dalam']);
    // }
    // 🚀 PERBAIKAN: Validasi Cerdas (Smart Payload Validation)
    public function isPayloadLengkap(array $payload): bool
    {
        // 1. Pengecekan Master Data Dasar
        $isDasarLengkap = !empty($payload['perumahan']['no_kk'])
            && !empty($payload['perumahan']['kepala_keluarga'])
            && !empty($payload['perumahan']['alamat'])
            && !empty($payload['perumahan']['wilayah'])
            && !empty($payload['perumahan']['kondisi'])
            && !empty($payload['perumahan']['sanitasi']);

        // 2. 🚀 SENSOR BARU: Pengecekan Elemen Baru BPS di Array Kondisi
        // Pastikan field krusial ini tidak bolong atau bernilai 0
        $kondisi = $payload['perumahan']['kondisi'] ?? [];
        $isKondisiLengkap = !empty($kondisi['jumlah_orang_dalam_rumah'])
            && !empty($kondisi['perkiraan_harga_sewa'])
            && !empty($kondisi['jenis_bangunan'])
            && !empty($kondisi['status_kepemilikan']);

        // 3. 🚀 SENSOR BARU: Pengecekan 4 Pilar Foto (Termasuk Kamar Mandi / WC)
        // Kita gunakan fallback ('mck' atau 'kamar_mandi') untuk berjaga-jaga nama key-nya
        $foto = $payload['foto'] ?? [];
        $fasilitasBab = $payload['perumahan']['sanitasi']['fasilitas_bab'] ?? '';
        $wcVal = $foto['kamar_mandi'] ?? ($foto['mck'] ?? '');

        $isWcValid = false;
        if (!empty($wcVal) && !str_contains($wcVal, 'noimage.png')) {
            if (str_contains($wcVal, 'image_not_available.jpg')) {
                $isWcValid = ($fasilitasBab === 'Tidak ada fasilitas');
            } else {
                $isWcValid = true;
            }
        }

        $isFotoLengkap = !empty($foto['ktp_kk']) && !str_contains($foto['ktp_kk'], 'noimage.png')
            && !empty($foto['depan']) && !str_contains($foto['depan'], 'noimage.png')
            && !empty($foto['dalam']) && !str_contains($foto['dalam'], 'noimage.png')
            && $isWcValid;

        // Harus memenuhi KETIGA syarat utama barulah sah menjadi Submitted
        return $isDasarLengkap && $isKondisiLengkap && $isFotoLengkap;
    }

    /**
     * Hitung total pembaruan keluarga (yang sudah diverifikasi)
     */
    public function countVerified()
    {
        return $this->selectCount('id')
            // ->where('status', 'diverifikasi')
            ->countAllResults();
    }

    /**
     * Count total KK (BNBA) pada dtsen_kk sesuai filter.
     * $filter sama formatnya dengan getFilteredData
     */
    public function countVerifiedByUser(int $userRole, array $filter = [])
    {
        $builder = $this->db->table('dtsen_kk kk')
            ->join('dtsen_rt rt', 'rt.id_rt = kk.id_rt', 'left')
            ->where('kk.deleted_at', null);

        // panggil trait helper
        $this->applyWilayahFilter($builder, $filter, $userRole);

        return (int) $builder->countAllResults();
    }
}
