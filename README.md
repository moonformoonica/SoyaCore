# SoyaCore

Aplikasi POS, self-order SoyaScan, program loyalty LoyalSeed, dan laporan manager untuk GresSOY.

Stack (`composer.json`): PHP `^8.3` (platform `8.3.0`), Laravel `^13.0`, Laravel Sanctum `^4.0`, PostgreSQL (production/Render/Supabase) atau SQLite (lokal dan `compose.yaml`), Vite 7, Tailwind CSS 4, `maatwebsite/excel` `^3.1`, dan `simplesoftwareio/simple-qrcode` `^4.2`.

## Dokumentasi Terkait

- [ERD-backend-monica.md](ERD-backend-monica.md) — ERD live branch `backend-monica` (4 diagram domain Mermaid valid, 16 tabel aplikasi + 8 infrastruktur). Baseline historis `main` disimpan di [ERD-SoyaCore-main.md](ERD-SoyaCore-main.md).
- [database/seeders/data/README.md](database/seeders/data/README.md) — dokumentasi skema kanonik CSV, checksum SHA-256, aturan poin minuman vs non-minuman, dan aturan anonimisasi PII.

## Inventaris Kode (`backend-monica` @ `bf155f1`)

- Migrations: **35** file (**16** tabel aplikasi + **8** tabel infrastruktur Laravel/Sanctum + tabel bawaan migrator `migrations`).
- Controllers: **16** file (`app/Http/Controllers`, termasuk `Controller.php`).
- Form Requests: **30** file (`app/Http/Requests`: 29 Form Request + `Concerns/MemfilterRentangTanggal.php`).
- Resources: **5** file (`app/Http/Resources`).
- Middleware: **1** file (`EnsureUserHasRole.php`).
- Models: **17** file (`app/Models`: 16 model + `Concerns/InvalidatesDashboardCache.php`).
- Services: **14** file (`app/Services`).
- Support: **13** file (`app/Support`, termasuk `DashboardCache.php`).
- Console Commands: **4** file (`app/Console/Commands`, termasuk `ImportAkunSqlite.php` / `users:import-sqlite`).
- Seeders: **2** file (`DatabaseSeeder.php`, `LaporanSeeder.php`).
- Exports: **12** file (`app/Exports`: 3 exporter, 8 sheet, 1 concern `GayaTabelSoyaCore.php`).
- Route API (`php artisan route:list --path=api`): **65** endpoint (`GET|HEAD`: 32, `POST`: 18, `DELETE`: 7, `PATCH`: 6, `PUT|PATCH`: 2).
- Pengujian (`tests/`): **27** file PHP (`Feature`: 22, `Unit`: 4, `TestCase.php`: 1), **359** metode uji terdeklarasi (`test_*` / `#[Test]`).

Riwayat migrasi loyalty terverifikasi: tabel `loyalty` awal (`stempel`) ditambahkan pada **7 Juli 2026** (`239789e`), lalu dikonversi ke model `poin` pada **17 Juli 2026** (`a24c761`).

## Halaman web

| Path | Kegunaan |
| --- | --- |
| `/login` | Login kasir dan manager (`/` diarahkan ke sini) |
| `/dashboard` | Ringkasan dan grafik penjualan |
| `/pesanan` | Layar pesanan kasir |
| `/transaksi` | Riwayat transaksi |
| `/menu` | Kelola menu dan kategori |
| `/loyalty` | Pengaturan poin dan katalog redeem |
| `/laporan` | Laporan penjualan dan export Excel |
| `/laporan-kasir` | Laporan performa dan pembatalan per kasir |
| `/pengaturan` | Profil toko, QRIS, dan akun user |
| `/scan` | Self-order pelanggan (SoyaScan) |

## Setup lokal

```bash
composer install
# Buat file .env sesuai kebutuhan lokal (.env.example tidak lagi di-track sejak commit 54a4867)
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
```

Untuk pengembangan lokal, gunakan `DB_CONNECTION=sqlite` dengan `SESSION_DRIVER=file`, `CACHE_STORE=file`, dan `QUEUE_CONNECTION=sync` agar tidak menambah round-trip database di tiap request.

`php artisan storage:link` wajib dijalankan sekali per environment. Gambar QRIS merchant disimpan di `storage/app/public/qris` dan diakses lewat `public/storage`. Tanpa symlink itu, `qris_url` mengembalikan 404.

