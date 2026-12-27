## Audit: app/Http/Requests + app/Http/Resources
### Ringkasan
Kualitas validasi dan pembentukan respons umumnya baik: input dibatasi, filter tanggal memakai helper WIB, dan relasi Resource lazimnya dimuat oleh controller. Tidak ditemukan temuan Kritis atau Tinggi pada grup ini. Ada satu risiko performa bersyarat bila `TransaksiResource` dipakai tanpa memuat detail transaksi.
### Temuan
| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| 1 | `app/Http/Resources/TransaksiResource.php:38-41` | Performa | Rendah | `items` memakai `whenLoaded`, tetapi `subtotal`, `diskon_persen`, dan `diskon_nilai` mengakses `$this->detailTransaksi` langsung. Jika Resource dipakai untuk banyak transaksi tanpa eager loading, setiap akses bisa memicu query relasi sendiri. Controller daftar saat ini memuat `detailTransaksi.menu` (`app/Http/Controllers/TransaksiController.php:60`), sehingga risiko ini terbatas pada pemanggil baru yang lupa eager load. | Pemakaian Resource di endpoint/batch lain dapat menimbulkan N+1 query. | Jadikan kebutuhan relasi eksplisit, misalnya hitung nilai dari relasi hanya setelah `whenLoaded`, atau gunakan aggregate SQL; pertahankan eager loading di pemanggil. Tambahkan uji query untuk pemakaian koleksi bila Resource dipakai di tempat baru. |
### Yang sudah baik
- `IndexTransaksiRequest` membatasi filter enum, angka minimum, pencarian, dan `per_page` efektif maksimum 200 (`app/Http/Requests/IndexTransaksiRequest.php:27-76`).
- Rentang tanggal membandingkan batas hanya bila pembanding dikirim dan memprioritaskan tanggal eksplisit di atas preset (`app/Http/Requests/Concerns/MemfilterRentangTanggal.php:20-77`).
- Input QRIS dibatasi ke gambar JPG/JPEG/PNG maksimum 2 MB (`app/Http/Requests/UploadQrisRequest.php:17-25`).
- Qty item kasir dan pembatalan harus integer minimal 1; item pembatalan juga melarang ID detail duplikat (`app/Http/Requests/TambahItemRequest.php:21-30`, `app/Http/Requests/StorePembatalanRequest.php:20-31`).
- `StoreOrderRequest` sengaja membiarkan validasi `menu_id` dan `qty` kepada `OrderService` agar kode error kontrak SoyaScan tetap konsisten (`app/Http/Requests/StoreOrderRequest.php:25-42`); ini sesuai penjelasan implementasi, bukan temuan.
- Resource transaksi menyajikan kasir pembuat dan penyelesai secara terpisah dan tetap memelihara key lama `kasir` (`app/Http/Resources/TransaksiResource.php:24-33`).
### Tes yang kurang
- Belum ada uji kontrak langsung untuk setiap FormRequest/resource; khususnya skenario Resource daftar tanpa eager load dan batas `per_page` pada daftar pembatalan belum tampak teruji. Uji integrasi terkait filter transaksi dan pembatalan ada, tetapi celah tersebut belum dibuktikan secara spesifik (`tests/Feature/TransaksiFilterTest.php`, `tests/Feature/PembatalanTest.php`).
### Pertanyaan untuk Monica
- Apakah `TransaksiResource` akan dipakai dari job atau endpoint selain `TransaksiController` dan `TransaksiItemController`? Jika iya, perlu tetapkan kontrak bahwa pemanggil wajib memuat `detailTransaksi` atau ubah Resource supaya aman tanpa relasi tersebut.
