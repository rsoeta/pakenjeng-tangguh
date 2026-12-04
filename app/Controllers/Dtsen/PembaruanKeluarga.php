<?php

namespace App\Controllers\Dtsen;

use App\Controllers\BaseController;
use App\Models\GenModel;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\API\ResponseTrait;

class PembaruanKeluarga extends BaseController
{
    use ResponseTrait;
    use \App\Traits\WilayahFilterTrait;

    protected $db;
    protected $genModel;
    protected $kkModel;

    public function __construct()
    {
        $this->db = db_connect();
        $this->genModel = new GenModel();
    }

    // 🏠 Halaman utama pembaruan
    public function index()
    {
        return redirect()->to('/dtsen-se');
    }

    public function detail($id_param)
    {
        // 🔒 AUTO-REDIRECT: Jika parameter masih berupa numerik mentah (misal /detail/6681),
        // paksa redirect 302 ke URL hash token agar URL di address bar terenkripsi
        // dan mencegah user mengetik/menebak-nebak ID numerik lain.
        if (is_numeric($id_param)) {
            return redirect()->to(base_url('pembaruan-keluarga/detail/' . encode_id($id_param)));
        }

        // 🔓 DEKRIPSI TOKEN ID
        $id_kk = decode_id($id_param);
        if (empty($id_kk) || !is_numeric($id_kk)) {
            return redirect()->to(base_url('dtsen-se'))->with('error', 'Tautan tidak valid atau data keluarga tidak ditemukan.');
        }

        try {
            $db = \Config\Database::connect();
            $genModel = new \App\Models\GenModel();
            $kkModel  = new \App\Models\Dtsen\DtsenKkModel();

            $kkData = $db->table('dtsen_kk')
                ->where('id_kk', $id_kk)
                ->groupStart()
                ->where('deleted_at', null)
                ->orWhere('deleted_at', '0000-00-00 00:00:00')
                ->groupEnd()
                ->get()
                ->getRowArray() ?? [];

            if (empty($kkData)) {
                return redirect()->to(base_url('dtsen-se'))->with('error', 'Data keluarga tidak ditemukan.');
            }

            $rtData = [];
            if (!empty($kkData['id_rt'])) {
                $rtData = $db->table('dtsen_rt')->where('id_rt', $kkData['id_rt'])->get()->getRowArray() ?? [];
            }

            // 🛡️ SERVER-SIDE AUTHORIZATION GUARD (ANTI-IDOR)
            $session = session();
            $authModel = new \App\Models\Dtks\AuthModel();
            $userInfo = $authModel->getUserId();
            $userData = array_merge([
                'nama'          => $session->get('fullname') ?? '-',
                'username'      => $session->get('username') ?? '-',
                'kode_desa'     => $session->get('kode_desa') ?? '',
                'role_id'       => (int)($session->get('role_id') ?? 99),
                'level'         => $session->get('level') ?? '',
                'wilayah_tugas' => $session->get('wilayah_tugas') ?? '',
            ], is_array($userInfo) ? $userInfo : []);

            $recordKodeDesa = $rtData['kode_desa'] ?? ($kkData['kode_desa'] ?? null);
            $recordRw       = $rtData['rw'] ?? ($kkData['rw'] ?? null);
            $recordRt       = $rtData['rt'] ?? ($kkData['rt'] ?? null);

            if (!self::isRecordAllowed($userData, (int)$userData['role_id'], $recordKodeDesa, $recordRw, $recordRt)) {
                return redirect()->to(base_url('dtsen-se'))->with('error', 'Akses ditolak: Data keluarga ini berada di luar wilayah tugas Anda.');
            }

            $seData = $db->table('dtsen_se')->select('kategori_desil')->where('id_kk', $id_kk)->orderBy('id_se', 'DESC')->get()->getRowArray();
            $kategoriDesil = $seData['kategori_desil'] ?? null;

            $usulan = $db->table('dtsen_usulan')
                ->where('dtsen_kk_id', $id_kk)
                ->whereIn('status', ['draft', 'submitted', 'verified', 'diverifikasi'])
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();

            if (!is_array($usulan)) $usulan = [];
            if (!array_key_exists('status', $usulan)) $usulan['status'] = null;

            $payload = [];
            $payloadPerumahan = [];
            if (!empty($usulan['payload'])) {
                $decoded = json_decode($usulan['payload'], true);
                if (is_array($decoded)) {
                    $payload = $decoded;
                    $payloadPerumahan = $payload['perumahan'] ?? [];
                }
            }

            // =======================================================
            // 🚀 SMART STATUS VALIDATION
            // Cek kelengkapan payload baik untuk status Draft maupun Submitted
            // =======================================================
            $is_submitted_ready = 0;
            if (in_array(($usulan['status'] ?? ''), ['draft', 'submitted']) && !empty($payload)) {
                if ($kkModel->isPayloadLengkap($payload)) {
                    $is_submitted_ready = 1;
                }
            }

            if (!is_array($payloadPerumahan)) $payloadPerumahan = [];

            $wilayahKode = $payloadPerumahan['wilayah'] ?? [];
            if (!is_array($wilayahKode)) $wilayahKode = [];

            $wilayahNama = ['provinsi' => '', 'kabupaten' => '', 'kecamatan' => '', 'desa' => ''];

            $kodeLookup = $wilayahKode['desa'] ?? $wilayahKode['kecamatan'] ?? $wilayahKode['kabupaten'] ?? $wilayahKode['provinsi'] ?? null;
            if ($kodeLookup) {
                try {
                    $hasil = $genModel->getNamaWilayah($kodeLookup);
                    if (is_array($hasil)) $wilayahNama = array_merge($wilayahNama, $hasil);
                } catch (\Throwable $e) {
                }
            }

            $statusKepemilikan =
                $payloadPerumahan['status_kepemilikan'] ??
                ($payloadPerumahan['kondisi']['status_kepemilikan'] ?? null) ??
                ($payloadPerumahan['kepemilikan_rumah'] ?? null) ??
                ($rtData['kepemilikan_rumah'] ?? null) ??
                ($kkData['status_kepemilikan_rumah'] ?? null) ??
                '';

            // ========================================================================
            // 🚀 SMART MERGE KONDISI RUMAH
            // Prioritas 1: Ambil dari Payload Usulan (Data Terbaru)
            // Prioritas 2: Jika kosong, ambil dari Master RT
            // ========================================================================
            $kondPayload = $payloadPerumahan['kondisi'] ?? [];
            $kondisiFinal = [
                'luas_lantai'              => $kondPayload['luas_lantai'] ?? $rtData['luas_lantai'] ?? null,
                'jenis_lantai'             => $kondPayload['jenis_lantai'] ?? $rtData['jenis_lantai'] ?? null,
                'kondisi_lantai'           => $kondPayload['kondisi_lantai'] ?? $rtData['kondisi_lantai'] ?? null,
                'jenis_dinding'            => $kondPayload['jenis_dinding'] ?? $rtData['jenis_dinding'] ?? null,
                'kondisi_dinding'          => $kondPayload['kondisi_dinding'] ?? $rtData['kondisi_dinding'] ?? null,
                'jenis_atap'               => $kondPayload['jenis_atap'] ?? $rtData['jenis_atap'] ?? null, // 🚀 Bugfix: sebelumnya kondisi_atap
                'kondisi_atap'             => $kondPayload['kondisi_atap'] ?? $rtData['kondisi_atap'] ?? null,
                'bahan_bakar'              => $kondPayload['bahan_bakar'] ?? $rtData['bahan_bakar'] ?? null,
                'sumber_air'               => $kondPayload['sumber_air'] ?? $rtData['sumber_air'] ?? null,
                'sumber_listrik'           => $kondPayload['sumber_listrik'] ?? $rtData['sumber_listrik'] ?? null,
                'jumlah_meteran_listrik'   => $kondPayload['jumlah_meteran_listrik'] ?? $rtData['jumlah_meteran_listrik'] ?? null,
                'nomor_pelanggan'          => $kondPayload['nomor_pelanggan'] ?? $rtData['nomor_pelanggan'] ?? null,
                'nomor_meter'              => $kondPayload['nomor_meter'] ?? $rtData['nomor_meter'] ?? null,
                'daya_listrik'             => $kondPayload['daya_listrik'] ?? $rtData['daya_listrik'] ?? null,
                'jenis_bangunan'           => $kondPayload['jenis_bangunan'] ?? $rtData['jenis_bangunan'] ?? null,
                'is_tinggal_bersama'       => $kondPayload['is_tinggal_bersama'] ?? $rtData['is_tinggal_bersama'] ?? null,
                'jumlah_kk_dalam_rumah'    => $kondPayload['jumlah_kk_dalam_rumah'] ?? $rtData['jumlah_kk_dalam_rumah'] ?? null,
                'no_kk_lainnya'            => $kondPayload['no_kk_lainnya'] ?? $rtData['no_kk_lainnya'] ?? null,
                'jumlah_orang_dalam_rumah' => $kondPayload['jumlah_orang_dalam_rumah'] ?? $rtData['jumlah_orang_dalam_rumah'] ?? null, // 🚀 Ini yang akan langsung terupdate!
                'perkiraan_harga_sewa'     => $kondPayload['perkiraan_harga_sewa'] ?? $rtData['perkiraan_harga_sewa'] ?? null,
                'bukti_kepemilikan'        => $kondPayload['bukti_kepemilikan'] ?? $rtData['bukti_kepemilikan'] ?? null,
                'status_kepemilikan'       => $kondPayload['status_kepemilikan'] ?? $statusKepemilikan,
            ];

            // 7) MODE MASTER
            if (empty($usulan['id'])) {
                $perumahan = [
                    'kategori_desil'      => $kkData['kategori_desil'] ?? '',
                    'no_kk'               => $kkData['no_kk'] ?? '',
                    'kepala_keluarga'     => $kkData['kepala_keluarga'] ?? '',
                    'nik_kepala_keluarga' => $kkData['nik_kepala_keluarga'] ?? '',
                    'jumlah_anggota'      => $kkData['jumlah_anggota'] ?? '',
                    'nama_jalan'          => $kkData['nama_jalan'] ?? '',
                    'nomor_rumah'         => $kkData['nomor_rumah'] ?? '',
                    'dusun'               => $kkData['dusun'] ?? '',
                    'kode_pos'            => $kkData['kode_pos'] ?? '',
                    'is_alamat_sesuai_kk' => $kkData['is_alamat_sesuai_kk'] ?? 'Ya',
                    'alamat'              => $kkData['alamat'] ?? '',
                    'rw'                  => $rtData['rw'] ?? ($kkData['rw'] ?? ''),
                    'rt'                  => $rtData['rt'] ?? ($kkData['rt'] ?? ''),
                    'status_kepemilikan'  => $statusKepemilikan,
                    'kategori_adat'       => $kkData['kategori_adat'] ?? 'Tidak',
                    'nama_suku'           => $kkData['nama_suku'] ?? '',
                    'wilayah_nama'        => $wilayahNama,
                    'kondisi'             => $kondisiFinal, // 🚀 Gunakan array pintar yang baru diracik
                    'sanitasi'            => $payloadPerumahan['sanitasi'] ?? []
                ];

                $payload['perumahan'] = $perumahan;

                $anggota = $db->table('dtsen_art')->where('id_kk', $id_kk)->where('deleted_at', null)->get()->getResultArray();

                // 🚀 PREFILL GEO (Dari dtsen_rt)
                $payload['geo'] = ['lat' => $rtData['latitude'] ?? '', 'lng' => $rtData['longitude'] ?? ''];

                // ... (kode perumahan) ...

                return view('dtsen/pembaruan/detail', [
                    'title' => 'Detail Pembaruan Keluarga',
                    'namaApp' => nameApp(),
                    'user' => session()->get(),
                    'kkData' => $kkData,
                    'rtData' => $rtData,
                    'perumahan' => $perumahan,
                    'kond' => $kondisiFinal, // 🚀 SUNTIKAN SAPU JAGAT: Kirim data kondisi terbaru ke View
                    'anggota' => $anggota,
                    'payload' => $payload,
                    'usulan' => $usulan,
                    'id_kk' => $usulan['dtsen_kk_id'] ?? $kkData['id_kk'],
                    'sumber' => 'usulan', // (atau 'utama' untuk mode 7)
                    'kategori_desil' => $kategoriDesil,
                    'is_submitted_ready' => $is_submitted_ready
                ]);
            }

            // 8) MODE USULAN
            $payload['perumahan'] = $payload['perumahan'] ?? [];
            if (!isset($payload['perumahan']['kondisi']) || !is_array($payload['perumahan']['kondisi'])) $payload['perumahan']['kondisi'] = $payloadPerumahan['kondisi'] ?? [];
            if (!isset($payload['perumahan']['sanitasi']) || !is_array($payload['perumahan']['sanitasi'])) $payload['perumahan']['sanitasi'] = $payloadPerumahan['sanitasi'] ?? [];
            $payload['perumahan']['wilayah_nama'] = $wilayahNama;

            $perumahan = [
                'no_kk'               => $payloadPerumahan['no_kk'] ?? $kkData['no_kk'] ?? '',
                'kepala_keluarga'     => $payloadPerumahan['kepala_keluarga'] ?? $kkData['kepala_keluarga'] ?? '',
                'nik_kepala_keluarga' => $payloadPerumahan['nik_kepala_keluarga'] ?? $kkData['nik_kepala_keluarga'] ?? '',
                'jumlah_anggota'      => $payloadPerumahan['jumlah_anggota'] ?? $kkData['jumlah_anggota'] ?? '',
                'nama_jalan'          => $payloadPerumahan['nama_jalan'] ?? $kkData['nama_jalan'] ?? '',
                'nomor_rumah'         => $payloadPerumahan['nomor_rumah'] ?? $kkData['nomor_rumah'] ?? '',
                'dusun'               => $payloadPerumahan['dusun'] ?? $kkData['dusun'] ?? '',
                'kode_pos'            => $payloadPerumahan['kode_pos'] ?? $kkData['kode_pos'] ?? '',
                'is_alamat_sesuai_kk' => $payloadPerumahan['is_alamat_sesuai_kk'] ?? $kkData['is_alamat_sesuai_kk'] ?? 'Ya',
                'alamat'              => $payloadPerumahan['alamat'] ?? $kkData['alamat'] ?? '',
                'rw'                  => $payloadPerumahan['rw'] ?? $rtData['rw'] ?? '',
                'rt'                  => $payloadPerumahan['rt'] ?? $rtData['rt'] ?? '',
                'status_kepemilikan'  => $payloadPerumahan['status_kepemilikan'] ?? ($payloadPerumahan['kondisi']['status_kepemilikan'] ?? null) ?? $statusKepemilikan,
                'kategori_adat'       => $payloadPerumahan['kategori_adat'] ?? '',
                'nama_suku'           => $payloadPerumahan['nama_suku'] ?? '',
                'wilayah_nama'        => $wilayahNama,
                'kondisi'             => $kondisiFinal, // 🚀 Sama, gunakan array pintar agar sinkron
                'sanitasi'            => $payload['perumahan']['sanitasi'],
            ];

            $anggota = $db->table('dtsen_usulan_art')->where('dtsen_usulan_id', $usulan['id'])->where('deleted_at', null)->get()->getResultArray();

            // ... (kode perumahan) ...

            return view('dtsen/pembaruan/detail', [
                'title' => 'Detail Pembaruan Keluarga',
                'namaApp' => nameApp(),
                'user' => session()->get(),
                'kkData' => $kkData,
                'rtData' => $rtData,
                'perumahan' => $perumahan,
                'kond' => $kondisiFinal, // 🚀 SUNTIKAN SAPU JAGAT: Kirim data kondisi terbaru ke View
                'anggota' => $anggota,
                'payload' => $payload,
                'usulan' => $usulan,
                'id_kk' => $usulan['dtsen_kk_id'] ?? $kkData['id_kk'],
                'sumber' => 'usulan', // (atau 'utama' untuk mode 7)
                'kategori_desil' => $kategoriDesil,
                'is_submitted_ready' => $is_submitted_ready
            ]);
        } catch (\Throwable $e) {
            return view('errors/html/error_general', ['message' => 'Gagal memuat detail keluarga: ' . $e->getMessage()]);
        }
    }

