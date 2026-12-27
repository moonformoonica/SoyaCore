# Belajar app/Http/Controllers

Semua signature dan alur di bawah perlu dibaca bersama file Request dan Resource terkait. Bukti memakai path dan nomor baris sumber, yang dapat berubah jika kode diedit.

### `app/Http/Controllers/Controller.php`
**Peran file:** kelas dasar controller Laravel; controller domain mewarisi fasilitas bersama darinya (`app/Http/Controllers/Controller.php:1`).
**Konsep Laravel/PHP yang muncul:** inheritance: `extends Controller` mewarisi perilaku induk; controller Laravel lazimnya tidak menyimpan aturan bisnis di kelas dasar.
**Bedah fungsi:** tidak ada method yang dideklarasikan di kelas ini. Contoh alur: router memanggil method controller spesifik, bukan kelas dasar.
**Latihan:** 1) Apa fungsi inheritance? 2) Apakah kelas ini memvalidasi request? 3) Apa akibat menghapus `extends Controller` dari turunan?

### `app/Http/Controllers/AuthController.php`
**Peran file:** endpoint autentikasi memvalidasi kredensial melalui `LoginRequest`, lalu menghasilkan/mencabut token Sanctum (`app/Http/Controllers/AuthController.php:16-36`).
**Konsep Laravel/PHP yang muncul:** `FormRequest` memisahkan validasi; `Hash::check` membandingkan password secara aman; Sanctum token mengautentikasi request berikutnya; dependency injection menyediakan service.
**Bedah fungsi:** `login(LoginRequest $request): JsonResponse` menerima data tervalidasi dan mengembalikan token; `logout(Request $request): JsonResponse` mencabut token aktif; `me(Request $request): JsonResponse` serialisasi identitas; `updateProfil(UpdateProfilRequest $request): JsonResponse` mengubah profil; `ubahPassword(UbahPasswordRequest $request): JsonResponse` mengganti password; `profil(User $user): array` membentuk field profil. Ikuti operasi berurutan: user ditemukan → status akun diperiksa → token dibuat. Contoh: login benar menghasilkan token, password salah menghasilkan respons error API.
**Alasan desain:** token personal cocok untuk API kasir yang tidak memakai session browser; docs kontrak API menentukan bentuk respons. Jangan mengembalikan hash password meskipun model memuatnya.
**Jebakan:** logout harus menghapus token yang sedang dipakai, bukan semua token; perubahan password harus memakai hash.
**Latihan:** 1) Mengapa logout perlu request terautentikasi? 2) Hasil apa saat password salah? 3) Apa risiko jika `Hash::make` dihapus saat menyimpan password?

### `app/Http/Controllers/OrderController.php`
**Peran file:** endpoint publik SoyaScan meneruskan payload tervalidasi ke `OrderService` dan menyediakan lookup status pesanan (`app/Http/Controllers/OrderController.php:13-30`).
**Konsep Laravel/PHP yang muncul:** constructor injection memisahkan HTTP dari aturan order; API Resource/JSON response memformat keluaran.
**Bedah fungsi:** `__construct(private readonly OrderService $service)` menyimpan service immutable; `store(StoreOrderRequest $request): JsonResponse` meneruskan data tervalidasi ke pembuat order; `status(string $kodePesanan): JsonResponse` mencari status berdasarkan kode. Input valid berisi nomor WA dan item qty 1 menghasilkan pesanan `pending`; item tidak valid berhenti pada validasi.
**Alasan desain:** kontrak publik dikunci pada `docs/kontrak-api-v1.md`; pertahankan bentuk responsnya.
**Jebakan:** endpoint publik perlu validasi/throttle; jangan percaya harga yang dikirim browser.
**Latihan:** 1) Apa manfaat service injection? 2) Status awal order baru? 3) Apa akibat memakai harga request alih-alih harga DB?

