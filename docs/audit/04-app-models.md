## Audit: app/Models
### Ringkasan
Model-model memiliki `$fillable` eksplisit, cast tipe penting, dan relasi Eloquent yang jelas. Tidak ditemukan kelemahan mass assignment yang berdampak karena daftar field yang dapat diisi mengikuti kebutuhan domain dan controller mengendalikan data tersimpan. Risiko model terutama bergantung pada konsistensi aturan layanan dan constraint migration.
### Temuan
| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| - | - | - | - | Tidak ada temuan bernilai yang dapat dibuktikan pada grup model. | - | - |
### Yang sudah baik
- `User` menyembunyikan password/token remember dan cast password ke `hashed` (`app/Models/User.php:33-62`).
- Model transaksi dan detail membatasi mass assignment ke field domain yang dipakai dan mengcast nilai uang/qty menjadi integer (`app/Models/Transaksi.php:46-72`, `app/Models/DetailTransaksi.php:32-58`).
- Relasi pembatalan melalui `hasManyThrough` memungkinkan agregasi lintas dokumen tanpa loop relasi per transaksi (`app/Models/Transaksi.php:117-128`).
- `LaporanTransaksi` mendokumentasikan pemisahan awalan impor dan proyeksi POS (`app/Models/LaporanTransaksi.php:57-67`), konsisten dengan aturan domain dan layanan proyeksi.
- Kedaluwarsa loyalty memiliki perilaku eksplisit untuk saldo lama null, dan fungsi penghapusan saldo hanya berjalan bila sudah lewat waktu (`app/Models/Loyalty.php:61-96`).
### Tes yang kurang
- Belum tampak uji model terisolasi untuk cast nullable tanggal kedaluwarsa dan `kasirTerhitung()` pada kombinasi akun pembuat/penyelesai terhapus; perilaku terkait sebagian diuji melalui feature test pembatalan, loyalty, dan laporan.
### Pertanyaan untuk Monica
- Apakah penghapusan akun user memang memakai penghapusan fisik? Model transaksi menyimpan relasi kasir opsional; kebijakan histori yang diinginkan perlu dipastikan bersama constraint FK migration.
