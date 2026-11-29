# Jembatan Otomasi Lokal SINDEN ↔ SIKS-NG (`dtsen-form.bps.go.id`)

Alat bantu lokal berbasis **Node.js + `playwright-core` (CDP)** untuk mengisi form pemutakhiran keluarga di `siks.kemensos.go.id` / `dtsen-form.bps.go.id` dari antrean `Submitted` SINDEN, lalu menerapkan data dan menyinkronkan/memperbarui Desil kembali ke SINDEN.

> [!IMPORTANT]
> **100% Lokal & Zero-PII ke Cloud AI**: seluruh profil browser, log CSV, tangkapan layar, dan foto sementara berada di mesin lokal operator serta dikecualikan dari Git melalui `.gitignore`.

## 1. Persiapan Sekali Jalan

```powershell
cd c:\laragon\www\sinden\tools\siks-bridge
npm install
copy .env.example .env
```

Opsional (untuk inspeksi DOM interaktif jika tampilan Kemensos/BPS berubah):
```powershell
npm run install-agent-browser
```

## 2. Jalankan Browser Khusus Operator & Login Manual

```powershell
.\start-browser.ps1
```
Default membuka **Microsoft Edge** dengan profil lokal `profiles\operator` dan CDP di port `9222`.
Anda juga dapat memilih Chrome atau URL lokal SINDEN:
```powershell
.\start-browser.ps1 -Browser chrome -SindenUrl http://localhost:8080
```
Login manual sekali di tab **SINDEN** (akun operator `role_id <= 3`) dan tab **SIKS-NG** (SSO/CAPTCHA).

## 3. Uji Coba Aman (`--dry-run`)

Wajib dijalankan untuk 1 KK contoh terlebih dahulu:
```powershell
node src/runner.js --dry-run --kk=320505xxxxxxxxxx
```
Pada mode `--dry-run`:
- Bot mengisi Step 1 s.d. Step 4 (termasuk unggah ulang 3 foto & wizard anggota) sampai halaman `/ringkasan`.
- Bot **BERHENTI sebelum tombol `Kirim Data` / `Kirim`**, menyimpan screenshot di `screenshots/`, serta **tidak** mengubah status di SINDEN.

## 4. Jalankan Batch Penuh

```powershell
node src/runner.js --limit=5
```
Atau dengan URL SINDEN lokal:
```powershell
node src/runner.js --limit=5 --sinden-url=http://localhost:8080
```

Setelah BPS menampilkan `"Data berhasil disubmit"`, runner otomatis memanggil `POST /pembaruan-keluarga/siks-complete`:
1. Menjalankan `apply()` (`Terapkan Data`) sehingga status usulan menjadi `diverifikasi`.
2. Jika `desil_siks == desil_sinden` -> menjalankan `syncDesilPerKK`.
3. Jika `desil_siks != desil_sinden` -> memperbarui Desil (`dtsen_se` + `dtsen_desil_history`) mengikuti Desil live SIKS-NG.
4. Jika `desil_siks` tidak terbaca -> memberi catatan agar operator memeriksa manual via `#btnUpdateDesil`.

## 5. Debug Tampilan Berubah (`agent-browser`)

Jika Kemensos/BPS mengubah layout/teks pertanyaan:
```powershell
agent-browser --cdp 9222 snapshot -i
```