### `app/Http/Controllers/TransaksiController.php`
**Peran file:** mengorkestrasi daftar, pembuatan, perubahan diskon/redeem, pembayaran, dan pembatalan transaksi kasir (`app/Http/Controllers/TransaksiController.php:1-260`).
**Konsep Laravel/PHP yang muncul:** route model binding mengubah `{transaksi}` menjadi model; Resource membentuk JSON; paginator memberi metadata halaman; service injection memindahkan aturan domain.
**Bedah fungsi:** `__construct(...)` menyuntik query/service; `index(IndexTransaksiRequest): AnonymousResourceCollection` membangun dan memaginasi daftar POS plus historis; `urutkan(array,array,string): array` menggabungkan dan mengurutkan dua sumber; `paginasi(array,IndexTransaksiRequest): LengthAwarePaginator` membatasi hasil; `store(StoreTransaksiRequest): TransaksiResource` membuat transaksi; `show(Transaksi): TransaksiResource` memuat detail; `diskon(TerapkanDiskonRequest,Transaksi): TransaksiResource` menerapkan diskon; `redeemPoin(RedeemPoinRequest,Transaksi): TransaksiResource` menukar poin; `batalRedeem(Transaksi): TransaksiResource` membatalkan penukaran; `bayar(BayarRequest,Transaksi): TransaksiResource` menandai lunas; `batal(Request,Transaksi): TransaksiResource` membatalkan transaksi; `muat(Transaksi): Transaksi` memuat relasi untuk response. Tipe return menunjukkan pemisahan response tunggal vs koleksi.
**Contoh:** transaksi Rp20.000 dengan diskon 10% menjadi Rp18.000 sebelum dibayar; status berubah dari `pending` ke `lunas` setelah `bayar` berhasil. Validasi angka dan aturan final ada pada Request/Service, bukan diasumsikan oleh controller.
**Alasan desain:** controller tipis menjaga logika uang di service dan menjadikan HTTP hanya penghubung. Docs pembatalan menetapkan pembatalan sebagai koreksi historis.
**Jebakan:** model binding bukan izin akses; cek role dan kepemilikan transaksi tetap wajib. Dua pembayaran paralel harus dikunci di lapisan service.
**Latihan:** 1) Mengapa return `TransaksiResource`? 2) Hitung total Rp20.000 diskon 10%. 3) Apa risiko menghapus pemeriksaan status sebelum bayar?

### `app/Http/Controllers/TransaksiItemController.php`
**Peran file:** endpoint item mengubah detail transaksi lalu meminta `TransaksiService` menghitung ulang total (`app/Http/Controllers/TransaksiItemController.php:1-70`).
**Konsep:** constructor property promotion; route model binding; Resource; pemetaan field tambahan.
**Bedah fungsi:** `__construct(TransaksiService)` menyuntik aturan total; `store(TambahItemRequest,Transaksi): TransaksiResource` tambah detail; `update(UpdateItemRequest,Transaksi,int): TransaksiResource` ubah detail bernomor; `destroy(Transaksi,int): TransaksiResource` hapus detail; `fieldTambahan(array): array` mengambil opsi minuman tervalidasi. `int $item` adalah ID detail, bukan ID menu.
**Jebakan:** pastikan detail memang milik transaksi yang diminta sebelum update/delete.
**Latihan:** 1) Apa fungsi `fieldTambahan`? 2) Apa yang berubah setelah qty 2 menjadi 3 pada harga Rp5.000? 3) Apa dampak melewatkan pemeriksaan relasi item?

### `app/Http/Controllers/MenuController.php` dan `KategoriController.php`
**Peran file:** CRUD katalog untuk menu dan kategori; menu juga menyediakan katalog publik (`app/Http/Controllers/MenuController.php:1-90`, `KategoriController.php:1-50`).
**Konsep:** Eloquent route binding, FormRequest, Resource collection, Collection transform/sort.
**Bedah fungsi:** Menu `katalog(): JsonResponse` menampilkan pilihan publik; `index(Request): AnonymousResourceCollection` mendaftar menu; `store(StoreMenuRequest): MenuResource`, `show(Menu): MenuResource`, `update(UpdateMenuRequest,Menu): MenuResource`, `destroy(Menu): JsonResponse` melakukan CRUD; `urutkanUkuran(Collection): Collection` menstabilkan urutan varian. Kategori `index(): AnonymousResourceCollection`, `store(StoreKategoriRequest): KategoriResource`, `show(Kategori): KategoriResource`, `update(UpdateKategoriRequest,Kategori): KategoriResource`, `destroy(Kategori): JsonResponse` adalah CRUD kategori.
**Alasan desain:** Resource menjadi batas kontrak JSON; item yang sudah direferensikan perlu dinonaktifkan sesuai aturan histori.
**Jebakan:** `destroy` tidak boleh menghapus permanen data yang direferensikan; pastikan role manager diberlakukan di route.
**Latihan:** 1) Kenapa Resource dipakai? 2) Apa keluaran katalog tanpa menu aktif? 3) Apa dampak hard delete menu lama?

