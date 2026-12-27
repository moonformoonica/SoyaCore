# Peta Proyek SoyaCore

## Ringkasan

SoyaCore adalah backend Laravel untuk operasional kedai GresSOY: kasir mencatat pesanan dan pembayaran, konsumen memesan lewat SoyaScan, pelanggan mengumpulkan dan menukar LoyalSeed, lalu manager memantau kinerja dan mengunduh laporan. Sistem menyatukan katalog, transaksi, loyalty, pembatalan berkontrol, pengaturan toko, serta analitik sehingga kegiatan penjualan harian dan histori bisnis dapat dikelola dalam satu aplikasi. Pengguna internalnya adalah kasir dan manager; konsumen menggunakan endpoint publik SoyaScan. Fakta stack: Laravel 13, PHP ^8.3, Sanctum, Laravel Excel, QR Code, Blade, JavaScript, Vite, Tailwind CSS 4 (`composer.json`, `package.json`).

## Modul

| Modul | File utama (path) | Endpoint | Tabel yang disentuh |
|---|---|---|---|
| Auth/profil | `app/Http/Controllers/AuthController.php`; `app/Http/Middleware/EnsureUserHasRole.php` | `POST /api/login`, `/logout`; `GET/PATCH /api/me`; `POST /api/me/password` | `users`, `personal_access_tokens` |
| Kategori/Menu | `KategoriController.php`, `MenuController.php`, `app/Http/Resources/MenuResource.php` | `/api/kategori*`, `/api/menu*`, `/api/menu-internal` | `kategori`, `menu` |
| Transaksi kasir | `TransaksiController.php`, `TransaksiItemController.php`, `TransaksiService.php`, `DiskonEngine.php` | `/api/transaksi*`, `/items`, `/diskon`, `/bayar`, `/tandai-lunas`, `/batal` | `transaksi`, `detail_transaksi`, `customer`, `loyalty`, `pengaturan_loyalty`, `laporan_transaksi` |
| Diskon | `app/Services/DiskonEngine.php`; `TransaksiController.php` | `POST /api/transaksi/{transaksi}/diskon` | `detail_transaksi`; total dicatat di `transaksi` |
| Self-order SoyaScan | `OrderController.php`, `OrderService.php`, `StoreOrderRequest.php`, `QrMenu.php` | Publik: `GET /api/menu`, `POST /api/order`, `GET /api/order/{kodePesanan}`, `GET /api/toko` | `kategori`, `menu`, `transaksi`, `detail_transaksi`, `customer`, `loyalty`, `pengaturan_toko` |
| Loyalty: earn, redeem, kedaluwarsa, plafon | `LoyaltyService.php`, `LoyaltyController.php`, `LoyaltyRedemptionCatalog.php` | `GET /api/loyalty/{nomorWa}`; `POST/DELETE /api/transaksi/{transaksi}/redeem-poin`; pengaturan loyalty | `loyalty`, `transaksi`, `detail_transaksi`, `katalog_redeem`, `pengaturan_loyalty` |
| Pembatalan/koreksi | `PembatalanController.php`, `PembatalanService.php` | `POST/GET /api/transaksi/{transaksi}/pembatalan`; manager `GET /api/pembatalan` | `pembatalan`, `pembatalan_item`, `transaksi`, `detail_transaksi`, `loyalty`, `laporan_transaksi` |
| Laporan/Dashboard | `DashboardController.php`, `LaporanQuery.php`, `RfmQuery.php`, `SwitchQuery.php`, `SegmenTreatment.php` | `/api/dashboard/{meta,ringkasan,produk-terlaris,time-series,revenue-ukuran,platform,loyalty,rfm,switch}` | `laporan_transaksi`, `laporan_revenue_ukuran`, `laporan_rfm`, `laporan_switch` |
| Export Excel | `ExportController.php`, `app/Exports/` | `GET /api/laporan/export`, `/api/laporan/kasir/export`, `/api/laporan/transaksi/export` | tabel laporan dan transaksi sesuai export |
| Pengaturan toko/QRIS | `PengaturanTokoController.php`, `QrMenu.php` | `GET /api/toko`, `/api/pengaturan/toko`; manager `PATCH`, upload/delete QRIS, QR menu | `pengaturan_toko`, `users` |
| Manajemen user | `UserController.php` | Manager `GET/POST /api/users`, `PATCH/DELETE /api/users/{user}`, `POST /api/users/{user}/password` | `users`, `transaksi`, `pembatalan` |
| Laporan per kasir | `LaporanKasirController.php`, `LaporanKasirQuery.php`, `RekapKasirHarian.php` | Manager `GET /api/laporan/kasir` | `laporan_transaksi`, `users`, `pembatalan` |

