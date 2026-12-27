# Belajar migrations dan seeders

Migration adalah perubahan skema berurutan: `up()` menerapkan dan `down()` membalikkan. Kolom baru yang datang di migration lanjutan perlu dibedakan dari definisi awal. Detail aktual ada pada tiap file; jalankan migrasi hanya pada database lokal/test.

### Migration fondasi
`0001_01_01_000000_create_users_table.php` membentuk akun Laravel; `0001_01_01_000001_create_cache_table.php` dan `...000002_create_jobs_table.php` membuat cache/queue. `2026_07_06_000001_create_kategori_table.php` membuat kategori; `...000002_create_menu_table.php` membuat menu dan FK kategori; `...000003_create_customer_table.php` menyimpan nama/nomor WA unik; `...000004_create_loyalty_table.php` saldo customer; `...000005_create_transaksi_table.php` header (kode/status/total/customer/user); `...000006_create_detail_transaksi_table.php` item (FK transaksi/menu, qty/harga snapshot/diskon). Kolom uang integer rupiah menghindari floating point.

### Migration laporan, auth, dan loyalty
`2026_07_14_104014_create_personal_access_tokens_table.php` adalah tabel Sanctum token. `2026_07_16_000001_create_laporan_transaksi_table.php` menyimpan baris impor/proyeksi; `...000002_create_laporan_revenue_ukuran_table.php`, `...000003_create_laporan_rfm_table.php`, `...000004_create_laporan_switch_table.php` membentuk data laporan per kategori analitik.
`2026_07_17_000001_add_loyalty_columns_to_transaksi_table.php` menambah snapshot poin/rate/reward; `...000002_convert_loyalty_stempel_to_poin.php` konversi skema lama. `2026_07_22_000001_add_metrik_baru_to_laporan_rfm_table.php` menambah metrik belakangan (tandai sebagai perubahan evolusi, bukan kolom awal).
`2026_07_27_000001_create_pengaturan_loyalty_table.php`, `...000002_create_katalog_redeem_table.php`, `...000003_add_rupiah_per_poin_to_transaksi_table.php`, `...000004_add_no_telepon_to_users_table.php`, `...000005_create_pengaturan_toko_table.php` menambah settings, katalog, snapshot rate, nomor telepon user, dan profil toko.

### Perubahan lanjutan (kolom ditambah setelah tabel awal)
`2026_07_31_000001_add_maks_potongan_to_transaksi_table.php` menambah plafon transaksi; `...000002_add_poin_kedaluwarsa_to_loyalty_table.php` menambah masa berlaku; `...000003_add_plafon_columns_to_katalog_redeem_table.php` menambah batas/minimum reward. `2026_08_01_000001_add_sumber_to_transaksi_table.php` menambah channel; `...000002_add_dibayar_oleh_to_transaksi_table.php` membedakan pembuat dan kasir penyelesai; `...000003_add_kasir_to_laporan_transaksi_table.php` menambah atribusi kasir pada laporan; `...000004_create_pembatalan_table.php` membuat parent/child audit koreksi; `...000005_add_opsi_minuman_to_detail_transaksi_table.php` menambah sugar/ice; `...000006_drop_nomor_meja_from_detail_transaksi_table.php` menghapus kolom yang tidak dipakai; `...000007_add_qris_gambar_to_pengaturan_toko_table.php` menambah path QRIS; `2026_08_02_000001_add_reward_kustom_columns_to_katalog_redeem_table.php` menambah konfigurasi hadiah; `2026_08_03_000001_normalisasi_platform_laporan_transaksi.php` membakukan platform.

**Konsep Laravel/PHP yang muncul:** `Schema::create/table`, blueprint `id`, `foreignId()->constrained`, `unique/index`, `nullable`, `enum/string`, `timestamps`, `dropColumn`; `down()` mesti rollback aman. Indeks mempercepat filter/join tetapi menambah biaya write.
**Kolom/constraint:** baca closure schema pada masing-masing migration untuk tipe, nullability, default, FK cascade/restrict, unique dan index. Dokumen ini mengelompokkan perubahan, bukan menggantikan schema literal; audit kolom spesifik dengan melihat file per baris sebelum memodifikasi.

### Seeders
`DatabaseSeeder.php` menjadi entry point seeding dan memanggil seed khusus. `LaporanSeeder.php` memuat fixture/data historis melalui importer; file `database/seeders/data/*.csv` masing-masing berisi transaksi bersih, switch ukuran, RFM pelanggan, revenue ukuran. CSV adalah input data, bukan PHP executable. Sebelum seeding, pastikan target database test/lokal.

**Contoh:** tambah `dibayar_oleh` pada transaksi lama dengan nullable/default mencegah row lama invalid; setelah backfill, aturan non-null dapat dipertimbangkan terpisah.
**Jebakan:** perubahan berurutan harus punya `down`; SQLite dan PostgreSQL dapat berbeda pada alter table; jangan seed production.
**Latihan:** 1) Apa beda migration dan seeder? 2) Mengapa kolom baru mungkin nullable? 3) Apa akibat mengedit migration lama setelah deployment?

## Glosarium
**Migration:** perubahan skema berversi. **Seeder:** pengisi data. **Constraint:** aturan integritas DB. **Index:** struktur percepat pencarian. **Backfill:** isi data historis untuk kolom baru.

## Kunci Jawaban
Migration mengubah struktur; seeder mengisi data. Agar baris existing tetap valid. Lingkungan yang sudah menjalankannya tidak otomatis menerima perubahan baru.
