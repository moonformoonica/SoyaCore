# ERD SoyaCore — `main`

Sumber: seluruh migration dan model pada branch `main` (bukan branch checkout aktif). Nama tabel/kolom mengikuti implementasi; tipe mengikuti Laravel migration. Field bertanda `?` nullable. Tabel aplikasi umumnya punya `id`, `created_at`, `updated_at`; tabel infrastruktur punya pengecualian.

## Diagram Mermaid untuk draw.io

Di draw.io gunakan **Insert → Advanced → Mermaid**, lalu tempel isi blok diagram berikut. Relasi tanpa FK fisik ditandai `..`.

```mermaid
erDiagram
    KATEGORI ||--o{ MENU : memiliki
    MENU ||--o{ DETAIL_TRANSAKSI : tercatat_di
    CUSTOMER o|--o{ TRANSAKSI : melakukan
    CUSTOMER ||--o| LOYALTY : memiliki_saldo
    TRANSAKSI ||--|{ DETAIL_TRANSAKSI : berisi
    USERS o|--o{ TRANSAKSI : membuat
    USERS o|--o{ TRANSAKSI : menyelesaikan
    TRANSAKSI ||--o{ PEMBATALAN : dikoreksi_dengan
    USERS ||--o{ PEMBATALAN : memproses
    PEMBATALAN ||--o{ PEMBATALAN_ITEM : memuat
    DETAIL_TRANSAKSI ||--o{ PEMBATALAN_ITEM : dibatalkan
    USERS o|--o{ KATALOG_REDEEM : mengubah
    USERS o|--o{ PENGATURAN_LOYALTY : mengubah
    USERS o|--o{ PENGATURAN_TOKO : mengubah
    USERS o|--o{ LAPORAN_TRANSAKSI : snapshot_kasir
    USERS o|..o{ PERSONAL_ACCESS_TOKENS : token_morph
    USERS o|..o{ SESSIONS : sesi_nullable

    KATEGORI {
        bigint id PK
        string nama
        timestamp created_at
        timestamp updated_at
    }
    MENU {
        bigint id PK
        bigint kategori_id FK
        string nama
        string rasa "nullable; komposisi rasa"
        uint harga
        string ukuran "nullable"
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }
    CUSTOMER {
        bigint id PK
        string nama
        string no_wa UK
        string email "nullable"
        timestamp created_at
        timestamp updated_at
    }
    LOYALTY {
        bigint id PK
        bigint customer_id FK_UK
        uint poin
        timestamp poin_kedaluwarsa_pada "nullable"
        timestamp created_at
        timestamp updated_at
    }
    USERS {
        bigint id PK
        string nama
        string email UK
        string no_telepon "nullable"
        timestamp email_verified_at "nullable"
        string password
        string role "kasir atau manager"
        boolean is_active
        string remember_token "nullable"
        timestamp created_at
        timestamp updated_at
    }
    TRANSAKSI {
        bigint id PK
        bigint customer_id FK "nullable; walk-in"
        bigint user_id FK "nullable; kasir pembuat"
        bigint dibayar_oleh FK "nullable; kasir pembayar"
        string sumber "kasir atau self_order"
        string kode_pesanan
        uint total
        string metode_bayar "nullable"
        string status
        uint point_earned
        timestamp waktu_lunas "nullable"
        timestamp loyalty_applied_at "nullable"
        string kode_redeem "nullable; tanpa FK"
        uint poin_ditukar "nullable"
        uint maks_potongan "nullable"
        uint rupiah_per_poin "nullable; snapshot"
        timestamp created_at
        timestamp updated_at
    }
    DETAIL_TRANSAKSI {
        bigint id PK
        bigint transaksi_id FK
        bigint menu_id FK
        uint qty
        uint harga_satuan "snapshot harga"
        uint subtotal
        boolean is_reward
        string level_sugar "nullable"
        string level_ice "nullable"
        string sumber
        string platform "nullable"
        uint diskon_persen
        uint diskon_nilai
        text catatan "nullable"
        timestamp created_at
        timestamp updated_at
    }
    KATALOG_REDEEM {
        bigint id PK
        string kode UK
        boolean is_custom
        string label "nullable"
        string tipe "nullable"
        uint8 persen "nullable"
        string kategori "nullable; bukan FK"
        string menu "nullable; bukan FK"
        json ukuran "nullable"
        uint poin
        uint maks_potongan "nullable"
        uint min_subtotal "nullable"
        boolean is_active
        bigint updated_by FK "nullable"
        timestamp created_at
        timestamp updated_at
    }
    PENGATURAN_LOYALTY {
        bigint id PK
        uint rupiah_per_poin
        bigint updated_by FK "nullable"
        timestamp created_at
        timestamp updated_at
    }
    PENGATURAN_TOKO {
        bigint id PK
        string nama_toko
        string no_telepon "nullable"
        text alamat "nullable"
        time jam_buka "nullable"
        time jam_tutup "nullable"
        string qris_gambar "nullable; path file"
        bigint updated_by FK "nullable"
        timestamp created_at
        timestamp updated_at
    }
    PEMBATALAN {
        bigint id PK
        bigint transaksi_id FK
        bigint user_id FK
        string alasan
        uint nilai_dibatalkan
        uint poin_ditarik
        uint poin_dikembalikan
        timestamp created_at
        timestamp updated_at
    }
    PEMBATALAN_ITEM {
        bigint id PK
        bigint pembatalan_id FK
        bigint detail_transaksi_id FK
        uint qty
        uint nilai_dibatalkan
        timestamp created_at
        timestamp updated_at
    }
    LAPORAN_TRANSAKSI {
        bigint id PK
        string kode UK
        date tanggal
        string platform "nullable; nilai metode/channel"
        string nama_pelanggan "nullable; snapshot"
        string no_wa "nullable; snapshot"
        string nama_produk
        string rasa "nullable"
        string ukuran "nullable"
        uint qty
        uint harga_satuan
        uint total
        uint poin_loyalty
        bigint kasir_user_id FK "nullable"
        string kasir_nama "nullable; snapshot"
        text catatan "nullable"
        timestamp created_at
        timestamp updated_at
    }
    LAPORAN_REVENUE_UKURAN {
        bigint id PK
        string ukuran
        uint jumlah_terjual
        uint total_revenue
        uint jumlah_transaksi
        uint rata_rata_transaksi
        timestamp created_at
        timestamp updated_at
    }
    LAPORAN_RFM {
        bigint id PK
        string nama_pelanggan
        int recency
        uint frequency
        uint total_pcs_dibeli
        uint monetary
        uint total_poin_loyalty
        decimal frequency_skor
        uint8 r_score
        uint8 f_score
        uint8 m_score
        uint rfm_total
        string segmen
        timestamp created_at
        timestamp updated_at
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
        decimal qty_per_kunjungan
        uint total_belanja
        string rekomendasi "nullable"
        timestamp created_at
        timestamp updated_at
    }

    %% Infrastruktur Laravel dan Sanctum: tabel tanpa relasi bisnis.
    PASSWORD_RESET_TOKENS {
        string email PK
        string token
        timestamp created_at "nullable"
    }
    SESSIONS {
        string id PK
        bigint user_id "nullable; index saja"
        string ip_address "nullable"
        text user_agent "nullable"
        longtext payload
        int last_activity
    }
    PERSONAL_ACCESS_TOKENS {
        bigint id PK
        string tokenable_type
        bigint tokenable_id
        text name
        string token UK
        text abilities "nullable"
        timestamp last_used_at "nullable"
        timestamp expires_at "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    CACHE {
        string key PK
        mediumtext value
        int expiration
    }
    CACHE_LOCKS {
        string key PK
        string owner
        int expiration
    }
    JOBS {
        bigint id PK
        string queue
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
        timestamp failed_at
    }
```