## Endpoint API

Prefix `/api` otomatis dari konfigurasi Laravel. `auth:sanctum` berarti login wajib; grup manager juga mewajibkan `role:manager`. Endpoint publik tidak memakai token. Sumber: `routes/api.php:20-191`.

Bukti file utama modul: Auth `app/Http/Controllers/AuthController.php:14-90`, role `app/Http/Middleware/EnsureUserHasRole.php:12-28`; kategori/menu `app/Http/Controllers/KategoriController.php:14-45`, `MenuController.php:20-122`; diskon `app/Services/DiskonEngine.php:14-77`; order `app/Http/Controllers/OrderController.php:18-42`, `app/Services/OrderService.php`; loyalty `app/Services/LoyaltyService.php:26-146`; pembatalan `app/Services/PembatalanService.php`; dashboard `app/Http/Controllers/DashboardController.php:49-180`, `app/Services/LaporanQuery.php:111-505`; export `app/Http/Controllers/ExportController.php`; toko `app/Http/Controllers/PengaturanTokoController.php`; user `app/Http/Controllers/UserController.php:53-`. Rentang yang menunjuk method dipakai sebagai indeks baca; tabel endpoint tetap merujuk langsung pada deklarasi `routes/api.php`.

| Method | Path | Controller@aksi | Auth/role |
|---|---|---|---|
| POST | `/login` | `AuthController@login` | Publik |
| GET | `/menu` | `MenuController@katalog` | Publik |
| POST | `/order` | `OrderController@store` | Publik |
| GET | `/loyalty/{nomorWa}` | `LoyaltyController@show` | Publik |
| GET | `/order/{kodePesanan}` | `OrderController@status` | Publik; throttle 180/menit |
| GET | `/toko` | `PengaturanTokoController@publik` | Publik |
| POST | `/logout` | `AuthController@logout` | Sanctum |
| GET | `/me` | `AuthController@me` | Sanctum |
| PATCH | `/me` | `AuthController@updateProfil` | Sanctum |
| POST | `/me/password` | `AuthController@ubahPassword` | Sanctum |
| GET | `/kategori` | `KategoriController@index` | Sanctum, kasir/manager |
| GET | `/kategori/{kategori}` | `KategoriController@show` | Sanctum, kasir/manager |
| GET | `/menu-internal` | `MenuController@index` | Sanctum, kasir/manager |
| GET | `/menu/{menu}` | `MenuController@show` | Sanctum, kasir/manager |
| GET | `/customers/cari` | `CustomerController@cari` | Sanctum, kasir/manager |
| GET | `/transaksi` | `TransaksiController@index` | Sanctum, kasir/manager |
| POST | `/transaksi` | `TransaksiController@store` | Sanctum, kasir/manager |
| GET | `/transaksi/{transaksi}` | `TransaksiController@show` | Sanctum, kasir/manager |
| POST | `/transaksi/{transaksi}/items` | `TransaksiItemController@store` | Sanctum, kasir/manager |
| PATCH | `/transaksi/{transaksi}/items/{item}` | `TransaksiItemController@update` | Sanctum, kasir/manager |
| DELETE | `/transaksi/{transaksi}/items/{item}` | `TransaksiItemController@destroy` | Sanctum, kasir/manager |
| POST | `/transaksi/{transaksi}/diskon` | `TransaksiController@diskon` | Sanctum, kasir/manager |
| POST | `/transaksi/{transaksi}/redeem-poin` | `TransaksiController@redeemPoin` | Sanctum, kasir/manager |
| DELETE | `/transaksi/{transaksi}/redeem-poin` | `TransaksiController@batalRedeem` | Sanctum, kasir/manager |
| POST | `/transaksi/{transaksi}/bayar` | `TransaksiController@bayar` | Sanctum, kasir/manager |
| POST | `/transaksi/{transaksi}/tandai-lunas` | `TransaksiController@bayar` | Sanctum, kasir/manager |
| POST | `/transaksi/{transaksi}/batal` | `TransaksiController@batal` | Sanctum, kasir/manager |
| POST | `/transaksi/{transaksi}/pembatalan` | `PembatalanController@store` | Sanctum, kasir/manager |
| GET | `/transaksi/{transaksi}/pembatalan` | `PembatalanController@index` | Sanctum, kasir/manager |
| GET | `/pengaturan/loyalty` | `PengaturanLoyaltyController@show` | Sanctum, kasir/manager |
| GET | `/pengaturan/loyalty/katalog` | `PengaturanLoyaltyController@katalog` | Sanctum, kasir/manager |
| GET | `/pengaturan/toko` | `PengaturanTokoController@show` | Sanctum, kasir/manager |
| GET | `/dashboard/meta` | `DashboardController@meta` | Sanctum, kasir/manager |
| GET | `/dashboard/ringkasan` | `DashboardController@ringkasan` | Sanctum, kasir/manager |
| GET | `/dashboard/produk-terlaris` | `DashboardController@produkTerlaris` | Sanctum, kasir/manager |
| POST | `/kategori` | `KategoriController@store` | Sanctum, manager |
| PUT/PATCH | `/kategori/{kategori}` | `KategoriController@update` | Sanctum, manager |
| DELETE | `/kategori/{kategori}` | `KategoriController@destroy` | Sanctum, manager |
| POST | `/menu` | `MenuController@store` | Sanctum, manager |
| PUT/PATCH | `/menu/{menu}` | `MenuController@update` | Sanctum, manager |
| DELETE | `/menu/{menu}` | `MenuController@destroy` | Sanctum, manager |
| PATCH | `/pengaturan/loyalty` | `PengaturanLoyaltyController@update` | Sanctum, manager |
| PATCH | `/pengaturan/loyalty/katalog/{kode}` | `PengaturanLoyaltyController@updateKatalog` | Sanctum, manager |
| POST | `/pengaturan/loyalty/katalog` | `PengaturanLoyaltyController@storeKatalog` | Sanctum, manager |
| DELETE | `/pengaturan/loyalty/katalog/{kode}` | `PengaturanLoyaltyController@destroyKatalog` | Sanctum, manager |
| PATCH | `/pengaturan/toko` | `PengaturanTokoController@update` | Sanctum, manager |
| GET | `/dashboard/time-series` | `DashboardController@timeSeries` | Sanctum, manager |
| GET | `/dashboard/revenue-ukuran` | `DashboardController@revenueUkuran` | Sanctum, manager |
| GET | `/dashboard/platform` | `DashboardController@platform` | Sanctum, manager |
| GET | `/dashboard/loyalty` | `DashboardController@loyalty` | Sanctum, manager |
| GET | `/dashboard/rfm` | `DashboardController@rfm` | Sanctum, manager |
| GET | `/dashboard/switch` | `DashboardController@switch` | Sanctum, manager |
| GET | `/users` | `UserController@index` | Sanctum, manager |
| POST | `/users` | `UserController@store` | Sanctum, manager |
| PATCH | `/users/{user}` | `UserController@update` | Sanctum, manager |
| DELETE | `/users/{user}` | `UserController@destroy` | Sanctum, manager |
| POST | `/users/{user}/password` | `UserController@resetPassword` | Sanctum, manager |
| GET | `/laporan/kasir` | `LaporanKasirController@index` | Sanctum, manager |
| GET | `/pembatalan` | `PembatalanController@semua` | Sanctum, manager |
| GET | `/laporan/export` | `ExportController@export` | Sanctum, manager |
| GET | `/laporan/kasir/export` | `ExportController@kasir` | Sanctum, manager |
| GET | `/laporan/transaksi/export` | `ExportController@transaksi` | Sanctum, manager |
| POST | `/pengaturan/toko/qris` | `PengaturanTokoController@uploadQris` | Sanctum, manager |
| DELETE | `/pengaturan/toko/qris` | `PengaturanTokoController@hapusQris` | Sanctum, manager |
| GET | `/pengaturan/toko/qr-menu` | `PengaturanTokoController@qrMenu` | Sanctum, manager |

