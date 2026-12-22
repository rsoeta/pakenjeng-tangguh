<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTandaTerimaHonor extends Migration
{
    public function up()
    {
        // 1. Tabel Periode / Kegiatan Honor (Header SPJ FORM 900 KEU & Pejabat Pengesahan)
        $this->db->query("
            CREATE TABLE IF NOT EXISTS `dtsen_honor_periode` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `kode_desa` VARCHAR(20) NOT NULL DEFAULT '',
                `nama_periode` VARCHAR(150) NOT NULL,
                `judul_form` VARCHAR(255) NOT NULL DEFAULT 'FORM PENYALURAN OPERASIONAL BAGI PETUGAS PENTRI DESA PASIRLANGU',
                `tahun_anggaran` SMALLINT NOT NULL DEFAULT 2026,
                `bidang` VARCHAR(255) DEFAULT '1. BIDANG PENYELENGGARAAN PEMERINTAHAN DESA',
                `sub_bidang` VARCHAR(255) DEFAULT '1.4. Penyelenggaraan Tata Praja Pemerintahan, Perencanaan, Keuangan dan Pelaporan',
                `kegiatan` VARCHAR(255) DEFAULT '1.4.08. Pengembangan Sistem Informasi Desa',
                `waktu_pelaksanaan` VARCHAR(100) DEFAULT '12 Bulan',
                `output_keluaran` VARCHAR(255) DEFAULT 'Implementasi peningkatan pelayanan berbasis digital',
                `tempat_tanggal_cetak` VARCHAR(120) DEFAULT '',
                `ttd_kades_jabatan` VARCHAR(100) DEFAULT 'Kepala Desa/PKPKD',
                `ttd_kades_nama` VARCHAR(100) DEFAULT 'Tata Rustandi',
                `ttd_ppkd_jabatan` VARCHAR(100) DEFAULT 'PPKD-Pasirlangu',
                `ttd_ppkd_nama` VARCHAR(100) DEFAULT 'Ajat Sudrajat',
                `ttd_kaur_jabatan` VARCHAR(100) DEFAULT 'Kaur Keuangan',
                `ttd_kaur_nama` VARCHAR(100) DEFAULT 'Rian Sutarsa',
                `ttd_pelaksana_jabatan` VARCHAR(100) DEFAULT 'Kasi Kesejahteraan',
                `ttd_pelaksana_nama` VARCHAR(100) DEFAULT 'Yudi Wahyudi',
                `status` ENUM('draft','dibuka','ditutup') NOT NULL DEFAULT 'dibuka',
                `created_by` INT NULL,
                `created_at` DATETIME NULL,
                `updated_at` DATETIME NULL,
                INDEX `idx_honor_periode_desa` (`kode_desa`, `tahun_anggaran`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 2. Tabel Komponen Honor per Periode
        $this->db->query("
            CREATE TABLE IF NOT EXISTS `dtsen_honor_komponen` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `periode_id` INT NOT NULL,
                `nama_komponen` VARCHAR(200) NOT NULL,
                `urutan` INT NOT NULL DEFAULT 1,
                `created_at` DATETIME NULL,
                INDEX `idx_honor_komp_periode` (`periode_id`, `urutan`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 3. Tabel Penerima Honor Berhak, Metode/Rekening, TTD & Bukti Distribusi
        $this->db->query("
            CREATE TABLE IF NOT EXISTS `dtsen_honor_penerima` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `periode_id` INT NOT NULL,
                `user_id` INT NULL,
                `no_urut` INT NOT NULL DEFAULT 1,
                `nama_petugas` VARCHAR(150) NOT NULL,
                `jabatan` VARCHAR(100) NOT NULL DEFAULT 'Pentri Wilayah',
                `email` VARCHAR(150) NULL,
                `nik` VARCHAR(30) NULL,
                `is_berhak` TINYINT(1) NOT NULL DEFAULT 1,
                `status_ttd` TINYINT(1) NOT NULL DEFAULT 0,
                `metode_pembayaran` VARCHAR(50) NULL,
                `nama_bank` VARCHAR(100) NULL,
                `no_rekening` VARCHAR(100) NULL,
                `atas_nama` VARCHAR(150) NULL,
                `ttd_file` VARCHAR(255) NULL,
                `waktu_submit` DATETIME NULL,
                `status_distribusi` TINYINT(1) NOT NULL DEFAULT 0,
                `bukti_distribusi` VARCHAR(255) NULL,
                `catatan_distribusi` TEXT NULL,
                `waktu_distribusi` DATETIME NULL,
                `didistribusikan_oleh` INT NULL,
                `created_at` DATETIME NULL,
                `updated_at` DATETIME NULL,
                INDEX `idx_honor_pen_periode` (`periode_id`, `no_urut`),
                INDEX `idx_honor_pen_user` (`user_id`),
                UNIQUE KEY `uniq_honor_periode_user` (`periode_id`, `user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 4. Tabel Rincian Nominal 12 Bulan per Komponen per Penerima
        $this->db->query("
            CREATE TABLE IF NOT EXISTS `dtsen_honor_nominal` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `periode_id` INT NOT NULL,
                `komponen_id` INT NOT NULL,
                `penerima_id` INT NOT NULL,
                `jan` BIGINT NOT NULL DEFAULT 0,
                `feb` BIGINT NOT NULL DEFAULT 0,
                `mar` BIGINT NOT NULL DEFAULT 0,
                `apr` BIGINT NOT NULL DEFAULT 0,
                `mei` BIGINT NOT NULL DEFAULT 0,
                `jun` BIGINT NOT NULL DEFAULT 0,
                `jul` BIGINT NOT NULL DEFAULT 0,
                `ags` BIGINT NOT NULL DEFAULT 0,
                `sep` BIGINT NOT NULL DEFAULT 0,
                `okt` BIGINT NOT NULL DEFAULT 0,
                `nov` BIGINT NOT NULL DEFAULT 0,
                `des` BIGINT NOT NULL DEFAULT 0,
                `jumlah` BIGINT NOT NULL DEFAULT 0,
                UNIQUE KEY `uniq_honor_komp_penerima` (`komponen_id`, `penerima_id`),
                INDEX `idx_honor_nom_periode` (`periode_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 5. Daftarkan menu mandiri di tb_menu (idempotent)
        $exists = $this->db->table('tb_menu')
            ->where('tm_url', 'tanda-terima-honor')
            ->countAllResults();

        if ($exists === 0) {
            $this->db->table('tb_menu')->insert([
                'tm_nama'         => 'Honorarium',
                'tm_class'        => null,
                'tm_url'          => 'tanda-terima-honor',
                'tm_icon'         => 'fas fa-file-signature',
                'tm_parent_id'    => 0,
                'tm_status'       => 1,
                'tm_grup_akses'   => 4,
                'tm_urutan'       => 98,
                'tm_is_dashboard' => 0,
            ]);
        }

        // 6. Pastikan folder upload tanda tangan & bukti penyaluran tersedia & writable
        $basePublic = defined('FCPATH') ? FCPATH : (ROOTPATH . 'public' . DIRECTORY_SEPARATOR);
        $dirs = [
            rtrim($basePublic, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'honor' . DIRECTORY_SEPARATOR . 'ttd',
            rtrim($basePublic, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'honor' . DIRECTORY_SEPARATOR . 'bukti',
        ];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (is_dir($dir) && !is_writable($dir)) {
                @chmod($dir, 0755);
            }
            $indexFile = $dir . DIRECTORY_SEPARATOR . 'index.html';
            if (is_dir($dir) && !is_file($indexFile)) {
                @file_put_contents($indexFile, '');
            }
        }
    }

    public function down()
    {
        $this->db->table('tb_menu')
            ->where('tm_url', 'tanda-terima-honor')
            ->delete();

        $this->forge->dropTable('dtsen_honor_nominal', true);
        $this->forge->dropTable('dtsen_honor_penerima', true);
        $this->forge->dropTable('dtsen_honor_komponen', true);
        $this->forge->dropTable('dtsen_honor_periode', true);
    }
}