## Menjalankan dengan Docker (lokal)

Pastikan `.env` sudah memiliki `APP_KEY`. `compose.yaml` saat ini memakai **SQLite** dengan bind mount `./database/database.sqlite:/var/www/html/database/database.sqlite` (bukan container PostgreSQL terpisah), `SESSION_DRIVER=file`, `CACHE_STORE=file`, dan `QUEUE_CONNECTION=sync`.

Catatan Docker saat ini:
- `.dockerignore` **belum** mengecualikan `public/hot`, jadi hapus file tersebut sebelum build bila sebelumnya pernah menjalankan `npm run dev`.
- `Dockerfile` **belum** menjalankan `php artisan storage:link`.

```powershell
Remove-Item -Force public/hot -ErrorAction SilentlyContinue
docker compose up -d --build
```

Aplikasi berjalan di `http://localhost:8080`. Karena kode disalin ke image tanpa volume mount dan `opcache.validate_timestamps=0`, perubahan kode selalu membutuhkan `docker compose up -d --build`. `docker compose exec app php artisan db:seed` diperlukan untuk mengisi data awal (seeder tidak dijalankan otomatis saat boot).

## Deployment Production (Render + Supabase)

Konfigurasi ada di `render.yaml`, `Dockerfile`, dan `docker/entrypoint.sh`:
- Render service `soyacore-api`: runtime `docker`, plan `free`, region **`singapore`** (terdekat ke Supabase `ap-south-1`), `healthCheckPath: /up`.
- Database: `DB_CONNECTION=pgsql`, **`DB_PORT=6543`** (Supabase transaction pooler), `DB_SSLMODE=require`. Kredensial (`APP_KEY`, `APP_URL`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) memakai `sync: false` dan diisi manual di dashboard Render.
- `Dockerfile` membangun aset Vite (`node:22-alpine`) dan memasang ekstensi PHP `gd`, `zip`, `pdo_pgsql`, `pdo_sqlite`, `bcmath`, dan `opcache`.
- Saat startup, `docker/entrypoint.sh` mengarahkan Apache ke `$PORT`, menjalankan `config:cache`, `view:cache`, dan **`migrate --force`**. `route:cache` sengaja dilewati karena `routes/web.php` masih menggunakan Closure. Seeder tidak dijalankan otomatis.
- Pastikan `storage:link` / penyimpanan persisten untuk QRIS ditangani bila menggunakan container ephemeral.

## Preview lewat ngrok

Jalankan `npm run build` sebelum membuka tunnel dan matikan `npm run dev`.

```bash
npm run build
php artisan preview:url abcd.ngrok-free.dev
php artisan preview:url --pulihkan
```

## Command perawatan

### `php artisan laporan:proyeksi-ulang`

Membangun ulang proyeksi seluruh transaksi POS (`lunas` dan `batal_sebagian`) ke tabel `laporan_transaksi`. Hanya baris berawalan `TRX-` yang ditulis ulang; baris impor CSV historis (`TR-`) tidak berubah.

### `php artisan laporan:import`

Impor ulang 4 file CSV dari `database/seeders/data` ke tabel `laporan_*` (`--dir=<path>` untuk folder lain). **Batasan:** importer tidak membuat atau memperbarui baris `customer` maupun `loyalty`, dan masih menjalankan `truncate()` di luar `DB::transaction()`. Lihat [database/seeders/data/README.md](database/seeders/data/README.md).

### `php artisan users:import-sqlite`

Menyalin akun dari SQLite lokal ke PostgreSQL aktif (`App\Console\Commands\ImportAkunSqlite`). Hanya berjalan pada driver `pgsql` dan default bersifat **dry-run** (tambahkan `--apply` untuk menulis perubahan).

## Ringkasan API

Publik (tanpa token Sanctum):
- `POST /api/login`: dibatasi `throttle:login` (5 percobaan/menit per email+IP dan 20/menit per IP; respons `429`, `terlalu_banyak_percobaan`).
- `GET /api/menu`: katalog SoyaScan (kontrak v1).
- `POST /api/order`: buat pesanan self-order (kontrak v1).
- `GET /api/loyalty/{nomorWa}`: cek poin pelanggan (kontrak v1).
- `GET /api/order/{kodePesanan}`: status pesanan SoyaScan (`throttle:180,1`).
- `GET /api/toko`: info toko dan URL QRIS aktif.

