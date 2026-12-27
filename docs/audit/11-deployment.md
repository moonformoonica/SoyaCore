## Audit: Dockerfile, compose.yaml, render.yaml, docker/
### Ringkasan
Image produksi memasang ekstensi yang dibutuhkan, Apache hanya menyajikan `public/`, dan `.dockerignore` mengecualikan `.env`. Dua risiko operasional perlu perhatian: container menjalankan migration production setiap start, dan gambar QRIS disimpan pada disk lokal aplikasi tanpa volume persisten yang dinyatakan di konfigurasi Render. Tidak ada perintah deployment/database yang dijalankan selama audit.
### Temuan
| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| 1 | `docker/entrypoint.sh:22-23`; `render.yaml:1-8` | Kebenaran/operasional | Tinggi | Setiap startup image menjalankan `php artisan migrate --force` terhadap database production yang dikonfigurasi Render. Saat perubahan migration merusak data atau beberapa instance start bersamaan, deploy dapat mengubah skema tanpa pemeriksaan manual dan menahan seluruh service pada kegagalan startup. | Perubahan skema yang tidak kompatibel dapat memutus aplikasi/akses data production sebelum rollback image menyelesaikan masalah. | Jalankan migration sebagai release/deploy step tunggal setelah backup dan pemeriksaan kompatibilitas; gunakan pola expand/contract untuk perubahan yang berisiko. Pastikan web startup tidak mengulang migration untuk setiap instance. Contoh arah perubahan: <code>- php artisan migrate --force</code><br><code>+ # jalankan sebagai release step terkontrol sebelum instance web aktif</code>. |
| 2 | `app/Http/Controllers/PengaturanTokoController.php:75-77`; `render.yaml:4-8`; `compose.yaml:38-41` | Kebenaran | Sedang | QRIS disimpan ke disk `public` lokal dan database hanya mencatat path. Compose hanya mendefinisikan volume PostgreSQL, sementara blueprint Render tidak mendefinisikan volume penyimpanan file. Jika filesystem aplikasi diganti saat deploy/restart, path di DB dapat menunjuk file yang tidak lagi ada. | Pelanggan tidak dapat melihat QRIS pada halaman pembayaran walau pengaturan DB masih berisi path. | Simpan QRIS ke object storage persisten atau pasang persistent disk untuk aplikasi; tambahkan pemeriksaan keberadaan file pada health/operasional dan uji setelah deploy/restart. |
### Yang sudah baik
- `.dockerignore:1-25` mengecualikan `.env`, dependency lokal, storage runtime, cache bootstrap, dan hasil PHPUnit; komentar di `docker/apache-soyacore.conf:1-9` mengarahkan DocumentRoot hanya ke `public/`.
- `Dockerfile:18-28` memasang GD, Zip, PostgreSQL PDO, BCMath, dan OPcache; build frontend memakai Node 22 lalu menyalin hasil Vite ke image PHP.
- Render menyetel `APP_ENV=production`, `APP_DEBUG=false`, kredensial sensitif sebagai `sync: false`, dan TLS DB `require` (`render.yaml:22-58`).
- Compose memakai volume bernama untuk data PostgreSQL lokal (`compose.yaml:38-41`) dan healthcheck database sebelum app (`compose.yaml:28-36`).
- Entrypoint membuat config/view cache sesudah environment tersedia (`docker/entrypoint.sh:13-14`); Apache mengirim log ke stdout/stderr (`docker/apache-soyacore.conf:11-12`).
### Tes yang kurang
- Belum tampak pemeriksaan deploy yang membuktikan migration satu kali sebelum trafik aktif, termasuk rollback/recovery saat migration gagal.
- Belum tampak uji persistensi QRIS melewati restart/redeploy container pada environment Render.
- Audit ini tidak menjalankan container build atau deployment; hasil hanya pemeriksaan statis konfigurasi.
### Pertanyaan untuk Monica
- Apakah startup migration otomatis memang prosedur deploy yang disetujui, dan apakah deploy selalu satu instance?
- Apakah QRIS harus tetap tersedia sesudah setiap redeploy production? Jika iya, disk/object storage mana yang menjadi sumber persistennya?
