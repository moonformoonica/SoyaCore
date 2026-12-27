# SoyaCore

Aplikasi POS, self-order SoyaScan, program loyalty LoyalSeed, dan laporan manager untuk GresSOY.

Stack: PHP 8.3, Laravel 13, Laravel Sanctum 4, PostgreSQL 16 (Docker dan production) atau SQLite (lokal), Vite 7, Tailwind CSS 4, `maatwebsite/excel`, dan `simplesoftwareio/simple-qrcode`.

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
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
```

Untuk pengembangan lokal, biarkan `DB_CONNECTION=sqlite` sesuai `.env.example`. `SESSION_DRIVER=file`, `CACHE_STORE=file`, dan `QUEUE_CONNECTION=sync` dipakai agar tidak menambah round-trip database di tiap request.

`php artisan storage:link` wajib dijalankan sekali per environment. Gambar QRIS merchant disimpan di `storage/app/public/qris` dan diakses lewat `public/storage`. Tanpa symlink itu, `qris_url` mengembalikan 404.

## Menjalankan dengan Docker

Pastikan `.env` sudah memiliki `APP_KEY`. Docker memakai PostgreSQL 16 lokal di jaringan internal. Bila `DB_PASSWORD` tidak diisi di `.env`, `compose.yaml` memakai `soyacore-local` (hanya untuk lokal, ganti di production).

`.dockerignore` belum mengecualikan `public/hot`, jadi hapus file tersebut sebelum build bila sebelumnya pernah menjalankan `npm run dev`.

```powershell
Remove-Item -Force public/hot -ErrorAction SilentlyContinue
docker compose up -d --build
```

Laravel berjalan di `http://localhost:8080` dan PostgreSQL di container `db` dengan volume `soyacore-db`. Saat container `app` mulai, `docker/entrypoint.sh` otomatis menjalankan `config:cache`, `view:cache`, dan `migrate --force`.

Karena kode disalin ke image tanpa volume mount dan `opcache.validate_timestamps=0`, perubahan kode selalu butuh `docker compose up -d --build`. `docker compose restart` tetap menjalankan kode lama.

Seeder tidak dijalankan otomatis:

```bash
docker compose exec app php artisan db:seed
```

Perintah cek dan perawatan Docker:

```bash
docker compose ps
docker compose exec app php artisan migrate:status
docker compose exec app php artisan cache:clear
docker compose down
```

`docker compose down` menghentikan container tanpa menghapus volume `soyacore-db`.

## Preview lewat ngrok

Jalankan `npm run build` sebelum membuka tunnel dan matikan `npm run dev`. Bila `public/hot` ada saat diakses lewat HTTPS ngrok, browser akan gagal memuat aset Vite lokal dan form login bisa mengirim request mentah ke `/api/login`.

```bash
npm run build
php artisan preview:url abcd.ngrok-free.dev
```

Perintah `preview:url` menyetel `APP_URL` dan `SOYASCAN_URL` di `.env`, menjalankan `config:clear`, dan menghapus `public/hot` bila ada. Setelah selesai, kembalikan ke lokal agar QR menu meja tidak mencetak alamat tunnel yang sudah mati:

```bash
php artisan preview:url --pulihkan
```

## Command perawatan

### `php artisan laporan:proyeksi-ulang`

Membangun ulang proyeksi seluruh transaksi POS (`lunas` dan `batal_sebagian`) ke tabel `laporan_transaksi` yang dipakai dashboard dan export Excel. Perintah ini aman dijalankan ulang. Baris yang ditulis ulang hanya yang berawalan `TRX-`, sehingga data impor CSV historis (`TR-`) tidak ikut berubah.

### `php artisan laporan:import`

Impor ulang file CSV laporan dari `database/seeders/data` ke tabel `laporan_*`. Gunakan `--dir=<path>` untuk folder CSV lain.

## Ringkasan API

Publik (tanpa token Sanctum):
- `POST /api/login`: dibatasi 5 percobaan per menit per email+IP dan 20 per menit per IP (`429`, `terlalu_banyak_percobaan`).
- `GET /api/menu`: katalog SoyaScan (kontrak v1, bentuk respons dikunci).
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
| `APP_URL` | `http://127.0.0.1:8000` | Harus sama dengan host dan port aktif agar `Storage::url()` membangun URL QRIS ke alamat yang benar. |
| `SOYASCAN_URL` | ikut `APP_URL` | URL lengkap sampai `/scan` yang di-encode ke QR menu meja. Pastikan benar sebelum QR dicetak. |

- Zona waktu: `config('app.timezone')` dibiarkan `UTC`. Filter tanggal, laporan, dan seri harian `kode_pesanan` dikonversi ke WIB lewat `App\Support\WaktuToko`. Hindari `whereDate()` langsung pada kolom datetime.
- Cache: `config/cache.php` memakai `serializable_classes => false`. Simpan array biasa (misalnya `->all()`) saat memanggil `Cache::remember()`, jangan menyimpan instance `Collection`.
- Transaksi dan lock: operasi bayar, diskon, redeem, batal redeem, earn poin, dan pembatalan berjalan di dalam `DB::transaction()` dengan `lockForUpdate()`. Urutan lock diseragamkan (`Transaksi` lebih dulu, lalu `Loyalty`) agar tidak terjadi deadlock. Penonaktifan/penurunan role/penghapusan manager aktif terakhir diserialisasi dengan `pg_advisory_xact_lock` di PostgreSQL.
- `docs/` di-ignore di `.gitignore` untuk catatan lokal.

## Test dan lint

```bash
php artisan test
./vendor/bin/pint
```

Untuk menjalankan subset fitur inti yang sering disentuh saat ubah transaksi, auth, atau loyalty:

```bash
php artisan test --filter="AuthTest|AkunKasirTest|LoyaltyRedeemTest|BatalRedeemTest|TransaksiDiskonTest|PembatalanTest"
```
