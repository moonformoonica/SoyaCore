## Audit: database/migrations + database/seeders
### Ringkasan
Skema menangkap relasi dan constraint penting, termasuk nomor WhatsApp unik, loyalty satu-ke-satu, FK, harga snapshot, dan pemisahan tabel historis. Migration belakangan menambah kolom dengan pola yang cukup terbaca dan dokumentasi menjelaskan keputusan yang tidak biasa. Satu peluang performa terukur adalah indeks untuk jalur daftar transaksi dan relasi detail/pembatalan yang sering difilter atau dijoin.
### Temuan
| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| 1 | `database/migrations/2026_07_06_000005_create_transaksi_table.php:18-31`; `database/migrations/2026_07_06_000006_create_detail_transaksi_table.php:18-31`; `database/migrations/2026_08_01_000004_create_pembatalan_table.php:29-50` | Performa | Sedang | Kolom filter `transaksi.status`, `transaksi.created_at`, `dibayar_oleh`/`user_id`, serta FK `detail_transaksi.transaksi_id` dan `pembatalan.transaksi_id` tidak diberi indeks eksplisit di migration yang terlihat. Daftar transaksi memfilter tanggal/status/kasir dan ringkasan menjumlahkan detail berdasarkan `transaksi_id` (`app/Services/DaftarTransaksiQuery.php:45-99`). Foreign key PostgreSQL tidak otomatis membuat indeks pada sisi referencing. | Saat volume naik, filter dan agregasi daftar/laporan dapat melakukan scan lebih luas dan memperlambat layar kasir/manager. | Ukur `EXPLAIN ANALYZE` pada dataset representatif PostgreSQL, lalu tambahkan indeks yang cocok dengan filter dominan (misalnya gabungan status/tanggal atau tanggal/kasir) serta indeks FK detail/pembatalan yang dipakai agregasi. Hindari menambah semua indeks tanpa pengukuran karena menambah biaya tulis. |
### Yang sudah baik
- `customer.no_wa` dan `loyalty.customer_id` memiliki unique constraint, sesuai kunci identitas pelanggan dan relasi 1:1 (`database/migrations/2026_07_06_000003_create_customer_table.php:14-20`, `2026_07_06_000004_create_loyalty_table.php:14-20`).
- Kolom `laporan_transaksi.tanggal`, `platform`, dan `ukuran` diberi indeks; `kode` juga unik (`database/migrations/2026_07_16_000001_create_laporan_transaksi_table.php:16-33`).
- Kolom kasir snapshot sengaja nullable untuk data historis dan FK user memakai `nullOnDelete` (`database/migrations/2026_08_01_000003_add_kasir_to_laporan_transaksi_table.php:14-32`), sesuai histori impor.
- Migrasi normalisasi platform mempertahankan `down()` no-op karena transformasi menggabungkan nilai dan tidak bisa dibalik dengan aman (`database/migrations/2026_08_03_000001_normalisasi_platform_laporan_transaksi.php:65-78`).
- `DatabaseSeeder` dan `LaporanSeeder` terpisah; seeder POS membangun katalog kategori/menu, sedangkan seeder laporan mendelegasikan impor ke `LaporanImporter` (`database/seeders/DatabaseSeeder.php:155-194`, `database/seeders/LaporanSeeder.php:9-21`).
- Migration opsi minuman mempertahankan kolom nullable untuk data lama, kemasan batch, dan non-minuman (`database/migrations/2026_08_01_000005_add_opsi_minuman_to_detail_transaksi_table.php:12-30`).
### Tes yang kurang
- Feature test menilai perilaku filter dan laporan, tetapi belum ada benchmark/query-plan berbasis PostgreSQL yang membuktikan indeks cukup pada volume historis dan transaksi yang diproyeksikan.
- Belum tampak uji migrasi `up`/`down` di database kosong dan database berisi untuk seluruh rangkaian perubahan kolom belakangan; jangan jalankan ke production sebagai bagian audit ini.
### Pertanyaan untuk Monica
- Filter mana yang paling sering dipakai manager pada skala data produksi (rentang tanggal, status, kasir, atau gabungannya)? Jawaban itu menentukan indeks gabungan yang tepat.
