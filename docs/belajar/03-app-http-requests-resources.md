# Belajar Requests dan Resources

### `app/Http/Requests`
**Peran folder:** memvalidasi dan menormalisasi input sebelum controller/service memprosesnya.

**Konsep Laravel/PHP yang muncul:** FormRequest mewarisi `Illuminate\Foundation\Http\FormRequest`; `authorize(): bool` menentukan akses, `rules(): array` menentukan skema input; `messages(): array` memberi pesan lokal; `$request->validated()` membatasi data pada field tervalidasi. `sometimes`, `nullable`, `exists`, `integer`, `min`, `max`, `Rule::in` adalah aturan yang dibaca berurutan.

### File dasar dan concerns
`app/Http/Requests/Concerns/MemfilterRentangTanggal.php`: trait berbagi `aturanRentangTanggal(): array`, `pesanRentangTanggal(): array`, `rentang(): array`. Trait menyatukan aturan start/end dan menolak rentang terbalik; jangan mengubah parsing tanpa menguji batas tanggal dan WIB.

### Autentikasi dan akun
`LoginRequest.php`: `authorize(): bool`, `rules(): array`; kredensial bertipe string dan required. `StoreUserRequest.php`: authorize, rules, messages untuk identitas/role/password akun baru. `UpdateUserRequest.php`: rules update parsial; `ResetPasswordUserRequest.php`: rules password baru. `UbahPasswordRequest.php`: memvalidasi password saat ini dan password baru. `UpdateProfilRequest.php`: rules nama/email profil. Untuk setiap kelas, authorize adalah gate tambahan; middleware role route tetap diperlukan.

### Kategori, menu, transaksi, order
`StoreKategoriRequest.php` dan `UpdateKategoriRequest.php`: validasi nama/status kategori. `StoreMenuRequest.php` dan `UpdateMenuRequest.php`: validasi kategori, ukuran, harga, status, foto bila ada. `StoreTransaksiRequest.php`: payload transaksi awal. `TambahItemRequest.php` dan `UpdateItemRequest.php`: menu, qty dan opsi minuman; qty harus bilangan positif. `TerapkanDiskonRequest.php`: jenis/nilai diskon; aturan bisnis plafon tetap milik service. `BayarRequest.php`: metode pembayaran. `StoreOrderRequest.php`: payload publik SoyaScan; tidak menerima harga tepercaya dari klien. Method tiap FormRequest lazimnya `authorize(): bool`, `rules(): array`; beberapa juga `messages(): array`.

### Loyalty, pembatalan, pengaturan, query
`RedeemPoinRequest.php`: katalog/penukaran; `StorePembatalanRequest.php`: alasan dan item pembatalan, `items(): array` memberi data tervalidasi; `IndexPembatalanRequest.php`: filter dan `perPage(): int`, `userId(): ?int`; `UpdatePengaturanLoyaltyRequest.php`, `StoreKatalogRedeemRequest.php`, `UpdateKatalogRedeemRequest.php`: aturan settings/reward; `UpdatePengaturanTokoRequest.php`, `UpdateProfilRequest.php`: settings profil; `UploadQrisRequest.php`: tipe dan ukuran berkas; `QrMenuRequest.php`: format/ukuran QR dengan accessor `formatGambar(): string`, `ukuran(): int`. `CariCustomerRequest.php` menyediakan authorize/rules/messages dan accessor `noWaInput(): ?string`, `namaInput(): ?string`, `limitOr(int $default): int`. `LaporanRequest.php` memberi `grain`, tanggal, dimensi, limit, arah, flags dan kasir ID; `LaporanKasirRequest.php` memvalidasi filter kasir. `IndexTransaksiRequest.php` menyediakan `urut(): string`, `adaRedeem(): ?bool`, `perPage(): int`, `nilai(string): mixed` setelah validasi. Accessor ini menjaga controller tidak membaca input liar.

**Contoh input → output:** `qty="2"` yang lolos aturan integer dibaca sebagai dua; qty 0 gagal. Rentang `2026-08-02` sampai `2026-08-01` gagal validasi. Input tidak sah menghasilkan HTTP 422 sebelum method controller.
**Alasan desain:** validasi dekat batas HTTP mencegah payload tak tervalidasi masuk ke aturan uang. Nilai domain seperti plafon diskon tetap dihitung ulang di service. Alternatif memvalidasi semuanya di controller membuat aturan berulang.
**Jebakan:** `authorize() => true` bukan berarti endpoint publik; middleware route tetap kontrol utama. `nullable` berbeda dengan `sometimes`. Jangan memakai `$request->all()` untuk mass assignment.

### `app/Http/Resources`
`KategoriResource.php`, `MenuResource.php`, `DetailTransaksiResource.php`, `TransaksiResource.php`, `PembatalanResource.php` membentuk representasi API melalui `toArray(Request $request): array` (lihat deklarasi setiap file). Resource menyembunyikan kolom internal dan menyamakan struktur respons. TransaksiResource dapat menyertakan relasi hanya jika sudah dimuat; pola `whenLoaded` mencegah query kejutan/N+1. Detail transaksi memaparkan snapshot harga/qty/opsi; jangan mengganti snapshot historis dengan harga menu terkini.

**Latihan:** 1) Apa beda validasi Request dengan formatting Resource? 2) Apa respons untuk qty 0? 3) Apa risiko memakai `$request->all()` untuk update user?

## Glosarium
**FormRequest:** request dengan validasi/otorisasi terstruktur. **Resource:** serialisasi model API. **Mass assignment:** pengisian beberapa atribut model sekaligus. **Nullable/sometimes:** boleh null / aturan hanya aktif bila key dikirim.

## Kunci Jawaban
Request memeriksa masukan, Resource membentuk keluaran. Qty 0 ditolak. `all()` bisa memasukkan field yang tak diizinkan dan mengubah role/atribut sensitif.