### Controller lainnya
`CustomerController::cari(CariCustomerRequest): JsonResponse` melayani pencarian customer; normalisasi WA berada pada helper, batasi panjang query (`app/Http/Controllers/CustomerController.php:1-40`). `LoyaltyController::show(string $nomorWa): JsonResponse` lookup saldo publik sesuai kontrak v1 (`.../LoyaltyController.php:1-30`). `PembatalanController` memiliki `store(StorePembatalanRequest,Transaksi): JsonResponse`, `index(Transaksi): AnonymousResourceCollection`, `semua(IndexPembatalanRequest): AnonymousResourceCollection`, dan `saldoPoin(Transaksi): ?int`; service melakukan koreksi ledger, controller hanya HTTP (`.../PembatalanController.php:1-70`).

`DashboardController` menyuntik `LaporanQuery`, lalu `meta`, `ringkasan`, `timeSeries`, `revenueUkuran`, `produkTerlaris`, `platform`, `loyalty`, `rfm`, `switch` masing-masing menerima Request laporan dan mengemas JsonResponse; `envelope(string,?string,?string,bool,array,?string,array): JsonResponse` menyatukan metadata respons (`app/Http/Controllers/DashboardController.php:1-180`). Parameter grain/rentang mempengaruhi bucket dan timezone melalui service. Hindari agregasi dashboard di controller.

`LaporanKasirController::__construct(LaporanKasirQuery)` menyuntik query; `index(LaporanKasirRequest): JsonResponse` memberi agregat per kasir (`app/Http/Controllers/LaporanKasirController.php:1-40`). `PengaturanLoyaltyController` punya `show/update/katalog/storeKatalog/destroyKatalog/updateKatalog`; helper `kodeUnik`, `ejaanUkuran`, `payloadPengaturan`, `payloadItem`, `rupiahPerPoinEfektif` membentuk katalog/settings. `PengaturanTokoController` punya `show`, `publik`, `update`, `uploadQris`, `hapusQris`, `qrMenu`; helper memastikan row toko, mengelola berkas dan payload (`app/Http/Controllers/PengaturanTokoController.php:1-150`). Upload harus melalui Request dan validasi file.

`UserController` menjalankan `index/store/update/resetPassword/destroy`; helper menjaga larangan mengunci diri sendiri, manager aktif terakhir, histori dan payload profil (`app/Http/Controllers/UserController.php:1-160`). `ExportController` memanggil exporter untuk laporan, laporan kasir, dan transaksi lalu mengembalikan `BinaryFileResponse` (`app/Http/Controllers/ExportController.php:1-90`). Semua signature rinci ada di deklarasi sumber yang dirujuk; setiap method menerima Request/model yang disebutkan dan return JSON/Resource/file sesuai anotasi.

**Konsep Laravel/PHP yang muncul:** `JsonResponse` adalah respons API eksplisit; `BinaryFileResponse` mengirim file unduhan; constructor injection membiarkan container membangun service; route model binding hanya resolusi model, bukan authorization.
**Jebakan umum:** aturan akses harus ada pada middleware/policy; jangan memindahkan validasi penting dari FormRequest; response publik SoyaScan harus tetap sesuai kontrak.
**Latihan:** 1) Apa beda controller dengan service? 2) Request export laporan manager yang valid menghasilkan jenis respons apa? 3) Apa yang rusak bila role manager dihapus dari route `UserController`?

## Glosarium
**Route model binding:** resolusi parameter URL menjadi Eloquent model. **Resource:** formatter model ke JSON API. **Paginator:** halaman hasil plus metadata. **DI/container:** Laravel menyediakan dependency berdasarkan type hint.

## Kunci Jawaban
Controller hanya menyambungkan HTTP; service memuat aturan bisnis. Export mengembalikan file. Tanpa middleware kasir dapat menjalankan operasi manajemen akun jika tidak ada pemeriksaan lain.