Terautentikasi (`auth:sanctum`):
- Akun sendiri: `POST /api/logout`, `GET /api/me`, `PATCH /api/me`, `POST /api/me/password`.
- Kasir dan manager: `GET /api/kategori`, `GET /api/menu-internal`, `GET /api/menu/{menu}`, `GET /api/customers/cari`, alur `/api/transaksi` (item, diskon, redeem dan batal redeem poin, bayar / `tandai-lunas`, batal, pembatalan), pengaturan loyalty/toko (read), dan dashboard ringkas (`meta`, `ringkasan`, `produk-terlaris`).
- Manager (`role:manager`): CRUD kategori dan menu, manajemen user `/api/users` dan reset password, ubah pengaturan loyalty/katalog redeem dan toko/QRIS/QR menu, analitik dashboard lanjutan, `GET /api/laporan/kasir`, `GET /api/pembatalan`, dan export Excel (`laporan/export`, `laporan/kasir/export`, `laporan/transaksi/export`).

## Konfigurasi dan catatan teknis

| Env | Default | Keterangan |
| --- | --- | --- |
| `APP_URL` | `http://127.0.0.1:8000` | Harus sama dengan host dan port aktif agar `Storage::url()` membangun URL QRIS dengan benar. |
| `SOYASCAN_URL` | ikut `APP_URL` | URL lengkap sampai `/scan` yang di-encode ke QR menu meja. |

- Zona waktu: `config('app.timezone')` dibiarkan `UTC`. Filter tanggal, laporan, dan seri harian `kode_pesanan` dikonversi ke WIB lewat `App\Support\WaktuToko`.
- Cache: `config/cache.php` memakai `serializable_classes => false`. Simpan array biasa saat memanggil `Cache::remember()`.
- Transaksi dan lock: operasi bayar, diskon, redeem, batal redeem, earn poin, dan pembatalan memakai `DB::transaction()` dengan `lockForUpdate()` (urutan seragam: `Transaksi` lalu `Loyalty`). Penonaktifan/penurunan role/penghapusan manager aktif terakhir diserialisasi dengan `pg_advisory_xact_lock` di PostgreSQL.
- `docs/` di-ignore di `.gitignore` untuk catatan lokal (untracked sejak `228894e` dan `09d2410`).

## Temuan Audit yang Masih Terbuka

Berdasarkan rekonsiliasi kode pada `bf155f1` terhadap catatan audit sebelumnya (belum diubah pada revisi dokumentasi ini):
1. **Stored XSS pada frontend (`resources/js/`)**: sejumlah sink `innerHTML` merender data API tanpa sanitasi/escaping konsisten.
2. **Startup migration otomatis**: `docker/entrypoint.sh` menjalankan `php artisan migrate --force` setiap container mulai.
3. **`LaporanImporter` non-atomik & cast numerik langsung**: `truncate()` berjalan di luar `DB::transaction()` dan nilai numerik langsung di-cast `(int)`/`(float)`.
4. **`PengaturanTokoController::hapusQris()`**: menghapus file QRIS sebelum `save()` mengosongkan `qris_gambar` di database.
5. **Agregasi RFM/Switch berbasis nama**: data historis CSV memiliki `No WhatsApp` 0/882 terisi, sehingga nama identik berpotensi tergabung.

## Catatan Cakupan & Atribusi

- Perubahan `resources/` oleh kontributor backend pada `4956929`, `f0eaa6b`, `723d2db`, `164bc31`, `40f25e2`, dan `8b28420` **tetap live** di `HEAD` (`bf155f1`). Commit revert `68b643a` hanya membatalkan perubahan frontend pada `8ec4ad7` (2 file).
- Commit setelah `2026-08-06` (Agustus, November, dan Desember 2026) merupakan pemeliharaan dan pengembangan **pasca-KP**.

## Test dan lint

```bash
php artisan test
./vendor/bin/pint --test
```

Catatan verifikasi lingkungan audit: suite PHPUnit **359 metode uji** berstatus **`NOT RUN`** dalam sandbox audit ini karena error bootstrap PHPUnit (`Cannot open bootstrap script ".../vendor/autoload.php"`). Jalankan perintah di atas secara manual di luar sandbox sebelum merilis perubahan kode.