## ERD dari migration

Diagram merangkum tabel domain dan FK eksplisit migration; tabel framework Laravel (`cache`, `jobs`, `sessions`, `password_reset_tokens`) dan token Sanctum dicatat di luar domain. Kolom berlabel **[tambahan]** masuk lewat migration setelah tabel awal dibuat. `nomor_meja` pernah ditambahkan lalu dihapus; kolom itu tidak ada pada skema akhir.

```mermaid
erDiagram
  USERS ||--o{ TRANSAKSI : membuat
  USERS ||--o{ TRANSAKSI : menyelesaikan
  USERS ||--o{ PEMBATALAN : memproses
  USERS ||--o{ LAPORAN_TRANSAKSI : snapshot_kasir
  USERS ||--o{ PENGATURAN_LOYALTY : memperbarui
  USERS ||--o{ KATALOG_REDEEM : memperbarui
  USERS ||--o{ PENGATURAN_TOKO : memperbarui
  KATEGORI ||--o{ MENU : memiliki
  CUSTOMER ||--o| LOYALTY : saldo
  CUSTOMER ||--o{ TRANSAKSI : membeli
  TRANSAKSI ||--o{ DETAIL_TRANSAKSI : berisi
  MENU ||--o{ DETAIL_TRANSAKSI : dipilih
  TRANSAKSI ||--o{ PEMBATALAN : dikoreksi
  PEMBATALAN ||--o{ PEMBATALAN_ITEM : merinci
  DETAIL_TRANSAKSI ||--o{ PEMBATALAN_ITEM : dibatalkan

  USERS {
    bigint id PK
    string nama
    string email UK
    string role
    boolean is_active
    string no_telepon "tambahan 2026-07-27"
  }
  KATEGORI { bigint id PK; string nama }
  MENU { bigint id PK; bigint kategori_id FK; string nama; integer harga; string rasa; string ukuran; boolean is_active }
  CUSTOMER { bigint id PK; string nama; string no_wa UK }
  LOYALTY {
    bigint id PK
    bigint customer_id FK_UK
    integer poin "rename dari stempel; migration 2026-07-17"
    timestamp poin_kedaluwarsa_pada "tambahan 2026-07-31"
  }
  TRANSAKSI {
    bigint id PK
    bigint customer_id FK "nullable"
    bigint user_id FK "pembuat; nullable"
    string sumber "tambahan 2026-08-01"
    bigint dibayar_oleh FK "tambahan 2026-08-01; nullable"
    string kode_pesanan UK
    string status
    integer total
    string metode_bayar
    timestamp waktu_lunas
    integer point_earned
    timestamp loyalty_applied_at "tambahan 2026-07-17"
    string kode_redeem "tambahan 2026-07-17"
    integer poin_ditukar "tambahan 2026-07-17"
    integer rupiah_per_poin "tambahan 2026-07-27"
    integer maks_potongan "tambahan 2026-07-31"
  }
  DETAIL_TRANSAKSI {
    bigint id PK
    bigint transaksi_id FK
    bigint menu_id FK
    integer qty
    integer harga_satuan
    integer subtotal
    string sumber
    string platform
    string catatan
    integer diskon_persen
    integer diskon_nilai
    boolean is_reward
    string level_sugar "tambahan 2026-08-01"
    string level_ice "tambahan 2026-08-01"
  }
  PENGATURAN_LOYALTY { bigint id PK; integer rupiah_per_poin; bigint updated_by FK }
  KATALOG_REDEEM {
    bigint id PK
    string kode UK
    bigint updated_by FK
    integer poin
    integer maks_potongan "tambahan 2026-07-31"
    integer min_subtotal "tambahan 2026-07-31"
    boolean is_custom "tambahan 2026-08-02"
    string label "tambahan 2026-08-02"
    string tipe "tambahan 2026-08-02"
    integer persen "tambahan 2026-08-02"
    string kategori "tambahan 2026-08-02"
    string menu "tambahan 2026-08-02"
    json ukuran "tambahan 2026-08-02"
  }
  PENGATURAN_TOKO { bigint id PK; string nama_toko; string alamat; string jam_buka; string jam_tutup; bigint updated_by FK; string qris_gambar "tambahan 2026-08-01" }
  PEMBATALAN { bigint id PK; bigint transaksi_id FK; bigint user_id FK; string alasan; integer nilai_dibatalkan; integer poin_ditarik; integer poin_dikembalikan }
  PEMBATALAN_ITEM { bigint id PK; bigint pembatalan_id FK; bigint detail_transaksi_id FK; integer qty; integer nilai_dibatalkan }
  LAPORAN_TRANSAKSI {
    bigint id PK
    string kode UK
    date tanggal
    string platform
    string nama_pelanggan
    string no_wa
    string nama_produk
    string rasa
    string ukuran
    integer qty
    integer harga_satuan
    integer total
    integer poin_loyalty
    string catatan
    bigint kasir_user_id FK "tambahan 2026-08-01; nullable"
    string kasir_nama "tambahan 2026-08-01; nullable"
  }
  LAPORAN_REVENUE_UKURAN { bigint id PK; string ukuran; integer jumlah_terjual; integer total_revenue; integer jumlah_transaksi; integer rata_rata_transaksi }
  LAPORAN_RFM { bigint id PK; string nama_pelanggan; integer recency; integer frequency; integer monetary; integer r_score; integer f_score; integer m_score; integer rfm_total; string segmen; integer total_pcs_dibeli "tambahan 2026-07-22"; integer total_poin_loyalty "tambahan 2026-07-22"; decimal frequency_skor "tambahan 2026-07-22" }
  LAPORAN_SWITCH { bigint id PK; string nama_pelanggan; string rasa_favorit; string ukuran_saat_ini; integer beli_reguler; integer beli_large; integer beli_botol; integer total_transaksi; decimal qty_per_kunjungan; integer total_belanja; string rekomendasi }
```

