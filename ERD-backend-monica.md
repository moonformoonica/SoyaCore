# ERD SoyaCore — `backend-monica`

Sumber: seluruh 35 file migration di `database/migrations/` pada branch `backend-monica` @ `bf155f1`. Berisi **16 tabel aplikasi** dan **8 tabel infrastruktur Laravel/Sanctum** (ditambah tabel bawaan migrator Laravel `migrations` yang dibuat otomatis oleh framework, tidak didefinisikan lewat file migration).

File historis `ERD-SoyaCore-main.md` dipertahankan apa adanya sebagai baseline snapshot branch `main` (catatan: `ERD-SoyaCore-main.md:56` masih memuat penanda key gabungan non-standar tanpa koma). Diagram di bawah ini memakai sintaks Mermaid valid (`FK, UK`) dan dipecah menjadi 4 domain agar tetap terbaca ≥ 8 pt saat dicetak pada A4.

Konvensi: `uint` = `unsignedInteger`; `uint8` = `unsignedTinyInteger`; relasi tanpa FK fisik memakai garis putus-putus `..`.

## 1. Domain POS, Katalog, Pelanggan & Loyalty

```mermaid
erDiagram
    KATEGORI ||--o{ MENU : memiliki
    MENU ||--o{ DETAIL_TRANSAKSI : tercatat_di
    CUSTOMER o|--o{ TRANSAKSI : melakukan
    CUSTOMER ||--o| LOYALTY : memiliki_saldo
    TRANSAKSI ||--|{ DETAIL_TRANSAKSI : berisi
    USERS o|--o{ TRANSAKSI : "membuat (user_id)"
    USERS o|--o{ TRANSAKSI : "menyelesaikan (dibayar_oleh)"

    KATEGORI {
        bigint id PK
        string nama
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    MENU {
        bigint id PK
        bigint kategori_id FK
        string nama
        string rasa "nullable"
        uint harga
        string ukuran "nullable"
        boolean is_active "default true"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    CUSTOMER {
        bigint id PK
        string nama
        string no_wa UK
        string email "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    LOYALTY {
        bigint id PK
        bigint customer_id FK, UK
        uint poin "default 0; rename dari stempel"
        timestamp poin_kedaluwarsa_pada "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    USERS {
        bigint id PK
        string nama
        string email UK
        string no_telepon "nullable"
        timestamp email_verified_at "nullable"
        string password
        string role "kasir atau manager"
        boolean is_active "default true"
        string remember_token "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    TRANSAKSI {
        bigint id PK
        bigint customer_id FK "nullable; walk-in"
        bigint user_id FK "nullable; kasir pembuat"
        bigint dibayar_oleh FK "nullable; kasir pembayar"
        string sumber "default kasir"
        string kode_pesanan "indexed"
        uint total
        string metode_bayar "nullable; cash atau qris"
        string status "default pending"
        uint point_earned "default 0"
        uint rupiah_per_poin "nullable; snapshot"
        timestamp waktu_lunas "nullable; indexed"
        timestamp loyalty_applied_at "nullable"
        string kode_redeem "nullable; tanpa FK"
        uint poin_ditukar "nullable; default 0"
        uint maks_potongan "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    DETAIL_TRANSAKSI {
        bigint id PK
        bigint transaksi_id FK "indexed"
        bigint menu_id FK
        uint qty
        uint harga_satuan "snapshot harga"
        uint subtotal
        boolean is_reward "default false"
        string level_sugar "nullable"
        string level_ice "nullable"
        string sumber "default kasir"
        string platform "nullable"
        uint diskon_persen "default 0"
        uint diskon_nilai "default 0"
        text catatan "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
```

## 2. Domain Pembatalan & Pengaturan