    /**
     * 💾 Simpan data keluarga (tab Perumahan) 
     * - Menangkap Wilayah, GeoTag, dan Data BPS
     */
    public function saveKeluarga()
    {
        $post = $this->request->getPost();
        $session = session();
        $userId = $session->get('id_user') ?? $session->get('user_id') ?? $session->get('id') ?? 0;
        $mode = $post['sumber'] ?? 'utama';

        try {
            $idKk = $post['id_kk'] ?? null;

            if (empty($idKk) && $mode === 'baru') {
                $kodeDesa = $post['village'] ?? $session->get('kode_desa') ?? null;
                $rw = trim($post['rw'] ?? '');
                $rt = trim($post['rt'] ?? '');

                $dataRT = [
                    'kode_desa'         => $kodeDesa,
                    'rw'                => $rw,
                    'rt'                => $rt,
                    'alamat'            => trim($post['alamat'] ?? ''),
                    'latitude'          => trim($post['latitude'] ?? ''),
                    'longitude'         => trim($post['longitude'] ?? ''),
                    'source_name'       => 'saveKeluarga_baru',
                    'created_by'        => $userId,
                    'created_at'        => date('Y-m-d H:i:s')
                ];
                $this->db->table('dtsen_rt')->insert($dataRT);
                $idRt = $this->db->insertID();

                $dataKK = [
                    'id_rt'                    => $idRt,
                    'no_kk'                    => trim($post['no_kk'] ?? ''),
                    'kepala_keluarga'          => trim($post['kepala_keluarga'] ?? ''),
                    'nik_kepala_keluarga'      => trim($post['nik_kepala_keluarga'] ?? ''),
                    'jumlah_anggota'           => trim($post['jumlah_anggota'] ?? ''),
                    'nama_jalan'               => trim($post['nama_jalan'] ?? ''),
                    'nomor_rumah'              => trim($post['nomor_rumah'] ?? ''),
                    'dusun'                    => trim($post['dusun'] ?? ''),
                    'kode_pos'                 => trim($post['kode_pos'] ?? ''),
                    'is_alamat_sesuai_kk'      => trim($post['is_alamat_sesuai_kk'] ?? 'Ya'),
                    'alamat'                   => trim($post['alamat'] ?? ''),
                    'created_by'               => $userId,
                    'created_at'               => date('Y-m-d H:i:s'),
                ];
                $this->db->table('dtsen_kk')->insert($dataKK);
                $idKk = $this->db->insertID();

                $payloadBaru = [
                    'perumahan' => array_merge($dataKK, [
                        'wilayah' => [
                            'provinsi'  => $post['provinsi'] ?? '',
                            'kabupaten' => $post['regency'] ?? '',
                            'kecamatan' => $post['district'] ?? '',
                            'desa'      => $post['village'] ?? ''
                        ]
                    ]),
                    'geo' => ['lat' => $post['latitude'] ?? '', 'lng' => $post['longitude'] ?? '']
                ];

                $this->db->table('dtsen_usulan')->insert([
                    'usulan_no'    => 'PDK-' . date('ymdHis'),
                    'jenis'        => 'keluarga_baru',
                    'status'       => 'draft',
                    'dtsen_kk_id'  => $idKk,
                    'no_kk_target' => $dataKK['no_kk'],
                    'created_by'   => $userId,
                    'payload'      => json_encode($payloadBaru, JSON_UNESCAPED_UNICODE),
                    'created_at'   => date('Y-m-d H:i:s')
                ]);

                return $this->response->setJSON(['status' => 'success', 'message' => 'Keluarga baru berhasil dibuat.', 'id_kk' => $idKk, 'usulan_id' => $newUsulanId ?? null, 'usulan_status' => 'draft']);
            }

            // 🟢 MODE PEMBARUAN / DRAFT
            $kkData = $this->db->table('dtsen_kk')->where('id_kk', $idKk)->get()->getRowArray();
            if (!$kkData) throw new \Exception('Data KK tidak ditemukan.');

            $rtData = $this->db->table('dtsen_rt')->where('id_rt', $kkData['id_rt'])->get()->getRowArray() ?? [];

            $perumahanBaru = [
                'no_kk'               => $post['no_kk'] ?? $kkData['no_kk'],
                'kepala_keluarga'     => $post['kepala_keluarga'] ?? $kkData['kepala_keluarga'],
                'nik_kepala_keluarga' => $post['nik_kepala_keluarga'] ?? $kkData['nik_kepala_keluarga'] ?? '',
                'jumlah_anggota'      => $post['jumlah_anggota'] ?? $kkData['jumlah_anggota'] ?? '',
                'nama_jalan'          => $post['nama_jalan'] ?? $kkData['nama_jalan'] ?? '',
                'nomor_rumah'         => $post['nomor_rumah'] ?? $kkData['nomor_rumah'] ?? '',
                'dusun'               => $post['dusun'] ?? $kkData['dusun'] ?? '',
                'kode_pos'            => $post['kode_pos'] ?? $kkData['kode_pos'] ?? '',
                'is_alamat_sesuai_kk' => $post['is_alamat_sesuai_kk'] ?? $kkData['is_alamat_sesuai_kk'] ?? 'Ya',
                'alamat'              => $post['alamat'] ?? $rtData['alamat'] ?? $kkData['alamat'] ?? '',
                'rw'                  => $post['rw'] ?? $rtData['rw'] ?? '',
                'rt'                  => $post['rt'] ?? $rtData['rt'] ?? ''
            ];

            $wilayahBaru = [
                'provinsi'  => $post['provinsi'] ?? '',
                'kabupaten' => $post['regency'] ?? '',
                'kecamatan' => $post['district'] ?? '',
                'desa'      => $post['village'] ?? ''
            ];

            // Cari usulan yang sedang berjalan (draft/submitted)
            $usulanAktif = $this->db->table('dtsen_usulan')->where('dtsen_kk_id', $idKk)->whereIn('status', ['draft', 'submitted'])->orderBy('id', 'DESC')->get()->getRowArray();

            if ($usulanAktif) {
                // ========================================================
                // 1. UPDATE DRAFT YANG SUDAH ADA (AMAN)
                // ========================================================
                $payloadLama = json_decode($usulanAktif['payload'] ?? '{}', true);
                if (!is_array($payloadLama)) $payloadLama = [];
                $payloadLama['perumahan'] = $payloadLama['perumahan'] ?? [];

                $payloadGabungan = array_merge($payloadLama['perumahan'], $perumahanBaru);
                $payloadGabungan['wilayah']  = $wilayahBaru;

                // 🚀 Amankan sub-array agar tidak hilang saat array_merge
                $payloadGabungan['kondisi']        = $payloadLama['perumahan']['kondisi'] ?? [];
                $payloadGabungan['sanitasi']       = $payloadLama['perumahan']['sanitasi'] ?? [];
                $payloadGabungan['sosial_ekonomi'] = $payloadLama['perumahan']['sosial_ekonomi'] ?? [];

                $payloadLama['perumahan'] = $payloadGabungan;
                $payloadLama['geo'] = ['lat' => $post['latitude'] ?? $payloadLama['geo']['lat'] ?? '', 'lng' => $post['longitude'] ?? $payloadLama['geo']['lng'] ?? ''];

                $this->db->table('dtsen_usulan')->where('id', $usulanAktif['id'])->update([
                    'payload'    => json_encode($payloadLama, JSON_UNESCAPED_UNICODE),
                    'updated_at' => date('Y-m-d H:i:s'),
                    'updated_by' => $userId
                ]);
            } else {
                // ========================================================
                // 2. BUAT DRAFT BARU DARI DATA YANG SUDAH VERIFIED
                // ========================================================
                $usulanTerakhir = $this->db->table('dtsen_usulan')->where('dtsen_kk_id', $idKk)->orderBy('id', 'DESC')->get()->getRowArray();

                $payloadLama = [];
                if ($usulanTerakhir) {
                    $payloadLama = json_decode($usulanTerakhir['payload'] ?? '{}', true);
                    if (!is_array($payloadLama)) $payloadLama = [];
                }

                $payloadLama['perumahan'] = $payloadLama['perumahan'] ?? [];
                $payloadGabungan = array_merge($payloadLama['perumahan'], $perumahanBaru);
                $payloadGabungan['wilayah']  = $wilayahBaru;

                $payloadGabungan['kondisi']        = $payloadLama['perumahan']['kondisi'] ?? [];
                $payloadGabungan['sanitasi']       = $payloadLama['perumahan']['sanitasi'] ?? [];
                $payloadGabungan['sosial_ekonomi'] = $payloadLama['perumahan']['sosial_ekonomi'] ?? [];

                $payloadLama['perumahan'] = $payloadGabungan;
                $payloadLama['geo'] = ['lat' => $post['latitude'] ?? $rtData['latitude'] ?? '', 'lng' => $post['longitude'] ?? $rtData['longitude'] ?? ''];

                // 1. BUAT USULAN BARU
                $this->db->table('dtsen_usulan')->insert([
                    'usulan_no'    => 'PDK-' . date('ymdHis'),
                    'jenis'        => 'pembaruan',
                    'status'       => 'draft',
                    'dtsen_kk_id'  => $idKk,
                    'no_kk_target' => $kkData['no_kk'],
                    'created_by'   => $userId,
                    'payload'      => json_encode($payloadLama, JSON_UNESCAPED_UNICODE),
                    'created_at'   => date('Y-m-d H:i:s')
                ]);
                $newUsulanId = $this->db->insertID(); // 🚀 Tangkap ID Draft Baru

                // ========================================================
                // 🚀 PERBAIKAN MUTLAK: KLONING DATA ANGGOTA (dtsen_usulan_art)
                // ========================================================
                $anggotaLama = [];
                if ($usulanTerakhir) {
                    // Coba sedot data anggota dari riwayat usulan sebelumnya
                    $anggotaLama = $this->db->table('dtsen_usulan_art')
                        ->where('dtsen_usulan_id', $usulanTerakhir['id'])
                        ->where('deleted_at', null)
                        ->get()->getResultArray();
                }

                if (!empty($anggotaLama)) {
                    // A. Kloning mulus dari riwayat usulan sebelumnya ke ID Usulan Baru
                    $insertArt = [];
                    foreach ($anggotaLama as $art) {
                        $insertArt[] = [
                            'dtsen_usulan_id' => $newUsulanId, // 🚀 Suntikkan ID Usulan Baru
                            'nik'             => $art['nik'],
                            'nama'            => $art['nama'],
                            'hubungan'        => $art['hubungan'],
                            'payload_member'  => $art['payload_member'],
                            'created_at'      => date('Y-m-d H:i:s'),
                            'created_by'      => $userId
                        ];
                    }
                    $this->db->table('dtsen_usulan_art')->insertBatch($insertArt);
                } else {
                    // B. Fallback: Jika usulan lama kosong, kloning dari master fisik dtsen_art
                    $dataAnggotaUtama = $this->db->table('dtsen_art')
                        ->where('id_kk', $idKk)
                        ->where('deleted_at IS NULL')
                        ->get()->getResultArray();

                    if (!empty($dataAnggotaUtama)) {
                        $insertArt = [];
                        foreach ($dataAnggotaUtama as $art) {
                            $payloadDarurat = [
                                'identitas' => [
                                    'nik' => $art['nik'],
                                    'nama' => $art['nama'],
                                    'no_hp' => $art['no_hp'] ?? '',
                                    'tempat_lahir' => $art['tempat_lahir'] ?? '',
                                    'tanggal_lahir' => $art['tanggal_lahir'] ?? '',
                                    'jenis_kelamin' => $art['jenis_kelamin'] ?? '',
                                    'status_kawin' => $art['status_kawin'] ?? '',
                                    'hubungan' => $art['shdk'] ?? '',
                                    'pekerjaan' => $art['pekerjaan'] ?? '',
                                    'pendidikan_terakhir' => $art['pendidikan_terakhir'] ?? '',
                                    'status_keberadaan' => '1'
                                ],
                                'tenaga_kerja' => [
                                    'rekening_aktif' => $art['rekening_aktif'] ?? ''
                                ]
                            ];
                            $insertArt[] = [
                                'dtsen_usulan_id' => $newUsulanId,
                                'nik'             => $art['nik'],
                                'nama'            => $art['nama'],
                                'hubungan'        => $art['shdk'] ?? null,
                                'payload_member'  => json_encode($payloadDarurat, JSON_UNESCAPED_UNICODE),
                                'created_at'      => date('Y-m-d H:i:s'),
                                'created_by'      => $userId
                            ];
                        }
                        $this->db->table('dtsen_usulan_art')->insertBatch($insertArt);
                    }
                }
            }

            // 🚀 SINKRONISASI PECAH ALAMAT (DIPINDAHKAN KE SINI KARENA TAB_KELUARGA YANG MENGIRIM RT/RW)
            if ($kkData['id_rt'] && ($usulan['status'] ?? '') !== 'applied') {
                $rtBaru     = trim($post['rt'] ?? '');
                $rwBaru     = trim($post['rw'] ?? '');
                $desaBaru   = trim($post['village'] ?? '');
                $alamatBaru = trim($post['alamat'] ?? '');

                if ($rtBaru !== $rtData['rt'] || $rwBaru !== $rtData['rw'] || ($desaBaru !== '' && $desaBaru !== $rtData['kode_desa']) || $alamatBaru !== ($rtData['alamat'] ?? '')) {
                    $jumlahPenghuni = $this->db->table('dtsen_kk')->where('id_rt', $kkData['id_rt'])->countAllResults();
                    $isPindahWilayah = ($rtBaru !== $rtData['rt'] || $rwBaru !== $rtData['rw'] || ($desaBaru !== '' && $desaBaru !== $rtData['kode_desa']));

                    if ($jumlahPenghuni > 1 && $isPindahWilayah) {
                        $this->db->table('dtsen_rt')->insert([
                            'rw'          => $rwBaru,
                            'rt' => $rtBaru,
                            'kode_desa'   => !empty($post['village']) ? $post['village'] : ($rtData['kode_desa'] ?? null),
                            'alamat'      => $alamatBaru,
                            'created_at'  => date('Y-m-d H:i:s'),
                            'created_by'  => $userId,
                            'source_name' => 'pecah_alamat_draft'
                        ]);
                        $idRtBaru = $this->db->insertID();
                        $this->db->table('dtsen_kk')->where('id_kk', $idKk)->update(['id_rt' => $idRtBaru]);
                    } else {
                        $this->db->table('dtsen_rt')->where('id_rt', $kkData['id_rt'])->update([
                            'rw'         => $rwBaru,
                            'rt' => $rtBaru,
                            'kode_desa'  => !empty($post['village']) ? $post['village'] : ($rtData['kode_desa'] ?? null),
                            'alamat'     => $alamatBaru,
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                }
            }

            $activeUsulanId = $newUsulanId ?? ($usulanAktif['id'] ?? null);
            return $this->response->setJSON(['status' => 'success', 'message' => 'Data keluarga berhasil disimpan.', 'id_kk' => $idKk, 'usulan_id' => $activeUsulanId, 'usulan_status' => 'draft']);
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * 🏠 Simpan data Tab “Keterangan Perumahan”
     */
    public function saveRumah()
    {
        try {
            $post = $this->request->getPost();
            $user = session()->get();

            $usulanId = $post['dtsen_usulan_id'] ?? null;
            if (!$usulanId) return $this->response->setJSON(['status' => 'error', 'message' => 'ID usulan tidak ditemukan.']);

            // 🚀 VALIDASI SERVER-SIDE: PENGELUARAN WAJIB LISTRIK, INTERNET & PENGELUARAN RUTIN
            $rawListrik  = preg_replace('/\D/', '', (string) ($post['pengeluaran_listrik'] ?? ''));
            $rawInternet = preg_replace('/\D/', '', (string) ($post['pengeluaran_internet'] ?? ''));

            if ($rawListrik === '') {
                return $this->response->setJSON([
                    'status'  => 'error',
                    'field'   => 'pengeluaran_listrik',
                    'message' => 'Total Pengeluaran Listrik per bulan wajib diisi (minimal Rp 1.000).',
                ]);
            }
            if ((int) $rawListrik < 1000) {
                return $this->response->setJSON([
                    'status'  => 'error',
                    'field'   => 'pengeluaran_listrik',
                    'message' => 'Total Pengeluaran Listrik per bulan minimal Rp 1.000.',
                ]);
            }
            if ($rawInternet === '') {
                return $this->response->setJSON([
                    'status'  => 'error',
                    'field'   => 'pengeluaran_internet',
                    'message' => 'Total Pengeluaran Internet per bulan wajib diisi (isi 0 jika tidak ada pengeluaran internet).',
                ]);
            }

            $makanMingguan   = (int) preg_replace('/\D/', '', $post['pengeluaran_makan_mingguan'] ?? '0');
            $nonMakanBulanan = (int) preg_replace('/\D/', '', $post['pengeluaran_non_makan_bulanan'] ?? '0');
            $nonMakanTahunan = (int) preg_replace('/\D/', '', $post['pengeluaran_non_makan_tahunan'] ?? '0');

            if ($makanMingguan <= 19999) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Nominal pengeluaran makan per minggu belum rasional. Mohon isi sesuai kondisi riil keluarga.']);
            }
            if ($nonMakanBulanan <= 19999) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Nominal pengeluaran bukan makanan rutin bulanan belum rasional. Mohon isi sesuai kondisi riil keluarga.']);
            }
            if ($nonMakanTahunan <= 19999) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Nominal pengeluaran bukan makanan tahunan belum rasional. Mohon isi sesuai kondisi riil keluarga.']);
            }

            $this->db->transBegin();

            $usulanRow = $this->db->table('dtsen_usulan')->select('id, payload, status, dtsen_kk_id')->where('id', $usulanId)->get()->getRowArray();
            if (!$usulanRow) throw new \Exception('Data usulan tidak ditemukan.');

            $noKkLainnya = $post['no_kk_lainnya'] ?? [];
            $adaKKLain = ($post['is_tinggal_bersama'] ?? '') === 'Ya'
                && (int)($post['jumlah_kk_dalam_rumah'] ?? 0) > 0
                && is_array($noKkLainnya)
                && count(array_filter($noKkLainnya, static fn($noKk) => trim((string)$noKk) !== '')) > 0;

            if ($adaKKLain) {
                $anggotaNik = [];
                $anggotaUtama = $this->db->table('dtsen_art')
                    ->select('nik')
                    ->where('id_kk', $usulanRow['dtsen_kk_id'])
                    ->where('deleted_at', null)
                    ->get()
                    ->getResultArray();
                $anggotaUsulan = $this->db->table('dtsen_usulan_art')
                    ->select('nik')
                    ->where('dtsen_usulan_id', $usulanRow['id'])
                    ->where('deleted_at', null)
                    ->get()
                    ->getResultArray();

                foreach (array_merge($anggotaUtama, $anggotaUsulan) as $anggota) {
                    if (!empty($anggota['nik'])) {
                        $anggotaNik[$anggota['nik']] = true;
                    }
                }

                $jumlahAnggota = count($anggotaNik);
                $jumlahOrang = (int)($post['jumlah_orang_dalam_rumah'] ?? 0);
                if ($jumlahAnggota > 0 && $jumlahOrang === $jumlahAnggota) {
                    $this->db->transRollback();
                    return $this->response->setJSON([
                        'status' => 'error',
                        'field' => 'jumlah_orang_dalam_rumah',
                        'message' => 'Jumlah orang dalam rumah harus lebih banyak dari jumlah anggota pada Tab Anggota karena terdapat KK lain.'
                    ]);
                }
            }

            $payloadLama = json_decode($usulanRow['payload'] ?? '{}', true);
            if (!is_array($payloadLama)) $payloadLama = [];
            $gabungan = $payloadLama['perumahan'] ?? [];

            // 🚀 FUNGSI HELPER UNTUK ARRAY (No KK, Pelanggan, Meter, Daya)
            $getArray = function ($key) use ($post) {
                if (!isset($post[$key])) return '';
                return is_array($post[$key]) ? implode(',', array_filter($post[$key], fn($v) => trim($v) !== '')) : trim($post[$key]);
            };

            // 🚀 UPDATE NODE KONDISI FISIK
            $gabungan['kondisi'] = array_merge($gabungan['kondisi'] ?? [], [
                'jenis_bangunan'           => $post['jenis_bangunan'] ?? '',
                'is_tinggal_bersama'       => $post['is_tinggal_bersama'] ?? '',
                'jumlah_kk_dalam_rumah'    => $post['jumlah_kk_dalam_rumah'] ?? '',
                'no_kk_lainnya'            => $getArray('no_kk_lainnya'),
                'jumlah_orang_dalam_rumah' => $post['jumlah_orang_dalam_rumah'] ?? '',
                'perkiraan_harga_sewa'     => $post['perkiraan_harga_sewa'] ?? '',
                'status_kepemilikan'       => $post['status_kepemilikan'] ?? '',
                'bukti_kepemilikan'        => $post['bukti_kepemilikan'] ?? '',
                'luas_lantai'              => (float)($post['luas_lantai'] ?? 0),
                'jenis_lantai'             => $post['jenis_lantai'] ?? '',
                'kondisi_lantai'           => $post['kondisi_lantai'] ?? '',
                'jenis_dinding'            => $post['jenis_dinding'] ?? '',
                'kondisi_dinding'          => $post['kondisi_dinding'] ?? '',
                'jenis_atap'               => $post['jenis_atap'] ?? '',
                'kondisi_atap'             => $post['kondisi_atap'] ?? '',
                'bahan_bakar'              => $post['bahan_bakar'] ?? '',
                'sumber_air'               => $post['sumber_air'] ?? '',
                'sumber_listrik'           => $post['sumber_listrik'] ?? '',
                'jumlah_meteran_listrik'   => $post['jumlah_meteran_listrik'] ?? '',
                'nomor_pelanggan'          => $getArray('nomor_pelanggan'),
                'nomor_meter'              => $getArray('nomor_meter'),
                'daya_listrik'             => $getArray('daya_listrik')
            ]);

            // 🚀 UPDATE NODE SANITASI
            $gabungan['sanitasi'] = array_merge($gabungan['sanitasi'] ?? [], [
                'fasilitas_bab'       => $post['fasilitas_bab'] ?? '',
                'jenis_kloset'        => $post['jenis_kloset'] ?? '',
                'jarak_air_ke_limbah' => $post['jarak_air_ke_limbah'] ?? '',
                'pembuangan_tinja'    => $post['pembuangan_tinja'] ?? ''
            ]);

            // 🚀 UPDATE NODE SOSIAL EKONOMI (Finansial)
            $payloadLama['sosial_ekonomi'] = [
                'pengeluaran_listrik'           => $post['pengeluaran_listrik'] ?? '',
                'pengeluaran_pulsa'             => $post['pengeluaran_pulsa'] ?? '',
                'pengeluaran_internet'          => $post['pengeluaran_internet'] ?? '',
                'pengeluaran_makan_mingguan'    => $post['pengeluaran_makan_mingguan'] ?? '',
                'pengeluaran_non_makan_bulanan' => $post['pengeluaran_non_makan_bulanan'] ?? '',
                'pengeluaran_non_makan_tahunan' => $post['pengeluaran_non_makan_tahunan'] ?? '',
                'pendapatan_gaji'               => $post['pendapatan_gaji'] ?? '',
                'pendapatan_usaha'              => $post['pendapatan_usaha'] ?? '',
                'pendapatan_lainnya'            => $post['pendapatan_lainnya'] ?? ''
            ];

            $payloadLama['perumahan'] = $gabungan;

            $this->db->table('dtsen_usulan')->where('id', $usulanId)->update([
                'payload'    => json_encode($payloadLama, JSON_UNESCAPED_UNICODE),
                'updated_at' => date('Y-m-d H:i:s'),
                'summary'    => 'Data rumah diperbarui oleh ' . ($user['nama'] ?? 'Sistem')
            ]);

            $this->db->table('dtsen_kk')->where('id_kk', $usulanRow['dtsen_kk_id'])->update(['is_recovery_needed' => 0]);
            $this->db->transCommit();

            return $this->response->setJSON(['status' => 'success', 'message' => 'Data rumah & finansial berhasil disimpan.']);
        } catch (\Throwable $e) {
            $this->db->transRollback();
            return $this->response->setJSON(['status' => 'error', 'message' => 'Gagal menyimpan: ' . $e->getMessage()]);
        }
    }

    /**
     * 🧱 Simpan Data Kepemilikan Aset
     */
    public function saveAset()
    {
        try {
            $request  = service('request');
            $usulanId = $request->getPost('dtsen_usulan_id');
            $userId   = session()->get('id_user') ?? session()->get('id') ?? 0;

            if (empty($usulanId)) return $this->response->setJSON(['status' => 'error', 'message' => 'ID usulan tidak ditemukan.']);

            $usulan = $this->db->table('dtsen_usulan')->select('id, payload')->where('id', $usulanId)->get()->getRowArray();
            if (!$usulan) return $this->response->setJSON(['status' => 'error', 'message' => 'Data usulan tidak ditemukan.']);

            $payloadLama = json_decode($usulan['payload'] ?? '{}', true);
            if (!is_array($payloadLama)) $payloadLama = [];
            $payloadLama['aset'] = $payloadLama['aset'] ?? [];

            // 🚀 ASET BERGERAK DAN TERNAK
            $asetBaru = [
                'tabung_gas_3kg'     => $request->getPost('tabung_gas_3kg') ?? 0,
                'tabung_gas'         => $request->getPost('tabung_gas') ?? 0,
                'kulkas'             => $request->getPost('kulkas') ?? 0,
                'ac'                 => $request->getPost('ac') ?? 0,
                'emas'               => $request->getPost('emas') ?? 0,
                'laptop'             => $request->getPost('laptop') ?? 0,
                'sepeda_motor'       => $request->getPost('sepeda_motor') ?? 0,
                'nilai_sepeda_motor' => str_replace('.', '', $request->getPost('nilai_sepeda_motor') ?? ''), // 🚀 TANGKAP NILAI MOTOR
                'mobil'              => $request->getPost('mobil') ?? 0,
                'nilai_mobil'        => str_replace('.', '', $request->getPost('nilai_mobil') ?? ''), // 🚀 TANGKAP NILAI MOBIL
                'water_heater'       => $request->getPost('water_heater') ?? 0,
                'telepon_rumah'      => $request->getPost('telepon_rumah') ?? 0,
                'tv_lcd'             => $request->getPost('tv_lcd') ?? 0,
                'sepeda'             => $request->getPost('sepeda') ?? 0,
                'perahu'             => $request->getPost('perahu') ?? 0,
                'smartphone'         => $request->getPost('smartphone') ?? 0,
                'sapi'               => $request->getPost('sapi') ?? 0,
                'kerbau'             => $request->getPost('kerbau') ?? 0,
                'kuda'               => $request->getPost('kuda') ?? 0,
                'kambing'            => $request->getPost('kambing') ?? 0,
                'babi'               => $request->getPost('babi') ?? 0,
                // === ASET TIDAK BERGERAK ===
                'luas_sawah'         => $request->getPost('luas_sawah') ?? '',
                'nilai_sawah'        => str_replace('.', '', $request->getPost('nilai_sawah') ?? ''), // Simpan integer bersih
                'memiliki_lahan'     => $request->getPost('memiliki_lahan') ?? '',
                'rumah_lain'         => $request->getPost('rumah_lain') ?? '',
                'nilai_rumah_lain'   => str_replace('.', '', $request->getPost('nilai_rumah_lain') ?? '') // Simpan integer bersih
            ];

            $payloadLama['aset'] = array_merge($payloadLama['aset'], $asetBaru);

            $this->db->table('dtsen_usulan')->where('id', $usulanId)->update([
                'payload'    => json_encode($payloadLama, JSON_UNESCAPED_UNICODE),
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $userId
            ]);

            return $this->response->setJSON(['status' => 'success', 'message' => 'Data aset berhasil disimpan.']);
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * 📸 Simpan Foto
     */
    public function saveFoto()
    {
        $this->response->setHeader('Content-Type', 'application/json');
        try {
            $session = session();
            $userId  = $session->get('id_user') ?? $session->get('id') ?? 0;
            $usulanId = $this->request->getPost('dtsen_usulan_id');

            if (empty($usulanId)) return $this->response->setJSON(['status' => 'error', 'message' => 'ID usulan tidak ditemukan.']);

            // 🔍 Ambil data usulan
            $usulan = $this->db->table('dtsen_usulan')->select('id, payload, dtsen_kk_id')->where('id', $usulanId)->get()->getRowArray();
            $payloadLama = json_decode($usulan['payload'] ?? '{}', true);
            $payloadLama['foto'] = $payloadLama['foto'] ?? [];
            $geoGabungan = $payloadLama['geo'] ?? [];

            // 📁 Siapkan direktori upload
            $uploadBase = FCPATH . 'data/usulan/';
            $dirs = [
                'foto_identitas'   => $uploadBase . 'foto_identitas/',
                'foto_rumah'       => $uploadBase . 'foto_rumah/',
                'foto_rumah_dalam' => $uploadBase . 'foto_rumah_dalam/',
                'foto_kamar_mandi' => $uploadBase . 'foto_kamar_mandi/' // 🚀 NEW FOLDER
            ];
            foreach ($dirs as $dir) if (!is_dir($dir)) mkdir($dir, 0777, true);

            // ==========================================
            // SIAPKAN DATA UNTUK WATERMARK
            // ==========================================
            $noKKManual = trim((string)($this->request->getPost('no_kk') ?? ''));
            if ($noKKManual === '') {
                $noKK = $this->db->table('dtsen_kk')->select('no_kk')->where('id_kk', $usulan['dtsen_kk_id'])->get()->getRow('no_kk') ?? 'unknown';
            } else {
                $noKK = $noKKManual;
            }

            $kepalaKeluarga = trim((string)($this->request->getPost('kepala_keluarga') ?? ''));
            if ($kepalaKeluarga === '') {
                $kepalaKeluarga = $payloadLama['perumahan']['kepala_keluarga'] ?? 'Tidak diketahui';
            }

            $lat = trim((string)($this->request->getPost('latitude') ?? ''));
            $lng = trim((string)($this->request->getPost('longitude') ?? ''));

            // Normalisasi lat/lng untuk nama file
            $latForFile = str_replace([' ', ','], ['_', '_'], $lat !== '' ? $lat : '0');
            $lngForFile = str_replace([' ', ','], ['_', '_'], $lng !== '' ? $lng : '0');

            // Nama Wilayah untuk Watermark
            $kodeDesaFull = $session->get('kode_desa');
            $WilayahModel = new \App\Models\WilayahModel();
            $desaRow = $WilayahModel
                ->select("tb_villages.name AS desa, tb_districts.name AS kecamatan, tb_regencies.name AS kabupaten, tb_provinces.name AS provinsi")
                ->join('tb_districts', 'tb_districts.id = tb_villages.district_id', 'left')
                ->join('tb_regencies', 'tb_regencies.id = tb_villages.regency_id', 'left')
                ->join('tb_provinces', 'tb_provinces.id = tb_villages.province_id', 'left')
                ->where('tb_villages.id', $kodeDesaFull)
                ->get()
                ->getRowArray();

            $namaDesa      = strtoupper($desaRow['desa'] ?? '-');
            $namaKecamatan = strtoupper($desaRow['kecamatan'] ?? '-');
            $namaKabupaten = strtoupper($desaRow['kabupaten'] ?? '-');
            $namaProvinsi  = strtoupper($desaRow['provinsi'] ?? '-');
            $wilayahFull   = "Desa {$namaDesa}, Kec. {$namaKecamatan}, Kab. {$namaKabupaten}, Prov. {$namaProvinsi}";

            // ==========================================
            // 🚀 MAPPING & VALIDASI KELENGKAPAN 4 FOTO
            // ==========================================
            $fotoFields = [
                'foto_ktp'         => ['path' => 'foto_identitas/',   'key' => 'ktp_kk'],
                'foto_depan'       => ['path' => 'foto_rumah/',       'key' => 'depan'],
                'foto_dalam'       => ['path' => 'foto_rumah_dalam/', 'key' => 'dalam'],
                'foto_kamar_mandi' => ['path' => 'foto_kamar_mandi/', 'key' => 'kamar_mandi'] // 🚀 NEW
            ];

            $fotoGabungan = $payloadLama['foto'];

            $postBab = trim((string)($this->request->getPost('fasilitas_bab') ?? ''));
            $fasilitasBab = $postBab !== '' ? $postBab : trim((string)($payloadLama['perumahan']['sanitasi']['fasilitas_bab'] ?? ''));
            $isTidakAdaBab = ($fasilitasBab === 'Tidak ada fasilitas');

            $fileKtp = $this->request->getFile('foto_ktp');
            $hasNewKtp = ($fileKtp && $fileKtp->isValid() && !$fileKtp->hasMoved());
            $hasOldKtp = (!empty($fotoGabungan['ktp_kk']) && !str_contains($fotoGabungan['ktp_kk'], 'noimage.png'));

            $fileDepan = $this->request->getFile('foto_depan');
            $hasNewDepan = ($fileDepan && $fileDepan->isValid() && !$fileDepan->hasMoved());
            $hasOldDepan = (!empty($fotoGabungan['depan']) && !str_contains($fotoGabungan['depan'], 'noimage.png'));

            $fileDalam = $this->request->getFile('foto_dalam');
            $hasNewDalam = ($fileDalam && $fileDalam->isValid() && !$fileDalam->hasMoved());
            $hasOldDalam = (!empty($fotoGabungan['dalam']) && !str_contains($fotoGabungan['dalam'], 'noimage.png'));

            $fileWc = $this->request->getFile('foto_kamar_mandi');
            $hasNewWc = ($fileWc && $fileWc->isValid() && !$fileWc->hasMoved());
            $oldWc = $fotoGabungan['kamar_mandi'] ?? ($fotoGabungan['mck'] ?? '');
            $hasOldRealWc = (!empty($oldWc) && !str_contains($oldWc, 'noimage.png') && !str_contains($oldWc, 'image_not_available.jpg'));

            $missingErrors = [];
            if (!$hasNewKtp && !$hasOldKtp) {
                $missingErrors[] = 'Foto KTP / KK';
            }
            if (!$hasNewDepan && !$hasOldDepan) {
                $missingErrors[] = 'Foto Rumah Tampak Depan';
            }
            if (!$hasNewDalam && !$hasOldDalam) {
                $missingErrors[] = 'Foto Ruang Tamu / Dalam';
            }

            if (!$hasNewWc && !$hasOldRealWc) {
                if (!$isTidakAdaBab) {
                    $missingErrors[] = 'Foto Kamar Mandi / WC';
                } else {
                    // 🚀 Khusus "Tidak ada fasilitas": boleh diganti dengan public\assets\images\image_not_available.jpg
                    $fotoGabungan['kamar_mandi'] = 'assets/images/image_not_available.jpg';
                }
            }

            if (!empty($missingErrors)) {
                $pesanError = 'Upload gagal! Foto berikut masih kosong dan wajib diisi: ' . implode(', ', $missingErrors) . '.';
                if (!$isTidakAdaBab && in_array('Foto Kamar Mandi / WC', $missingErrors)) {
                    $pesanError .= ' (Foto Kamar Mandi/WC wajib diunggah karena Kepemilikan Fasilitas BAB di Tab Rumah tidak bernilai "Tidak ada fasilitas")';
                }
                return $this->response->setJSON([
                    'status' => 'error',
                    'message' => $pesanError
                ]);
            }

            foreach ($fotoFields as $field => $opt) {
                $file = $this->request->getFile($field);
                if ($file && $file->isValid() && !$file->hasMoved()) {

                    $timestamp = time();
                    $newName = 'sinden_' . preg_replace('/\s+/', '', $noKK) . '_' . $field . '_' . $latForFile . '_' . $lngForFile . '_' . $timestamp . '.' . $file->getExtension();
                    $finalPath = $uploadBase . $opt['path'] . $newName;

                    // Pindah file ke folder tujuan
                    $file->move($uploadBase . $opt['path'], $newName, true);

                    // 🚀 WATERMARK & KOMPRESI (Berlaku untuk semua KECUALI foto KTP)
                    if ($field !== 'foto_ktp') {
                        $latText = $lat !== '' ? $lat : ($geoGabungan['lat'] ?? '-');
                        $lngText = $lng !== '' ? $lng : ($geoGabungan['lng'] ?? '-');

                        // Panggil helper watermark
                        applyWatermarkPremium($finalPath, [
                            'no_kk'     => (string) $noKK,
                            'kepala'    => (string) $kepalaKeluarga,
                            'petugas'   => (string) ($session->get('fullname') ?? 'Petugas'),
                            'tanggal'   => date('d F Y'),
                            'latitude'  => (string) $latText,
                            'longitude' => (string) $lngText,
                            'wilayah'   => (string) $wilayahFull
                        ]);

                        // Kompresi ukuran file max 500kb
                        recompressImageToTarget($finalPath, 500);
                    }

                    // Simpan path ke payload JSON
                    $fotoGabungan[$opt['key']] = 'data/usulan/' . $opt['path'] . $newName;
                }
            }

            // ==========================================
            // SIMPAN GEOTAG & UPDATE DATABASE
            // ==========================================
            $geoGabungan['lat'] = $lat !== '' ? $lat : ($geoGabungan['lat'] ?? null);
            $geoGabungan['lng'] = $lng !== '' ? $lng : ($geoGabungan['lng'] ?? null);

            $payloadLama['foto'] = $fotoGabungan;
            $payloadLama['geo']  = $geoGabungan;

            $this->db->table('dtsen_usulan')->where('id', $usulanId)->update([
                'payload'    => json_encode($payloadLama, JSON_UNESCAPED_UNICODE),
                'updated_by' => $userId,
                'updated_at' => date('Y-m-d H:i:s')
            ]);

            return $this->response->setJSON([
                'status'  => 'success',
                'message' => 'Data foto berhasil disimpan dan diberi watermark!',
                'data'    => ['foto' => $fotoGabungan]
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ saveFoto() error: ' . $e->getMessage());
            return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * 💾 Simpan data anggota individu
     */
    public function saveAnggota()
    {
        $request = $this->request;
        $db = \Config\Database::connect();
        $session = session();

        try {
            $post = $request->getPost();
            $userId = $session->get('id_user') ?? $session->get('id') ?? 'system';

            if (empty($post['nik']) || empty($post['nama'])) return $this->response->setJSON(['status' => 'error', 'message' => 'NIK dan Nama wajib diisi.']);

            $idKk = $post['id_kk'] ?? null;
            $usulan = $db->table('dtsen_usulan')->where('dtsen_kk_id', $idKk)->whereIn('status', ['draft', 'submitted'])->orderBy('id', 'DESC')->get()->getRowArray();

            if (!$usulan) {
                $db->table('dtsen_usulan')->insert([
                    'usulan_no'   => 'ART-' . date('ymdHis'),
                    'jenis' => 'pembaruan',
                    'status' => 'draft',
                    'dtsen_kk_id' => $idKk,
                    'created_by' => $userId,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
                $usulan_id = $db->insertID();
            } else {
                $usulan_id = $usulan['id'];
            }

            // 🔹 Payload Individu (Usaha Dihapus, no_hp dan rekening ditambahkan)
            $payloadIndividu = [
                'identitas' => [
                    'status_keberadaan' => $post['status_keberadaan'] ?? null,
                    'individu_no_kk' => $post['individu_no_kk'] ?? null,
                    'nik' => $post['nik'] ?? null,
                    'nama' => $post['nama'] ?? null,
                    'no_hp' => $post['no_hp'] ?? null,
                    'tempat_lahir' => $post['tempat_lahir'] ?? null,
                    'tanggal_lahir' => $post['tanggal_lahir'] ?? null,
                    'jenis_kelamin' => $post['jenis_kelamin'] ?? null,
                    'status_kawin' => $post['status_kawin'] ?? null,
                    'hubungan' => $post['hubungan'] ?? null,
                    'pekerjaan' => $post['pekerjaan'] ?? null,
                    'pendidikan_terakhir' => $post['pendidikan_terakhir'] ?? null,
                    'ibu_kandung' => $post['ibu_kandung'] ?? null,
                    'provinsi' => $post['provinsi'] ?? null,
                    'kabupaten' => $post['kabupaten'] ?? null,
                    'kecamatan' => $post['kecamatan'] ?? null,
                    'desa' => $post['desa'] ?? null,

                    // 🚀 TANGKAP ALAMAT PINDAH DALAM NEGERI (Menggunakan field baru)
                    'provinsi_tujuan' => $post['provinsi_tujuan'] ?? null,
                    'kabupaten_tujuan' => $post['kabupaten_tujuan'] ?? null,
                    'kecamatan_tujuan' => $post['kecamatan_tujuan'] ?? null,
                    'desa_tujuan' => $post['desa_tujuan'] ?? null,
                    'alamat_tujuan' => $post['alamat_tujuan'] ?? null,
                    'rt_tujuan' => $post['rt_tujuan'] ?? null,
                    'rw_tujuan' => $post['rw_tujuan'] ?? null,
                    'dusun_tujuan' => $post['dusun_tujuan'] ?? null,

                    // 🚀 TANGKAP ALAMAT PINDAH LUAR NEGERI
                    'negara_tujuan' => $post['negara_tujuan'] ?? null,
                ],
                'pendidikan' => [
                    'partisipasi_sekolah' => $post['partisipasi_sekolah'] ?? null,
                    'jenjang_pendidikan' => $post['jenjang_pendidikan'] ?? null,
                    'kelas_tertinggi' => $post['kelas_tertinggi'] ?? null,
                    'ijazah_tertinggi' => $post['ijazah_tertinggi'] ?? null,
                ],
                'tenaga_kerja' => [
                    'bekerja_seminggu' => $post['bekerja_seminggu'] ?? null,
                    'lapangan_usaha' => $post['lapangan_usaha'] ?? null,
                    // 🚀 TANGKAP INPUT PROFESI LAINNYA
                    'lapangan_usaha_lainnya' => (($post['lapangan_usaha'] ?? '') === 'Lainnya') ? ($post['lapangan_usaha_lainnya'] ?? null) : null,
                    'status_pekerjaan' => $post['status_pekerjaan'] ?? null,
                    'pendapatan' => $post['pendapatan'] ?? null,
                    'keterampilan' => $post['keterampilan'] ?? [],
                    'rekening_aktif' => $post['rekening_aktif'] ?? null
                ],
                'kesehatan' => [
                    'status_hamil' => $post['status_hamil'] ?? null,
                    'disabilitas' => $post['disabilitas'] ?? [],
                    // 🚀 PERUBAHAN BPS: Pastikan penyakit_kronis ditangkap sebagai array. 
                    // Jika null, jadikan array kosong []. Jika dikirim string tunggal, paksa jadi array.
                    'penyakit_kronis' => isset($post['penyakit_kronis']) ? (is_array($post['penyakit_kronis']) ? $post['penyakit_kronis'] : [$post['penyakit_kronis']]) : [],
                ],
            ];

            $existingArt = $db->table('dtsen_usulan_art ua')
                ->select('ua.id')->join('dtsen_usulan u', 'u.id = ua.dtsen_usulan_id', 'left')
                ->where('ua.nik', $post['nik'])->where('u.dtsen_kk_id', $idKk)->get()->getRowArray();

            $dataArt = [
                'dtsen_usulan_id' => $usulan_id,
                'nik' => $post['nik'],
                'nama' => $post['nama'],
                'hubungan' => $post['hubungan'] ?? null,
                'payload_member' => json_encode($payloadIndividu, JSON_UNESCAPED_UNICODE),
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $userId
            ];

            if ($existingArt) {
                $db->table('dtsen_usulan_art')->where('id', $existingArt['id'])->update($dataArt);
            } else {
                $dataArt['created_at'] = date('Y-m-d H:i:s');
                $dataArt['created_by'] = $userId;
                $db->table('dtsen_usulan_art')->insert($dataArt);
            }

            // 🚀 SINKRONISASI LANGSUNG KE MASTER DATA (dtsen_art)
            if (!empty($post['nik'])) {
                $updateMaster = [];
                if (isset($post['pendidikan_terakhir']) && $post['pendidikan_terakhir'] !== '') {
                    $updateMaster['pendidikan_terakhir'] = $post['pendidikan_terakhir'];
                }
                if (isset($post['pekerjaan']) && $post['pekerjaan'] !== '') {
                    $updateMaster['pekerjaan'] = $post['pekerjaan'];
                }
                if (isset($post['status_kawin']) && $post['status_kawin'] !== '') {
                    $updateMaster['status_kawin'] = $post['status_kawin'];
                }
                if (!empty($updateMaster)) {
                    $updateMaster['updated_at'] = date('Y-m-d H:i:s');
                    $updateMaster['updated_by'] = $userId;
                    $db->table('dtsen_art')
                        ->where('nik', $post['nik'])
                        ->where('deleted_at IS NULL')
                        ->update($updateMaster);
                }
            }

            return $this->response->setJSON(['status' => 'success', 'message' => 'Data individu berhasil disimpan.']);
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function getAnggotaDetail($id = null)
    {
        try {
            $db = \Config\Database::connect();
            $genModel = new \App\Models\GenModel();

            if (empty($id) || !is_numeric($id)) {
                return $this->response->setJSON([
                    'status' => 'empty',
                    'data' => [
                        'usulan_id' => null,
                        'anggota_prefill' => [],
                        'dropdowns' => [
                            'status_kawin' => $genModel->getDataStatusKawin(),
                            'hubungan' => $genModel->getDataShdk(),
                            'pekerjaan' => $genModel->getPendudukPekerjaan(),
                            'pendidikan' => $genModel->getPendidikan(),
                        ]
                    ]
                ]);
            }

            $usulanArt = $db->table('dtsen_usulan_art')->where('id', $id)->get()->getRowArray();
            $usulan_id = null;
            $anggota_prefill = [];
            $art = null;

            // 🚀 SMART SENSOR: Jika tidak ditemukan di usulan_art (Berarti tombol masih pakai ID Master lama)
            if (!$usulanArt) {
                $art = $db->table('dtsen_art a')
                    ->select('a.*, kk.no_kk as individu_no_kk, kk.kepala_keluarga')
                    ->join('dtsen_kk kk', 'kk.id_kk = a.id_kk', 'left')
                    ->where('a.id_art', $id)
                    ->get()->getRowArray();

                if ($art) {
                    // Cari tahu apakah keluarga ini sedang punya draft usulan berjalan
                    $activeUsulan = $db->table('dtsen_usulan')
                        ->where('dtsen_kk_id', $art['id_kk'])
                        ->whereIn('status', ['draft', 'submitted'])
                        ->orderBy('id', 'DESC')
                        ->get()->getRowArray();

                    if ($activeUsulan) {
                        // Jika ada, cari apakah orang ini (berdasarkan NIK) sudah pernah disimpan di draft
                        $usulanArtDraft = $db->table('dtsen_usulan_art')
                            ->where('dtsen_usulan_id', $activeUsulan['id'])
                            ->where('nik', $art['nik'])
                            ->get()->getRowArray();

                        // Jika ketemu, kita paksa sistem pakai data dari draft ini!
                        if ($usulanArtDraft) {
                            $usulanArt = $usulanArtDraft;
                        }
                    }
                }
            }

            // =========================================================
            // 🚀 PERAKITAN DATA KE FRONTEND
            // =========================================================
            if ($usulanArt) {
                $payload = json_decode($usulanArt['payload_member'] ?? '{}', true);
                $anggota_prefill = array_merge(
                    [
                        'id' => $usulanArt['id'],
                        'dtsen_usulan_id' => $usulanArt['dtsen_usulan_id'],
                        'nik' => $usulanArt['nik'],
                        'nama' => $usulanArt['nama'],
                        'hubungan' => $usulanArt['hubungan'],
                    ],
                    [
                        'individu_no_kk'      => $payload['identitas']['individu_no_kk'] ?? '',
                        'no_hp'               => $payload['identitas']['no_hp'] ?? '',
                        'tempat_lahir'        => $payload['identitas']['tempat_lahir'] ?? '',
                        'tanggal_lahir'       => $payload['identitas']['tanggal_lahir'] ?? '',
                        'jenis_kelamin'       => $payload['identitas']['jenis_kelamin'] ?? '',
                        'status_kawin'        => $payload['identitas']['status_kawin'] ?? '',
                        'hubungan_keluarga'   => $payload['identitas']['hubungan'] ?? '',
                        'pekerjaan'           => $payload['identitas']['pekerjaan'] ?? '',
                        'pendidikan_terakhir' => $payload['identitas']['pendidikan_terakhir'] ?? '',
                        'ibu_kandung'         => $payload['identitas']['ibu_kandung'] ?? '',
                        'provinsi'            => $payload['identitas']['provinsi'] ?? '',
                        'kabupaten'           => $payload['identitas']['kabupaten'] ?? '',
                        'kecamatan'           => $payload['identitas']['kecamatan'] ?? '',
                        'desa'                => $payload['identitas']['desa'] ?? '',
                        'status_keberadaan'   => $payload['identitas']['status_keberadaan'] ?? 'Belum Ditentukan',
                        'partisipasi_sekolah' => $payload['pendidikan']['partisipasi_sekolah'] ?? '',
                        'jenjang_pendidikan'  => $payload['pendidikan']['jenjang_pendidikan'] ?? '',
                        'kelas_tertinggi'     => $payload['pendidikan']['kelas_tertinggi'] ?? '',
                        'ijazah_tertinggi'    => $payload['pendidikan']['ijazah_tertinggi'] ?? '',
                        'bekerja_seminggu'       => $payload['tenaga_kerja']['bekerja_seminggu'] ?? '',
                        'lapangan_usaha'         => $payload['tenaga_kerja']['lapangan_usaha'] ?? '',
                        // 🚀 TAMBAHKAN BARIS INI: Jembatan data "Lainnya" ke Frontend
                        'lapangan_usaha_lainnya' => $payload['tenaga_kerja']['lapangan_usaha_lainnya'] ?? '',
                        'status_pekerjaan'       => $payload['tenaga_kerja']['status_pekerjaan'] ?? '',
                        'pendapatan'             => $payload['tenaga_kerja']['pendapatan'] ?? '',
                        'rekening_aktif'      => $payload['tenaga_kerja']['rekening_aktif'] ?? '',
                        'keterampilan'        => $payload['tenaga_kerja']['keterampilan'] ?? [],
                        'status_hamil'        => $payload['kesehatan']['status_hamil'] ?? '',
                        // 🚀 PAKSA MENJADI ARRAY: Agar JS tidak kebingungan saat prefill checkbox
                        'penyakit_kronis'     => isset($payload['kesehatan']['penyakit_kronis']) ? (is_array($payload['kesehatan']['penyakit_kronis']) ? $payload['kesehatan']['penyakit_kronis'] : [$payload['kesehatan']['penyakit_kronis']]) : [],
                        'disabilitas'         => $payload['kesehatan']['disabilitas'] ?? [],
                    ]
                );
                $usulan_id = $usulanArt['dtsen_usulan_id'];
            } else {
                if (!$art) return $this->response->setJSON(['status' => 'error', 'message' => 'Data tidak ditemukan.']);

                $anggota_prefill = $art;

                // 🚀 ANTI-BOCOR JS: Pastikan key elemen baru ada meskipun nilainya kosong
                $anggota_prefill['no_hp'] = $art['no_hp'] ?? '';
                $anggota_prefill['rekening_aktif'] = $art['rekening_aktif'] ?? '';
                // 🚀 TAMBAHKAN BARIS INI: Master lama dipastikan belum punya teks profesi spesifik
                $anggota_prefill['lapangan_usaha_lainnya'] = '';
                $anggota_prefill['penyakit_kronis'] = []; // Master lama belum ada penyakit kronis (array kosong)
                $anggota_prefill['disabilitas'] = [];
            }

            $refStatusKawin = $genModel->getDataStatusKawin();
            $refShdk        = $genModel->getDataShdk();
            $refPekerjaan   = $genModel->getPendudukPekerjaan();
            $refPendidikan  = $genModel->getPendidikan();

            return $this->response->setJSON([
                'status'  => 'success',
                'data'    => [
                    'usulan_id' => $usulan_id,
                    'anggota_prefill' => $anggota_prefill,
                    'dropdowns' => ['status_kawin' => $refStatusKawin, 'hubungan' => $refShdk, 'pekerjaan' => $refPekerjaan, 'pendidikan' => $refPendidikan]
                ]
            ]);
        } catch (\Throwable $e) {
            return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * ♻️ Simpan Seluruh Data ke Tabel Utama (Apply)
     */
    public function apply()
    {
        $usulan_id = (int) ($this->request->getPost('usulan_id') ?? 0);
        $res = $this->applyUsulanInternal($usulan_id);

        if ($res['ok']) {
            return $this->response->setJSON([
                'status'   => 'success',
                'message'  => $res['message'],
                'redirect' => base_url('dtsen-se'),
            ]);
        }

        return $this->response->setJSON([
            'status'  => 'error',
            'message' => 'Gagal menerapkan data: ' . $res['message'],
        ]);
    }

    /**
     * Inti transaksi apply usulan ke master dtsen_rt, dtsen_kk, dtsen_art, dtsen_se.
     */
    private function applyUsulanInternal(int $usulan_id): array
    {
        $this->db->transBegin();
        try {
            $userId = session()->get('id') ?? session()->get('id_user') ?? 'system';

            $usulan = $this->db->table('dtsen_usulan')->where('id', $usulan_id)->get()->getRowArray();
            if (!$usulan) throw new \Exception('Data usulan tidak ditemukan.');

            $payload = json_decode($usulan['payload'] ?? '{}', true);
            $idKk = $usulan['dtsen_kk_id'] ?? null;
            if (!$idKk) throw new \Exception('ID KK tidak ditemukan.');

            // 🏠 1. Update dtsen_rt
            $geo      = $payload['geo'] ?? [];
            $foto     = $payload['foto'] ?? [];
            $rumah    = $payload['perumahan'] ?? [];
            $kondisi  = $rumah['kondisi'] ?? [];
            $sanitasi = $rumah['sanitasi'] ?? [];
            $wilayah  = $rumah['wilayah'] ?? [];

            $toNullIfEmpty = static fn($v) => ($v === '' || $v === null) ? null : $v;
            $toIntOrNull   = static fn($v) => ($v !== '' && $v !== null && is_numeric($v)) ? (int)$v : null;
            $toFloatOrNull = static fn($v) => ($v !== '' && $v !== null && is_numeric($v)) ? (float)$v : null;
            $mapKepemilikanRt = static function ($val, $fallback = 'Milik Sendiri') {
                $v = trim((string)$val);
                if ($v === 'Milik Sendiri') return 'Milik Sendiri';
                if ($v === 'Kontrak' || $v === 'Kontrak/Sewa') return 'Kontrak';
                if ($v === 'Menumpang' || $v === 'Bebas Sewa') return 'Menumpang';
                if ($v !== '') return 'Lainnya';
                return in_array($fallback, ['Milik Sendiri', 'Kontrak', 'Menumpang', 'Lainnya'], true) ? $fallback : 'Milik Sendiri';
            };

            $idRtSekarang = $this->db->table('dtsen_kk')->select('id_rt')->where('id_kk', $idKk)->get()->getRow('id_rt');
            if ($idRtSekarang) {
                $rtLama = $this->db->table('dtsen_rt')->where('id_rt', $idRtSekarang)->get()->getRowArray() ?? [];
                $rtFields = array_flip($this->db->getFieldNames('dtsen_rt'));
                $rawKepemilikan = $kondisi['status_kepemilikan'] ?? ($rumah['status_kepemilikan'] ?? '');
                $isTinggalBersama = $kondisi['is_tinggal_bersama'] ?? ($rtLama['is_tinggal_bersama'] ?? null);
                if (!in_array($isTinggalBersama, ['Ya', 'Tidak'], true)) {
                    $isTinggalBersama = null;
                }

                $rtUpdate = array_intersect_key([
                    'kode_desa'                => $toNullIfEmpty($wilayah['desa'] ?? ($rtLama['kode_desa'] ?? null)),
                    'rt'                       => $toNullIfEmpty($rumah['rt'] ?? ($rtLama['rt'] ?? null)),
                    'rw'                       => $toNullIfEmpty($rumah['rw'] ?? ($rtLama['rw'] ?? null)),
                    'alamat'                   => $toNullIfEmpty($rumah['alamat'] ?? ($rtLama['alamat'] ?? null)),
                    'kepemilikan_rumah'        => $mapKepemilikanRt($rawKepemilikan, $rtLama['kepemilikan_rumah'] ?? 'Milik Sendiri'),
                    'bukti_kepemilikan'        => $toNullIfEmpty($kondisi['bukti_kepemilikan'] ?? ($rtLama['bukti_kepemilikan'] ?? null)),
                    'jenis_bangunan'           => $toNullIfEmpty($kondisi['jenis_bangunan'] ?? ($rtLama['jenis_bangunan'] ?? null)),
                    'is_tinggal_bersama'       => $isTinggalBersama,
                    'jumlah_kk_dalam_rumah'    => $toIntOrNull($kondisi['jumlah_kk_dalam_rumah'] ?? ($rtLama['jumlah_kk_dalam_rumah'] ?? null)),
                    'no_kk_lainnya'            => $toNullIfEmpty($kondisi['no_kk_lainnya'] ?? ($rtLama['no_kk_lainnya'] ?? null)),
                    'jumlah_orang_dalam_rumah' => $toIntOrNull($kondisi['jumlah_orang_dalam_rumah'] ?? ($rtLama['jumlah_orang_dalam_rumah'] ?? null)),
                    'perkiraan_harga_sewa'     => $toFloatOrNull($kondisi['perkiraan_harga_sewa'] ?? ($rtLama['perkiraan_harga_sewa'] ?? null)),
                    'luas_lantai'              => $toFloatOrNull($kondisi['luas_lantai'] ?? ($rtLama['luas_lantai'] ?? null)),
                    'jenis_lantai'             => $toNullIfEmpty($kondisi['jenis_lantai'] ?? ($rtLama['jenis_lantai'] ?? null)),
                    'kondisi_lantai'           => $toNullIfEmpty($kondisi['kondisi_lantai'] ?? ($rtLama['kondisi_lantai'] ?? null)),
                    'jenis_dinding'            => $toNullIfEmpty($kondisi['jenis_dinding'] ?? ($rtLama['jenis_dinding'] ?? null)),
                    'kondisi_dinding'          => $toNullIfEmpty($kondisi['kondisi_dinding'] ?? ($rtLama['kondisi_dinding'] ?? null)),
                    'jenis_atap'               => $toNullIfEmpty($kondisi['jenis_atap'] ?? ($rtLama['jenis_atap'] ?? null)),
                    'kondisi_atap'             => $toNullIfEmpty($kondisi['kondisi_atap'] ?? ($rtLama['kondisi_atap'] ?? null)),
                    'bahan_bakar'              => $toNullIfEmpty($kondisi['bahan_bakar'] ?? ($rtLama['bahan_bakar'] ?? null)),
                    'sumber_air'               => $toNullIfEmpty($kondisi['sumber_air'] ?? ($rtLama['sumber_air'] ?? null)),
                    'sumber_listrik'           => $toNullIfEmpty($kondisi['sumber_listrik'] ?? ($rtLama['sumber_listrik'] ?? null)),
                    'jumlah_meteran_listrik'   => $toIntOrNull($kondisi['jumlah_meteran_listrik'] ?? ($rtLama['jumlah_meteran_listrik'] ?? null)),
                    'nomor_pelanggan'          => $toNullIfEmpty($kondisi['nomor_pelanggan'] ?? ($rtLama['nomor_pelanggan'] ?? null)),
                    'nomor_meter'              => $toNullIfEmpty($kondisi['nomor_meter'] ?? ($rtLama['nomor_meter'] ?? null)),
                    'daya_listrik'             => $toNullIfEmpty($kondisi['daya_listrik'] ?? ($rtLama['daya_listrik'] ?? null)),
                    'sanitasi'                 => $toNullIfEmpty($sanitasi['pembuangan_tinja'] ?? ($rtLama['sanitasi'] ?? null)),
                    'foto_rumah'               => !empty($foto['depan']) ? $foto['depan'] : ($rtLama['foto_rumah'] ?? null),
                    'foto_rumah_dalam'         => !empty($foto['dalam']) ? $foto['dalam'] : ($rtLama['foto_rumah_dalam'] ?? null),
                    'foto_kamar_mandi'         => !empty($foto['kamar_mandi']) ? $foto['kamar_mandi'] : (!empty($foto['mck']) ? $foto['mck'] : ($rtLama['foto_kamar_mandi'] ?? null)),
                    'latitude'                 => !empty($geo['lat']) ? $geo['lat'] : ($rtLama['latitude'] ?? null),
                    'longitude'                => !empty($geo['lng']) ? $geo['lng'] : ($rtLama['longitude'] ?? null),
                    'updated_at'               => date('Y-m-d H:i:s')
                ], $rtFields);
                $this->db->table('dtsen_rt')->where('id_rt', $idRtSekarang)->update($rtUpdate);
            }

            // 👪 2. Update dtsen_kk
            $kkLama = $this->db->table('dtsen_kk')->where('id_kk', $idKk)->get()->getRowArray() ?? [];
            $kkFields = array_flip($this->db->getFieldNames('dtsen_kk'));
            $isAlamatSesuai = $rumah['is_alamat_sesuai_kk'] ?? ($kkLama['is_alamat_sesuai_kk'] ?? 'Ya');
            if (!in_array($isAlamatSesuai, ['Ya', 'Tidak'], true)) {
                $isAlamatSesuai = 'Ya';
            }
            $kategoriAdat = $rumah['kategori_adat'] ?? ($kkLama['kategori_adat'] ?? 'Tidak');
            if (!in_array($kategoriAdat, ['Ya', 'Tidak'], true)) {
                $kategoriAdat = 'Tidak';
            }

            $kkUpdate = array_intersect_key([
                'is_recovery_needed'       => 0,
                'no_kk'                    => $rumah['no_kk'] ?? ($kkLama['no_kk'] ?? null),
                'kepala_keluarga'          => $rumah['kepala_keluarga'] ?? ($kkLama['kepala_keluarga'] ?? null),
                'nik_kepala_keluarga'      => $toNullIfEmpty($rumah['nik_kepala_keluarga'] ?? ($kkLama['nik_kepala_keluarga'] ?? null)),
                'jumlah_anggota'           => $toIntOrNull($rumah['jumlah_anggota'] ?? ($kkLama['jumlah_anggota'] ?? null)),
                'alamat'                   => $toNullIfEmpty($rumah['alamat'] ?? ($kkLama['alamat'] ?? null)),
                'nama_jalan'               => $toNullIfEmpty($rumah['nama_jalan'] ?? ($kkLama['nama_jalan'] ?? null)),
                'nomor_rumah'              => $toNullIfEmpty($rumah['nomor_rumah'] ?? ($kkLama['nomor_rumah'] ?? null)),
                'dusun'                    => $toNullIfEmpty($rumah['dusun'] ?? ($kkLama['dusun'] ?? null)),
                'kode_pos'                 => $toNullIfEmpty($rumah['kode_pos'] ?? ($kkLama['kode_pos'] ?? null)),
                'is_alamat_sesuai_kk'      => $isAlamatSesuai,
                'status_kepemilikan_rumah' => $toNullIfEmpty($rumah['status_kepemilikan'] ?? ($kondisi['status_kepemilikan'] ?? ($kkLama['status_kepemilikan_rumah'] ?? null))),
                'kategori_adat'            => $kategoriAdat,
                'nama_suku'                => $toNullIfEmpty($rumah['nama_suku'] ?? ($kkLama['nama_suku'] ?? null)),
                'foto_kk'                  => !empty($foto['ktp_kk']) ? $foto['ktp_kk'] : ($kkLama['foto_kk'] ?? null),
                'foto_rumah'               => !empty($foto['depan']) ? $foto['depan'] : ($kkLama['foto_rumah'] ?? null),
                'foto_rumah_dalam'         => !empty($foto['dalam']) ? $foto['dalam'] : ($kkLama['foto_rumah_dalam'] ?? null),
                'foto_kamar_mandi'         => !empty($foto['kamar_mandi']) ? $foto['kamar_mandi'] : (!empty($foto['mck']) ? $foto['mck'] : ($kkLama['foto_kamar_mandi'] ?? null)),
                'updated_at'               => date('Y-m-d H:i:s')
            ], $kkFields);
            $this->db->table('dtsen_kk')->where('id_kk', $idKk)->update($kkUpdate);

            // 👤 3. Sinkronisasi dtsen_art
            $anggotaUsulan = $this->db->table('dtsen_usulan_art')
                ->where('dtsen_usulan_id', $usulan_id)
                ->where('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();
            if (!empty($anggotaUsulan)) {
                $existingArtRows = $this->db->table('dtsen_art')
                    ->where('id_kk', $idKk)
                    ->orderBy('id_art', 'ASC')
                    ->get()
                    ->getResultArray();
                $oldArtByNik = [];
                foreach ($existingArtRows as $ea) {
                    if (!empty($ea['nik'])) {
                        $oldArtByNik[$ea['nik']] = $ea;
                    }
                }

                $this->db->table('dtsen_art')
                    ->where('id_kk', $idKk)
                    ->where('deleted_at', null)
                    ->update([
                        'deleted_at'    => date('Y-m-d H:i:s'),
                        'delete_reason' => 'Ditimpa usulan pembaruan ID ' . $usulan_id
                    ]);

                $artFields = array_flip($this->db->getFieldNames('dtsen_art'));
                $dedupAnggota = [];
                foreach ($anggotaUsulan as $art) {
                    $pm = json_decode($art['payload_member'] ?? '{}', true);
                    $nikKey = trim((string)($pm['identitas']['nik'] ?? $art['nik'] ?? ''));
                    if ($nikKey !== '') {
                        $dedupAnggota[$nikKey] = $art;
                    } else {
                        $dedupAnggota['id_' . $art['id']] = $art;
                    }
                }

                foreach ($dedupAnggota as $art) {
                    $payloadMember = json_decode($art['payload_member'] ?? '{}', true);
                    $identitas     = $payloadMember['identitas'] ?? [];
                    $tenagaKerja   = $payloadMember['tenaga_kerja'] ?? [];
                    $kesehatan     = $payloadMember['kesehatan'] ?? [];
                    $nikVal        = $toNullIfEmpty($identitas['nik'] ?? $art['nik'] ?? null);
                    $oldArt        = ($nikVal && isset($oldArtByNik[$nikVal])) ? $oldArtByNik[$nikVal] : [];

                    $disabilitasVal = $kesehatan['disabilitas'] ?? ($oldArt['disabilitas'] ?? null);
                    if (is_array($disabilitasVal)) {
                        $disabilitasVal = implode(', ', array_filter($disabilitasVal));
                    }
                    $disabilitasVal = $toNullIfEmpty($disabilitasVal);

                    $jkVal = $identitas['jenis_kelamin'] ?? ($oldArt['jenis_kelamin'] ?? null);
                    if (!in_array($jkVal, ['L', 'P'], true)) {
                        $jkVal = null;
                    }

                    $tglLahir = $identitas['tanggal_lahir'] ?? ($oldArt['tanggal_lahir'] ?? null);
                    if (empty($tglLahir) || $tglLahir === '0000-00-00') {
                        $tglLahir = null;
                    }

                    $statusHamil = (($kesehatan['status_hamil'] ?? ($oldArt['status_hamil'] ?? 'Tidak')) === 'Ya') ? 'Ya' : 'Tidak';
                    $usulanStatus = in_array($oldArt['usulan_status'] ?? '', ['draft', 'dikirim', 'diverifikasi', 'ditolak'], true) ? $oldArt['usulan_status'] : 'draft';

                    $artInsert = array_intersect_key([
                        'id_kk'               => $idKk,
                        'nik'                 => $nikVal,
                        'shdk'                => $toIntOrNull($oldArt['shdk'] ?? null),
                        'nama'                => $identitas['nama'] ?? $art['nama'] ?? '-',
                        'no_hp'               => $toNullIfEmpty($identitas['no_hp'] ?? null),
                        'rekening_aktif'      => $toNullIfEmpty($tenagaKerja['rekening_aktif'] ?? null),
                        'hubungan_keluarga'   => $toNullIfEmpty($identitas['hubungan'] ?? $art['hubungan'] ?? ($oldArt['hubungan_keluarga'] ?? null)),
                        'jenis_kelamin'       => $jkVal,
                        'tanggal_lahir'       => $tglLahir,
                        'tempat_lahir'        => $toNullIfEmpty($identitas['tempat_lahir'] ?? ($oldArt['tempat_lahir'] ?? null)),
                        'pendidikan_terakhir' => $toNullIfEmpty($identitas['pendidikan_terakhir'] ?? $identitas['pendidikan'] ?? ($oldArt['pendidikan_terakhir'] ?? null)),
                        'pekerjaan'           => $toNullIfEmpty($identitas['pekerjaan'] ?? ($oldArt['pekerjaan'] ?? null)),
                        'status_kawin'        => $toNullIfEmpty($identitas['status_kawin'] ?? ($oldArt['status_kawin'] ?? null)),
                        'disabilitas'         => $disabilitasVal,
                        'status_hamil'        => $statusHamil,
                        'ibu_kandung'         => $toNullIfEmpty($identitas['ibu_kandung'] ?? ($oldArt['ibu_kandung'] ?? null)),
                        'foto_identitas'      => $toNullIfEmpty($payloadMember['foto'] ?? ($oldArt['foto_identitas'] ?? null)),
                        'program_bansos'      => $toNullIfEmpty($oldArt['program_bansos'] ?? null),
                        'is_usulan_bansos'    => (int)($oldArt['is_usulan_bansos'] ?? 0),
                        'usulan_status'       => $usulanStatus,
                        'source_name'         => 'apply_usulan_' . $usulan_id,
                        'created_at'          => date('Y-m-d H:i:s'),
                        'created_by'          => is_numeric($userId) ? $userId : $toNullIfEmpty($oldArt['created_by'] ?? null),
                    ], $artFields);

                    $this->db->table('dtsen_art')->insert($artInsert);
                }
            }

            // 💰 4. Upsert dtsen_se (Finansial & Aset)
            $seData = $payload['sosial_ekonomi'] ?? [];
            $seFields = array_flip($this->db->getFieldNames('dtsen_se'));
            $updateSE = array_intersect_key([
                'kepemilikan_aset'              => json_encode($payload['aset'] ?? [], JSON_UNESCAPED_UNICODE),
                'pengeluaran_listrik'           => $toFloatOrNull($seData['pengeluaran_listrik'] ?? null),
                'pengeluaran_pulsa'             => $toFloatOrNull($seData['pengeluaran_pulsa'] ?? null),
                'pengeluaran_internet'          => $toFloatOrNull($seData['pengeluaran_internet'] ?? null),
                'pengeluaran_makan_mingguan'    => $toFloatOrNull($seData['pengeluaran_makan_mingguan'] ?? null),
                'pengeluaran_non_makan_bulanan' => $toFloatOrNull($seData['pengeluaran_non_makan_bulanan'] ?? null),
                'pengeluaran_non_makan_tahunan' => $toFloatOrNull($seData['pengeluaran_non_makan_tahunan'] ?? null),
                'pendapatan_gaji'               => $toFloatOrNull($seData['pendapatan_gaji'] ?? null),
                'pendapatan_usaha'              => $toFloatOrNull($seData['pendapatan_usaha'] ?? null),
                'pendapatan_lainnya'            => $toFloatOrNull($seData['pendapatan_lainnya'] ?? null),
                'latitude'                      => $toNullIfEmpty($geo['lat'] ?? null),
                'longitude'                     => $toNullIfEmpty($geo['lng'] ?? null),
                'updated_at'                    => date('Y-m-d H:i:s')
            ], $seFields);

            if ($this->db->table('dtsen_se')->where('id_kk', $idKk)->get()->getRowArray()) {
                $this->db->table('dtsen_se')->where('id_kk', $idKk)->update($updateSE);
            } else {
                $updateSE['id_rt'] = $idRtSekarang;
                $updateSE['id_kk'] = $idKk;
                $updateSE['created_at'] = date('Y-m-d H:i:s');
                $this->db->table('dtsen_se')->insert($updateSE);
            }

            // 🟦 5. Update Status Usulan
            $this->db->table('dtsen_usulan')->where('id', $usulan_id)->update(['status' => 'diverifikasi', 'verified_at' => date('Y-m-d H:i:s')]);

            // =======================================================
            // 🔔 6. JADWALKAN PENGINGAT (REMINDER LOG)
            // =======================================================
            $createdAt = date('Y-m-d H:i:s');
            $dueDate   = date('Y-m-d H:i:s', strtotime('+3 months', strtotime($createdAt)));

            // Pastikan admin_id valid (jika sesi tidak tersedia, fallback ke pemilik usulan agar tetap terbaca di monitor)
            $adminId = is_numeric($userId) ? (int) $userId : 0;
            if ($adminId <= 0) {
                $fallbackUser = $usulan['updated_by'] ?? ($usulan['created_by'] ?? 0);
                $adminId = is_numeric($fallbackUser) ? (int) $fallbackUser : 0;
            }

            // Tutup/rapikan log pending lama milik KK ini agar tidak memicu WA/BA ganda, lalu selalu buat log baru
            $existingPending = $this->db->table('dtsen_kk_reminder_log')
                ->where('kk_id', $idKk)
                ->where('status', 'pending')
                ->get()
                ->getResultArray();

            $printedPendingIds   = [];
            $unprintedPendingIds = [];
            foreach ($existingPending as $rem) {
                if (!empty($rem['ba_id']) || !empty($rem['is_ba_printed'])) {
                    $printedPendingIds[] = (int) $rem['id'];
                } else {
                    $unprintedPendingIds[] = (int) $rem['id'];
                }
            }

            if (!empty($printedPendingIds)) {
                $this->db->table('dtsen_kk_reminder_log')
                    ->whereIn('id', $printedPendingIds)
                    ->update(['status' => 'sent']);
            }
            if (!empty($unprintedPendingIds)) {
                $this->db->table('dtsen_kk_reminder_log')
                    ->whereIn('id', $unprintedPendingIds)
                    ->delete();
            }

            $this->db->table('dtsen_kk_reminder_log')->insert([
                'kk_id'         => $idKk,
                'admin_id'      => $adminId,
                'due_date'      => $dueDate,
                'status'        => 'pending',
                'is_ba_printed' => 0,
                'ba_id'         => null,
                'created_at'    => $createdAt,
            ]);

            $this->db->transCommit();
            return [
                'ok'      => true,
                'id_kk'   => (int) $idKk,
                'message' => 'Data usulan berhasil diterapkan dan jadwal pengingat telah dibuat.',
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            return [
                'ok'      => false,
                'id_kk'   => null,
                'message' => $e->getMessage(),
            ];
        }
    }

    // ==========================================
    // BAGIAN FUNGSI-FUNGSI LAINNYA DI BAWAH INI (SAMA DENGAN SEBELUMNYA)
    // deleteAnggota(), deleteKeluarga(), lanjutkan(), tambah(), store(), getAnggotaList(), getDataDraft(), syncDesil dll...
    // ==========================================

    // 🧩 Fungsi bantu: konversi data KK ke struktur payload kosong
    private function ambilPayloadDariMaster($kk)
    {
        if (!$kk) return [];

        // ambil data RT jika tersedia
        $rt = null;
        if (!empty($kk->id_rt)) {
            $rt = $this->db->table('dtsen_rt')->where('id_rt', $kk->id_rt)->get()->getRow();
        }

        return [
            'perumahan' => [
                'no_kk' => $kk->no_kk ?? '',
                'kepala_keluarga' => $kk->kepala_keluarga ?? '',
                'alamat' => $kk->alamat ?? '',
                'rw' => $rt->rw ?? ($kk->rw ?? ''),   // prefer rt table, fallback kk if ada
                'rt' => $rt->rt ?? ($kk->rt ?? ''),
                'status_kepemilikan' => $kk->status_kepemilikan_rumah ?? '',
                'kategori_adat' => $kk->kategori_adat ?? 'Tidak',
                'nama_suku' => $kk->nama_suku ?? '',
                'konstruksi_rumah' => [
                    'lantai' => $rt->kondisi_lantai ?? '',
                    'dinding' => $rt->kondisi_dinding ?? '',
                    'atap' => $rt->kondisi_atap ?? ''
                ],
                'sumber_air' => $rt->sumber_air ?? '',
                'sanitasi' => $rt->sanitasi ?? '',
                'listrik' => $rt->sumber_listrik ?? '',
            ],
            'foto_geotag' => [
                'foto' => [
                    'ktp_kk' => $kk->foto_kk ?? '',
                    'depan' => $kk->foto_rumah ?? '',
                    'dalam' => $kk->foto_rumah_dalam ?? ''
                ],
                'geotag' => [
                    'lat' => $rt->latitude ?? null,
                    'lng' => $rt->longitude ?? null
                ]
            ]
        ];
    }

    // 🗑️ Hapus anggota
    public function deleteAnggota()
    {
        try {
            $idArt = $this->request->getPost('id_art');
            $reason = trim($this->request->getPost('reason'));

            if (!$idArt) {
                return $this->response->setJSON(['status' => false, 'message' => 'ID anggota tidak valid']);
            }

            if ($reason === '') {
                return $this->response->setJSON(['status' => false, 'message' => 'Alasan wajib diisi']);
            }

            $db = \Config\Database::connect();

            // 1️⃣ Periksa apakah sedang dalam usulan aktif
            $usulan = $db->table('dtsen_usulan_art')
                ->where('id', $idArt)
                ->get()->getRowArray();

            // ============================
            // CASE 1 → Hapus dari USULAN
            // ============================
            if ($usulan) {

                $db->table('dtsen_usulan_art')
                    ->where('id', $idArt)
                    ->update([
                        'deleted_at'    => date('Y-m-d H:i:s'),
                        'delete_reason' => $reason
                    ]);

                return $this->response->setJSON([
                    'status' => true,
                    'message' => 'Anggota berhasil dihapus dari draf.'
                ]);
            }

            // ============================
            // CASE 2 → Hapus dari DATA UTAMA (dtsen_art)
            // ============================
            $utama = $db->table('dtsen_art')->where('id_art', $idArt)->get()->getRowArray();

            if ($utama) {
                $db->table('dtsen_art')
                    ->where('id_art', $idArt)
                    ->update([
                        'deleted_at'    => date('Y-m-d H:i:s'),
                        'delete_reason' => $reason
                    ]);

                return $this->response->setJSON([
                    'status' => true,
                    'message' => 'Anggota berhasil dihapus dari data utama.'
                ]);
            }

            return $this->response->setJSON(['status' => false, 'message' => 'Data anggota tidak ditemukan']);
        } catch (\Throwable $e) {
            log_message('error', '[deleteAnggota] ' . $e->getMessage());
            return $this->response->setJSON(['status' => false, 'message' => $e->getMessage()]);
        }
    }

    public function deleteKeluarga()
    {
        // 🚀 PERBAIKAN: Tangkap dari form POST biasa, dengan fallback JSON
        $id = $this->request->getPost('id') ?? ($this->request->getJSON()->id ?? null);

        if (!$id) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'ID tidak diberikan.'
            ]);
        }

        try {
            // Hard delete
            $this->db->table('dtsen_usulan_art')->where('dtsen_usulan_id', $id)->delete();
            $this->db->table('dtsen_usulan')->where('id', $id)->delete();

            // ... (sisanya biarkan sama)

            return $this->response->setJSON([
                'status' => true,
                'message' => 'Usulan berhasil dihapus permanen.'
            ]);
        } catch (\Throwable $e) {

            return $this->response->setJSON([
                'status' => false,
                'message' => 'Gagal menghapus: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Parsing daftar ID integer positif dari input array atau string dipisah koma.
     *
     * @param mixed $raw
     * @return int[]
     */
    private function parseBulkIntIds($raw, int $max = 200): array
    {
        $items = [];
        if (is_array($raw)) {
            $items = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $items = preg_split('/[\s,;]+/', trim($raw)) ?: [];
        }

        $ids = [];
        foreach ($items as $val) {
            $id = (int) $val;
            if ($id > 0) {
                $ids[$id] = true;
            }
            if (count($ids) >= $max) {
                break;
            }
        }
        return array_keys($ids);
    }

    /**
     * Memastikan Petugas Entri (role_id === 4) hanya mengelola usulan pada wilayah tugas atau buatannya di desa yang sama.
     */
    private function canRole4ManageUsulan(array $row, $session): bool
    {
        $payload = json_decode((string) ($row['payload'] ?? '{}'), true);
        $payload = is_array($payload) ? $payload : [];
        $recordKodeDesa = $row['kode_desa'] ?: ($payload['perumahan']['wilayah']['desa'] ?? null);
        $recordRw       = $row['rw'] ?: ($payload['perumahan']['rw'] ?? null);
        $recordRt       = $row['rt'] ?: ($payload['perumahan']['rt'] ?? null);

        $userData = [
            'kode_desa'     => $session->get('kode_desa') ?? '',
            'role_id'       => 4,
            'level'         => $session->get('level') ?? '',
            'wilayah_tugas' => $session->get('wilayah_tugas') ?? '',
        ];

        if (self::isRecordAllowed($userData, 4, $recordKodeDesa, $recordRw, $recordRt)) {
            return true;
        }

        $createdBy     = trim((string) ($row['created_by'] ?? ''));
        $sessionUserId = trim((string) ($session->get('id') ?? $session->get('id_user') ?? ''));
        $sessionNik    = trim((string) ($session->get('nik') ?? ''));
        $isCreator     = $createdBy !== '' && (
            ($sessionUserId !== '' && $createdBy === $sessionUserId)
            || ($sessionNik !== '' && $createdBy === $sessionNik)
        );
        $userDesa = trim((string) $userData['kode_desa']);
        $sameDesa = $userDesa === '' || empty($recordKodeDesa) || trim((string) $recordKodeDesa) === $userDesa;

        return $isCreator && $sameDesa;
    }

    /**
     * Hapus massal usulan Submitted yang dicentang (Operator role <= 3 atau Petugas Entri role === 4 sesuai wilayah/creator).
     */
    public function deleteKeluargaBulk()
    {
        $session = session();
        if (!$session->get('logDtks')) {
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => false,
                'message' => 'Sesi login telah berakhir.',
            ]);
        }

        $roleId = (int) ($session->get('role_id') ?? 99);
        if ($roleId > 4) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => false,
                'message' => 'Anda tidak berwenang menghapus data usulan.',
            ]);
        }

        try {
            $input = $this->getRequestDataAssoc();
            $ids   = $this->parseBulkIntIds($input['ids'] ?? ($input['usulan_ids'] ?? []), 200);
            if (empty($ids)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => false,
                    'message' => 'Pilih minimal 1 data usulan yang ingin dihapus.',
                ]);
            }

            $rows = $this->db->table('dtsen_usulan u')
                ->select('u.id, u.created_by, u.payload, r.kode_desa, r.rw, r.rt')
                ->join('dtsen_kk kk', 'kk.id_kk = u.dtsen_kk_id', 'left')
                ->join('dtsen_rt r', 'r.id_rt = kk.id_rt', 'left')
                ->whereIn('u.id', $ids)
                ->get()
                ->getResultArray();

            $sessionKodeDesa = trim((string) ($session->get('kode_desa') ?? ''));
            $allowedIds      = [];
            $skippedForbidden = 0;

            foreach ($rows as $row) {
                $rowId = (int) ($row['id'] ?? 0);
                if ($rowId <= 0) {
                    continue;
                }
                if ($roleId === 4 && !$this->canRole4ManageUsulan($row, $session)) {
                    $skippedForbidden++;
                    continue;
                }
                $rowKodeDesa = trim((string) ($row['kode_desa'] ?? ''));
                if ($roleId <= 3 && $sessionKodeDesa !== '' && $rowKodeDesa !== '' && $rowKodeDesa !== $sessionKodeDesa) {
                    $skippedForbidden++;
                    continue;
                }
                $allowedIds[] = $rowId;
            }

            $skippedNotFound = max(0, count($ids) - count($rows));

            if (empty($allowedIds) && $skippedForbidden > 0) {
                return $this->response->setStatusCode(403)->setJSON([
                    'status'            => false,
                    'message'           => 'Akses ditolak: Anda tidak berwenang menghapus usulan yang dipilih.',
                    'deleted'           => 0,
                    'skipped_forbidden' => $skippedForbidden,
                    'skipped_not_found' => $skippedNotFound,
                ]);
            }

            if (!empty($allowedIds)) {
                $this->db->transStart();
                $this->db->table('dtsen_usulan_art')->whereIn('dtsen_usulan_id', $allowedIds)->delete();
                $this->db->table('dtsen_usulan')->whereIn('id', $allowedIds)->delete();
                $this->db->transComplete();
                if ($this->db->transStatus() === false) {
                    throw new \RuntimeException('Transaksi database gagal saat menghapus usulan massal.');
                }
            }

            $deletedCount = count($allowedIds);
            return $this->response->setJSON([
                'status'            => true,
                'deleted'           => $deletedCount,
                'skipped_forbidden' => $skippedForbidden,
                'skipped_not_found' => $skippedNotFound,
                'message'           => "{$deletedCount} usulan berhasil dihapus permanen.",
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [deleteKeluargaBulk] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => false,
                'message' => 'Gagal menghapus massal: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * =========================================================================
     * 🔙 FUNGSI MANUAL ROLLBACK: Tombol "Tolak / Kembalikan Data"
     * =========================================================================
     */
    public function rollback()
    {
        try {
            $usulan_id = $this->request->getPost('usulan_id');
            $catatan   = $this->request->getPost('catatan') ?? 'Ditolak oleh Admin SINDEN.';
            $userId    = session()->get('id') ?? 'system';

            $usulan = $this->db->table('dtsen_usulan')->select('dtsen_kk_id')->where('id', $usulan_id)->get()->getRowArray();

            if (!$usulan) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Data usulan tidak ditemukan.']);
            }

            // 1. Kembalikan data ke getPenentuanKemiskinan
            $this->db->table('dtsen_penentuan_kemiskinan')
                ->where('dtsen_kk_id', $usulan['dtsen_kk_id'])
                ->update([
                    'status_verifikasi' => 'rollback',
                    'catatan'           => $catatan,
                    'verified_by'       => $userId,
                    'verified_at'       => date('Y-m-d H:i:s')
                ]);

            // 2. Ubah status usulan
            $this->db->table('dtsen_usulan')
                ->where('id', $usulan_id)
                ->update([
                    'status' => 'dikembalikan'
                ]);

            return $this->response->setJSON([
                'status'  => 'success',
                'message' => 'Data berhasil ditolak dan dikembalikan ke petugas lapangan.'
            ]);
        } catch (\Throwable $e) {
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'Gagal melakukan rollback: ' . $e->getMessage()
            ]);
        }
    }

    public function lanjutkan($id_param)
    {
        try {
            helper('dtsen');
            $id_usulan = decode_id($id_param);
            if (empty($id_usulan) || $id_usulan <= 0) {
                return redirect()->to(base_url('pembaruan-keluarga/submitted'))->with('error', 'Tautan tidak valid atau data usulan tidak ditemukan.');
            }

            // Ambil data usulan berdasarkan id_usulan
            $usulan = $this->db->table('dtsen_usulan')
                ->where('id', $id_usulan)
                ->get()
                ->getRow();

            if (!$usulan) {
                throw new \Exception("Usulan tidak ditemukan.");
            }

            // Ambil id_kk (bisa null jika keluarga baru)
            $id_kk = $usulan->dtsen_kk_id ?? null;

            // Jika id_kk tidak ada (keluarga baru)
            if (!$id_kk) {
                // tetap buka halaman detail tapi dengan konteks keluarga baru
                return redirect()->to('/pembaruan-keluarga/detail-baru/' . $id_usulan);
            }

            // Jika id_kk ada, arahkan ke detail yang sama seperti tombol pembaruan keluarga
            return redirect()->to('/pembaruan-keluarga/detail/' . encode_id($id_kk));
        } catch (\Throwable $e) {
            log_message('error', '❌ lanjutkan() error: ' . $e->getMessage());
            return redirect()->back()->with('message', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    public function tambah()
    {
        try {
            $session = session();

            $data = [
                'title'       => 'Tambah Pembaruan Keluarga Baru',
                'namaApp'     => nameApp(),
                'user'        => $session->get(),
                'kkData'      => [], // kosong karena belum ada keluarga
                'rtData'      => [],
                'perumahan'   => [
                    'no_kk'              => '',
                    'kepala_keluarga'    => '',
                    'alamat'             => '',
                    'rw'                 => '',
                    'rt'                 => '',
                    'status_kepemilikan' => '',
                    'kategori_adat'      => 'Tidak',
                    'nama_suku'          => '',
                    'wilayah_nama'       => [
                        'provinsi'  => '',
                        'kabupaten' => '',
                        'kecamatan' => '',
                        'desa'      => ''
                    ],
                ],
                'anggota'     => [],
                'payload'     => [],
                'usulan'      => [],
                'id_kk'       => null,
                'sumber'      => 'baru' // 🔥 penanda mode tambah
            ];

            return view('dtsen/pembaruan/detail', $data);
        } catch (\Throwable $e) {
            log_message('error', '❌ [tambah] ' . $e->getMessage());
            return view('errors/html/error_general', [
                'message' => 'Gagal membuka halaman tambah: ' . $e->getMessage(),
            ]);
        }
    }

    public function store()
    {
        try {
            $post    = $this->request->getPost();
            $session = session();
            $userId  = $session->get('id_user') ?? $session->get('user_id') ?? $session->get('id') ?? 0;
            $userNama = $session->get('nama') ?? 'Petugas';

            // 🧾 Siapkan payload awal (struktur sama seperti mode pembaruan)
            $payload = [
                'perumahan' => [
                    'no_kk'              => $post['no_kk'] ?? '',
                    'kepala_keluarga'    => $post['kepala_keluarga'] ?? '',
                    'alamat'             => $post['alamat'] ?? '',
                    'rw'                 => $post['rw'] ?? '',
                    'rt'                 => $post['rt'] ?? '',
                    'status_kepemilikan' => $post['status_rumah'] ?? '',
                    'kategori_adat'      => $post['kategori_adat'] ?? 'Tidak',
                    'nama_suku'          => $post['nama_suku'] ?? '',
                    'wilayah' => [
                        'provinsi'   => $post['provinsi'] ?? '',
                        'kabupaten'  => $post['kabupaten'] ?? '',
                        'kecamatan'  => $post['kecamatan'] ?? '',
                        'desa'       => $post['desa'] ?? '',
                        'alamat'     => $post['alamat'] ?? '',
                    ],
                    'wilayah_nama' => [
                        'provinsi'  => '',
                        'kabupaten' => '',
                        'kecamatan' => '',
                        'desa'      => ''
                    ],
                    'kondisi'  => [],
                    'sanitasi' => [],
                ],
                'aset'  => [],
                'foto'  => [],
                'geo'   => [],
            ];

            // 💾 Simpan ke tabel dtsen_usulan sebagai draft baru
            $this->db->table('dtsen_usulan')->insert([
                'usulan_no'   => 'TBH-' . date('ymdHis'),
                'jenis'       => 'keluarga_baru',
                'status'      => 'draft',
                'created_by'  => $userId,
                'payload'     => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'summary'     => 'Draft keluarga baru dibuat oleh ' . $userNama,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);

            $insertId = $this->db->insertID();

            return $this->response->setJSON([
                'status'   => 'success',
                'message'  => 'Draft keluarga baru berhasil dibuat.',
                'redirect' => base_url('pembaruan-keluarga/detail/' . encode_id($insertId))
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [store] ' . $e->getMessage());
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'Gagal menyimpan keluarga baru: ' . $e->getMessage()
            ]);
        }
    }

    public function getAnggotaList($id_kk = null)
    {
        try {
            $db = \Config\Database::connect();

            if (empty($id_kk) || !is_numeric($id_kk)) {
                return $this->response->setJSON([
                    'status'  => 'error',
                    'message' => 'ID KK tidak valid.'
                ]);
            }

            // 🔍 Ambil master data pekerjaan untuk dynamic lookup label
            $masterPekerjaan = $db->table('tb_penduduk_pekerjaan')->get()->getResultArray();
            $pekerjaanMap = [];
            foreach ($masterPekerjaan as $kp) {
                $pekerjaanMap[$kp['pk_id']] = $kp['pk_nama'];
            }

            // 🔍 Cek apakah KK ini punya usulan aktif
            $usulan = $db->table('dtsen_usulan')
                ->select('id, status')
                ->where('dtsen_kk_id', $id_kk)
                ->whereIn('status', ['draft', 'submitted', 'verified', 'diverifikasi'])
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();

            $anggotaFinal = [];

            // =====================================================
            // 1️⃣ Ambil dari USULAN_ART (jika ada)
            // =====================================================
            $anggotaUsulan = [];
            if ($usulan) {
                $anggotaUsulan = $db->table('dtsen_usulan_art ua')
                    ->select('ua.*, s.jenis_shdk, ua.nik')
                    ->join('tb_shdk s', 's.id = ua.hubungan', 'left')
                    ->where('ua.dtsen_usulan_id', $usulan['id'])
                    ->where('ua.deleted_at', null)
                    ->orderBy('s.id', 'ASC')
                    ->get()
                    ->getResultArray();
            }

            // =====================================================
            // 2️⃣ Ambil dari tabel UTAMA (dtsen_art)
            // =====================================================
            $anggotaUtama = $db->table('dtsen_art a')
                ->select('a.*, kk.no_kk, s.jenis_shdk')
                ->join('tb_shdk s', 's.id = a.shdk', 'left')
                ->join('dtsen_kk kk', 'kk.id_kk = a.id_kk', 'left')
                ->where('a.id_kk', $id_kk)
                ->where('a.deleted_at', null)
                ->orderBy('s.id', 'ASC')
                ->get()
                ->getResultArray();

            // Atur pekerjaan_label untuk data tabel utama
            foreach ($anggotaUtama as &$row) {
                $pkKey = $row['pekerjaan'] ?? '';
                $row['pekerjaan_label'] = $pekerjaanMap[$pkKey] ?? $row['pekerjaan'] ?? '-';
                $row['is_lengkap'] = false;
                $row['incomplete_reason'] = 'Data anggota belum diperbarui dalam usulan ini';
                $row['payload_member_parsed'] = null;
            }
            unset($row);

            // =====================================================
            // 3️⃣ Gabungkan data unik berdasarkan NIK
            // =====================================================
            $gabungan = [];

            foreach ($anggotaUtama as $row) {
                if (!empty($row['nik'])) {
                    $gabungan[$row['nik']] = $row;
                }
            }

            foreach ($anggotaUsulan as $row) {
                if (empty($row['nik'])) {
                    continue;
                }

                $payload = [];
                if (!empty($row['payload_member'])) {
                    $payload = json_decode($row['payload_member'], true) ?? [];
                }

                $identitas = $payload['identitas'] ?? [];

                $row['no_kk'] = $identitas['individu_no_kk'] ?? null;
                $row['tanggal_lahir'] = $identitas['tanggal_lahir'] ?? null;
                $row['hubungan_keluarga_label'] = $row['jenis_shdk'] ?? $row['hubungan'] ?? '-';

                // 🚀 TRANSLATOR STATUS LAMA KE ANGKA BARU (Backward Compatibility)
                $statusInput = $identitas['status_keberadaan'] ?? null;
                $statusMap = [
                    'Tinggal Bersama Keluarga' => '1',
                    'Meninggal' => '2',
                    'Tidak Tinggal Bersama Keluarga/Pindah Ke Wilayah Lain' => '3',
                    'Tidak Tinggal Bersama Keluarga/Pindah Ke Luar Negeri' => '4',
                    'Sudah pisah kartu keluarga' => '5',
                    'Tidak Ditemukan' => '6',
                    'Tidak Ditemukan atau Tidak Dikenal' => '6',
                    'Belum Ditentukan' => ''
                ];
                // Jika data lama, terjemahkan. Jika sudah angka, biarkan.
                $row['status_keberadaan'] = $statusMap[$statusInput] ?? $statusInput;

                // 🚀 AMBIL DATA PEKERJAAN
                $pkInput = $payload['pekerjaan'] ?? $identitas['pekerjaan'] ?? null;
                $row['pekerjaan_label'] = $pekerjaanMap[$pkInput] ?? $payload['pekerjaan_nama'] ?? $pkInput ?? '-';

                // 🚀 AMBIL DATA WILAYAH CAPIL
                $row['provinsi']  = $identitas['provinsi'] ?? null;
                $row['kabupaten'] = $identitas['kabupaten'] ?? null;
                $row['kecamatan'] = $identitas['kecamatan'] ?? null;
                $row['desa']      = $identitas['desa'] ?? null;

                // 🚀 EVALUASI KELENGKAPAN ANGGOTA SESUAI TAB MODAL EDIT
                $eval = $this->evaluateMemberCompleteness($payload, $row);
                $row['is_lengkap'] = $eval['is_lengkap'];
                $row['incomplete_reason'] = $eval['reason'];
                $row['payload_member_parsed'] = $payload;

                $gabungan[$row['nik']] = $row;
            }

            $anggotaFinal = array_values($gabungan);

            foreach ($anggotaFinal as &$row) {
                $row['usia'] = $this->calculateAge($row['tanggal_lahir'] ?? null);
            }
            unset($row);

            // =====================================================
            // 🚀 SMART SORTING: Urutkan Silsilah (SHDK) lalu Usia
            // =====================================================
            usort($anggotaFinal, function ($a, $b) {
                // 1. Urutkan berdasarkan ID Status Hubungan (Kepala Keluarga = 1, Istri = 2, Anak = 3, dst)
                // Catatan: Data Utama pakai 'shdk', Data Usulan pakai 'hubungan'
                $shdkA = (int)($a['shdk'] ?? $a['hubungan'] ?? 99);
                $shdkB = (int)($b['shdk'] ?? $b['hubungan'] ?? 99);

                if ($shdkA !== $shdkB) {
                    return $shdkA <=> $shdkB;
                }

                // 2. Jika statusnya sama (misal: sama-sama "Anak"), urutkan dari Tertua -> Termuda
                // Semakin kecil nilai strtotime (tahun lahir tua), semakin di atas posisinya
                $tglA = strtotime($a['tanggal_lahir'] ?? '9999-12-31');
                $tglB = strtotime($b['tanggal_lahir'] ?? '9999-12-31');

                return $tglA <=> $tglB;
            });

            // =====================================================
            // 4️⃣ Kembalikan respons JSON
            // =====================================================
            if (empty($anggotaFinal)) {
                return $this->response->setJSON([
                    'status'  => 'success',
                    'message' => 'Belum ada anggota keluarga.',
                    'data'    => [],
                ]);
            }

            return $this->response->setJSON([
                'status'  => 'success',
                'message' => 'Data anggota berhasil digabungkan.',
                'data'    => $anggotaFinal
            ]);
        } catch (\Throwable $e) {
            log_message('error', '[getAnggotaList] ' . $e->getMessage());
            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ]);
        }
    }

    private function calculateAge($birthDate): ?int
    {
        $birthDate = trim((string) $birthDate);
        if ($birthDate === '') {
            return null;
        }

        $dateValue = substr($birthDate, 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateValue)) {
            $format = '!Y-m-d';
        } elseif (preg_match('/^\d{2}-\d{2}-\d{4}$/', $dateValue)) {
            $format = '!d-m-Y';
        } else {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat($format, $dateValue);
        $errors = \DateTimeImmutable::getLastErrors();
        if (
            $date === false ||
            ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        ) {
            return null;
        }

        $today = new \DateTimeImmutable('today');
        if ($date > $today) {
            return null;
        }

        return $date->diff($today)->y;
    }

    /**
     * 🛡️ Evaluasi Kelengkapan Data Anggota Keluarga sesuai Kriteria Modal Anggota
     */
    private function evaluateMemberCompleteness($payload, $row = []): array
    {
        if (empty($payload) || !is_array($payload)) {
            return ['is_lengkap' => false, 'reason' => 'Data anggota belum diisi'];
        }

        $identitas = $payload['identitas'] ?? [];
        $pendidikan = $payload['pendidikan'] ?? [];
        $kerja = $payload['tenaga_kerja'] ?? [];
        $kesehatan = $payload['kesehatan'] ?? [];

        $statusKeberadaan = trim((string)($identitas['status_keberadaan'] ?? $row['status_keberadaan'] ?? ''));
        $statusMap = [
            'Tinggal Bersama Keluarga' => '1',
            'Meninggal' => '2',
            'Tidak Tinggal Bersama Keluarga/Pindah Ke Wilayah Lain' => '3',
            'Tidak Tinggal Bersama Keluarga/Pindah Ke Luar Negeri' => '4',
            'Sudah pisah kartu keluarga' => '5',
            'Tidak Ditemukan' => '6',
            'Tidak Ditemukan atau Tidak Dikenal' => '6',
            'Belum Ditentukan' => ''
        ];
        $statusCode = $statusMap[$statusKeberadaan] ?? $statusKeberadaan;

        // Status 2 (Meninggal), 5 (Pisah KK), 6 (Hilang/Tidak Ditemukan) dibebaskan dari pengisian tab lain
        if (in_array($statusCode, ['2', '5', '6'])) {
            return ['is_lengkap' => true, 'reason' => 'Status khusus (Meninggal/Pisah/Hilang)'];
        }

        if (empty($statusCode)) {
            return ['is_lengkap' => false, 'reason' => 'Status keberadaan belum dipilih'];
        }

        // Tab 1: Identitas
        $nik = trim((string)($identitas['nik'] ?? $row['nik'] ?? ''));
        $nama = trim((string)($identitas['nama'] ?? $row['nama'] ?? ''));
        $tglLahir = trim((string)($identitas['tanggal_lahir'] ?? $row['tanggal_lahir'] ?? ''));
        $gender = trim((string)($identitas['jenis_kelamin'] ?? $row['jenis_kelamin'] ?? ''));

        if (empty($nama) || strlen($nik) !== 16 || empty($tglLahir) || empty($gender)) {
            return ['is_lengkap' => false, 'reason' => 'Data identitas dasar (Nama/NIK/Tgl Lahir/JK) belum lengkap'];
        }

        $ibu = trim((string)($identitas['ibu_kandung'] ?? $row['ibu_kandung'] ?? ''));
        if (empty($ibu)) {
            return ['is_lengkap' => false, 'reason' => 'Nama ibu kandung belum diisi'];
        }

        if ($statusCode === '3') {
            if (empty($identitas['provinsi_tujuan']) || empty($identitas['kabupaten_tujuan']) || empty($identitas['kecamatan_tujuan']) || empty($identitas['desa_tujuan'])) {
                return ['is_lengkap' => false, 'reason' => 'Wilayah tujuan pindah belum lengkap'];
            }
            return ['is_lengkap' => true, 'reason' => 'Lengkap (Pindah Wilayah Lain)'];
        } elseif ($statusCode === '4') {
            if (empty($identitas['negara_tujuan'])) {
                return ['is_lengkap' => false, 'reason' => 'Negara tujuan pindah belum diisi'];
            }
            return ['is_lengkap' => true, 'reason' => 'Lengkap (Pindah Luar Negeri)'];
        } else {
            $prov = $identitas['provinsi'] ?? $row['provinsi'] ?? '';
            $kab  = $identitas['kabupaten'] ?? $row['kabupaten'] ?? '';
            $kec  = $identitas['kecamatan'] ?? $row['kecamatan'] ?? '';
            $desa = $identitas['desa'] ?? $row['desa'] ?? '';
            if (empty($prov) || empty($kab) || empty($kec) || empty($desa)) {
                return ['is_lengkap' => false, 'reason' => 'Wilayah domisili belum lengkap'];
            }
        }

        // Tab 2: Pendidikan
        $partisipasi = trim((string)($pendidikan['partisipasi_sekolah'] ?? ''));
        if (empty($partisipasi) || $partisipasi === 'Belum Ditentukan') {
            return ['is_lengkap' => false, 'reason' => 'Partisipasi sekolah belum diisi'];
        }
        if ($partisipasi !== 'Belum Pernah Sekolah') {
            $jenjang = trim((string)($pendidikan['jenjang_pendidikan'] ?? ''));
            $kelas = trim((string)($pendidikan['kelas_tertinggi'] ?? ''));
            $ijazah = trim((string)($pendidikan['ijazah_tertinggi'] ?? ''));
            if (empty($jenjang) || empty($kelas) || empty($ijazah) || $kelas === 'Belum Ditentukan' || $ijazah === 'Belum Ditentukan') {
                return ['is_lengkap' => false, 'reason' => 'Jenjang/Kelas/Ijazah pendidikan belum lengkap'];
            }
        }

        // Hitung Umur
        $dob = strtotime($tglLahir);
        $usia = 0;
        if ($dob) {
            $dobY = (int)date('Y', $dob);
            $dobM = (int)date('m', $dob);
            $dobD = (int)date('d', $dob);
            $curY = (int)date('Y');
            $curM = (int)date('m');
            $curD = (int)date('d');
            $usia = $curY - $dobY;
            if ($curM < $dobM || ($curM === $dobM && $curD < $dobD)) {
                $usia--;
            }
        }

        // Tab 3: Tenaga Kerja (Usia > 5 tahun)
        if ($usia > 5) {
            $rekening = trim((string)($kerja['rekening_aktif'] ?? ''));
            if (empty($rekening)) {
                return ['is_lengkap' => false, 'reason' => 'Kepemilikan rekening belum dipilih'];
            }

            $lapanganUsaha = trim((string)($kerja['lapangan_usaha'] ?? ''));
            if (empty($lapanganUsaha) || $lapanganUsaha === 'Belum Ditentukan') {
                return ['is_lengkap' => false, 'reason' => 'Lapangan usaha belum diisi'];
            }

            if ($lapanganUsaha === 'Lainnya') {
                $lapLainnya = trim((string)($kerja['lapangan_usaha_lainnya'] ?? ''));
                if (empty($lapLainnya)) {
                    return ['is_lengkap' => false, 'reason' => 'Profesi spesifik belum diisi (Lainnya)'];
                }
            }

            if ($lapanganUsaha !== 'Tidak Bekerja') {
                $statusKerja = trim((string)($kerja['status_pekerjaan'] ?? ''));
                if (empty($statusKerja) || $statusKerja === 'Belum Ditentukan') {
                    return ['is_lengkap' => false, 'reason' => 'Status kedudukan pekerjaan belum dipilih'];
                }
            }
        }

        // Tab 4: Kesehatan
        if ($gender === 'P') {
            $statusHamil = trim((string)($kesehatan['status_hamil'] ?? ''));
            if (empty($statusHamil)) {
                return ['is_lengkap' => false, 'reason' => 'Status hamil belum dipilih'];
            }
        }

        return ['is_lengkap' => true, 'reason' => 'Lengkap'];
    }

    private function parseWilayahTugasList(?string $wilayahTugas): array
    {
        $result = [];

        if (empty($wilayahTugas)) {
            return $result;
        }

        $map = self::parseWilayahTugasMap($wilayahTugas);
        foreach ($map as $rw => $rtList) {
            $rwNorm = is_numeric($rw) ? str_pad($rw, 3, '0', STR_PAD_LEFT) : $rw;
            $rtsNorm = array_map(function ($rt) {
                return is_numeric($rt) ? str_pad($rt, 3, '0', STR_PAD_LEFT) : $rt;
            }, $rtList);

            $result[] = [
                'rw' => $rwNorm,
                'rt' => $rtsNorm
            ];
        }

        return $result;
    }

    public function data()
    {
        $submitted = $this->request->getGet('submitted');

        if ($submitted) {
            return $this->getSubmittedData();
        }

        // existing: ?status=draft
        $status = $this->request->getGet('status');
        if ($status === 'draft') {
            return $this->getDataDraft();
        }

        // fallback
        return $this->respond(['data' => []]);
    }

    /**
     * Ambil data usulan untuk DataTables (Draft Pembaruan)
     */
    public function getDataDraft()
    {
        try {
            $session      = session();
            $kodeDesa     = $session->get('kode_desa');
            $wilayahTugas = $session->get('wilayah_tugas');
            $roleId       = (int) ($session->get('role_id') ?? 99);

            $db = $this->db;
            $kkModel = new \App\Models\Dtsen\DtsenKkModel();

            $builder = $db->table('dtsen_usulan us')
                ->select("
                us.id, us.usulan_no, us.jenis, us.status, us.dtsen_kk_id, 
                us.no_kk_target, us.created_at, us.updated_at,
                kk.no_kk, kk.kepala_keluarga, 
                se.kategori_desil,
                r.rw, r.rt,
                COALESCE(u.fullname, us.created_by) AS created_by_name,
                COALESCE(u.id, NULL) AS created_by_id,
                COALESCE(us.payload, '{}') AS payload,
                (SELECT COUNT(1) FROM dtsen_usulan_art aua WHERE aua.dtsen_usulan_id = us.id) AS jumlah_art_usulan
            ")
                ->join('dtsen_kk kk', 'kk.id_kk = us.dtsen_kk_id', 'left')
                ->join('dtsen_se se', 'se.id_kk = us.dtsen_kk_id', 'left')
                ->join('dtsen_rt r', 'r.id_rt = kk.id_rt', 'left')
                ->join('dtks_users u', ' (u.id = us.created_by OR u.nik = us.created_by) ', 'left', false)
                ->whereIn('us.status', ['draft', 'submitted']) // 🚀 AMBIL KEDUANYA UNTUK DISORTIR CERDAS
                // 🛡️ Abaikan KK yang sudah di-soft-delete
                ->groupStart()
                    ->where('kk.deleted_at', null)
                    ->orWhere('kk.deleted_at', '0000-00-00 00:00:00')
                    ->orWhere('us.dtsen_kk_id', null)
                ->groupEnd();

            if (!empty($kodeDesa)) {
                $builder->where('r.kode_desa', $kodeDesa);
            }

            if ($roleId >= 4) {
                $parsed = $this->parseWilayahTugasList($wilayahTugas);
                if (!empty($parsed)) {
                    $builder->groupStart();
                    foreach ($parsed as $group) {
                        $builder->orGroupStart()->where('r.rw', $group['rw']);
                        if (!empty($group['rt'])) $builder->whereIn('r.rt', $group['rt']);
                        $builder->groupEnd();
                    }
                    $builder->groupEnd();
                } elseif (!empty($session->get('level'))) {
                    $rwUser = $session->get('level');
                    $rwNorm = is_numeric($rwUser) ? str_pad($rwUser, 3, '0', STR_PAD_LEFT) : $rwUser;
                    $builder->where('r.rw', $rwNorm);
                }
            }

            $builder->orderBy('us.updated_at', 'ASC');
            $rows = $builder->get()->getResultArray();

            $filteredRows = [];

            foreach ($rows as $r) {
                $payload = json_decode($r['payload'], true) ?? [];

                // 🚀 SMART FILTER: Jika payload SUDAH LENGKAP, jangan tampilkan di tabel Draft!
                if ($kkModel->isPayloadLengkap($payload)) {
                    continue;
                }

                $r['no_kk'] = $r['no_kk'] ?? $r['no_kk_target'] ?? '';
                $r['nama_kepala'] = $r['kepala_keluarga'] ?? ($payload['perumahan']['kepala_keluarga'] ?? '') ?? '';
                $r['rw_rt'] = "RW {$r['rw']} / RT {$r['rt']}";
                $r['created_by_name'] = $r['created_by_name'] ?? '-';
                $r['jumlah_art_usulan'] = (int) ($r['jumlah_art_usulan'] ?? 0);

                // Hapus payload agar response JSON lebih ringan
                unset($r['payload']);
                $filteredRows[] = $r;
            }

            return $this->response->setJSON(['data' => $filteredRows]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(500)->setJSON(['error' => true, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Ambil data usulan yang sudah LENGKAP untuk DataTables (Submitted)
     */
    private function getSubmittedData()
    {
        try {
            $session      = session();
            $kodeDesa     = $session->get('kode_desa');
            $wilayahTugas = $session->get('wilayah_tugas');
            $roleId       = (int) ($session->get('role_id') ?? 99);

            $db = \Config\Database::connect();
            $kkModel = new \App\Models\Dtsen\DtsenKkModel();
            $siksCols = $db->fieldExists('siks_sync_status', 'dtsen_usulan')
                ? ', u.siks_sync_status, u.siks_synced_at, u.siks_sync_note, u.siks_desil_last'
                : '';

            $builder = $db->table('dtsen_usulan u')
                ->select("
                u.id, u.no_kk_target, u.status, u.payload,
                u.created_at, u.updated_at{$siksCols},
                petugas.fullname AS created_by_name,
                petugas.nope AS created_by_nope,
                JSON_UNQUOTE(JSON_EXTRACT(u.payload, '$.perumahan.kepala_keluarga')) AS nama_kepala,
                r.rw, r.rt,
                se.kategori_desil
            ")
                ->join('dtks_users petugas', 'petugas.id = u.created_by', 'left')
                ->join('dtsen_kk kk', 'kk.id_kk = u.dtsen_kk_id', 'left')
                ->join('dtsen_se se', 'se.id_kk = u.dtsen_kk_id', 'left')
                ->join('dtsen_rt r', 'r.id_rt = kk.id_rt', 'left')
                ->whereIn('u.status', ['draft', 'submitted']) // 🚀 KITA SAPU BERSIH JSON QUERY LAMA
                ->where('JSON_LENGTH(u.payload) >', 0)
                // 🛡️ Abaikan KK yang sudah di-soft-delete
                ->groupStart()
                    ->where('kk.deleted_at', null)
                    ->orWhere('kk.deleted_at', '0000-00-00 00:00:00')
                    ->orWhere('u.dtsen_kk_id', null)
                ->groupEnd();

            if (!empty($kodeDesa)) {
                $builder->where('r.kode_desa', $kodeDesa);
            }

            if ($roleId >= 4) {
                $parsed = $this->parseWilayahTugasList($wilayahTugas);
                if (!empty($parsed)) {
                    $builder->groupStart();
                    foreach ($parsed as $group) {
                        $builder->orGroupStart()->where('r.rw', $group['rw']);
                        if (!empty($group['rt'])) $builder->whereIn('r.rt', $group['rt']);
                        $builder->groupEnd();
                    }
                    $builder->groupEnd();
                } elseif (!empty($session->get('level'))) {
                    $rwUser = $session->get('level');
                    $rwNorm = is_numeric($rwUser) ? str_pad($rwUser, 3, '0', STR_PAD_LEFT) : $rwUser;
                    $builder->where('r.rw', $rwNorm);
                }
            }

            if ($db->fieldExists('siks_sync_status', 'dtsen_usulan')) {
                $builder->orderBy("CASE WHEN u.siks_sync_status IN ('hold_manual', 'error') THEN 1 ELSE 0 END", 'ASC', false);
            }
            $builder->orderBy('u.updated_at', 'ASC');
            $rows = $builder->get()->getResultArray();

            $filteredRows = [];

            foreach ($rows as $r) {
                $payload = json_decode($r['payload'], true) ?? [];

                // 🚀 SMART FILTER: HANYA tampilkan di tabel Submitted jika payload BENAR-BENAR LENGKAP
                if ($kkModel->isPayloadLengkap($payload)) {
                    // Buang payload dari response JSON agar browser tidak berat
                    unset($r['payload']);
                    $filteredRows[] = $r;
                }
            }

            return $this->respond(['data' => $filteredRows]);
        } catch (\Throwable $e) {
            return $this->respond(['error' => true, 'message' => $e->getMessage()], 500);
        }
    }

    public function syncDesilPerKK($id_kk)
    {
        return $this->response->setJSON($this->syncDesilPerKKInternal((int) $id_kk));
    }

    /**
     * Sinkronisasi histori desil untuk 1 KK berdasarkan dtsen_se terkini.
     */
    private function syncDesilPerKKInternal(int $id_kk): array
    {
        helper('dtsen');

        $db = \Config\Database::connect();

        try {
            // Ambil desil nasional terbaru
            $seData = $db->table('dtsen_se')
                ->select('kategori_desil')
                ->where('id_kk', $id_kk)
                ->orderBy('id_se', 'DESC')
                ->get()
                ->getRowArray();

            if (!$seData) {
                return [
                    'status'  => 'error',
                    'message' => 'Data desil nasional tidak ditemukan.',
                ];
            }

            $desilNasional = (int) $seData['kategori_desil'];

            // Ambil histori terakhir (casting int untuk hindari false mismatch string vs int)
            $lastHistory = $db->table('dtsen_desil_history')
                ->select('desil')
                ->where('id_kk', $id_kk)
                ->orderBy('tahun', 'DESC')
                ->orderBy('triwulan', 'DESC')
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();

            $lastDesil = (isset($lastHistory['desil']) && $lastHistory['desil'] !== '')
                ? (int) $lastHistory['desil']
                : null;

            $periode = getPeriodeDesil();

            $exists = $db->table('dtsen_desil_history')
                ->where([
                    'id_kk'    => $id_kk,
                    'tahun'    => $periode['tahun'],
                    'triwulan' => $periode['triwulan'],
                ])
                ->get()
                ->getRow();

            // Simpan ke histori bila belum ada histori, nilai Desil berubah, atau periode Triwulan berjalan belum tercatat
            if ($lastDesil === null || $lastDesil !== $desilNasional || !$exists) {
                $isPeriodeAdded = ($lastDesil !== null && $lastDesil === $desilNasional && !$exists);

                if ($exists) {
                    $db->table('dtsen_desil_history')
                        ->where('id', $exists->id)
                        ->update([
                            'desil'  => $desilNasional,
                            'source' => 'sync',
                        ]);
                } else {
                    $db->table('dtsen_desil_history')
                        ->insert([
                            'id_kk'         => $id_kk,
                            'desil'         => $desilNasional,
                            'tahun'         => $periode['tahun'],
                            'triwulan'      => $periode['triwulan'],
                            'periode_label' => $periode['label'],
                            'source'        => 'sync',
                            'created_by'    => session()->get('id') ?? session()->get('id_user') ?? null,
                        ]);
                }

                $histRows = $db->table('dtsen_desil_history')
                    ->select('periode_label as periode, desil')
                    ->where('id_kk', $id_kk)
                    ->orderBy('tahun', 'ASC')
                    ->orderBy('triwulan', 'ASC')
                    ->get()
                    ->getResultArray();

                $history = array_map(static fn($r) => [
                    'periode' => $r['periode'],
                    'desil'   => (int) $r['desil'],
                ], $histRows);

                return [
                    'status'        => 'changed',
                    'periode_added' => $isPeriodeAdded,
                    'from'          => $lastDesil,
                    'to'            => $desilNasional,
                    'periode'       => $periode['label'],
                    'history'       => $history,
                ];
            }

            return [
                'status'  => 'unchanged',
                'message' => 'Tidak ada perubahan desil.',
            ];
        } catch (\Throwable $e) {
            log_message('error', '❌ [syncDesilPerKK] ' . $e->getMessage());

            return [
                'status'  => 'error',
                'message' => 'Terjadi kesalahan saat sinkronisasi.',
            ];
        }
    }

    /**
     * Perbarui kategori desil + histori periode aktif ala DtsenSe::updateDesil.
     */
    private function updateDesilInternal(
        int $idKk,
        int $kategoriDesil,
        ?int $tahun = null,
        ?float $triwulan = null,
        string $source = 'siks_bridge'
    ): array {
        helper('dtsen');
        $periode  = getPeriodeDesil();
        $tahun    = ($tahun && $tahun > 0) ? $tahun : (int) $periode['tahun'];
        $triwulan = ($triwulan && $triwulan > 0) ? $triwulan : (float) $periode['triwulan'];

        if ($idKk <= 0 || $kategoriDesil < 1 || $kategoriDesil > 10 || $tahun <= 0 || $triwulan <= 0) {
            return [
                'status'  => 'error',
                'message' => 'Data desil atau periode tidak valid/lengkap.',
            ];
        }

        $userId = session()->get('id') ?? session()->get('id_user') ?? 0;
        $db     = \Config\Database::connect();
        $db->transBegin();

        try {
            $cek = $db->table('dtsen_se')->where('id_kk', $idKk)->get()->getRow();
            if ($cek) {
                $db->table('dtsen_se')->where('id_kk', $idKk)->update([
                    'kategori_desil' => $kategoriDesil,
                    'updated_at'     => date('Y-m-d H:i:s'),
                ]);
            } else {
                $db->table('dtsen_se')->insert([
                    'id_kk'          => $idKk,
                    'kategori_desil' => $kategoriDesil,
                    'created_at'     => date('Y-m-d H:i:s'),
                ]);
            }

            $label  = 'TW' . $triwulan . ' ' . $tahun;
            $exists = $db->table('dtsen_desil_history')
                ->where([
                    'id_kk'    => $idKk,
                    'tahun'    => $tahun,
                    'triwulan' => $triwulan,
                ])
                ->get()
                ->getRow();

            if ($exists) {
                $db->table('dtsen_desil_history')
                    ->where('id', $exists->id)
                    ->update([
                        'desil'      => $kategoriDesil,
                        'source'     => $source,
                        'created_by' => $userId,
                    ]);
            } else {
                $db->table('dtsen_desil_history')->insert([
                    'id_kk'         => $idKk,
                    'desil'         => $kategoriDesil,
                    'tahun'         => $tahun,
                    'triwulan'      => $triwulan,
                    'periode_label' => $label,
                    'source'        => $source,
                    'created_by'    => $userId,
                ]);
            }

            $db->transCommit();

            return [
                'status'         => 'updated',
                'id_kk'          => $idKk,
                'kategori_desil' => $kategoriDesil,
                'periode'        => $label,
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', '❌ [updateDesilInternal] ' . $e->getMessage());

            return [
                'status'  => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Guard khusus operator SIKS bridge (role_id <= 3).
     */
    private function assertSiksOperator()
    {
        $session = session();
        if (!$session->get('logDtks')) {
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => 'error',
                'message' => 'Sesi login telah berakhir.',
            ]);
        }

        $roleId = (int) ($session->get('role_id') ?? 99);
        if ($roleId > 3) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'forbidden',
                'message' => 'Akses jembatan SIKS-NG hanya diperuntukkan bagi operator (role_id <= 3).',
            ]);
        }

        return null;
    }

    /**
     * Ambil input dari JSON body atau form POST secara seragam.
     */
    private function getRequestDataAssoc(): array
    {
        $json = [];
        try {
            $decoded = $this->request->getJSON(true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        } catch (\Throwable $e) {
            // Abaikan bila body bukan JSON
        }

        $post = $this->request->getPost();
        return array_merge($json, is_array($post) ? $post : []);
    }

    /**
     * Ubah kode wilayah menjadi nama provinsi/kabupaten/kecamatan/desa.
     */
    private function resolveWilayahNama(array $wilayahPayload, ?string $fallbackKodeDesa): array
    {
        $desaId = trim((string) ($wilayahPayload['desa'] ?? $fallbackKodeDesa ?? ''));
        $out = [
            'provinsi'  => null,
            'kabupaten' => null,
            'kecamatan' => null,
            'desa'      => null,
        ];

        if ($desaId !== '') {
            $row = $this->db->table('tb_villages v')
                ->select('v.name AS desa, d.name AS kecamatan, r.name AS kabupaten, p.name AS provinsi')
                ->join('tb_districts d', 'd.id = v.district_id', 'left')
                ->join('tb_regencies r', 'r.id = d.regency_id', 'left')
                ->join('tb_provinces p', 'p.id = r.province_id', 'left')
                ->where('v.id', $desaId)
                ->get()
                ->getRowArray();

            if ($row) {
                return [
                    'provinsi'  => $row['provinsi'] ?? null,
                    'kabupaten' => $row['kabupaten'] ?? null,
                    'kecamatan' => $row['kecamatan'] ?? null,
                    'desa'      => $row['desa'] ?? null,
                ];
            }
        }

        if (!empty($wilayahPayload['provinsi'])) {
            $out['provinsi'] = $this->db->table('tb_provinces')->select('name')->where('id', $wilayahPayload['provinsi'])->get()->getRow('name');
        }
        if (!empty($wilayahPayload['kabupaten'])) {
            $out['kabupaten'] = $this->db->table('tb_regencies')->select('name')->where('id', $wilayahPayload['kabupaten'])->get()->getRow('name');
        }
        if (!empty($wilayahPayload['kecamatan'])) {
            $out['kecamatan'] = $this->db->table('tb_districts')->select('name')->where('id', $wilayahPayload['kecamatan'])->get()->getRow('name');
        }

        return $out;
    }

    /**
     * Normalisasi URL relatif foto usulan jika berkas fisiknya tersedia di disk.
     */
    private function normalizeUsulanFotoUrls(array $foto): array
    {
        $slotMap = [
            'depan'       => ['keys' => ['depan'], 'folder' => 'foto_rumah'],
            'dalam'       => ['keys' => ['dalam'], 'folder' => 'foto_rumah_dalam'],
            'kamar_mandi' => ['keys' => ['kamar_mandi', 'mck'], 'folder' => 'foto_kamar_mandi'],
            'ktp_kk'      => ['keys' => ['ktp_kk'], 'folder' => 'foto_identitas'],
        ];

        $urls = [];
        foreach ($slotMap as $slot => $cfg) {
            $resolvedUrl = null;
            foreach ($cfg['keys'] as $k) {
                $raw = trim((string) ($foto[$k] ?? ''));
                if ($raw === '' || str_contains($raw, 'noimage.png')) {
                    continue;
                }

                $rel = ltrim(str_replace('\\', '/', $raw), '/');
                $candidates = [];
                if (str_starts_with($rel, 'data/usulan/')) {
                    $candidates[] = $rel;
                } elseif (str_starts_with($rel, $cfg['folder'] . '/')) {
                    $candidates[] = 'data/usulan/' . $rel;
                } else {
                    $candidates[] = 'data/usulan/' . $rel;
                    $candidates[] = 'data/usulan/' . $cfg['folder'] . '/' . $rel;
                }

                foreach ($candidates as $cand) {
                    if (is_file(FCPATH . $cand)) {
                        $resolvedUrl = '/' . $cand;
                        break 2;
                    }
                }
            }
            $urls[$slot] = $resolvedUrl;
        }

        return $urls;
    }

    /**
     * Susun daftar anggota keluarga dari dtsen_usulan_art (fallback dtsen_art).
     */
    private function resolveUsulanAnggota(int $usulanId, ?int $idKk): array
    {
        $rows = $this->db->table('dtsen_usulan_art')
            ->where('dtsen_usulan_id', $usulanId)
            ->where('deleted_at', null)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $members = [];
        if (!empty($rows)) {
            foreach ($rows as $row) {
                $pm = json_decode($row['payload_member'] ?? '{}', true);
                if (!is_array($pm)) {
                    $pm = [];
                }
                $identitas   = $pm['identitas'] ?? [];
                $pendidikan  = $pm['pendidikan'] ?? [];
                $tenagaKerja = $pm['tenaga_kerja'] ?? [];
                $kesehatan   = $pm['kesehatan'] ?? [];

                $members[] = [
                    'id'           => (int) $row['id'],
                    'source'       => 'usulan_art',
                    'nik'          => trim((string) ($identitas['nik'] ?? $row['nik'] ?? '')),
                    'nama'         => trim((string) ($identitas['nama'] ?? $row['nama'] ?? '')),
                    'hubungan'     => trim((string) ($identitas['hubungan'] ?? $row['hubungan'] ?? '')),
                    'identitas'    => $identitas,
                    'pendidikan'   => $pendidikan,
                    'tenaga_kerja' => $tenagaKerja,
                    'kesehatan'    => $kesehatan,
                    'raw_member'   => $pm,
                ];
            }
            return $members;
        }

        if ($idKk) {
            $artRows = $this->db->table('dtsen_art')
                ->where('id_kk', $idKk)
                ->groupStart()
                    ->where('deleted_at', null)
                    ->orWhere('deleted_at', '0000-00-00 00:00:00')
                ->groupEnd()
                ->orderBy('id_art', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($artRows as $art) {
                $members[] = [
                    'id'       => (int) ($art['id_art'] ?? 0),
                    'source'   => 'master_art',
                    'nik'      => trim((string) ($art['nik'] ?? '')),
                    'nama'     => trim((string) ($art['nama'] ?? '')),
                    'hubungan' => trim((string) ($art['hubungan_keluarga'] ?? '')),
                    'identitas' => [
                        'nik'                => $art['nik'] ?? null,
                        'nama'               => $art['nama'] ?? null,
                        'hubungan'           => $art['hubungan_keluarga'] ?? null,
                        'jenis_kelamin'      => $art['jenis_kelamin'] ?? null,
                        'tanggal_lahir'      => $art['tanggal_lahir'] ?? null,
                        'tempat_lahir'       => $art['tempat_lahir'] ?? null,
                        'status_kawin'       => $art['status_kawin'] ?? null,
                        'ibu_kandung'        => $art['ibu_kandung'] ?? null,
                        'pendidikan_terakhir' => $art['pendidikan_terakhir'] ?? null,
                        'pekerjaan'          => $art['pekerjaan'] ?? null,
                        'no_hp'              => $art['no_hp'] ?? null,
                    ],
                    'pendidikan'   => [],
                    'tenaga_kerja' => ['rekening_aktif' => $art['rekening_aktif'] ?? null],
                    'kesehatan'    => [
                        'status_hamil' => $art['status_hamil'] ?? 'Tidak',
                        'disabilitas'  => $art['disabilitas'] ?? [],
                    ],
                    'raw_member'   => [],
                ];
            }
        }

        return $members;
    }

    /**
     * GET /pembaruan-keluarga/siks-queue
     * Mengembalikan antrean Submitted yang siap diproses oleh jembatan lokal SIKS-NG.
     */
    public function siksQueue()
    {
        if ($guard = $this->assertSiksOperator()) {
            return $guard;
        }

        try {
            helper('dtsen');
            $session     = session();
            $kodeDesa    = $session->get('kode_desa');
            $limit       = max(1, min(200, (int) ($this->request->getGet('limit') ?? 20)));
            $usulanId    = (int) ($this->request->getGet('usulan_id') ?? 0);
            $usulanIds   = $this->parseBulkIntIds($this->request->getGet('usulan_ids') ?? '', 200);
            if (!empty($usulanIds)) {
                $limit = max($limit, count($usulanIds));
            }
            $noKkFilter  = preg_replace('/\D+/', '', (string) ($this->request->getGet('no_kk') ?? ''));
            $includeHold = ((string) ($this->request->getGet('include_hold') ?? '0')) === '1';

            $db      = \Config\Database::connect();
            $kkModel = new \App\Models\Dtsen\DtsenKkModel();

            $builder = $db->table('dtsen_usulan u')
                ->select('
                    u.id, u.dtsen_kk_id, u.no_kk_target, u.status,
                    u.siks_sync_status, u.siks_synced_at, u.siks_sync_note, u.siks_desil_last,
                    u.payload, u.updated_at,
                    kk.no_kk AS master_no_kk, kk.kepala_keluarga AS master_kepala,
                    r.kode_desa AS master_kode_desa, r.rw AS master_rw, r.rt AS master_rt,
                    r.latitude AS master_lat, r.longitude AS master_lng,
                    r.foto_rumah AS master_foto_rumah, r.foto_rumah_dalam AS master_foto_dalam, r.foto_kamar_mandi AS master_foto_kamar_mandi,
                    se.kategori_desil
                ')
                ->join('dtsen_kk kk', 'kk.id_kk = u.dtsen_kk_id', 'left')
                ->join('dtsen_se se', 'se.id_kk = u.dtsen_kk_id', 'left')
                ->join('dtsen_rt r', 'r.id_rt = kk.id_rt', 'left')
                ->whereIn('u.status', ['draft', 'submitted'])
                ->where('JSON_LENGTH(u.payload) >', 0)
                ->groupStart()
                    ->where('kk.deleted_at', null)
                    ->orWhere('kk.deleted_at', '0000-00-00 00:00:00')
                    ->orWhere('u.dtsen_kk_id', null)
                ->groupEnd()
                ->groupStart()
                    ->where('u.siks_sync_status', null)
                    ->orWhere('u.siks_sync_status !=', 'synced')
                ->groupEnd();

            if (!empty($kodeDesa)) {
                $builder->where('r.kode_desa', $kodeDesa);
            }

            if ($usulanId > 0) {
                $builder->where('u.id', $usulanId);
            } elseif (!empty($usulanIds)) {
                $builder->whereIn('u.id', $usulanIds);
            } elseif ($noKkFilter !== '') {
                $builder->groupStart()
                    ->where('u.no_kk_target', $noKkFilter)
                    ->orWhere('kk.no_kk', $noKkFilter)
                ->groupEnd();
            } elseif (!$includeHold) {
                $builder->groupStart()
                    ->where('u.siks_sync_status', null)
                    ->orWhere('u.siks_sync_status', '')
                    ->orWhere('u.siks_sync_status', 'pending')
                ->groupEnd();
            }

            $builder->orderBy("CASE WHEN u.siks_sync_status IN ('hold_manual', 'error') THEN 1 ELSE 0 END", 'ASC', false);
            $rows  = $builder->orderBy('u.updated_at', 'ASC')->get()->getResultArray();
            $items = [];

            foreach ($rows as $row) {
                $payload = json_decode($row['payload'] ?? '{}', true) ?? [];
                if (!is_array($payload) || !$kkModel->isPayloadLengkap($payload)) {
                    continue;
                }

                $perumahan = $payload['perumahan'] ?? [];
                $kondisi   = $perumahan['kondisi'] ?? [];
                $sanitasi  = $perumahan['sanitasi'] ?? [];
                $wilayah   = $perumahan['wilayah'] ?? [];
                $geo       = $payload['geo'] ?? [];
                $foto      = is_array($payload['foto'] ?? null) ? $payload['foto'] : [];
                if (empty($foto['depan']) && !empty($row['master_foto_rumah'])) {
                    $foto['depan'] = $row['master_foto_rumah'];
                }
                if (empty($foto['dalam']) && !empty($row['master_foto_dalam'])) {
                    $foto['dalam'] = $row['master_foto_dalam'];
                }
                if (empty($foto['kamar_mandi']) && empty($foto['mck']) && !empty($row['master_foto_kamar_mandi'])) {
                    $foto['kamar_mandi'] = $row['master_foto_kamar_mandi'];
                }

                $noKk = trim((string) ($perumahan['no_kk'] ?? $row['no_kk_target'] ?? $row['master_no_kk'] ?? ''));
                $noKkDigits = preg_replace('/\D+/', '', $noKk);
                if ($noKkFilter !== '' && $noKkDigits !== $noKkFilter) {
                    continue;
                }

                $perumahan['rt'] = $perumahan['rt'] ?? $row['master_rt'] ?? null;
                $perumahan['rw'] = $perumahan['rw'] ?? $row['master_rw'] ?? null;

                $geoOut = [
                    'lat' => $geo['lat'] ?? $row['master_lat'] ?? null,
                    'lng' => $geo['lng'] ?? $row['master_lng'] ?? null,
                ];

                $idKk = !empty($row['dtsen_kk_id']) ? (int) $row['dtsen_kk_id'] : null;

                $items[] = [
                    'usulan_id'             => (int) $row['id'],
                    'id_kk'                 => $idKk,
                    'no_kk'                 => $noKkDigits !== '' ? $noKkDigits : $noKk,
                    'kepala_keluarga'       => $perumahan['kepala_keluarga'] ?? $row['master_kepala'] ?? '-',
                    'kategori_desil_sinden' => (isset($row['kategori_desil']) && is_numeric($row['kategori_desil'])) ? (int) $row['kategori_desil'] : null,
                    'siks_sync_status'      => $row['siks_sync_status'] ?: 'pending',
                    'siks_sync_note'        => $row['siks_sync_note'] ?? null,
                    'siks_desil_last'       => isset($row['siks_desil_last']) ? (int) $row['siks_desil_last'] : null,
                    'updated_at'            => $row['updated_at'],
                    'wilayah_nama'          => $this->resolveWilayahNama($wilayah, $row['master_kode_desa'] ?? null),
                    'perumahan'             => $perumahan,
                    'kondisi'               => $kondisi,
                    'sanitasi'              => $sanitasi,
                    'sosial_ekonomi'        => $payload['sosial_ekonomi'] ?? [],
                    'aset'                  => $payload['aset'] ?? [],
                    'geo'                   => $geoOut,
                    'foto'                  => $foto,
                    'foto_urls'             => $this->normalizeUsulanFotoUrls(is_array($foto) ? $foto : []),
                    'anggota'               => $this->resolveUsulanAnggota((int) $row['id'], $idKk),
                ];

                if (count($items) >= $limit) {
                    break;
                }
            }

            if (!empty($usulanIds) && count($items) > 1) {
                $orderMap = array_flip($usulanIds);
                usort($items, static function (array $a, array $b) use ($orderMap): int {
                    $posA = $orderMap[(int) ($a['usulan_id'] ?? 0)] ?? PHP_INT_MAX;
                    $posB = $orderMap[(int) ($b['usulan_id'] ?? 0)] ?? PHP_INT_MAX;
                    return $posA <=> $posB;
                });
            }

            return $this->response->setJSON([
                'status'  => 'success',
                'total'   => count($items),
                'periode' => getPeriodeDesil(),
                'items'   => $items,
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [siksQueue] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Factory WaService agar mudah diuji dan memiliki timeout singkat untuk endpoint siksStatus.
     */
    protected function createWaService(): \App\Libraries\WaService
    {
        return new \App\Libraries\WaService(['timeout' => 8]);
    }

    /**
     * Susun pesan WhatsApp humanis untuk kendala Hold Manual agar mudah ditindaklanjuti petugas entri.
     */
    private function formatHoldManualWaMessage(array $ctx): string
    {
        $petugasNama    = trim((string) ($ctx['petugas_nama'] ?? 'Petugas'));
        $kepalaKeluarga = trim((string) ($ctx['kepala_keluarga'] ?? '-'));
        $rawKk          = (string) preg_replace('/\D+/', '', (string) ($ctx['no_kk'] ?? ''));
        $maskedKk       = strlen($rawKk) > 8
            ? (substr($rawKk, 0, 6) . '******' . substr($rawKk, -4))
            : ($rawKk !== '' ? $rawKk : '-');
        $rawNote        = trim((string) ($ctx['raw_note'] ?? ''));
        $repairUrl      = trim((string) ($ctx['repair_url'] ?? ''));
        $submittedUrl   = trim((string) ($ctx['submitted_url'] ?? ''));

        $kendala = 'Perlu pemeriksaan data sebelum dikirim ke Form BPS.';
        $saran   = 'Silakan perbaiki data keluarga di SINDEN, lalu klik "Reset ke Antre" pada daftar Submitted.';

        if ($rawNote !== '') {
            if (preg_match('/^(.*?)\s+masih memiliki error validasi BPS:\s*(.+)$/is', $rawNote, $m)) {
                $bagian  = trim($m[1]);
                $detail  = trim($m[2]);
                $kendala = ($bagian !== '' ? "({$bagian}) " : '') . $detail;
                if (preg_match('/Nomor Induk Kependudukan.*tidak sesuai|tidak padan|Kartu Keluarga versi terbaru|dukcapil|capil|adminduk|nomor kk.*tidak/i', $detail)) {
                    $saran = 'Silakan periksa kembali kesesuaian NIK dan Nomor KK anggota tersebut pada Kartu Keluarga (KK) versi terbaru Dukcapil di Tab Anggota SINDEN, lalu klik "Reset ke Antre" agar dapat dikirim ulang.';
                } else {
                    $saran = 'Silakan perbaiki data keluarga di SINDEN terlebih dahulu, lalu klik "Reset ke Antre" agar operator dapat mengirim ulang.';
                }
            } elseif (preg_match('/Opsi "([^"]+)" tidak ditemukan pada pertanyaan "([^"]+)"/i', $rawNote, $m)) {
                $kendala = "Pilihan \"{$m[1]}\" di SINDEN tidak tersedia pada pertanyaan \"{$m[2]}\" di Form BPS.";
                $saran   = 'Silakan sesuaikan isian tersebut di SINDEN agar cocok dengan pilihan pada Form BPS, lalu klik "Reset ke Antre".';
            } elseif (preg_match('/Anggota "([^"]+)" belum ada di carousel BPS/i', $rawNote, $m)) {
                $kendala = "Anggota \"{$m[1]}\" belum ditemukan pada kartu anggota di Form BPS (NIK/Nama belum padan dengan data SIKS-NG).";
                $saran   = 'Periksa kembali kecocokan NIK dan Nama Lengkap anggota tersebut dengan KK/SIKS-NG di SINDEN, lalu klik "Reset ke Antre".';
            } elseif (preg_match('/locator\.waitFor.*Selanjutnya|Tombol navigasi.*Selanjutnya.*nonaktif|masih nonaktif/i', $rawNote)) {
                $kendala = 'Masih ada kolom wajib yang belum lengkap sehingga tombol lanjut di Form BPS belum aktif.';
                $saran   = 'Periksa kelengkapan alamat, titik koordinat, foto/kondisi rumah, aset, atau data anggota keluarga di SINDEN.';
            } elseif (preg_match('/wilayah domisili berbeda/i', $rawNote)) {
                $cleaned = trim((string) preg_split('/\n=+\s*logs\s*=+/i', $rawNote)[0]);
                if ($cleaned !== '') {
                    $kendala = mb_substr($cleaned, 0, 500);
                }
                $saran = 'Keluarga ini tercatat di wilayah desa/kecamatan/kabupaten lain pada DTSEN SIKS-NG. Silakan ajukan Pindah Domisili di SIKS-NG terlebih dahulu (atau verifikasi alamat domisili keluarga) sebelum mengirim ulang.';
            } elseif (preg_match('/tidak lolos validasi Dukcapil|ditolak validasi Dukcapil|validasi Dukcapil\/Adminduk/i', $rawNote)) {
                $cleaned = trim((string) preg_split('/\n=+\s*logs\s*=+/i', $rawNote)[0]);
                if ($cleaned !== '') {
                    $kendala = mb_substr($cleaned, 0, 500);
                }
                $saran = 'Nomor KK atau NIK Kepala Keluarga tidak lolos validasi Dukcapil/Adminduk (kemungkinan salah ketik No. KK atau data belum padan Capil). Silakan periksa kembali 16 digit Nomor KK dan NIK pada Kartu Keluarga versi terbaru di SINDEN, lalu klik "Reset ke Antre".';
            } elseif (preg_match('/belum terdaftar di DTSEN|tidak ditemukan pada daftar Pembaruan DTSEN|tidak ditemukan di SIKS-NG/i', $rawNote)) {
                $cleaned = trim((string) preg_split('/\n=+\s*logs\s*=+/i', $rawNote)[0]);
                if ($cleaned !== '') {
                    $kendala = mb_substr($cleaned, 0, 500);
                }
                $saran = preg_match('/belum terdaftar di DTSEN/i', $rawNote)
                    ? 'Nomor KK belum terdaftar pada DTSEN SIKS-NG. Silakan ajukan Usulan Keluarga Baru DTSEN di SIKS-NG terlebih dahulu (atau periksa kembali kebenaran 16 digit Nomor KK).'
                    : 'Periksa kembali kebenaran 16 digit Nomor KK di SINDEN atau pastikan keluarga sudah terdaftar pada basis data DTSEN wilayah desa di SIKS-NG.';
            } else {
                $cleaned = trim((string) preg_split('/\n=+\s*logs\s*=+/i', $rawNote)[0]);
                if ($cleaned !== '') {
                    $kendala = mb_substr($cleaned, 0, 500);
                }
            }
        }

        $lines = [
            '*== SINDEN — Perlu Perbaikan Data (Hold Manual) ==*',
            '',
            "Halo *{$petugasNama}*," ,
            'Pengajuan pembaruan keluarga berikut memerlukan perbaikan data sebelum dapat dikirim ke SIKS-NG/BPS:',
            '',
            "• Kepala Keluarga: *{$kepalaKeluarga}*",
            "• No. KK: `{$maskedKk}`",
            "• Kendala: {$kendala}",
            '',
            "*Tindak Lanjut:* {$saran}",
        ];

        if ($repairUrl !== '') {
            $lines[] = "• Perbaiki langsung: {$repairUrl}";
        }
        if ($submittedUrl !== '') {
            $lines[] = "• Daftar Submitted: {$submittedUrl}";
        }
        $lines[] = '';
        $lines[] = '_(Notifikasi SINDEN — bila ada yang kurang dipahami atau perlu dibantu, silakan balas pesan ini agar kita diskusikan di sini.)_';

        return implode("\n", $lines);
    }

    /**
     * Mengirim notifikasi WA via Fonnte untuk hold_manual.
     * Kasus wilayah domisili berbeda / KK tidak ditemukan di DTSEN SIKS-NG hanya dikirim
     * ke operator (role_id = 3) dan tidak ke petugas entri (role_id = 4); kasus lainnya
     * dikirim ke petugas pembuat usulan (role_id = 3 tetap dikirim meski akun operator sama).
     */
    private function notifyPetugasHoldManualWa(
        array $usulanRow,
        string $note,
        \CodeIgniter\Session\Session $session,
        ?\App\Libraries\WaService $waClient = null
    ): array {
        try {
            $payload   = json_decode((string) ($usulanRow['payload'] ?? '{}'), true);
            $payload   = is_array($payload) ? $payload : [];
            $perumahan = is_array($payload['perumahan'] ?? null) ? $payload['perumahan'] : [];
            $usulanId  = (int) ($usulanRow['id'] ?? 0);

            helper('dtsen');
            $kepalaKeluarga = trim((string) ($perumahan['kepala_keluarga'] ?? $usulanRow['master_kepala'] ?? '-'));
            $noKk           = trim((string) ($perumahan['no_kk'] ?? $usulanRow['no_kk_target'] ?? $usulanRow['master_no_kk'] ?? ''));
            $repairUrl      = $usulanId > 0 ? base_url('pembaruan-keluarga/lanjutkan/' . encode_id($usulanId)) : '';
            $submittedUrl   = base_url('pembaruan-keluarga/submitted');

            $sendWaToRecipient = function (string $recipientName, string $rawPhone, \App\Libraries\WaService $wa) use (
                $kepalaKeluarga,
                $noKk,
                $usulanId,
                $note,
                $repairUrl,
                $submittedUrl
            ): array {
                $phoneDigit = (string) preg_replace('/\D+/', '', $rawPhone);
                if (strlen($phoneDigit) < 10) {
                    return ['sent' => false, 'reason' => 'no_phone', 'target_masked' => ''];
                }

                $message = $this->formatHoldManualWaMessage([
                    'petugas_nama'    => $recipientName !== '' ? $recipientName : 'Petugas',
                    'kepala_keluarga' => $kepalaKeluarga !== '' ? $kepalaKeluarga : '-',
                    'no_kk'           => $noKk,
                    'usulan_id'       => $usulanId,
                    'raw_note'        => $note,
                    'repair_url'      => $repairUrl,
                    'submitted_url'   => $submittedUrl,
                ]);

                $send = $wa->sendText($rawPhone, $message);
                $sent = (bool) ($send['status'] ?? false);

                $maskedPhone = strlen($phoneDigit) > 6
                    ? (substr($phoneDigit, 0, 4) . '****' . substr($phoneDigit, -3))
                    : $phoneDigit;

                if ($sent) {
                    log_message('info', "[siksStatus][WA] Notifikasi hold_manual terkirim untuk usulan #{$usulanId} ke {$maskedPhone}");
                    return ['sent' => true, 'reason' => 'sent', 'target_masked' => $maskedPhone];
                }

                $errDetail = is_string($send['error'] ?? null)
                    ? $send['error']
                    : json_encode($send['error'] ?? $send['exception'] ?? $send);
                log_message('warning', "[siksStatus][WA] Gagal kirim hold_manual usulan #{$usulanId} ke {$maskedPhone}: {$errDetail}");
                return ['sent' => false, 'reason' => 'provider_failed', 'target_masked' => $maskedPhone];
            };

            $isOperatorOnlyNotice = (bool) preg_match(
                '/wilayah domisili berbeda|belum terdaftar di DTSEN|tidak ditemukan pada daftar Pembaruan DTSEN|tidak ditemukan di SIKS-NG/i',
                $note
            );

            if ($isOperatorOnlyNotice) {
                $kodeDesa = trim((string) ($usulanRow['kode_desa'] ?? ''));
                if ($kodeDesa === '') {
                    $kodeDesa = trim((string) ($perumahan['wilayah']['desa'] ?? ''));
                }
                if ($kodeDesa === '') {
                    $kodeDesa = trim((string) ($session->get('kode_desa') ?? ''));
                }

                $opQuery = $this->db->table('dtks_users')
                    ->select('id, nik, fullname, nope, role_id')
                    ->where('role_id', 3);
                if ($kodeDesa !== '') {
                    $opQuery->where('kode_desa', $kodeDesa);
                }
                $operators = $opQuery->get()->getResultArray();

                if (empty($operators)) {
                    return ['sent' => false, 'reason' => 'operator_not_found'];
                }

                $wa               = $waClient ?? $this->createWaService();
                $seenPhones       = [];
                $validPhoneCount  = 0;
                $sentMasked       = [];
                $lastFailedMasked = '';

                foreach ($operators as $op) {
                    $rawPhone   = trim((string) ($op['nope'] ?? ''));
                    $phoneDigit = (string) preg_replace('/\D+/', '', $rawPhone);
                    if (strlen($phoneDigit) < 10) {
                        continue;
                    }
                    if (isset($seenPhones[$phoneDigit])) {
                        continue;
                    }
                    $seenPhones[$phoneDigit] = true;
                    $validPhoneCount++;

                    $res = $sendWaToRecipient(trim((string) ($op['fullname'] ?? 'Operator')), $rawPhone, $wa);
                    if (!empty($res['sent'])) {
                        $sentMasked[] = $res['target_masked'];
                    } elseif (!empty($res['target_masked'])) {
                        $lastFailedMasked = $res['target_masked'];
                    }
                }

                if (!empty($sentMasked)) {
                    return [
                        'sent'          => true,
                        'reason'        => 'sent_operator',
                        'target_masked' => implode(', ', $sentMasked),
                    ];
                }
                if ($validPhoneCount === 0) {
                    return ['sent' => false, 'reason' => 'no_phone'];
                }
                return [
                    'sent'          => false,
                    'reason'        => 'provider_failed',
                    'target_masked' => $lastFailedMasked,
                ];
            }

            $createdBy = trim((string) ($usulanRow['created_by'] ?? ''));
            if ($createdBy === '') {
                return ['sent' => false, 'reason' => 'petugas_not_found'];
            }

            $petugas = $this->db->table('dtks_users')
                ->select('id, nik, fullname, nope, role_id')
                ->groupStart()
                    ->where('id', $createdBy)
                    ->orWhere('nik', $createdBy)
                ->groupEnd()
                ->get()
                ->getRowArray();

            if (!$petugas) {
                return ['sent' => false, 'reason' => 'petugas_not_found'];
            }

            $actorId   = trim((string) ($session->get('id') ?? $session->get('id_user') ?? ''));
            $actorNik  = trim((string) ($session->get('nik') ?? ''));
            $petId     = trim((string) ($petugas['id'] ?? ''));
            $petNik    = trim((string) ($petugas['nik'] ?? ''));
            $petRoleId = (int) ($petugas['role_id'] ?? 0);

            $isSelf = ($actorId !== '' && $petId !== '' && $actorId === $petId)
                || ($actorNik !== '' && $petNik !== '' && $actorNik === $petNik);
            if ($isSelf && $petRoleId !== 3) {
                return ['sent' => false, 'reason' => 'self_operator'];
            }

            $rawPhone = trim((string) ($petugas['nope'] ?? ''));
            if (strlen((string) preg_replace('/\D+/', '', $rawPhone)) < 10) {
                return ['sent' => false, 'reason' => 'no_phone'];
            }

            $wa = $waClient ?? $this->createWaService();
            return $sendWaToRecipient(trim((string) ($petugas['fullname'] ?? 'Petugas')), $rawPhone, $wa);
        } catch (\Throwable $e) {
            log_message('warning', '[siksStatus][WA] Exception kirim notifikasi hold_manual: ' . $e->getMessage());
            return ['sent' => false, 'reason' => 'exception'];
        }
    }

    /**
     * POST /pembaruan-keluarga/siks-status
     * Memperbarui status antrean sinkronisasi (pending | hold_manual | error).
     * Operator (role_id <= 3) dapat memperbarui seluruh status & catatan;
     * Petugas entri (role_id === 4) diizinkan mereset usulan non-synced di wilayah/miliknya ke 'pending'.
     */
    public function siksStatus()
    {
        $session = session();
        if (!$session->get('logDtks')) {
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => 'error',
                'message' => 'Sesi login telah berakhir.',
            ]);
        }

        $roleId = (int) ($session->get('role_id') ?? 99);
        if ($roleId > 4) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'forbidden',
                'message' => 'Akses jembatan SIKS-NG hanya diperuntukkan bagi operator atau petugas entri.',
            ]);
        }

        try {
            $input    = $this->getRequestDataAssoc();
            $usulanId = (int) ($input['usulan_id'] ?? 0);
            $status   = trim((string) ($input['status'] ?? ''));
            $noteRaw  = $input['note'] ?? null;
            $desilRaw = $input['desil_siks'] ?? null;

            if ($usulanId <= 0 || !in_array($status, ['pending', 'hold_manual', 'error'], true)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Parameter usulan_id atau status tidak valid.',
                ]);
            }

            if ($roleId === 4 && $status !== 'pending') {
                return $this->response->setStatusCode(403)->setJSON([
                    'status'  => 'forbidden',
                    'message' => 'Petugas entri hanya diperbolehkan mereset status antrean ke Antre.',
                ]);
            }

            $exists = $this->db->table('dtsen_usulan u')
                ->select('u.id, u.created_by, u.no_kk_target, u.siks_sync_status, u.siks_sync_note, u.payload, kk.no_kk AS master_no_kk, kk.kepala_keluarga AS master_kepala, r.kode_desa, r.rw, r.rt')
                ->join('dtsen_kk kk', 'kk.id_kk = u.dtsen_kk_id', 'left')
                ->join('dtsen_rt r', 'r.id_rt = kk.id_rt', 'left')
                ->where('u.id', $usulanId)
                ->get()
                ->getRowArray();

            if (!$exists) {
                return $this->response->setStatusCode(404)->setJSON([
                    'status'  => 'error',
                    'message' => 'Data usulan tidak ditemukan.',
                ]);
            }

            $prevStatus = trim((string) ($exists['siks_sync_status'] ?? ''));
            $prevNote   = trim((string) ($exists['siks_sync_note'] ?? ''));

            if ($roleId === 4) {
                if ($prevStatus === 'synced') {
                    return $this->response->setStatusCode(400)->setJSON([
                        'status'  => 'error',
                        'message' => 'Usulan ini sudah tersinkronisasi ke SIKS-NG dan tidak dapat direset.',
                    ]);
                }

                if (!$this->canRole4ManageUsulan($exists, $session)) {
                    return $this->response->setStatusCode(403)->setJSON([
                        'status'  => 'forbidden',
                        'message' => 'Akses ditolak: Anda tidak berwenang mereset usulan di luar wilayah tugas Anda.',
                    ]);
                }

                $updateData = [
                    'siks_sync_status' => 'pending',
                    'siks_sync_note'   => null,
                ];
            } else {
                $note = $noteRaw !== null ? mb_substr(trim((string) $noteRaw), 0, 2000) : null;
                $updateData = [
                    'siks_sync_status' => $status,
                    'siks_sync_note'   => ($status === 'pending' && ($note === null || $note === '')) ? null : $note,
                ];

                if (in_array($status, ['error', 'hold_manual'], true)) {
                    $updateData['updated_at'] = date('Y-m-d H:i:s');
                }

                if ($desilRaw !== null && $desilRaw !== '' && is_numeric($desilRaw)) {
                    $desilInt = (int) $desilRaw;
                    if ($desilInt >= 1 && $desilInt <= 10) {
                        $updateData['siks_desil_last'] = $desilInt;
                    }
                }
            }

            $this->db->table('dtsen_usulan')->where('id', $usulanId)->update($updateData);

            $waNotify = ['sent' => false, 'reason' => 'not_applicable'];
            if ($status === 'hold_manual') {
                $newNoteNorm = trim((string) ($updateData['siks_sync_note'] ?? ''));
                if ($prevStatus === 'hold_manual' && $prevNote === $newNoteNorm) {
                    $waNotify = ['sent' => false, 'reason' => 'duplicate_hold_manual'];
                } else {
                    $waNotify = $this->notifyPetugasHoldManualWa($exists, $newNoteNorm, $session);
                }
            }

            return $this->response->setJSON([
                'status'           => 'success',
                'usulan_id'        => $usulanId,
                'siks_sync_status' => $status,
                'wa_notified'      => (bool) ($waNotify['sent'] ?? false),
                'wa_notify_reason' => (string) ($waNotify['reason'] ?? ''),
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [siksStatus] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Memperbarui status antrean sinkronisasi secara massal (default: Reset ke 'pending').
     */
    public function siksStatusBulk()
    {
        $session = session();
        if (!$session->get('logDtks')) {
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => 'error',
                'message' => 'Sesi login telah berakhir.',
            ]);
        }

        $roleId = (int) ($session->get('role_id') ?? 99);
        if ($roleId > 4) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'  => 'forbidden',
                'message' => 'Akses jembatan SIKS-NG hanya diperuntukkan bagi operator atau petugas entri.',
            ]);
        }

        try {
            $input  = $this->getRequestDataAssoc();
            $ids    = $this->parseBulkIntIds($input['usulan_ids'] ?? ($input['ids'] ?? []), 200);
            $status = trim((string) ($input['status'] ?? 'pending'));

            if (empty($ids) || !in_array($status, ['pending', 'hold_manual', 'error'], true)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Parameter usulan_ids atau status tidak valid.',
                ]);
            }

            if ($roleId === 4 && $status !== 'pending') {
                return $this->response->setStatusCode(403)->setJSON([
                    'status'  => 'forbidden',
                    'message' => 'Petugas entri hanya diperbolehkan mereset status antrean ke Antre.',
                ]);
            }

            $rows = $this->db->table('dtsen_usulan u')
                ->select('u.id, u.created_by, u.siks_sync_status, u.payload, r.kode_desa, r.rw, r.rt')
                ->join('dtsen_kk kk', 'kk.id_kk = u.dtsen_kk_id', 'left')
                ->join('dtsen_rt r', 'r.id_rt = kk.id_rt', 'left')
                ->whereIn('u.id', $ids)
                ->get()
                ->getResultArray();

            $sessionKodeDesa  = trim((string) ($session->get('kode_desa') ?? ''));
            $allowedIds       = [];
            $skippedSynced    = 0;
            $skippedForbidden = 0;

            foreach ($rows as $row) {
                $rowId = (int) ($row['id'] ?? 0);
                if ($rowId <= 0) {
                    continue;
                }
                if (trim((string) ($row['siks_sync_status'] ?? '')) === 'synced') {
                    $skippedSynced++;
                    continue;
                }
                if ($roleId === 4 && !$this->canRole4ManageUsulan($row, $session)) {
                    $skippedForbidden++;
                    continue;
                }
                $rowKodeDesa = trim((string) ($row['kode_desa'] ?? ''));
                if ($roleId <= 3 && $sessionKodeDesa !== '' && $rowKodeDesa !== '' && $rowKodeDesa !== $sessionKodeDesa) {
                    $skippedForbidden++;
                    continue;
                }
                $allowedIds[] = $rowId;
            }

            $skippedNotFound = max(0, count($ids) - count($rows));

            if (empty($allowedIds) && $skippedForbidden > 0) {
                return $this->response->setStatusCode(403)->setJSON([
                    'status'            => 'forbidden',
                    'message'           => 'Akses ditolak: Anda tidak berwenang memperbarui usulan di luar wilayah tugas Anda.',
                    'updated'           => 0,
                    'skipped_synced'    => $skippedSynced,
                    'skipped_forbidden' => $skippedForbidden,
                    'skipped_not_found' => $skippedNotFound,
                ]);
            }

            if (!empty($allowedIds)) {
                $noteRaw    = $input['note'] ?? null;
                $note       = $noteRaw !== null ? mb_substr(trim((string) $noteRaw), 0, 2000) : null;
                $updateData = [
                    'siks_sync_status' => $status,
                    'siks_sync_note'   => ($status === 'pending' && ($note === null || $note === '')) ? null : $note,
                ];
                if (in_array($status, ['error', 'hold_manual'], true)) {
                    $updateData['updated_at'] = date('Y-m-d H:i:s');
                }
                $this->db->table('dtsen_usulan')->whereIn('id', $allowedIds)->update($updateData);
            }

            $updatedCount = count($allowedIds);
            return $this->response->setJSON([
                'status'            => 'success',
                'updated'           => $updatedCount,
                'siks_sync_status'  => $status,
                'skipped_synced'    => $skippedSynced,
                'skipped_forbidden' => $skippedForbidden,
                'skipped_not_found' => $skippedNotFound,
                'message'           => "{$updatedCount} usulan berhasil direset ke Antre.",
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [siksStatusBulk] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Memadankan NIK dan Nama Lengkap anggota pada SINDEN berdasarkan data terkunci dari form BPS.
     * Wajib dijalankan sebelum applyUsulanInternal() agar pencocokan $oldArtByNik tetap akurat.
     */
    private function syncMemberIdentitiesFromBps(int $usulanId, ?int $idKk, array $memberSyncs): array
    {
        if (empty($memberSyncs)) {
            return ['synced_count' => 0, 'changes' => [], 'summary' => ''];
        }

        $normName = static fn($v): string => mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $v)));
        $digitsOnly = static fn($v): string => (string) preg_replace('/\D+/', '', (string) $v);
        $maskNik = static function (string $nik): string {
            if ($nik === '') {
                return '-';
            }
            return strlen($nik) <= 8 ? $nik : (substr($nik, 0, 6) . '******' . substr($nik, -4));
        };

        $findTargetRow = static function (
            array $rows,
            string $idCol,
            int $memberId,
            bool $idMatchesSource,
            string $oldNik,
            string $oldNama
        ) use ($normName, $digitsOnly): ?array {
            if ($idMatchesSource && $memberId > 0) {
                foreach ($rows as $row) {
                    if ((int) ($row[$idCol] ?? 0) === $memberId) {
                        return $row;
                    }
                }
            }
            if ($oldNik !== '') {
                foreach ($rows as $row) {
                    if ($digitsOnly($row['nik'] ?? '') === $oldNik) {
                        return $row;
                    }
                }
            }
            $oldNamaNorm = $normName($oldNama);
            if ($oldNamaNorm !== '') {
                foreach ($rows as $row) {
                    if ($normName($row['nama'] ?? '') === $oldNamaNorm) {
                        return $row;
                    }
                }
            }
            return null;
        };

        $hasNikCollision = static function (
            array $rows,
            string $idCol,
            int $selfId,
            string $newNik
        ) use ($digitsOnly): bool {
            if ($newNik === '') {
                return false;
            }
            foreach ($rows as $row) {
                if ((int) ($row[$idCol] ?? 0) !== $selfId && $digitsOnly($row['nik'] ?? '') === $newNik) {
                    return true;
                }
            }
            return false;
        };

        $this->db->transBegin();
        try {
            $usulanRow = $this->db->table('dtsen_usulan')->select('id, payload')->where('id', $usulanId)->get()->getRowArray();
            $payload   = json_decode((string) ($usulanRow['payload'] ?? '{}'), true);
            $payload   = is_array($payload) ? $payload : [];
            $payloadChanged = false;

            $usulanArtRows = $this->db->table('dtsen_usulan_art')
                ->where('dtsen_usulan_id', $usulanId)
                ->where('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            $masterArtRows = [];
            if ($idKk) {
                $masterArtRows = $this->db->table('dtsen_art')
                    ->where('id_kk', $idKk)
                    ->groupStart()
                        ->where('deleted_at', null)
                        ->orWhere('deleted_at', '0000-00-00 00:00:00')
                    ->groupEnd()
                    ->orderBy('id_art', 'ASC')
                    ->get()
                    ->getResultArray();
            }

            $kkFields     = $idKk ? array_flip($this->db->getFieldNames('dtsen_kk')) : [];
            $kkUpdateData = [];
            $changes      = [];

            foreach ($memberSyncs as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $oldNik   = $digitsOnly($item['old_nik'] ?? '');
                $oldNama  = trim((string) preg_replace('/\s+/', ' ', (string) ($item['old_nama'] ?? '')));
                $bpsNikRaw = $digitsOnly($item['bps_nik'] ?? '');
                $bpsNik   = preg_match('/^\d{16}$/', $bpsNikRaw) ? $bpsNikRaw : '';
                $bpsNama  = mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) ($item['bps_nama'] ?? ''))), 0, 150);
                $memberId = (int) ($item['member_id'] ?? 0);
                $source   = trim((string) ($item['source'] ?? ''));
                $hubungan = trim((string) ($item['hubungan'] ?? ''));

                $wantNikChange  = ($bpsNik !== '' && $bpsNik !== $oldNik);
                $wantNamaChange = ($bpsNama !== '' && $normName($bpsNama) !== $normName($oldNama));
                if (!$wantNikChange && !$wantNamaChange) {
                    continue;
                }

                $appliedNikChange  = false;
                $appliedNamaChange = false;

                // 1. Update dtsen_usulan_art + payload_member JSON
                $targetUsulanArt = $findTargetRow($usulanArtRows, 'id', $memberId, $source === 'usulan_art', $oldNik, $oldNama);
                if ($targetUsulanArt) {
                    $uArtId      = (int) $targetUsulanArt['id'];
                    $uArtUpdate  = [];
                    $pm          = json_decode((string) ($targetUsulanArt['payload_member'] ?? '{}'), true);
                    $pm          = is_array($pm) ? $pm : [];
                    $pmIdentitas = is_array($pm['identitas'] ?? null) ? $pm['identitas'] : [];

                    if ($wantNikChange && !$hasNikCollision($usulanArtRows, 'id', $uArtId, $bpsNik)) {
                        $uArtUpdate['nik']  = $bpsNik;
                        $pmIdentitas['nik'] = $bpsNik;
                        $appliedNikChange   = true;
                    }
                    if ($wantNamaChange) {
                        $uArtUpdate['nama']  = $bpsNama;
                        $pmIdentitas['nama'] = $bpsNama;
                        $appliedNamaChange   = true;
                    }

                    if (!empty($uArtUpdate)) {
                        $pm['identitas']              = $pmIdentitas;
                        $uArtUpdate['payload_member'] = json_encode($pm, JSON_UNESCAPED_UNICODE);
                        $this->db->table('dtsen_usulan_art')->where('id', $uArtId)->update($uArtUpdate);

                        foreach ($usulanArtRows as &$uRef) {
                            if ((int) ($uRef['id'] ?? 0) === $uArtId) {
                                if (isset($uArtUpdate['nik'])) {
                                    $uRef['nik'] = $uArtUpdate['nik'];
                                }
                                if (isset($uArtUpdate['nama'])) {
                                    $uRef['nama'] = $uArtUpdate['nama'];
                                }
                                $uRef['payload_member'] = $uArtUpdate['payload_member'];
                                break;
                            }
                        }
                        unset($uRef);
                    }
                }

                // 2. Update dtsen_art aktif (agar $oldArtByNik pada applyUsulanInternal tetap ketemu)
                if (!empty($masterArtRows)) {
                    $targetMasterArt = $findTargetRow($masterArtRows, 'id_art', $memberId, $source === 'master_art', $oldNik, $oldNama);
                    if ($targetMasterArt) {
                        $mArtId     = (int) $targetMasterArt['id_art'];
                        $mArtUpdate = [];

                        if ($wantNikChange && !$hasNikCollision($masterArtRows, 'id_art', $mArtId, $bpsNik)) {
                            $mArtUpdate['nik'] = $bpsNik;
                            $appliedNikChange  = true;
                        }
                        if ($wantNamaChange) {
                            $mArtUpdate['nama'] = $bpsNama;
                            $appliedNamaChange  = true;
                        }

                        if (!empty($mArtUpdate)) {
                            $this->db->table('dtsen_art')->where('id_art', $mArtId)->update($mArtUpdate);
                            foreach ($masterArtRows as &$mRef) {
                                if ((int) ($mRef['id_art'] ?? 0) === $mArtId) {
                                    if (isset($mArtUpdate['nik'])) {
                                        $mRef['nik'] = $mArtUpdate['nik'];
                                    }
                                    if (isset($mArtUpdate['nama'])) {
                                        $mRef['nama'] = $mArtUpdate['nama'];
                                    }
                                    break;
                                }
                            }
                            unset($mRef);
                        }
                    }
                }

                // 3. Update dtsen_usulan.payload (anggota + perumahan Kepala Keluarga) & dtsen_kk
                if (isset($payload['anggota']) && is_array($payload['anggota'])) {
                    foreach ($payload['anggota'] as &$pArt) {
                        if (!is_array($pArt)) {
                            continue;
                        }
                        $pNik  = $digitsOnly($pArt['nik'] ?? ($pArt['identitas']['nik'] ?? ''));
                        $pNama = $normName($pArt['nama'] ?? ($pArt['identitas']['nama'] ?? ''));
                        $matchesPayloadArt = ($oldNik !== '' && $pNik === $oldNik)
                            || ($oldNama !== '' && $pNama === $normName($oldNama));
                        if ($matchesPayloadArt) {
                            if ($appliedNikChange) {
                                $pArt['nik'] = $bpsNik;
                                if (isset($pArt['identitas']) && is_array($pArt['identitas'])) {
                                    $pArt['identitas']['nik'] = $bpsNik;
                                }
                            }
                            if ($appliedNamaChange) {
                                $pArt['nama'] = $bpsNama;
                                if (isset($pArt['identitas']) && is_array($pArt['identitas'])) {
                                    $pArt['identitas']['nama'] = $bpsNama;
                                }
                            }
                            $payloadChanged = true;
                        }
                    }
                    unset($pArt);
                }

                $perumahan   = is_array($payload['perumahan'] ?? null) ? $payload['perumahan'] : [];
                $nikKkRaw    = $digitsOnly($perumahan['nik_kepala_keluarga'] ?? '');
                $namaKkRaw   = (string) ($perumahan['kepala_keluarga'] ?? '');
                $isKepala    = (bool) preg_match('/kepala\s*keluarga/i', $hubungan)
                    || ($oldNik !== '' && $nikKkRaw === $oldNik)
                    || ($oldNama !== '' && $normName($namaKkRaw) === $normName($oldNama));

                if ($isKepala) {
                    if ($appliedNikChange) {
                        $payload['perumahan']['nik_kepala_keluarga'] = $bpsNik;
                        $kkUpdateData['nik_kepala_keluarga']         = $bpsNik;
                        $payloadChanged                              = true;
                    }
                    if ($appliedNamaChange) {
                        $payload['perumahan']['kepala_keluarga'] = $bpsNama;
                        $kkUpdateData['kepala_keluarga']         = $bpsNama;
                        $payloadChanged                          = true;
                    }
                }

                if ($appliedNikChange || $appliedNamaChange) {
                    $descParts = [];
                    if ($appliedNikChange) {
                        $descParts[] = 'NIK ' . $maskNik($oldNik) . '->' . $maskNik($bpsNik);
                    }
                    if ($appliedNamaChange) {
                        $descParts[] = 'Nama "' . ($oldNama !== '' ? $oldNama : '-') . '"->"' . $bpsNama . '"';
                    }
                    $changes[] = implode(', ', $descParts);
                }
            }

            if ($payloadChanged && $usulanRow) {
                $this->db->table('dtsen_usulan')
                    ->where('id', $usulanId)
                    ->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE)]);
            }

            if ($idKk && !empty($kkUpdateData) && !empty($kkFields)) {
                $filteredKkUpdate = array_intersect_key($kkUpdateData, $kkFields);
                if (!empty($filteredKkUpdate)) {
                    $this->db->table('dtsen_kk')->where('id_kk', $idKk)->update($filteredKkUpdate);
                }
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new \RuntimeException('Transaksi pemadanan NIK/Nama anggota gagal.');
            }
            $this->db->transCommit();

            $summary = !empty($changes)
                ? 'Auto-Padan BPS (' . count($changes) . ' anggota): ' . implode('; ', $changes)
                : '';

            return [
                'synced_count' => count($changes),
                'changes'      => $changes,
                'summary'      => $summary,
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * POST /pembaruan-keluarga/siks-complete
     * Dipanggil setelah BPS berhasil submit: padankan NIK/Nama BPS -> SINDEN, jalankan apply(), lalu sync/update Desil sesuai aturan.
     */
    public function siksComplete()
    {
        if ($guard = $this->assertSiksOperator()) {
            return $guard;
        }

        try {
            $input       = $this->getRequestDataAssoc();
            $usulanId    = (int) ($input['usulan_id'] ?? 0);
            $noteInput   = trim((string) ($input['note'] ?? ''));
            $tahunIn     = isset($input['tahun_berlaku']) && is_numeric($input['tahun_berlaku']) ? (int) $input['tahun_berlaku'] : null;
            $twIn        = isset($input['triwulan_berlaku']) && is_numeric($input['triwulan_berlaku']) ? (float) $input['triwulan_berlaku'] : null;
            $memberSyncs = (isset($input['member_syncs']) && is_array($input['member_syncs'])) ? $input['member_syncs'] : [];

            $desilSiks = null;
            if (isset($input['desil_siks']) && $input['desil_siks'] !== '' && is_numeric($input['desil_siks'])) {
                $parsedDesil = (int) $input['desil_siks'];
                if ($parsedDesil >= 1 && $parsedDesil <= 10) {
                    $desilSiks = $parsedDesil;
                }
            }

            if ($usulanId <= 0) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Parameter usulan_id wajib diisi.',
                ]);
            }

            $usulan = $this->db->table('dtsen_usulan')->where('id', $usulanId)->get()->getRowArray();
            if (!$usulan) {
                return $this->response->setStatusCode(404)->setJSON([
                    'status'  => 'error',
                    'message' => 'Data usulan tidak ditemukan.',
                ]);
            }

            $idKk = !empty($usulan['dtsen_kk_id']) ? (int) $usulan['dtsen_kk_id'] : null;
            $desilSinden = null;
            if ($idKk) {
                $seRow = $this->db->table('dtsen_se')
                    ->select('kategori_desil')
                    ->where('id_kk', $idKk)
                    ->orderBy('id_se', 'DESC')
                    ->get()
                    ->getRowArray();
                if ($seRow && isset($seRow['kategori_desil']) && is_numeric($seRow['kategori_desil'])) {
                    $tmpDesil = (int) $seRow['kategori_desil'];
                    if ($tmpDesil >= 1 && $tmpDesil <= 10) {
                        $desilSinden = $tmpDesil;
                    }
                }
            }

            // 0️⃣ Auto-Padan NIK & Nama anggota versi resmi BPS ke SINDEN sebelum applyUsulanInternal()
            $memberSyncRes = $this->syncMemberIdentitiesFromBps($usulanId, $idKk, $memberSyncs);
            if ($memberSyncRes['summary'] !== '') {
                log_message('info', "[siksComplete] Usulan #{$usulanId} {$memberSyncRes['summary']}");
            }

            // 1️⃣ Terapkan data usulan ke master SINDEN
            $applyRes = $this->applyUsulanInternal($usulanId);
            if (!$applyRes['ok']) {
                $errMsg = 'BPS terkirim tapi apply SINDEN gagal: ' . $applyRes['message'];
                $this->db->table('dtsen_usulan')->where('id', $usulanId)->update([
                    'siks_sync_status' => 'error',
                    'siks_sync_note'   => mb_substr($errMsg, 0, 2000),
                    'siks_desil_last'  => $desilSiks,
                ]);

                return $this->response->setStatusCode(500)->setJSON([
                    'status'  => 'error',
                    'message' => $errMsg,
                ]);
            }

            $idKk = (int) ($applyRes['id_kk'] ?? $idKk);

            // 2️⃣ Keputusan Desil sesuai koreksi operator:
            //    sama -> syncDesilPerKK, berbeda -> updateDesil, null -> lewati & beri catatan
            $desilAction = 'manual_check_required';
            $desilRes    = null;
            $finalNote   = $noteInput;
            if ($memberSyncRes['summary'] !== '') {
                $finalNote = $finalNote !== ''
                    ? ($finalNote . ' | ' . $memberSyncRes['summary'])
                    : $memberSyncRes['summary'];
            }

            if ($desilSiks !== null && $desilSinden !== null && $desilSiks === $desilSinden) {
                $desilAction = 'sync_desil';
                // Tetap catat snapshot periode aktif (mis. TW4 2026) ke histori walau nilai Desil sama
                $desilRes    = $this->updateDesilInternal($idKk, $desilSiks, $tahunIn, $twIn, 'siks_bridge');
            } elseif ($desilSiks !== null && ($desilSinden === null || $desilSiks !== $desilSinden)) {
                $desilAction = 'update_desil';
                $desilRes    = $this->updateDesilInternal($idKk, $desilSiks, $tahunIn, $twIn, 'siks_bridge');
            } else {
                $manualMsg = 'Desil live SIKS-NG tidak terbaca — cek manual via Update Desil.';
                $finalNote = $finalNote !== '' ? ($finalNote . ' | ' . $manualMsg) : $manualMsg;
            }

            $this->db->table('dtsen_usulan')->where('id', $usulanId)->update([
                'siks_sync_status' => 'synced',
                'siks_synced_at'   => date('Y-m-d H:i:s'),
                'siks_desil_last'  => $desilSiks,
                'siks_sync_note'   => $finalNote !== '' ? mb_substr($finalNote, 0, 2000) : null,
            ]);

            return $this->response->setJSON([
                'status'              => 'success',
                'usulan_id'           => $usulanId,
                'id_kk'               => $idKk,
                'desil_sinden'        => $desilSinden,
                'desil_siks'          => $desilSiks,
                'desil_action'        => $desilAction,
                'desil_result'        => $desilRes,
                'member_sync'         => $memberSyncRes,
                'member_sync_summary' => $memberSyncRes['summary'],
                'note'                => $finalNote,
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [siksComplete] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function syncDesilGlobal()
    {
        helper('dtsen');
        $db = \Config\Database::connect();

        try {
            $session = session();
            $roleId = (int) ($session->get('role_id') ?? 99);
            if ($roleId > 3) {
                return $this->response->setJSON([
                    'status'  => 'error',
                    'message' => 'Akses ditolak. Anda tidak memiliki izin untuk melakukan sinkronisasi global.'
                ]);
            }

            // ==============================
            // 1️⃣ COOLDOWN CHECK (1 menit)
            // ==============================
            $lastSync = $db->table('dtsen_desil_sync_log')
                ->orderBy('created_at', 'DESC')
                ->get()
                ->getRowArray();

            if ($lastSync && !empty($lastSync['created_at'])) {
                $lastTime = strtotime($lastSync['created_at']);
                $elapsed  = time() - $lastTime;
                if ($elapsed < 60) {
                    $remaining = 60 - $elapsed;
                    return $this->response->setJSON([
                        'status'            => 'cooldown',
                        'remaining_seconds' => $remaining,
                        'message'           => 'Sinkronisasi baru saja dilakukan. Tunggu ' . $remaining . ' detik lagi.'
                    ]);
                }
            }

            // ==============================
            // 2️⃣ VALIDASI TAHUN & TRIWULAN (WAJIB DARI USER)
            // ==============================
            $tahun       = (int) $this->request->getPost('tahun');
            $triwulanRaw = $this->request->getPost('triwulan');
            $triwulan    = is_numeric($triwulanRaw) ? (float) $triwulanRaw : 0;

            if ($tahun < 2020 || $tahun > 2099 || $triwulan <= 0 || $triwulan > 4.9) {
                return $this->response->setJSON([
                    'status'  => 'error',
                    'message' => 'Tahun atau Periode Triwulan tidak valid. Silakan tentukan periode rilis resmi yang benar.'
                ]);
            }

            $twDisplay = ($triwulan == (int)$triwulan) ? (int)$triwulan : $triwulan;
            $periode = [
                'tahun'    => $tahun,
                'triwulan' => $triwulan,
                'label'    => "TW{$twDisplay} {$tahun}"
            ];

            // ==============================
            // 3️⃣ TOTAL KK
            // ==============================
            $totalKK = $db->table('dtsen_kk')->where('deleted_at', null)->countAllResults();

            // ==============================
            // 4️⃣ SUBQUERY LAST HISTORY
            // ==============================
            $subQuery = "
            SELECT h1.id_kk, h1.desil
            FROM dtsen_desil_history h1
            INNER JOIN (
                SELECT id_kk, MAX(created_at) as max_date
                FROM dtsen_desil_history
                GROUP BY id_kk
            ) h2
            ON h1.id_kk = h2.id_kk
            AND h1.created_at = h2.max_date
        ";

            // ==============================
            // 5️⃣ AMBIL YANG BERUBAH
            // ==============================
            $changedData = $db->query("
            SELECT se.id_kk, se.kategori_desil
            FROM dtsen_se se
            LEFT JOIN ($subQuery) last
            ON se.id_kk = last.id_kk
            WHERE last.desil IS NULL
               OR se.kategori_desil != last.desil
        ")->getResultArray();

            $totalBerubah = count($changedData);
            $totalTidakBerubah = max(0, $totalKK - $totalBerubah);

            // ==============================
            // 6️⃣ CEK DATA EKSISTING PERIODE INI (MENCEGAH DUPLIKASI)
            // ==============================
            $existingRows = $db->table('dtsen_desil_history')
                ->select('id, id_kk')
                ->where('tahun', $periode['tahun'])
                ->where('triwulan', $periode['triwulan'])
                ->get()
                ->getResultArray();
            $existingMap = array_column($existingRows, 'id', 'id_kk');

            $userId = $session->get('id_user') ?? $session->get('id') ?? 0;
            $now    = date('Y-m-d H:i:s');

            // ==============================
            // 7️⃣ TRANSACTION INSERT / UPDATE
            // ==============================
            $db->transStart();

            foreach ($changedData as $row) {
                $idKk  = $row['id_kk'];
                $desil = (int) $row['kategori_desil'];

                if (isset($existingMap[$idKk])) {
                    $db->table('dtsen_desil_history')
                        ->where('id', $existingMap[$idKk])
                        ->update([
                            'desil'         => $desil,
                            'periode_label' => $periode['label'],
                            'source'        => 'sync',
                            'created_at'    => $now,
                            'created_by'    => $userId
                        ]);
                } else {
                    $db->table('dtsen_desil_history')->insert([
                        'id_kk'         => $idKk,
                        'desil'         => $desil,
                        'tahun'         => $periode['tahun'],
                        'triwulan'      => $periode['triwulan'],
                        'periode_label' => $periode['label'],
                        'source'        => 'sync',
                        'created_at'    => $now,
                        'created_by'    => $userId
                    ]);
                }
            }

            // Insert log aktivitas
            $db->table('dtsen_desil_sync_log')->insert([
                'total_keluarga'      => $totalKK,
                'total_berubah'       => $totalBerubah,
                'total_tidak_berubah' => $totalTidakBerubah,
                'tahun'               => $periode['tahun'],
                'triwulan'            => $periode['triwulan'],
                'created_at'          => $now,
                'created_by'          => $userId
            ]);

            $db->transComplete();

            if ($db->transStatus() === false) {
                return $this->response->setJSON([
                    'status'  => 'error',
                    'message' => 'Gagal menyimpan data sinkronisasi ke database.'
                ]);
            }

            cache()->save('desil_global_last_sync', time(), 60);

            return $this->response->setJSON([
                'status'    => 'success',
                'total'     => $totalKK,
                'changed'   => $totalBerubah,
                'unchanged' => $totalTidakBerubah,
                'periode'   => $periode['label']
            ]);
        } catch (\Throwable $e) {
            log_message('error', '❌ [syncDesilGlobal] ' . $e->getMessage());

            return $this->response->setJSON([
                'status'  => 'error',
                'message' => 'Terjadi kesalahan saat sync global: ' . $e->getMessage()
            ]);
        }
    }

    public function desilHistory($id_kk)
    {
        $db = \Config\Database::connect();

        try {
            // Query langsung menggunakan composite unique index uniq_kk_periode (id_kk, tahun, triwulan)
            $results = $db->table('dtsen_desil_history')
                ->select('id_kk, desil, tahun, triwulan, periode_label, created_at')
                ->where('id_kk', $id_kk)
                ->orderBy('tahun', 'ASC')
                ->orderBy('triwulan', 'ASC')
                ->get()
                ->getResultArray();

            if (empty($results)) {
                return $this->response->setJSON([
                    'status' => 'empty',
                    'data' => []
                ]);
            }

            // Hitung delta change
            $formatted = [];
            $previousDesil = null;

            foreach ($results as $row) {

                $currentDesil = (int) $row['desil'];

                $delta = null;
                $trend = 'stabil';

                if ($previousDesil !== null) {
                    $delta = $currentDesil - $previousDesil;

                    if ($delta < 0) {
                        $trend = 'naik';      // kesejahteraan naik
                    } elseif ($delta > 0) {
                        $trend = 'turun';     // kesejahteraan turun
                    }
                }

                $formatted[] = [
                    'periode' => $row['periode_label'],
                    'tahun'   => (int) $row['tahun'],
                    'triwulan' => (int) $row['triwulan'],
                    'desil'   => $currentDesil,
                    'delta'   => $delta,
                    'trend'   => $trend,
                    'created_at' => $row['created_at']
                ];

                $previousDesil = $currentDesil;
            }

            return $this->response->setJSON([
                'status' => 'success',
                'data'   => $formatted
            ]);
        } catch (\Throwable $e) {

            log_message('error', '❌ [desilHistory] ' . $e->getMessage());

            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'Gagal mengambil histori desil.'
            ]);
        }
    }

    // public function addHistoricalDesil()
    // {
    //     try {
    //         $session = session();
    //         $roleId = $session->get('role_id') ?? 99;

    //         // 🔒 Hanya role <= 3 yang boleh
    //         if ($roleId > 3) {
    //             return $this->response->setJSON([
    //                 'status' => 'error',
    //                 'message' => 'Anda tidak memiliki akses untuk menambahkan snapshot historis.'
    //             ]);
    //         }

    //         $post = $this->request->getPost();
    //         $userId = $session->get('id_user') ?? 0;

    //         $idKk     = $post['id_kk'] ?? null;
    //         $tahun    = (int) ($post['tahun'] ?? 0);
    //         $triwulan = (int) ($post['triwulan'] ?? 0);

    //         // 🚀 PERBAIKAN: Tangkap desil secara mentah dulu
    //         $desilRaw = $post['desil'] ?? null;

    //         // 🚀 PERBAIKAN: Validasi harus mengecek jika desil benar-benar tidak dikirim atau string kosong
    //         if (!$idKk || $desilRaw === null || $desilRaw === '' || !$tahun || !$triwulan) {
    //             return $this->response->setJSON([
    //                 'status' => 'error',
    //                 'message' => 'Data tidak lengkap.'
    //             ]);
    //         }

    //         // Pastikan desil menjadi integer (0 akan tetap 0)
    //         $desil = (int) $desilRaw;

    //         // 🔍 Cek apakah sudah ada periode ini
    //         $existing = $this->db->table('dtsen_desil_history')
    //             ->where([
    //                 'id_kk'    => $idKk,
    //                 'tahun'    => $tahun,
    //                 'triwulan' => $triwulan
    //             ])
    //             ->get()
    //             ->getRowArray();

    //         if ($existing) {
    //             return $this->response->setJSON([
    //                 'status' => 'error',
    //                 'message' => 'Snapshot periode ini sudah ada.'
    //             ]);
    //         }

    //         $label = 'TW' . $triwulan . ' ' . $tahun;

    //         $this->db->table('dtsen_desil_history')->insert([
    //             'id_kk'         => $idKk,
    //             'desil'         => $desil,
    //             'tahun'         => $tahun,
    //             'triwulan'      => $triwulan,
    //             'periode_label' => $label,
    //             'source'        => 'historical_manual',
    //             'created_by'    => $userId
    //         ]);

    //         return $this->response->setJSON([
    //             'status' => 'success',
    //             'message' => 'Snapshot historis berhasil ditambahkan.'
    //         ]);
    //     } catch (\Throwable $e) {
    //         return $this->response->setJSON([
    //             'status' => 'error',
    //             'message' => $e->getMessage()
    //         ]);
    //     }
    // }
    public function addHistoricalDesil()
    {
        try {
            $session = session();
            $roleId = $session->get('role_id') ?? 99;

            if ($roleId > 3) {
                return $this->response->setJSON([
                    'status' => 'error',
                    'message' => 'Anda tidak memiliki akses untuk menambahkan snapshot historis.'
                ]);
            }

            $post = $this->request->getPost();
            $userId = $session->get('id_user') ?? 0;

            $idKk     = $post['id_kk'] ?? null;
            $tahun    = (int) ($post['tahun'] ?? 0);

            // 🚀 PERBAIKAN FATAL: Gunakan floatval() agar angka desimal (3.1) tidak jadi bulat (3)
            $triwulan = floatval($post['triwulan'] ?? 0);
            $desilRaw = $post['desil'] ?? null;

            if (!$idKk || $desilRaw === null || $desilRaw === '' || !$tahun || !$triwulan) {
                return $this->response->setJSON([
                    'status' => 'error',
                    'message' => 'Data tidak lengkap.'
                ]);
            }

            $desil = (int) $desilRaw;

            // 🔍 Cek apakah sudah ada periode ini
            $existing = $this->db->table('dtsen_desil_history')
                ->where([
                    'id_kk'    => $idKk,
                    'tahun'    => $tahun,
                    'triwulan' => $triwulan
                ])
                ->get()
                ->getRowArray();

            if ($existing) {
                return $this->response->setJSON([
                    'status' => 'error',
                    'message' => 'Snapshot periode ini sudah ada.'
                ]);
            }

            $label = 'TW' . $triwulan . ' ' . $tahun;

            $this->db->table('dtsen_desil_history')->insert([
                'id_kk'         => $idKk,
                'desil'         => $desil,
                'tahun'         => $tahun,
                'triwulan'      => $triwulan,
                'periode_label' => $label,
                'source'        => 'historical_manual',
                'created_by'    => $userId
            ]);

            $histRows = $this->db->table('dtsen_desil_history')
                ->select('periode_label as periode, desil')
                ->where('id_kk', $idKk)
                ->orderBy('tahun', 'ASC')
                ->orderBy('triwulan', 'ASC')
                ->get()
                ->getResultArray();

            $history = array_map(static fn($r) => [
                'periode' => $r['periode'],
                'desil'   => (int) $r['desil'],
            ], $histRows);

            return $this->response->setJSON([
                'status'  => 'success',
                'message' => 'Snapshot historis berhasil ditambahkan.',
                'id_kk'   => $idKk,
                'history' => $history,
            ]);
        } catch (\Throwable $e) {
            return $this->response->setJSON([
                'status' => 'error',
                'message' => $e->getMessage()
            ]);
        }
    }
}
