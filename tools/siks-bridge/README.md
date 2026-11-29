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

## 6. Pemicu Langsung dari Web SINDEN (Local Bridge Agent)

Untuk menjalankan Dry-Run atau Auto-Submit langsung dari halaman `/pembaruan-keluarga/submitted` di web SINDEN (tanpa mengetik perintah berulang kali di terminal):

1. Jalankan launcher agent di komputer operator (akan membuka browser CDP jika belum aktif dan menyalakan server lokal `http://127.0.0.1:47822`):
```powershell
cd C:\laragon\www\sinden\tools\siks-bridge
.\start-agent.ps1
```
2. Saat pertama kali dijalankan, agent akan membuat file `.agent-token` (di-ignore Git) dan menampilkan token lokalnya di terminal.
3. Buka halaman `/pembaruan-keluarga/submitted` di SINDEN, klik tombol **Token Bridge** (`🔑 Token`), lalu tempel token tersebut (disimpan hanya di `localStorage` browser operator).
4. Setelah status berubah menjadi **Bridge Aktif**, operator dapat klik:
   - **Dry-Run 5 KK** / **Auto-Submit 5 KK** untuk batch antrean teratas.
   - Tombol **Dry-Run** / **Kirim SIKS** pada masing-masing baris KK.
   - **Buka Browser** untuk membuka browser profil khusus operator atau **Stop** untuk menghentikan proses runner yang sedang berjalan.

### Ritme Pengisian (Human-like vs `--fast`)
- Secara default, pengisian form berjalan dengan jeda natural antar aksi (`ACTION_DELAY_MS=850`, jitter `650..1350ms`, scroll halus, jeda mengetik karakter, dan `BETWEEN_KK_DELAY_MS=3500`) agar stabil di jaringan lambat dan terlihat wajar.
- Untuk mempercepat pengujian lokal jika diperlukan, tambahkan flag `--fast` pada CLI (`node src/runner.js --dry-run --fast --kk=...`).