## Isi tabel

Pada tabel aplikasi, `id` adalah primary key autoincrement dan `created_at`, `updated_at` adalah timestamp nullable kecuali disebut lain. Tabel infrastruktur dirinci terpisah. `uint` = unsigned integer; `uint8` = unsigned tiny integer.

### Operasional POS, katalog, pelanggan, loyalty

| Tabel | Kolom selain `id`, `created_at`, `updated_at` |
|---|---|
| `kategori` | `nama` string |
| `menu` | `kategori_id` FK → `kategori.id`; `nama` string; `rasa` string nullable; `harga` uint; `ukuran` string nullable; `is_active` boolean default `true` |
| `customer` | `nama` string; `no_wa` string unique; `email` string nullable |
| `loyalty` | `customer_id` FK unique → `customer.id`; `poin` uint default `0` (migrasi awal `stempel`, lalu rename); `poin_kedaluwarsa_pada` timestamp nullable |
| `users` | `nama` string; `email` string unique; `no_telepon` string nullable; `email_verified_at` timestamp nullable; `password` string; `role` string (`kasir` / `manager`); `is_active` boolean default `true`; `remember_token` nullable |
| `transaksi` | `customer_id` FK nullable → `customer.id`; `user_id` FK nullable → `users.id` (kasir pembuat); `dibayar_oleh` FK nullable → `users.id` (kasir penyelesai); `sumber` string default `kasir`; `kode_pesanan` string; `total` uint; `metode_bayar` string nullable; `status` string default `pending`; `point_earned` uint default `0`; `waktu_lunas` timestamp nullable; `loyalty_applied_at` timestamp nullable; `kode_redeem` string nullable (tidak FK); `poin_ditukar` uint nullable default `0`; `maks_potongan` uint nullable; `rupiah_per_poin` uint nullable (snapshot rate)` |
| `detail_transaksi` | `transaksi_id` FK → `transaksi.id`; `menu_id` FK → `menu.id`; `qty` uint; `harga_satuan` uint (snapshot harga); `subtotal` uint; `is_reward` boolean default `false`; `level_sugar` string nullable; `level_ice` string nullable; `sumber` string default `kasir`; `platform` string nullable; `diskon_persen` uint default `0`; `diskon_nilai` uint default `0`; `catatan` text nullable |
| `katalog_redeem` | `kode` string unique; `is_custom` boolean default `false`; `label` string nullable; `tipe` string nullable; `persen` uint8 nullable; `kategori` string nullable; `menu` string nullable; `ukuran` JSON nullable; `poin` uint; `maks_potongan` uint nullable; `min_subtotal` uint nullable; `is_active` boolean default `true`; `updated_by` FK nullable → `users.id` |
| `pengaturan_loyalty` | `rupiah_per_poin` uint default `1000`; `updated_by` FK nullable → `users.id` |
| `pengaturan_toko` | `nama_toko` string; `no_telepon` string nullable; `alamat` text nullable; `jam_buka` time nullable; `jam_tutup` time nullable; `qris_gambar` string nullable (path file); `updated_by` FK nullable → `users.id` |
| `pembatalan` | `transaksi_id` FK → `transaksi.id`; `user_id` FK → `users.id`; `alasan` string; `nilai_dibatalkan` uint default `0`; `poin_ditarik` uint default `0`; `poin_dikembalikan` uint default `0` |
| `pembatalan_item` | `pembatalan_id` FK → `pembatalan.id` (cascade delete); `detail_transaksi_id` FK → `detail_transaksi.id`; `qty` uint; `nilai_dibatalkan` uint default `0` |

### Pelaporan

| Tabel | Kolom selain `id`, `created_at`, `updated_at` |
|---|---|
| `laporan_transaksi` | `kode` string unique; `tanggal` date; `platform` string nullable; `nama_pelanggan` string nullable; `no_wa` string nullable; `nama_produk` string; `rasa` string nullable; `ukuran` string nullable; `qty` uint; `harga_satuan` uint; `total` uint; `poin_loyalty` uint default `0`; `kasir_user_id` FK nullable → `users.id` (on delete set null); `kasir_nama` string nullable (snapshot); `catatan` text nullable |
| `laporan_revenue_ukuran` | `ukuran` string; `jumlah_terjual` uint; `total_revenue` uint; `jumlah_transaksi` uint; `rata_rata_transaksi` uint |
| `laporan_rfm` | `nama_pelanggan` string; `recency` integer; `frequency` uint; `total_pcs_dibeli` uint; `monetary` uint; `total_poin_loyalty` uint; `frequency_skor` decimal(6,1); `r_score`, `f_score`, `m_score` uint8; `rfm_total` uint; `segmen` string |
| `laporan_switch` | `nama_pelanggan` string; `rasa_favorit` string nullable; `ukuran_saat_ini` string nullable; `beli_reguler`, `beli_large`, `beli_botol` uint; `total_transaksi` uint; `qty_per_kunjungan` decimal(4,1); `total_belanja` uint; `rekomendasi` string nullable |

### Infrastruktur Laravel / Sanctum

| Tabel | Kolom |
|---|---|
| `password_reset_tokens` | `email` string PK; `token` string; `created_at` timestamp nullable |
| `sessions` | `id` string PK; `user_id` bigint nullable (index, bukan FK); `ip_address` string(45) nullable; `user_agent` text nullable; `payload` longtext; `last_activity` integer |
| `personal_access_tokens` | `id`; `tokenable_type` string + `tokenable_id` bigint (polymorphic); `name` text; `token` string(64) unique; `abilities` text nullable; `last_used_at` timestamp nullable; `expires_at` timestamp nullable; `created_at`, `updated_at` nullable |
| `cache` | `key` string PK; `value` mediumtext; `expiration` integer |
| `cache_locks` | `key` string PK; `owner` string; `expiration` integer |
| `jobs` | `id`; `queue` string; `payload` longtext; `attempts` uint8; `reserved_at` uint nullable; `available_at` uint; `created_at` uint |
| `job_batches` | `id` string PK; `name` string; `total_jobs`, `pending_jobs`, `failed_jobs` integer; `failed_job_ids` longtext; `options` mediumtext nullable; `cancelled_at` integer nullable; `created_at` integer; `finished_at` integer nullable |
| `failed_jobs` | `id`; `uuid` string unique; `connection`, `queue` text; `payload`, `exception` longtext; `failed_at` timestamp |

## Catatan relasi dan batasan

- Relasi bisnis ber-FK: `kategori` 1:N `menu`; `menu` 1:N `detail_transaksi`; `transaksi` 1:N `detail_transaksi`; `customer` 1:N `transaksi` (customer boleh kosong untuk walk-in); `customer` 1:0..1 `loyalty` (unik pada `loyalty.customer_id`).
- `users` punya dua relasi berbeda ke `transaksi`: `user_id` kasir pembuat, `dibayar_oleh` kasir yang menyelesaikan pembayaran. Keduanya nullable.
- Satu `transaksi` dapat punya banyak `pembatalan`; setiap pembatalan punya banyak `pembatalan_item`, yang menunjuk item asal di `detail_transaksi`.
- `katalog_redeem.kode` disimpan sebagai `transaksi.kode_redeem` tanpa FK. `katalog_redeem.kategori`, `menu`, dan `ukuran` adalah definisi reward kustom, bukan FK katalog.
- `pengaturan_loyalty`, `pengaturan_toko` dimaksudkan singleton di level aplikasi, tetapi migration tidak menegakkan maksimum satu baris.
- Empat tabel laporan merupakan snapshot/fixture terpisah. Hanya `laporan_transaksi.kasir_user_id` punya FK; nama pelanggan, produk, kontak dan ukuran di laporan adalah nilai snapshot. Revenue ukuran, RFM, dan switch tidak punya FK.
- `personal_access_tokens` memakai relasi polymorphic `tokenable_type`/`tokenable_id`; tabel dirancang untuk model tokenable, umumnya `users`, tetapi tidak punya FK langsung.
- Tabel `sessions`, cache, queue, reset password, dan laporan fixture tidak memiliki relasi FK bisnis. `sessions.user_id` hanya index.
- `detail_transaksi.menu_id` FK tidak menyatakan `nullOnDelete`; perilaku penghapusan menu mengikuti FK database. Laporan historis dan detail memakai nilai snapshot harga/nama sesuai alur aplikasi.
- `transaksi.status` dan `metode_bayar`, `detail_transaksi.sumber`/`platform`, serta tipe/isi reward berupa string tervalidasi aplikasi, bukan enum database.
