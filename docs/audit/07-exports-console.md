## Audit: app/Exports + app/Console
### Ringkasan
Export memakai query domain yang sama dengan layar, pemetaan kolomnya jelas, dan command proyeksi membatasi operasi ke prefix `TRX-`. Risiko utama adalah penggunaan memori yang bertumbuh seiring jumlah baris: beberapa export membangun seluruh hasil di PHP sebelum membuat workbook, dan proyeksi ulang mengambil seluruh transaksi sekaligus.
### Temuan
| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| 1 | `app/Exports/TransaksiExport.php:27-28,81-86,139-177`; `app/Console/Commands/ProyeksiUlangLaporan.php:29-35,37-51` | Performa | Sedang | `TransaksiExport` menggabungkan seluruh hasil POS dan historis ke array serta mengurutkannya di PHP; command proyeksi ulang juga memuat semua transaksi lunas ke collection sebelum loop. Pada dataset membesar, PHP worker/command dapat kehabisan memori atau export lama selesai. | Unduhan atau rekonsiliasi laporan skala besar gagal meski query database sendiri masih dapat berjalan. | Untuk export besar, gunakan query/chunk atau queued export dengan urutan stabil; untuk proyeksi ulang, proses per chunk sambil menjaga cakupan transaksi konsisten. Pertahankan kesetaraan filter dan isolasi prefix TRX yang ada. |
### Yang sudah baik
- `DetailTransaksiSheet` menggunakan `FromQuery`, bukan memuat seluruh sheet ke array (`app/Exports/Sheets/DetailTransaksiSheet.php:14-42`).
- Export daftar transaksi berbagi `DaftarTransaksiQuery` dan `TransaksiHistorisQuery` dengan layar, eager load relasi, dan memberi urutan pemecah seri (`app/Exports/TransaksiExport.php:15-25,139-177`).
- `ProyeksiUlangLaporan` secara eksplisit menyaring/menghapus hanya kode `TRX-`, lalu menjalankan penghapusan dan penulisan ulang dalam transaksi DB (`app/Console/Commands/ProyeksiUlangLaporan.php:24-54`), sesuai aturan domain.
- Export laporan memisahkan sheet dengan tanggung jawab jelas dan menghilangkan analisis tanpa dimensi kasir saat filter kasir diterapkan (`app/Exports/LaporanExport.php:31-62`).
- Command import menangani error validasi CSV dan mengembalikan exit code gagal (`app/Console/Commands/ImportLaporan.php:22-42`).
### Tes yang kurang
- Belum tampak uji dataset besar yang membuktikan batas memori/ketahanan export seluruh transaksi dan proyeksi ulang. Pengujian export XLSX saat ini di lingkungan sebelumnya terhambat ekstensi `ZipArchive` yang tidak tersedia; detail hasil tes ada pada laporan peta proyek.
### Pertanyaan untuk Monica
- Berapa volume transaksi historis dan target pertumbuhan yang perlu ditanggung satu export? Batas itu menentukan apakah queued/chunked export perlu diprioritaskan.