Migration sumber utama: `database/migrations/2026_07_06_000001_create_kategori_table.php:14-17`, `2026_07_06_000002_create_menu_table.php:14-24`, `2026_07_06_000003_create_customer_table.php:14-21`, `2026_07_06_000004_create_loyalty_table.php:14-20`, `2026_07_06_000005_create_transaksi_table.php:18-30`, `2026_07_06_000006_create_detail_transaksi_table.php:18-33`; perubahan lanjutan tercantum di label diagram. Proyeksi tabel laporan tidak memiliki FK ke transaksi dan dapat memuat baris CSV historis (`database/migrations/2026_07_16_000001_create_laporan_transaksi_table.php:16-32`). Platform laporan dinormalisasi oleh `database/migrations/2026_08_03_000001_normalisasi_platform_laporan_transaksi.php:18-65`.

## Alur

```mermaid
sequenceDiagram
  actor Kasir
  participant API
  participant TransaksiService
  participant DB
  participant LoyaltyService
  participant LaporanProjector
  Kasir->>API: POST /transaksi
  API->>TransaksiService: buat transaksi pending
  TransaksiService->>DB: simpan transaksi dan customer opsional
  Kasir->>API: tambah item / diskon / redeem
  API->>DB: simpan detail dan hitung total
  Kasir->>API: POST /bayar
  API->>DB: set lunas, metode, waktu, dibayar_oleh
  API->>LoyaltyService: catat earn dan redeem yang berlaku
  API->>LaporanProjector: proyeksikan item transaksi
  LaporanProjector->>DB: upsert baris TRX-
```

