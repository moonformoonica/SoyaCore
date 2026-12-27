# Belajar resources/js dan resources/views

### JavaScript
**Peran folder:** menghubungkan event UI dengan API dan memperbarui DOM. `app.js`/`bootstrap.js` menginisialisasi Vite dan axios; `auth/login.js` login; `kasir/pesanan.js` alur kasir; `scan/index.js` self-order; `manager/transaksi.js` daftar transaksi; `manager/menu/{index,create,edit}.js` CRUD menu; `manager/loyalty.js`, `pengaturan/index.js`, `dashboard/index.js`, `manager/laporan/{index,kasir}.js` mengelola halaman fitur; `sidebar.js` dan `header.js` mengatur navigasi/layout. Setiap file menggunakan listener event → baca form/state → axios/fetch → parse JSON → render status/DOM.

**Konsep JavaScript:** `async/await` menunggu Promise; `try/catch` menangani network/API error; `addEventListener` merespons interaksi; `querySelector` mencari elemen; `innerHTML` mengganti markup dan berbahaya bila data API tak di-escape; `textContent` aman untuk teks. Axios instance dapat menyisipkan token Sanctum ke header Authorization; token biasanya disimpan client-side oleh alur login, sehingga XSS bisa mencurinya. Jangan mengubah skema token tanpa mengikuti auth endpoint.

**Bedah event-flow:** tombol submit mencegah submit native, kumpulkan input, kirim request dengan method/path body, periksa HTTP status, render hasil atau pesan gagal. Fungsi yang memanggil `innerHTML`, `insertAdjacentHTML`, `append`, `replaceChildren` atau `.textContent` menyentuh DOM langsung; gunakan textContent untuk user/API text. Pada layar kasir, total yang ditampilkan harus berasal dari response server setelah recalculation, bukan hanya angka browser.
**Contoh:** klik bayar → `POST /api/transaksi/{id}/bayar` → response transaksi status `lunas` → label status diperbarui. Error 422 harus memperlihatkan validasi.
**Jebakan:** listener ganda, race response lama, token tidak terkirim, script injection dari nama menu, dan request gagal tanpa feedback.
**Latihan:** 1) Urutkan event sampai render. 2) Apa status sesudah pembayaran berhasil? 3) Apa risiko `innerHTML = namaDariApi`?

### Blade
`layouts/app.blade.php` menyediakan HTML/layout, Vite asset dan slot/section; `components/header.blade.php` dan `sidebar.blade.php` reusable navigation. Halaman `auth/login`, `scan/index`, `kasir/pesanan`, `dashboard/index`, `pengaturan/index`, `manager/transaksi/index`, `manager/menu/{index,create,edit}`, `manager/loyalty/index`, `manager/laporan/{index,kasir}` membentuk tiap UI.

**Data dari route:** controller web mengirim view name dan data via `view(..., [...])`; Blade menerima variabel itu. `@extends`, `@section`, `@yield`, `@include`, `@vite`, `@csrf`, `{{ }}` adalah directive/escaping. Layout menentukan shell, komponen menghindari duplikasi, halaman memuat elemen dengan ID yang dipakai JS.
**Contoh:** halaman laporan memuat filter date dan chart container; JS mengambil parameter lalu request API dan merender chart.
**Jebakan:** output `{{ }}` auto-escape, `{!! !!}` tidak; mismatch ID Blade/JS membuat handler tak aktif; CSRF form session berbeda dari Authorization bearer API.

**Daftar file JS:** `app.js`, `bootstrap.js`, `auth/login.js`, `dashboard/index.js`, `header.js`, `sidebar.js`, `kasir/pesanan.js`, `scan/index.js`, `pengaturan/index.js`, `manager/transaksi.js`, `manager/menu/index.js`, `create.js`, `edit.js`, `manager/loyalty.js`, `manager/laporan/index.js`, `kasir.js`. **Daftar Blade:** 15 halaman/komponen di atas termasuk layouts. Buka fungsi dalam setiap file dengan urutan event handler → request wrapper → fungsi render; tanda tangan fungsi lokal menentukan parameter/output, bukan semuanya diekspor.

## Glosarium
**DOM:** struktur halaman yang bisa dimanipulasi JS. **XSS:** injeksi script melalui konten tak aman. **Vite:** bundler asset. **Blade directive:** sintaks template Laravel.

## Kunci Jawaban
Event, request, response, render; `lunas`; XSS dapat menjalankan script/ambil token.
