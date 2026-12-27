## Audit: tests
### Ringkasan
Suite feature mencakup alur kasir, kontrak publik, otorisasi, loyalty, pembatalan, laporan, import, dan ekspor dengan banyak edge case. Tidak ada temuan maintainability/kebenaran bernilai yang dapat disimpulkan dari file tes saja. Celah yang paling penting adalah pengujian concurrency dan keamanan DOM/browser; test HTTP biasa belum membuktikan keduanya.
### Temuan
| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| - | - | - | - | Tidak ada temuan bernilai pada implementasi test yang diperiksa. | - | - |
### Yang sudah baik
- `tests/Feature/TransaksiDiskonTest.php:48-241` menguji alur transaksi sampai lunas, distribusi diskon, item nonaktif, dan transaksi lunas yang tidak boleh diubah.
- `tests/Feature/OrderApiTest.php:57-344` menguji endpoint publik tanpa auth, harga dari server, polling status yang tidak membocorkan data customer, normalisasi nomor order, dan kontrak menu.
- `tests/Feature/LoyaltyPlafonTest.php` dan `tests/Feature/LoyaltyRedeemTest.php` memiliki skenario batas poin, kedaluwarsa, plafon, dan redeem.
- `tests/Feature/PembatalanTest.php` menguji pembatalan penuh/sebagian dan saldo poin; `tests/Feature/LaporanProyeksiTest.php` menguji proyeksi ulang serta pemisahan prefix historis/POS.
- `tests/Feature/TransaksiFilterTest.php:406-457` menguji batas tanggal WIB pada waktu pagi dan batas pekan; `tests/Feature/CustomerCariTest.php:148-240` menguji wildcard LIKE dan pencarian case-insensitive.
- `tests/Feature/AkunKasirTest.php:182-219` menguji invariant manager aktif terakhir pada alur serial, dan `tests/Feature/ExportPerHalamanTest.php` menguji filter serta isi export.
### Tes yang kurang
- Tidak ada tes konkurensi dua request bayar/redeem atau dua pembatalan simultan untuk membuktikan lock/idempotensi di PostgreSQL; test saat ini menjalankan request berurutan (`tests/Feature/TransaksiDiskonTest.php`, `tests/Feature/LoyaltyRedeemTest.php`, `tests/Feature/PembatalanTest.php`).
- Belum tampak tes rate limit untuk login berulang (`tests/Feature/AuthTest.php:13-65`).
- Belum tampak browser test untuk karakter HTML berbahaya pada nama customer/menu/catatan yang kemudian muncul dalam `innerHTML` (`resources/js/kasir/pesanan.js`, `resources/js/manager/transaksi.js`, `resources/js/scan/index.js`).
- Belum tampak uji query plan/volume untuk jalur export dan dashboard di PostgreSQL produksi-like (`tests/Feature/ExportPerHalamanTest.php`, `tests/Feature/DashboardLaporanTest.php`).
### Pertanyaan untuk Monica
- Apakah tersedia environment CI yang dapat menjalankan browser test dan PostgreSQL? Bila hanya SQLite yang dipakai, concurrency/indeks PostgreSQL belum bisa dibuktikan oleh suite ini.