```mermaid
sequenceDiagram
  actor Konsumen
  participant SoyaScan
  participant API
  participant OrderService
  participant DB
  Konsumen->>SoyaScan: pilih menu dan opsi
  SoyaScan->>API: GET /menu
  API->>DB: baca kategori dan menu aktif
  SoyaScan->>API: POST /order
  API->>OrderService: validasi harga dan susun pesanan
  OrderService->>DB: simpan customer, transaksi pending, item
  API-->>SoyaScan: kode pesanan dan ringkasan pembayaran
  loop polling status
    SoyaScan->>API: GET /order/{kodePesanan}
    API->>DB: baca status pesanan
    API-->>SoyaScan: status terkini
  end
```

```mermaid
sequenceDiagram
  actor Kasir
  participant API
  participant LoyaltyService
  participant DB
  Kasir->>API: POST /transaksi/{id}/redeem-poin
  API->>LoyaltyService: redeemPoin(transaksi, kode)
  LoyaltyService->>DB: cek saldo, masa berlaku, katalog, plafon
  LoyaltyService->>DB: catat poin ditukar dan detail reward/diskon
  LoyaltyService-->>API: transaksi dihitung ulang
  API-->>Kasir: transaksi dan saldo terbaru
```

```mermaid
sequenceDiagram
  participant TransaksiController
  participant LaporanProjector
  participant DB
  TransaksiController->>LaporanProjector: proyeksikan transaksi lunas
  LaporanProjector->>DB: hapus/ganti hanya kode TRX- untuk transaksi terkait
  LaporanProjector->>DB: tulis snapshot per item ke laporan_transaksi
  Note over LaporanProjector,DB: TR- impor CSV historis tetap utuh
  Note over LaporanProjector,DB: proyeksi ulang hanya menyentuh kode TRX-
```

