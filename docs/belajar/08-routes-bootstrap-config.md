# Belajar routes, bootstrap, dan config

### Routes
`routes/api.php` mendeklarasikan method/path/controller, grup `auth:sanctum`, dan `role:manager`/`role:kasir`; route publik SoyaScan adalah kontrak khusus. `routes/web.php` memetakan halaman Blade dan middleware session/auth. `routes/console.php` mendaftarkan command terjadwal/closure console bila ada.
**Konsep:** middleware berjalan sebelum controller; route name menghindari hardcode URL; `Route::apiResource` memetakan CRUD; model binding mengubah placeholder ID menjadi model. Urutan route statis sebelum dinamis mencegah ambiguitas.
**Bedah fungsi:** file route memakai closure `Route::middleware(...)->group(function(){...})`; closure menangkap scope lexically. Setiap deklarasi `get/post/put/patch/delete` mengikat method HTTP ke action controller.
**Contoh:** token sah ke endpoint manager memberi respons; token kasir ke endpoint manager harus 403.
**Jebakan:** `auth:sanctum` membuktikan identitas, bukan role; route publik perlu throttle/validasi; jangan mengubah response kontrak API v1.
**Latihan:** 1) Middleware berjalan kapan? 2) Apa hasil role kasir mengakses manager route? 3) Apa risiko melepas `role:manager`?

### Bootstrap
`bootstrap/app.php` membangun aplikasi Laravel, mendaftarkan route API/web/console, alias middleware `role`, dan renderer exception API. `bootstrap/providers.php` mendaftarkan provider aplikasi. Laravel fluent configuration menggunakan closure untuk mendaftarkan callback saat bootstrap.
**Bedah fungsi:** callback `withRouting`, `withMiddleware`, `withExceptions` menerima konfigurasi; alias `role` menunjuk `EnsureUserHasRole`; renderer API menghasilkan bentuk error seragam. Return/application builder menghubungkan konfigurasi ke container.
**Jebakan:** exception renderer terlalu luas dapat menyembunyikan stack/error internal; jangan mengirim detail sensitif ke klien.
**Latihan:** 1) Apa tujuan alias middleware? 2) Format error API? 3) Apa akibat menghapus pendaftaran route API?

### Config
`config/app.php` berisi zona dasar/locale; `auth.php` guard/provider; `sanctum.php` stateful/token settings; `database.php` koneksi; `cors.php` origin/header; `session.php` session; `cache.php`, `queue.php`, `mail.php`, `logging.php`, `filesystems.php`, `services.php` mengatur service Laravel; `soyascan.php` konfigurasi domain QR/self-order. Nilai config mengambil env melalui `env()` saat boot dan kode aplikasi membaca `config()`. Tidak membuka atau menyalin nilai rahasia dari file `.env`.

**Alasan desain:** config terpusat membuat perilaku bisa diubah lintas environment. URL CORS dan proxy harus dibatasi sesuai deployment, bukan wildcard tanpa alasan.
**Latihan:** 1) Di runtime aplikasi, helper apa yang dibaca untuk setting? 2) Apa fungsi config CORS? 3) Apa akibat membaca `env()` langsung di service setelah config cache?

## Glosarium
**Route:** pemetaan URL ke aksi. **Middleware:** lapisan sebelum/sesudah request. **Guard:** mekanisme autentikasi. **CORS:** aturan origin browser. **Bootstrap:** perakitan awal aplikasi.

## Kunci Jawaban
Sebelum controller; 403; kasir bisa mencapai operasi manager jika tak ada gate lain.
