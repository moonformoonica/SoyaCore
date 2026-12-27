## Audit: app/Support
### Ringkasan
Support berisi helper domain terpusat yang punya batas tanggung jawab cukup jelas, termasuk WIB, normalisasi pencarian, QR, dan label produk. Dokumentasi inline membantu menjaga keputusan desain. Tidak ada temuan yang memenuhi ambang laporan; beberapa risiko yang tampak sudah dinyatakan eksplisit sebagai tradeoff domain.
### Temuan
| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| - | - | - | - | Tidak ada temuan bernilai yang dapat dibuktikan pada grup support. | - | - |
### Yang sudah baik
- `WaktuToko` mengonsentrasikan konversi waktu ke tanggal WIB dan mengembalikan batas tanggal dalam zona aplikasi (`app/Support/WaktuToko.php:18-67`).
- `KodePesanan` memakai advisory transaction lock di PostgreSQL dan mencari kode kosong yang benar-benar belum terpakai (`app/Support/KodePesanan.php:49-80`).
- `PolaCari` meng-escape wildcard `%`, `_`, dan backslash untuk pencarian LIKE (`app/Support/PolaCari.php:31-48`).
- `GolonganUkuran` menormalisasi spasi/case sebelum mengelompokkan ukuran dan menjaga ukuran tak dikenal sebagai kategori terpisah (`app/Support/GolonganUkuran.php:32-115`).
- `QrMenu` memberi error 503 yang terstruktur saat GD tidak tersedia untuk PNG, sementara SVG menjadi format default (`app/Support/QrMenu.php:15-27`, `64-77`).
- `SegmenTreatment` menyatakan dengan jelas bahwa treatment tidak mengirim promo otomatis (`app/Support/SegmenTreatment.php:25-39`).
### Tes yang kurang
- Belum tampak tes khusus untuk batas pekan/konkurensi `KodePesanan` pada PostgreSQL maupun escaping wildcard `PolaCari` terhadap kedua driver. Helper waktu dan normalisasi lain memiliki cakupan unit/feature yang tersebar.
### Pertanyaan untuk Monica
- Adakah kebutuhan operasional agar kode pesanan tetap unik setelah kapasitas 2.600 pesanan dalam satu minggu terlampaui? Helper saat ini menyatakan kemungkinan kode berulang sebagai tradeoff ekstrem (`app/Support/KodePesanan.php:69-80`).