```mermaid
erDiagram
    TRANSAKSI ||--o{ PEMBATALAN : dikoreksi_dengan
    USERS ||--o{ PEMBATALAN : memproses
    PEMBATALAN ||--o{ PEMBATALAN_ITEM : memuat
    DETAIL_TRANSAKSI ||--o{ PEMBATALAN_ITEM : dibatalkan
    USERS o|--o{ KATALOG_REDEEM : mengubah
    USERS o|--o{ PENGATURAN_LOYALTY : mengubah
    USERS o|--o{ PENGATURAN_TOKO : mengubah

    PEMBATALAN {
        bigint id PK
        bigint transaksi_id FK "indexed"
        bigint user_id FK "indexed"
        string alasan
        uint nilai_dibatalkan "default 0"
        uint poin_ditarik "default 0"
        uint poin_dikembalikan "default 0"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    PEMBATALAN_ITEM {
        bigint id PK
        bigint pembatalan_id FK "cascadeOnDelete"
        bigint detail_transaksi_id FK
        uint qty
        uint nilai_dibatalkan "default 0"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    KATALOG_REDEEM {
        bigint id PK
        string kode UK
        boolean is_custom "default false"
        string label "nullable"
        string tipe "nullable; diskon atau gratis_menu"
        uint8 persen "nullable"
        string kategori "nullable; bukan FK"
        string menu "nullable; bukan FK"
        json ukuran "nullable"
        uint poin
        uint maks_potongan "nullable"
        uint min_subtotal "nullable"
        boolean is_active "default true"
        bigint updated_by FK "nullable; nullOnDelete"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    PENGATURAN_LOYALTY {
        bigint id PK
        uint rupiah_per_poin "default 1000"
        bigint updated_by FK "nullable; nullOnDelete"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    PENGATURAN_TOKO {
        bigint id PK
        string nama_toko
        string no_telepon "nullable"
        text alamat "nullable"
        time jam_buka "nullable"
        time jam_tutup "nullable"
        string qris_gambar "nullable; path file"
        bigint updated_by FK "nullable; nullOnDelete"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
```

## 3. Domain Pelaporan & Snapshot CSV

```mermaid
erDiagram
    USERS o|--o{ LAPORAN_TRANSAKSI : "snapshot kasir"

    LAPORAN_TRANSAKSI {
        bigint id PK
        string kode UK
        date tanggal "indexed"
        string platform "nullable; indexed"
        string nama_pelanggan "nullable; snapshot"
        string no_wa "nullable; snapshot"
        string nama_produk
        string rasa "nullable"
        string ukuran "nullable; indexed"
        uint qty
        uint harga_satuan
        uint total
        uint poin_loyalty "default 0"
        bigint kasir_user_id FK "nullable; nullOnDelete"
        string kasir_nama "nullable; snapshot"
        text catatan "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    LAPORAN_REVENUE_UKURAN {
        bigint id PK
        string ukuran
        uint jumlah_terjual
        uint total_revenue
        uint jumlah_transaksi
        uint rata_rata_transaksi
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    LAPORAN_RFM {
        bigint id PK
        string nama_pelanggan
        int recency
        uint frequency
        uint total_pcs_dibeli "default 0"
        uint monetary
        uint total_poin_loyalty "default 0"
        decimal frequency_skor "decimal(6,1); default 0"
        uint8 r_score
        uint8 f_score
        uint8 m_score
        uint rfm_total
        string segmen "indexed"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    LAPORAN_SWITCH {
        bigint id PK
        string nama_pelanggan
        string rasa_favorit "nullable"
        string ukuran_saat_ini "nullable"
        uint beli_reguler
        uint beli_large
        uint beli_botol
        uint total_transaksi
        decimal qty_per_kunjungan "decimal(4,1)"
        uint total_belanja
        string rekomendasi "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
```

## 4. Infrastruktur Laravel & Sanctum

```mermaid
erDiagram
    USERS o|..o{ PERSONAL_ACCESS_TOKENS : token_morph
    USERS o|..o{ SESSIONS : "sesi nullable"

    PASSWORD_RESET_TOKENS {
        string email PK
        string token
        timestamp created_at "nullable"
    }
    SESSIONS {
        string id PK
        bigint user_id "nullable; index saja"
        string ip_address "string(45); nullable"
        text user_agent "nullable"
        longtext payload
        int last_activity "indexed"
    }
    PERSONAL_ACCESS_TOKENS {
        bigint id PK
        string tokenable_type
        bigint tokenable_id
        text name
        string token UK "string(64)"
        text abilities "nullable"
        timestamp last_used_at "nullable"
        timestamp expires_at "nullable; indexed"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    CACHE {
        string key PK
        mediumtext value
        int expiration "indexed"
    }
    CACHE_LOCKS {
        string key PK
        string owner
        int expiration "indexed"
    }
    JOBS {
        bigint id PK
        string queue "indexed"
        longtext payload
        uint8 attempts
        uint reserved_at "nullable"
        uint available_at
        uint created_at
    }
    JOB_BATCHES {
        string id PK
        string name
        int total_jobs
        int pending_jobs
        int failed_jobs
        longtext failed_job_ids
        mediumtext options "nullable"
        int cancelled_at "nullable"
        int created_at
        int finished_at "nullable"
    }
    FAILED_JOBS {
        bigint id PK
        string uuid UK
        text connection
        text queue
        longtext payload
        longtext exception
        timestamp failed_at "default useCurrent()"
    }
```