## Urutan baca untuk orang baru

| # | File | Alasan |
|---|---|---|
| 1 | `README.md` | Tujuan, setup, operasi, aturan timezone dan laporan. |
| 2 | `composer.json` | Versi PHP/Laravel dan dependency backend. |
| 3 | `routes/api.php` | Peta fitur API, auth, dan batas role. |
| 4 | `bootstrap/app.php` | Middleware role dan format error API. |
| 5 | `docs/kontrak-api-v1.md` | Kontrak terkunci untuk alur publik SoyaScan. |
| 6 | `docs/kontrak-api-kasir-v1-draft.md` | Kontrak API internal kasir; tandai status draft. |
| 7 | `database/migrations/2026_07_06_000005_create_transaksi_table.php` | Kolom inti transaksi. |
| 8 | `database/migrations/2026_07_06_000006_create_detail_transaksi_table.php` | Bentuk item transaksi. |
| 9 | `app/Http/Controllers/TransaksiController.php` | Endpoint dan orkestrasi transaksi kasir. |
| 10 | `app/Services/TransaksiService.php` | Aturan domain transaksi. |
| 11 | `app/Services/LoyaltyService.php` | Earn, redeem, expiry, dan reward. |
| 12 | `app/Services/OrderService.php` | Pembentukan self-order. |
| 13 | `app/Services/LaporanProjector.php` | Sinkronisasi transaksi ke laporan. |
| 14 | `docs/kontrak-dashboard-v1.md` | Definisi dashboard dan format Excel yang berjalan. |
| 15 | `docs/pembatalan-pesanan.md` | Batas dan konsekuensi koreksi transaksi. |

## Hal belum jelas untuk konfirmasi

- `RTK.md` dirujuk oleh `AGENTS.md`, tetapi file tidak ditemukan di root. Apakah file dipindah atau rujukan sudah usang?
- Dokumen `docs/kontrak-api-kasir-v1-draft.md` masih berstatus draft. Apakah kontrak internal terbaru sudah disepakati?
- `docs/format-export-excel.md` menyebut rancangan 2 sheet yang sudah tertinggal; implementasi/kontrak dashboard menyebut 8 sheet. `docs/kontrak-dashboard-v1.md` dipakai sebagai acuan saat ini. Apakah status ini masih benar?
- `laporan_revenue_ukuran`, `laporan_rfm`, dan `laporan_switch` adalah tabel proyeksi/hasil impor terpisah. Perlu konfirmasi apakah ketiganya masih aktif sebagai sumber data selain `laporan_transaksi`.
- API kasir menyebut endpoint bayar sebagai pelunasan, tetapi aturan operasional setelah pembayaran dan prosedur pengembalian dana di luar pembatalan tidak dijelaskan sebagai workflow terpisah.
- **[ISI OLEH MONICA: kebijakan operasional yang berlaku untuk refund uang, jika ada.]** Dokumen pembatalan secara eksplisit menyatakan pembatalan bukan refund.

## Hasil test

Perintah: `php artisan test` (konfigurasi `phpunit.xml`). Hasil: **330 lulus, 22 gagal**, 2.424 assertions; durasi PHPUnit 15,15 detik (waktu proses 15,79 detik). Kegagalan lingkungan: `ZipArchive` tidak tersedia pada 17 tes yang memeriksa file XLSX; ekstensi GD tidak tersedia pada lima tes yang membuat gambar QR unggah atau QR PNG. Pesan aplikasi untuk QR PNG: `Server ini belum punya ekstensi GD, jadi QR PNG tidak bisa dibuat.` Penyebab tercatat langsung pada error runtime, bukan dugaan kode. Tidak ada perbaikan dilakukan. Bukti implementasi alur utama: `TransaksiController.php:131-186`, `LoyaltyService.php:26-45,51-146`, `OrderController.php:18`, `OrderService.php`, `LaporanProjector.php:143-189`; pemetaan API pada `routes/api.php:20-191`; pembentukan/penambahan kolom skema pada migration yang disebut dalam diagram.