## Indeks & Migration Tambahan

- `2026_07_17_000001_add_loyalty_columns_to_transaksi_table.php`: menambah index pada `transaksi.kode_pesanan`.
- `2026_07_17_000002_convert_loyalty_stempel_to_poin.php`: rename `loyalty.stempel` menjadi `poin` dan drop `total_gratis` (migration awal dibuat `2026-07-07` pada commit `239789e`; konversi `stempel` -> `poin` dibuat `2026-07-17` pada commit `a24c761`).
- `2026_08_01_000006_drop_nomor_meja_from_detail_transaksi_table.php`: menghapus kolom `detail_transaksi.nomor_meja`.
- `2026_08_03_000001_normalisasi_platform_laporan_transaksi.php`: migration data untuk normalisasi nilai `laporan_transaksi.platform` (tanpa perubahan skema).
- `2026_08_04_000001_add_performance_indexes.php`: menambah 7 index performa:
  - `idx_transaksi_status_created` pada `transaksi(status, created_at)`
  - `idx_transaksi_waktu_lunas` pada `transaksi(waktu_lunas)`
  - `idx_transaksi_user` pada `transaksi(user_id)`
  - `idx_transaksi_dibayar_oleh` pada `transaksi(dibayar_oleh)`
  - `idx_detail_transaksi_id` pada `detail_transaksi(transaksi_id)`
  - `idx_pembatalan_transaksi_id` pada `pembatalan(transaksi_id)`
  - `idx_pembatalan_user_id` pada `pembatalan(user_id)`

## Catatan Relasi & Batasan

- Relasi bisnis ber-FK: `kategori` 1:N `menu`; `menu` 1:N `detail_transaksi`; `transaksi` 1:N `detail_transaksi`; `customer` 1:N `transaksi` (nullable untuk walk-in); `customer` 1:0..1 `loyalty` (`customer_id` unik).
- `users` memiliki dua FK berbeda ke `transaksi`: `user_id` (kasir pembuat) dan `dibayar_oleh` (kasir penyelesai pembayaran). Keduanya nullable.
- `pembatalan_item.pembatalan_id` memakai `cascadeOnDelete`; FK lainnya pada `pembatalan_item`, `transaksi`, `detail_transaksi`, dan `menu` tidak menyatakan `nullOnDelete`.
- `katalog_redeem.kode` dirujuk sebagai nilai string `transaksi.kode_redeem` tanpa FK. `katalog_redeem.kategori`, `menu`, dan `ukuran` berupa definisi reward, bukan FK.
- `pengaturan_loyalty` dan `pengaturan_toko` diperlakukan sebagai singleton di level aplikasi, tanpa constraint satu baris di DB.
- Dari empat tabel laporan, hanya `laporan_transaksi.kasir_user_id` yang memiliki FK (`nullOnDelete`). `laporan_revenue_ukuran`, `laporan_rfm`, dan `laporan_switch` adalah snapshot tanpa FK.
- `personal_access_tokens` bersifat polymorphic (`tokenable_type`, `tokenable_id`) tanpa FK langsung; `sessions.user_id` hanya index.
- Status, metode pembayaran, sumber, platform, dan tipe reward berupa string yang divalidasi di level aplikasi (bukan enum database).
- Tabel `migrations` (bawaan Laravel migrator) tidak termasuk dalam hitungan 16 tabel aplikasi + 8 tabel infrastruktur.
