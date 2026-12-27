# Belajar app/Services

Urutan materi bergerak dari aturan kecil ke alur yang menggabungkan layanan. Contoh angka memakai rupiah bulat dan tanggal memakai WIB jika menyentuh tanggal. Fakta kode diberi path dan baris; alasan tambahan ditandai **Alasan desain**.

## Dasar perhitungan dan transaksi

### `app/Services/DiskonEngine.php`

**Peran file:** `TransaksiService` dan `LoyaltyService` memanggil engine ini untuk menghitung diskon, lalu menulis hasilnya ke item transaksi.

**Konsep Laravel/PHP yang muncul:**

- `match` memilih hasil berdasarkan nilai tepat dan mengembalikan nilai; berbeda dari `switch`, cabang tidak jatuh ke cabang berikutnya (`DiskonEngine.php:18-36`).
- `ApiException` adalah exception domain yang membawa kode dan HTTP status untuk renderer API (`:3`, `:25-33`).
- Typed parameter dan typed array-shape PHPDoc menjelaskan tipe runtime dan bentuk array hasil (`:18-23`).

**Bedah fungsi:**

- `hitung(int $subtotal, string $tipe, int $nilai, ?int $maksPotongan = null): array` (`:18`). `?int` berarti integer atau `null`; `null` mempertahankan diskon manual tanpa plafon. `match` memilih preset/persen/nominal; tipe lain melempar 422; hasil lalu melewati `batasi()`.
- `batasi(array $hasil, ?int $maksPotongan): array` (`:43`): bila plafon null atau potongan belum melewati plafon, kembalikan hasil. Bila lewat, hasil diubah menjadi nominal, `diskon_persen = 0`. Contoh Rp50.000 × 20% = Rp10.000, plafon Rp5.000 menghasilkan potongan Rp5.000 nominal (`:43-52`).
- `preset(int $subtotal, int $nilai): array` (`:55`) hanya menerima 10, 20, 50 dengan `in_array(..., true)` agar perbandingan tidak longgar; lalu memanggil `persen()` (`:57-68`).
- `customPersen(int $subtotal, int $nilai): array` (`:71`) menerima 0–100; angka di luar rentang menjadi 422 (`:73-84`).
- `customNilai(int $subtotal, int $nilai): array` (`:87`) menolak negatif dan nilai melebihi subtotal; contoh subtotal Rp40.000, nilai Rp45.000 ditolak (`:89-108`).
- `distribusi(array $itemSubtotals, int $nominal): array` (`:112`) membagi diskon proporsional dengan `intdiv`; pembulatan bawah menghasilkan sisa, lalu item terakhir menerima sisa agar jumlah bagian sama persis dengan nominal (`:119-138`). Contoh Rp10.000 dibagi subtotal Rp20.000 dan Rp30.000: Rp4.000 dan Rp6.000.
- `persen(int $subtotal, int $persen): array` (`:142`) memakai `round()` lalu cast integer, sehingga Rp17.000 × 10% menjadi Rp1.700 (`:144-148`).

**Kenapa ditulis begini:** aturan hitung dipusatkan agar API kasir dan redeem memakai pembulatan sama. Docs desain menyebut rupiah selalu integer; hindari `float` sebagai nilai simpanan. Alternatifnya, hitung diskon tersebar pada controller, tetapi itu mudah membuat aturan berbeda. Jebakan: jangan menghapus pembagian sisa pada item terakhir; total diskon dapat selisih beberapa rupiah.

**Latihan:** (1) Mengapa `in_array` memakai argumen `true`? (2) Berapa diskon 20% dari Rp25.000 dengan plafon Rp4.000? (3) Apa rusak jika baris `$sisa -= $bagian` dihapus?

### `app/Services/TransaksiService.php`

**Peran file:** controller transaksi memakai service ini untuk menjaga total transaksi selaras dengan detail dan diskon (`TransaksiService.php:17-163`).

**Konsep Laravel/PHP yang muncul:** constructor property promotion menyimpan dependency sekaligus mendeklarasikan property; `readonly` mencegah dependency diganti; Eloquent relationship query; `forceFill()` melewati `$fillable` untuk penulisan internal yang disengaja.

**Bedah fungsi:**

- `__construct(private readonly DiskonEngine $diskonEngine)` (`:15`). Laravel Container membuat dan menyuntikkan `DiskonEngine` otomatis.
- `recalculateTotals(Transaksi $transaksi): Transaksi` (`:17`) membaca detail, mendeteksi diskon persen maksimum, hitung ulang persen dengan plafon transaksi, atau mempertahankan diskon nominal yang dibatasi subtotal (`:19-43`). Contoh subtotal Rp50.000, diskon 20%, plafon Rp5.000 menghasilkan total Rp45.000.
- `terapkanDiskon(Transaksi $transaksi, string $tipe, int $nilai, ?int $maksPotongan = null): Transaksi` (`:48`) menolak transaksi yang sudah redeem, menjumlahkan subtotal, meminta hasil ke engine, menulis diskon item, lalu menyimpan total (`:55-69`). Diskon manual tidak membawa plafon; redeem boleh meneruskan plafon.
- `pastikanPending(Transaksi $transaksi): void` (`:73`) hanya mengizinkan status `pending`; status lain menghasilkan 409 (`:75-83`).
- `generateKodePesanan(): string` (`:89`) meneruskan pembuatan kode ke `KodePesanan::berikutnya()` (`:95`).
- `findOrCreateCustomer(?array $data): ?Customer` (`:97`) mengembalikan null untuk walk-in; selain itu nomor WA dinormalisasi, input kosong ditolak, customer dicari/dibuat dari WA, lalu baris loyalty dibuka (`:102-117`).
- `tulisHasilDiskon(Collection $items, array $hasil): void` (`:122`) memilih jalur persen atau nominal berdasarkan hasil engine.
- `tulisDiskonPersen(Collection $items, int $persen): void` (`:133`) mengulang detail dan menyimpan nilai diskon hasil pembulatan per item (`:135-141`).
- `tulisDiskonNominal(Collection $items, int $nominal): void` (`:143`) mengubah collection menjadi `[detail_id => subtotal]`, membagi diskon, lalu menyimpan bagian per item (`:145-156`).
- `simpanTotal(Transaksi $transaksi, Collection $items): Transaksi` (`:158`) menghitung `max(0, subtotal - diskon)` dan menyimpan agregat transaksi (`:160-164`).

**Alasan desain dan jebakan:** satu service menjadi sumber hitung subtotal/total, bukan JavaScript. Diskon persen dihitung ulang saat item berubah agar plafon redeem tetap berlaku. Method tulis item satu per satu; bila ada exception di tengah, tanpa transaction pemanggil dapat meninggalkan nilai parsial. Jangan memindahkan pengecekan `kode_redeem` setelah diskon ditulis.

**Latihan:** (1) Mengapa diskon nominal perlu dibagi ke tiap detail? (2) Subtotal Rp12.000 dengan diskon nominal Rp2.000 menghasilkan total berapa? (3) Apa risiko menghapus `pastikanPending()` dari `terapkanDiskon()`?

### `app/Services/OrderService.php`

**Peran file:** `OrderController@store` meneruskan payload publik SoyaScan ke service ini untuk memvalidasi item dan menyimpan pesanan (`OrderService.php:20-75`).

**Konsep Laravel/PHP yang muncul:** `DB::transaction()` commit bila closure sukses dan rollback bila exception; closure `use` menangkap `$data`, `$noWa`, `$items`; Eloquent `updateOrCreate`; array destructuring; type validation domain.

**Bedah fungsi:**

- `buatOrder(array $data): Transaksi` (`:20`) normalisasi nomor WA, menolak nomor kurang dari 8 karakter, validasi semua item sebelum membuka transaksi DB, lalu membuat customer/loyalty/transaksi/detail dalam satu closure (`:22-75`). Harga berasal dari DB menu, bukan request. Contoh menu Rp20.000 qty 2 menghasilkan subtotal dan total Rp40.000.
- `validasiItems(array $items): array` (`:79`) menolak daftar kosong; setiap qty harus numerik, integer, minimal 1; menu harus ditemukan dan aktif; opsi sugar/ice diperiksa `OpsiMinuman::pastikanBoleh`; hasilnya tuple `[Menu, qty, sugar, ice]` (`:81-111`).

**Alasan desain:** docs `kontrak-api-v1.md` mengunci respons publik, dan harga client tidak dipercaya. Service melakukan validasi domain yang sengaja longgar di `StoreOrderRequest`, supaya kode error `qty_invalid`/`menu_tidak_tersedia` konsisten (`StoreOrderRequest.php:25-42`). Alternatif menggabungkan item sama dipilih atau tidak? Di sini tiap item tetap dibuat sebagai detail; jangan mengubah bentuk kontrak tanpa cek docs. Jebakan: `is_numeric('2.5')` true, tetapi perbandingan `(int) $qty != $qty` menolaknya.

**Latihan:** (1) Mengapa validasi item dilakukan sebelum membuat customer? (2) Menu Rp17.000 qty 3, berapa total? (3) Apa rusak jika `DB::transaction()` dihapus lalu pembuatan detail kedua gagal?

### `app/Services/LoyaltyService.php`

**Peran file:** `TransaksiController` dan `LoyaltyController` memakai service ini untuk earn/redeem, sementara `PengaturanLoyaltyController` meminta data harga reward (`LoyaltyService.php:18-301`).

**Konsep Laravel/PHP yang muncul:** DI via Container; `intdiv()` untuk pembagian integer; transaction/row lock; Eloquent `forceFill`; null-safe operator `?->`; named domain exceptions; query builder dan bound parameter.

**Bedah fungsi:**

- `__construct(private readonly TransaksiService $transaksiService)` (`:16`) memasang dependency tanpa `new` manual.
- `earnPoinFor(Transaksi $transaksi): void` (`:18`) keluar bila marker sudah terisi, menghitung `intdiv(total, rupiah_per_poin)`, mengunci saldo, menghanguskan saldo kedaluwarsa, menambah poin, memperpanjang masa berlaku, lalu menulis snapshot rate dan marker (`:20-48`). Contoh total Rp50.000, rate Rp1.000 menghasilkan 50 poin. Docs `pengaturan-loyalty.md` menjelaskan rate sebagai pembagi, bukan pengali. Jebakan: marker dicek pada model yang masuk sebelum transaction; perubahan concurrency wajib memuat ulang transaksi terkunci.
- `redeemPoin(Transaksi $transaksi, string $kodeRedeem): Transaksi` (`:51`) memastikan pending, satu redeem per transaksi, reward aktif, customer ada, lalu dalam transaction mengunci loyalty dan memeriksa saldo. Diskon reward memeriksa subtotal minimum dan memanggil `terapkanDiskon`; gratis menu mencari menu cocok lalu membuat detail reward subtotal nol. Setelah itu saldo dikurangi dan snapshot redeem disimpan (`:53-166`). Contoh 350 poin dipakai: saldo 500 menjadi 150. Jebakan: transaksi juga perlu dikunci dan state diperiksa ulang di dalam transaction untuk mencegah redeem paralel.
- `batalkanRedeem(Transaksi $transaksi): Transaksi` (`:183`) hanya untuk transaksi pending. Transaction mengembalikan poin, memperpanjang kedaluwarsa, menghapus detail hadiah, mengosongkan metadata redeem/plafon, menolkan diskon reward, lalu hitung total ulang (`:203-227`). Contoh poin 100 kembali ke saldo 150 menjadi 250. Jangan menghitung ulang sebelum mengosongkan `maks_potongan`.
- `loyaltyTerkunci(int $customerId): Loyalty` (`:230`) memastikan baris loyalty ada, lalu query ulang dengan `lockForUpdate()` (`:232-236`). Row lock efektif saat DB mendukung transaksi dan tetap dipegang sampai commit.
- `hargaMenuGratis(array $item): ?int` (`:246`) memakai pencari menu yang sama dengan redeem; null berarti menu reward hilang/nonaktif (`:254-256`).
- `rewardDitukar(?string $mulai, ?string $selesai): int` (`:273`) menghitung transaksi dengan poin redeem > 0 kecuali status batal penuh; batas hari dibuat melalui `WaktuToko::awalHari/akhirHari` (`:295-309`). Contoh tanggal WIB 5 Agustus menyertakan waktu UTC yang berada dalam rentang hari lokal tersebut.
- `cariMenuGratis(array $item): ?Menu` (`:292`) membatasi ke menu aktif, membandingkan nama/kategori case-insensitive dengan parameter binding, menyaring ukuran yang diizinkan, lalu memilih ukuran prioritas pertama (`:294-306`).

**Alasan desain dan jebakan:** aturan reward ada di `LoyaltyRedemptionCatalog`, override manager hanya mengubah field yang diizinkan; harga menu gratis dibaca live. Docs `pembatalan-pesanan.md` menetapkan poin redeem kembali utuh bila redemption gugur. Jangan anggap earn dan redeem terjadi pada saat sama: earn saat lunas, redeem saat dipilih. Jangan interpolasi input ke `whereRaw`; nilai harus tetap menjadi parameter binding.

**Latihan:** (1) Apa bedanya earn dengan redeem dalam waktu perubahan saldo? (2) Rate Rp2.000, total Rp49.999 menghasilkan berapa poin? (3) Apa rusak jika `maks_potongan` tidak di-null-kan saat redeem dibatalkan?

## Layanan pembatalan dan proyeksi laporan

### `app/Services/PembatalanService.php`

**Peran file:** `PembatalanController` memanggil service ini untuk membuat dokumen koreksi, mengembalikan/mengurangi poin, mengubah status, dan menyinkronkan laporan (`PembatalanService.php:42-405`).

**Konsep:** constructor property promotion + `readonly`; transaction; `load()` eager loading; row lock; array shape; collection; `forceFill`; strategi sisa-nilai untuk menghindari residu pembulatan.

**Bedah fungsi:**

- `__construct(TransaksiService $transaksiService, LaporanProjector $projector): void` (`:42-46`) menerima dua kolaborator dari Container.
- `batalkan(Transaksi $transaksi, User $user, string $alasan, array $items = []): Pembatalan` (`:52`) menafsirkan array kosong sebagai penuh; validasi status; transaction memuat detail/riwayat pembatalan, mengunci loyalty, menghitung rincian/nilai/poin, membuat dokumen dan item, menetapkan status, lalu menghapus atau sinkron proyeksi (`:54-115`). Contoh 2 item bersih Rp32.000, batalkan 1 item bernilai Rp16.000, total dibatalkan Rp16.000. Docs `pembatalan-pesanan.md` menegaskan ini koreksi omzet, bukan refund uang.
- `pastikanBisaDibatalkan(Transaksi $transaksi, bool $penuh): void` (`:118`) menolak status `batal`; pending hanya boleh dibatalkan penuh (`:120-145`).
- `rincianPenuh(Transaksi $transaksi): array` (`:153`) mengambil sisa qty dan sisa nilai bersih untuk tiap detail (`:158-174`). Ini mencegah item yang sudah habis dibatalkan muncul lagi.
- `rincianSebagian(Transaksi $transaksi, array $items): array` (`:178`) mencari detail hanya dari transaksi tersebut, menghitung qty sisa lintas pembatalan, menolak ID asing/qty berlebih, lalu menghitung nilai (`:181-226`).
- `nilaiSebagian(DetailTransaksi $detail, int $qty, int $sisaQty, int $sudahNilai): int` (`:233`) jika menghabiskan sisa, gunakan nilai sisa tepat; selain itu hitung proporsi nilai bersih dan batasi agar tidak melampaui sisa (`:235-244`). Contoh nilai bersih Rp32.000 dari qty 2, membatalkan satu memberi Rp16.000.
- `nilaiBersih(DetailTransaksi $detail): int` (`:247`) mengurangi `diskon_nilai` dari subtotal dan membatasi minimal nol (`:249-251`).
- `rekapSudahDibatalkan(Transaksi $transaksi): array` (`:255`) menjumlahkan qty/nilai dari semua dokumen lama (`:259-268`).
- `tarikPoinEarn(Transaksi $transaksi, ?Loyalty $loyalty, int $nilaiDibatalkan): int` (`:282`) hanya berjalan bila marker earn ada; menghitung proporsi dengan `floor`, membatasi oleh poin tersisa dan saldo saat ini, lalu menyimpan saldo tidak negatif (`:284-309`).
- `kembalikanPoinRedeem(Transaksi $transaksi, ?Loyalty $loyalty, bool $penuh, array $rincian): int` (`:323`) mengembalikan poin hanya bila pembatalan penuh atau rincian menyentuh item reward; memperpanjang masa berlaku dan mengosongkan metadata redeem (`:325-365`).
- `statusSetelahPembatalan(Transaksi $transaksi, bool $penuh, array $rincian): string` (`:371`) mengembalikan `batal` untuk penuh/semua qty habis; selain itu `batal_sebagian` (`:373-393`).
- `loyaltyTerkunci(Transaksi $transaksi): ?Loyalty` (`:396`) null untuk walk-in, selain itu memastikan row ada lalu mengunci row saldo (`:398-405`).

**Alasan desain dan jebakan:** histori transaksi asli dipertahankan; dokumen koreksi menyimpan siapa, alasan, qty, nilai, dan poin. Jangan gunakan harga satuan mentah untuk omzet koreksi. Jangan menyamakan `poin_ditarik` yang seharusnya dengan yang benar-benar berhasil ditarik. `lockForUpdate` mengunci saldo; konkurensi tetap bergantung pada transaksi DB dan urutan lock konsisten.

**Latihan:** (1) Mengapa pembatalan sebagian pending ditolak? (2) Transaksi 3 item, dua sudah dibatalkan, item terakhir kemudian dibatalkan: status akhir apa? (3) Apa rusak jika `nilaiBersih()` memakai `harga_satuan × qty`?

### `app/Services/LaporanProjector.php`

**Peran file:** transaksi yang lunas atau batal sebagian diproyeksikan menjadi baris `TRX-` di `laporan_transaksi`, sumber yang dibaca dashboard (`LaporanProjector.php:49-215`).

**Konsep:** `loadMissing()` eager loading tanpa menimpa relation yang sudah dimuat; `updateOrCreate()` upsert Eloquent; prefix key; null-safe operator; `WaktuToko`; data projection/snapshot.

**Bedah fungsi:**

- `sinkronkan(Transaksi $transaksi): void` (`:49`) hapus proyeksi jika tidak layak; jika layak, muat relasi, susun baris terkini, hapus kode lama yang tak ada, lalu upsert setiap row (`:51-75`). Pemanggilan berulang menghasilkan kondisi sama.
- `hapus(Transaksi $transaksi): void` (`:78`) menghapus hanya kode dengan prefix transaksi ini (`:83-86`), bukan seluruh laporan.
- `layakDilaporkan(Transaksi $transaksi): bool` (`:89`) mensyaratkan `waktu_lunas` dan status lunas/batal sebagian (`:91-93`).
- `prefix(Transaksi $transaksi): string` (`:95`) menggabungkan `TRX-`, ID transaksi, dan tanda pemisah; contoh id 42: `TRX-42-` (`:97-100`).
- `susunBaris(Transaksi $transaksi): array` (`:103`) hitung pembatalan per item, kasir efektif, tanggal WIB, sisa qty/nilai, snapshot nama/menu/platform, lalu bagi poin ke row (`:105-159`). Reward gratis tetap masuk qty dengan total Rp0. `poin_loyalty` dibagi rata; sisa masuk item terakhir.
- `bagiPoin(array $baris, int $poin): array` (`:161`) membagi integer; contoh 10 poin untuk 3 item menjadi 3, 3, 4 (`:172-181`).
- `poinEfektif(Transaksi $transaksi): int` (`:185`) mengurangi poin earn dengan poin yang ditarik pada pembatalan, batas bawah nol (`:187-191`).
- `rekapPembatalanPerItem(Transaksi $transaksi): array` (`:198`) mengakumulasi qty/nilai lintas dokumen pembatalan (`:202-213`).

**Alasan desain:** docs `update-data-laporan.md` menyatakan dashboard membaca tabel laporan; projector membuat transaksi live ikut muncul tanpa menggandakan setiap query dashboard. Prefix `TRX-` menjaga CSV `TR-` tetap utuh, sebagaimana instruksi domain. Jebakan: jangan ubah projector agar menghapus semua baris terkait tanggal atau kode `TR-`; hindari `whereDate` pada datetime, tanggal projector sudah tanggal WIB.

**Latihan:** (1) Apa beda `loadMissing()` dan `load()`? (2) Poin 11 pada 4 item terbagi bagaimana? (3) Apa rusak jika filter prefix `TRX-` dihapus dari `hapus()`?

## Query transaksi dan laporan

### `app/Services/DaftarTransaksiQuery.php`

**Peran file:** `TransaksiController` dan export membangun query daftar transaksi dari filter yang tervalidasi melalui service ini (`DaftarTransaksiQuery.php:23-159`).

**Konsep:** Eloquent `Builder` composable; clone query agar ringkasan memakai filter sama; closure `where`; `whereHas`; bound `whereRaw`; helper WIB/LIKE.

**Bedah fungsi:**

- `bangun(IndexTransaksiRequest $request): Builder` (`:23`) memanggil empat kelompok filter lalu mengembalikan query yang belum dieksekusi (`:25-32`).
- `ringkasan(Builder $base): array` (`:41`) clone query untuk count/sum dan query detail untuk jumlah qty, sehingga filter daftar dan metadata konsisten (`:46-53`).
- `filterTanggal(Builder $query, IndexTransaksiRequest $request): void` (`:58`) menambahkan batas `created_at` dengan awal/akhir hari WIB (`:63-68`).
- `filterAtribut(Builder $query, IndexTransaksiRequest $request): void` (`:71`) menambah status/sumber/metode, rentang total, dan kondisi redeem hanya bila request mengirim nilai (`:73-95`).
- `filterKasir(Builder $query, IndexTransaksiRequest $request): void` (`:98`) mendukung pembuat, penyelesai, dan alias lama `user_id`; alias memasukkan pembuat hanya bila belum dibayar (`:100-138`).
- `filterPencarian(Builder $query, IndexTransaksiRequest $request): void` (`:141`) melewati query kosong, menyiapkan pola aman, lalu mencocokkan kode, nama customer, atau kandidat WA (`:145-159`).

**Alasan desain/jebakan:** filter tetap di SQL agar tidak memuat seluruh transaksi untuk disaring PHP. `whereRaw` aman karena fragmen tetap dan nilai jadi binding. Jangan pakai `whereDate('created_at')`: timezone app UTC, sedangkan rentang harus WIB (`WaktuToko`).

**Latihan:** (1) Mengapa `bangun()` mengembalikan Builder? (2) `user_id=8` dengan transaksi dibayar user 9 dan dibuat user 8 ikut tampil? (3) Apa rusak jika `clone()` di ringkasan diganti query baru tanpa filter?

### `app/Services/TransaksiHistorisQuery.php`

**Peran file:** controller/export mengubah baris impor CSV `TR-` menjadi bentuk transaksi yang bisa tampil berdampingan dengan transaksi POS (`TransaksiHistorisQuery.php:42-255`).

**Konsep:** query builder pada tabel laporan; pemetaan DTO array; filter SQL dan filter pasca-pengelompokan; tanggal tabel `date`; nilai kompatibilitas.

**Bedah fungsi:**

- `daftar(IndexTransaksiRequest $request): array` (`:42`) keluar cepat bila filter yang dipilih tidak relevan untuk histori; query baris, kelompokkan berdasarkan kode transaksi historis, petakan menjadi format daftar, lalu filter gabungan bila perlu (`:44-113`).
- `ringkasan(array $baris): array` (`:116`) menjumlahkan jumlah transaksi, omzet, dan qty dari hasil histori yang sudah difilter (`:118-126`).
- `relevan(IndexTransaksiRequest $request): bool` (`:129`) menentukan apakah filter status/sumber/metode/redeem/kasir bisa diterapkan pada CSV lama yang tidak memiliki semua atribut POS (`:131-157`).
- `queryTerfilter(IndexTransaksiRequest $request)` (`:160`) membangun query tabel laporan: tanggal, platform, kode, nama/WA dan atribut lain memakai parameter binding (`:162-190`).
- `saringSetelahDikelompokkan(array $baris, IndexTransaksiRequest $request): array` (`:192`) menerapkan filter yang memerlukan data gabungan transaksi setelah grouping (`:194-222`).
- `kasir(LaporanTransaksi $row): ?array` (`:225`) mengembalikan null karena baris historis tak memiliki akun kasir (`:227-234`).
- `metodeBayar(string $platform): ?string` (`:237`) memetakan nilai platform lama ke metode yang dikenal bila dapat dikenali (`:239-242`).
- `waktu(mixed $tanggal): ?string` (`:244`) mengubah tanggal historis menjadi format datetime serialisasi untuk kontrak daftar (`:246-255`).

Contoh: beberapa row `TR-...` untuk kode transaksi yang sama harus menjadi satu transaksi tampilan, sementara nilai detailnya tetap dihitung. Docs peta menyebut `TR-` sebagai impor historis. Jebakan: kolom `tanggal` bertipe SQL `date`, jadi `whereDate()` di sini bukan pemotongan kolom datetime.

**Latihan:** (1) Mengapa histori tidak bisa memakai query transaksi POS? (2) Dua row CSV berkode sama akan tampil sebagai berapa transaksi? (3) Apa rusak jika baris CSV diberi `kasir_pembuat` fiktif?

### `app/Services/LaporanQuery.php`

**Peran file:** dashboard dan export memakai query ini untuk ringkasan, time series, produk, ukuran, platform, loyalty, dan filter kasir (`LaporanQuery.php:58-714`).

**Konsep:** immutable-ish query wrapper dengan `untukKasir`; SQL aggregate; `groupBy`; `Carbon`; grain/bucket; query cloning; `selectRaw` dengan ekspresi tetap.

**Bedah fungsi:**

- `untukKasir(?int $kasirUserId): self` (`:58`) mengembalikan layanan baru/terkonfigurasi dengan batas akun kasir (`:60-66`).
- `resolveWindow(?string $start, ?string $end): array` (`:69`) menyelesaikan rentang eksplisit atau batas data tersedia (`:71-77`).
- `adaData(...): bool` (`:80`) memeriksa keberadaan row dalam rentang (`:82-85`).
- `ringkasan(...): array` (`:88`) mengagregasi omzet, qty, transaksi, pelanggan unik, dan diskon (`:90-108`).
- `timeSeries(..., string $grain): array` (`:111`) mengambil agregasi per bucket, melengkapi periode kosong, dan memakai formatter kalender Indonesia (`:113-154`).
- `timeSeriesHariDalamMinggu(...): array` (`:157`) menggabungkan hari Senin dengan Senin, Selasa dengan Selasa, dst. untuk pola mingguan (`:159-212`).
- `kemunculanHari(string $start, string $end): array` (`:215`) menghitung berapa tanggal kalender tiap nama hari muncul dalam periode; pembagi rata-rata tidak selalu tujuh (`:217-230`).
- `revenueUkuran(..., bool $sembunyikanTidakDiketahui = false): array` (`:233`) group ukuran, hitung qty/revenue, normalkan label dan urutkan ukuran (`:235-288`).
- `revenueGolongan(...): array` (`:291`) kelompokkan hasil ukuran menjadi cup/botol/lainnya melalui Support, hitung rasio dan optionally sembunyikan tak diketahui (`:293-325`).
- `tempelPersenGolongan(array $hasil): array` (`:328`) menghitung persen per kelompok dengan penjagaan pembagi nol (`:330-351`).
- `urutkanPerGolongan(array $hasil): array` (`:354`) memakai urutan ukuran domain, bukan alfabetis (`:356-379`).
- `produkTerlaris(...): array` (`:382`) agregasi produk lalu pilih metrik/arah dan batas hasil (`:384-420`).
- `urutkanProduk(array $hasil, string $by, string $arah): array` (`:423`) sort stabil berdasarkan nilai metrik dan tie-break (`:425-463`).
- `tambahMenuTanpaPenjualan(array $hasil): array` (`:466`) memasukkan menu aktif dengan nol penjualan sebelum pembatasan hasil (`:468-494`).
- `kunciProduk(string $nama, ?string $rasa): string` (`:497`) membentuk identitas pengelompokan produk dari nama/rasa (`:499-502`).
- `platform(...): array` (`:505`) menghitung omzet/transaksi per platform dan menjaga label tidak diketahui (`:507-533`).
- `loyalty(..., int $limit): array` (`:536`) mengurutkan pelanggan berdasarkan poin historis dan memberi batas jumlah (`:538-555`).
- `base(...): Builder` (`:558`) membuat query dasar, menerapkan tanggal `date` dan filter kasir jika disetel (`:560-573`).
- `bucketKey(Carbon $tanggal, string $grain): string` (`:576`) mengubah tanggal menjadi kunci harian/mingguan/bulanan (`:578-590`).
- `bucketKosong(string $key, string $grain): array` (`:593`) membuat bucket nol untuk gap time series (`:595-611`).
- `awalBucket(string $key, string $grain): Carbon` (`:614`) parse awal bucket berdasarkan grain (`:616-629`).
- `isiPeriodeKosong(array $buckets, ?string $start, ?string $end, string $grain): array` (`:632`) mengisi tanggal/periode tanpa row supaya grafik tidak melompat (`:634-683`).
- `gabungBucketTidakDiketahui(...): array` (`:686`) menyatukan row dengan tanggal/ukuran yang tak dapat dipastikan sesuai kontrak hasil (`:688-714`).

Contoh: jika Senin 3 Agustus revenue Rp100.000 dan Senin 10 Agustus Rp50.000, grain hari-dalam-minggu memberi Senin Rp150.000; hari tanpa data tetap bisa bernilai 0. Docs `kontrak-dashboard-v1.md` menentukan arti tiap metrik. Jebakan: jangan samakan jumlah baris item dengan jumlah transaksi kecuali kontrak metrik menyebutnya; gunakan WaktuToko untuk datetime.

**Latihan:** (1) Mengapa bucket kosong perlu dikirim? (2) Jika hari Senin muncul dua kali dengan revenue Rp100.000 dan Rp50.000, berapa agregatnya? (3) Apa rusak jika `kemunculanHari()` selalu membagi tujuh?

### `app/Services/LaporanKasirQuery.php`

**Peran file:** `LaporanKasirController` dan Excel memakai agregat per kasir, metode bayar, diskon, poin, dan pembatalan (`LaporanKasirQuery.php:49-300`).

**Konsep:** Builder vs Collection; `withSum`; waktu pelunasan sebagai tanggal penjualan; aggregation map; fallback nama snapshot; WaktuToko.

**Bedah fungsi:**

- `laporan(?string $mulai, ?string $selesai): array` (`:49`) membangun transaksi, group per kasir, menambah akun tanpa transaksi bila sesuai hasil, lalu menyusun meta (`:51-84`).
- `resolveRentang(...): array` (`:87`) melengkapi batas tanggal yang kosong dari data aktual (`:89-101`).
- `transaksiTerhitung(...): Collection` (`:104`) memuat transaksi yang benar-benar lunas atau batal sebagian dalam rentang waktu pelunasan, dengan relasi yang diperlukan (`:106-121`).
- `basisTerhitung(...): Builder` (`:124`) membuat filter SQL berdasarkan `waktu_lunas` memakai batas WIB (`:126-141`).
- `tanggalWib(mixed $waktu): ?string` (`:144`) meneruskan datetime menjadi tanggal toko (`:146-154`).
- `pembatalanDiproses(...): Collection` (`:157`) mengelompokkan pembatalan berdasarkan akun pemroses dan rentang waktu (`:159-178`).
- `baris(int $userId, Collection $grup): array` (`:181`) menghitung omzet/qty/metode/poin/diskon per kasir; nilai pembatalan dijumlahkan terpisah dari penjualan (`:183-240`).
- `barisKosong(int $userId, ?string $nama): array` (`:243`) memberi struktur nol agar response konsisten (`:245-269`).
- `meta(array $baris, ?string $mulai, ?string $selesai): array` (`:272`) menjumlahkan tiap metrik keseluruhan dari baris kasir (`:274-300`).

Contoh: transaksi Rp40.000 dibuat kasir A lalu dibayar kasir B, omzet masuk kasir B karena penjualan dihitung saat pelunasan. Docs `laporan-kasir.md` menyatakan akun penyelesai adalah akun penjualan. Jebakan: pembatalan adalah nilai koreksi, bukan kas keluar/refund.

**Latihan:** (1) Kasir mana menerima omzet bila pembuat berbeda dari penyelesai? (2) Omzet Rp80.000 dengan pembatalan Rp16.000: apakah Rp16.000 ditambahkan sebagai revenue? (3) Apa rusak bila filter memakai `created_at` alih-alih `waktu_lunas`?

### `app/Services/RekapKasirHarian.php`

**Peran file:** sheet rekap menggabungkan transaksi POS dengan histori CSV menjadi rekap harian per kasir (`RekapKasirHarian.php:55-300`).

**Konsep:** associative array akumulator; parameter by-reference `&`; helper merge; parsing kode TR/TRX; SQL aggregate per tanggal.

**Bedah fungsi:**

- `baris(?string $start, ?string $end, ?int $kasirUserId = null): array` (`:55`) mulai dari histori, tempelkan data POS, kelompokkan per tanggal, lalu hitung total per tanggal dan keseluruhan (`:57-95`).
- `kelompokkanPerTanggal(array $rekap): array` (`:98`) mengatur ulang baris ke struktur tanggal -> kasir (`:100-108`).
- `dariLaporan(...): array` (`:111`) mengquery row laporan, memfilter tanggal/kasir dan mengelompokkan menurut kode transaksi historis agar satu transaksi item tidak terhitung berkali-kali (`:113-170`).
- `kunciTransaksi(string $kode): string` (`:173`) menghapus suffix item dari kode `TR-` untuk menghasilkan key transaksi (`:175-188`).
- `tempelkanDataPos(array &$rekap, ...): void` (`:191`) menambahkan POS ke accumulator berdasarkan waktu lunas serta akun kasir efektif (`:193-231`). `&` berarti perubahan langsung pada array pemanggil.
- `batasiWaktu(mixed $query, string $kolom, ?string $start, ?string $end): void` (`:234`) menambahkan batas tanggal pada query builder secara dinamis dari nama kolom internal tetap (`:236-244`).
- `kosong(string $tanggal, string $kasir, ?int $kasirUserId = null): array` (`:247`) membuat struktur metrik nol (`:249-267`).
- `akumulasi(array &$total, array $baris): void` (`:270`) menambah angka baris ke total accumulator (`:272-282`).
- `lengkapi(array $baris): array` (`:285`) memastikan field metode tunai/QRIS dan nilai default selalu ada (`:287-300`).

Contoh: transaksi POS 2 item dengan kode sama dihitung satu transaksi tetapi qty dua. Kolom revenue tetap jumlah bersih. Jebakan: jangan menghapus identitas transaksi unik saat menjumlah row item.

**Latihan:** (1) Apa arti `&$rekap`? (2) Dua item Rp20.000 pada satu kode, jumlah transaksi berapa? (3) Apa rusak bila kode item dianggap masing-masing satu transaksi?

## Import, segmentasi, dan analitik

### `app/Services/LaporanImporter.php`

**Peran file:** command/seeder mengirim file CSV ke importer untuk mengganti isi tabel laporan dengan pemetaan header bernama (`LaporanImporter.php:13-227`).

**Konsep:** `private const` schema mapping; promoted optional constructor; `fgetcsv`; associative maps; batch insert; normalisasi header.

**Bedah fungsi:**

- `__construct(private ?string $dir = null)` (`:80`) menerima folder override; null memakai lokasi data seeder.
- `import(): array` (`:88`) mengulang spesifikasi tabel, mengimpor satu CSV dan mengembalikan jumlah row per tabel (`:90-100`).
- `importSatu(array $spec): int` (`:102`) membuka file, membaca header, memetakan indeks nama kolom, truncate target, lalu membaca/memetakan row dan memasukkan batch (`:104-150`).
- `petakanHeader($handle, string $file, array $kolom): array` (`:153`) membaca header CSV, normalisasi huruf/spasi, mengabaikan kolom ekstra, dan melempar error bila kolom wajib hilang (`:155-197`).
- `petakanBaris(array $row, array $indeks, array $kolom): array` (`:200`) memetakan cell ke nama field tujuan dan cast sesuai tipe spesifikasi (`:202-216`).
- `normalisasi(?string $nama): string` (`:219`) lowercase, trim, dan menyamakan spasi untuk pencocokan header (`:221-227`).

Contoh: header `Nama Pelanggan` tetap cocok dengan `Nama Pelanggan`. Docs `update-data-laporan.md` memilih header-based mapping karena urutan CSV dapat berubah. Jebakan: header lolos tidak berarti isi angka benar; cast angka harus divalidasi. `truncate()` dan batch insert tidak berada dalam transaction pada kode saat ini.

**Latihan:** (1) Mengapa mapping memakai nama header? (2) Apa hasil normalisasi `Total_PCS`? (3) Apa risiko truncate sebelum semua row lolos validasi?

### `app/Services/RfmQuery.php`

**Peran file:** dashboard memanggil RFM query untuk mengelompokkan customer berdasarkan recency, frequency, monetary dan treatment (`RfmQuery.php:54-255`).

**Konsep:** dependency injection; percentile/quartile; collection array aggregation; date anchor; deterministic segment rules.

**Bedah fungsi:**

- `__construct(LaporanQuery $laporan)` (`:48`) menyuntikkan akses data laporan.
- `semua(?string $start = null, ?string $end = null): array` (`:54`) mengagregasi, menghitung skor kuartil, memberi segmen, mengurutkan dan membentuk hasil (`:56-104`).
- `segmen(int $frequency, int $rSkor, int $monetary): string` (`:107`) menerapkan aturan segmen berdasar skor/ambang yang ditulis sebagai konstanta (`:109-124`).
- `agregat(...): array` (`:127`) mengelompokkan transaksi per nama pelanggan dan menghitung kunjungan/pcs/monetary/poin (`:129-166`).
- `kunciTransaksi(string $kode): string` (`:169`) membuat satu transaksi dari banyak row item (`:171-187`).
- `tanggalAcuan(?string $start, ?string $end): Carbon` (`:190`) memilih akhir window atau tanggal kini WIB untuk menghitung recency (`:192-205`).
- `skorKuartil(array $nilai): array` (`:208`) menentukan skor relatif untuk setiap nilai R/F/M (`:210-229`).
- `ringkasanSegmen(array $baris): array` (`:232`) menghitung jumlah customer per segmen (`:234-242`).
- `periode(...): ?string` (`:245`) membuat label rentang analisis (`:247-255`).

Contoh: transaksi terakhir 3 hari sebelum tanggal acuan memberi recency 3; skor final tetap mengikuti batas kuartil data, bukan angka tetap. Docs dashboard menyatakan RFM dihitung live dari `laporan_transaksi`, bukan snapshot lama. Jebakan: nama yang sama dapat menggabungkan dua orang; identitas historis tanpa WA perlu keputusan bisnis.

**Latihan:** (1) Apa arti recency lebih kecil? (2) Jika tanggal acuan 10 Agustus dan transaksi terakhir 7 Agustus, recency berapa? (3) Apa bias jika segmen memakai frequency tetapi tidak memperhitungkan pcs?

### `app/Services/SwitchQuery.php`

**Peran file:** dashboard menghasilkan rekomendasi perpindahan ukuran dan rasa favorit dari pembelian historis (`SwitchQuery.php:74-245`).

**Konsep:** aggregate per customer; threshold constants; `usort`; match/lookup mapping; transaction identity normalization.

**Bedah fungsi:**

- `__construct(LaporanQuery $laporan)` (`:68`) menerima query dasar.
- `semua(?string $start = null, ?string $end = null): array` (`:74`) menyaring hasil agregat, menghitung dominan ukuran/qty per kunjungan, menyusun rekomendasi, mengurutkan (`:76-109`). Minimum 3 pcs ditetapkan konstanta.
- `rekomendasi(string $dominan, float $qtyPerKunjungan): string` (`:112`) memilih saran berdasar ukuran dominan dan kebiasaan belanja borongan (`:114-126`).
- `agregat(...): array` (`:129`) membaca row, mengelompokkan item per customer/transaksi, lalu menghitung ukuran, rasa, qty dan belanja (`:131-188`).
- `namaMenu(string $namaProduk): string` (`:191`) menormalkan variasi nama produk untuk agregasi rasa/menu (`:193-198`).
- `terbanyak(array $hitungan): ?string` (`:201`) memilih key dengan hitungan maksimum atau null bila kosong (`:203-212`).
- `kunciTransaksi(string $kode): string` (`:215`) menyatukan detail transaksi dengan kode bersama (`:217-224`).
- `periode(...): ?string` (`:227`) menyiapkan label rentang (`:229-237`).

Contoh: 4 botol dalam satu kunjungan menghasilkan qty/kunjungan 4; threshold borongan 2.0 memberi cabang rekomendasi tersendiri. Docs `segmen-treatment.md` membedakan rekomendasi dari promo otomatis. Jebakan: nama pelanggan adalah grouping key; jangan anggap rekomendasi mengirim pesan sendiri.

**Latihan:** (1) Mengapa ada minimum pcs? (2) 6 pcs pada 2 kunjungan, qty per kunjungan berapa? (3) Apa rusak jika nama ukuran `250 ml` dan `250ml` tidak dinormalisasi?

### `app/Services/TransaksiHistorisQuery.php` dan `app/Services/DaftarTransaksiQuery.php`

Kedua query ini disusun lebih awal karena `TransaksiExport` menggabungkan transaksi hidup dan CSV. Historis hanya merepresentasikan data yang tersedia pada CSV; jangan menganggapnya punya kasir/status detail sama dengan POS (`TransaksiHistorisQuery.php:129-158`). Filter aktif membaca `IndexTransaksiRequest` tervalidasi (`DaftarTransaksiQuery.php:23-32`).

## Glosarium

- **Aggregate:** hasil ringkasan banyak row, misalnya `SUM(total)`.
- **Array shape:** dokumentasi key dan tipe array PHP pada PHPDoc.
- **Binding:** nilai query dikirim sebagai parameter, bukan digabung ke string SQL.
- **Idempoten:** hasil tetap sama bila operasi yang sama dipanggil ulang.
- **Projection:** salinan data transaksi ke bentuk yang cocok untuk query laporan.
- **Row lock:** penguncian record selama transaksi agar penulis lain menunggu.
- **Snapshot:** nilai historis yang disimpan saat kejadian, misalnya harga/rate saat bayar.
- **WIB:** `Asia/Jakarta`, zona tanggal operasional toko.

## Kunci Jawaban

1. **DiskonEngine:** strict comparison mencegah string `'10'` dianggap sama dengan integer `10`; Rp4.000; tanpa pengurangan sisa, item terakhir tidak menerima pembulatan tertunda sehingga total bagian dapat kurang.
2. **TransaksiService:** setiap item perlu menyimpan bagian diskon untuk struk dan laporan; Rp10.000; item/total dapat diubah setelah transaksi bukan pending.
3. **OrderService:** menolak input sebelum membuat customer menghindari data customer/loyalty yatim; Rp51.000; transaksi dan item dapat tersimpan sebagian.
4. **LoyaltyService:** earn terjadi saat lunas, redeem saat reward dipilih; 24 poin; plafon lama dapat tetap membatasi perhitungan setelah redemption dibatalkan.
5. **PembatalanService:** pending masih menentukan tagihan; `batal`; omzet koreksi dapat melebihi nilai bersih yang pernah tercatat.
6. **LaporanProjector:** `loadMissing` menjaga relation yang sudah ada; 3, 3, 5; row historis `TR-` dapat ikut terhapus.
7. **DaftarTransaksiQuery:** Builder dapat ditambah filter dan baru dieksekusi kemudian; ya bila `dibayar_oleh` null dan `user_id` cocok; angka meta tidak memakai filter sama.
8. **TransaksiHistorisQuery:** datanya di tabel laporan CSV; satu transaksi setelah grouping; atribusi kasir akan mengarang histori.
9. **LaporanQuery:** agar sumbu waktu tidak melompati tanggal tanpa transaksi; Rp150.000; rata-rata harian salah untuk periode dengan jumlah Senin berbeda.
10. **LaporanKasirQuery:** kasir penyelesai; tidak, nilai pembatalan dilaporkan terpisah; laporan mengatribusikan transaksi ke waktu pencatatan alih-alih penjualan.
11. **RekapKasirHarian:** referensi array pemanggil berubah; satu transaksi; transaksi satu item terhitung ganda.
12. **LaporanImporter:** posisi kolom berubah tanpa merusak mapping; `total_pcs`; kegagalan parse dapat mengosongkan/merusak isi tabel tujuan.
13. **RfmQuery:** recency kecil berarti transaksi lebih baru; 3 hari; pembeli banyak dalam satu kunjungan dapat salah dinilai kurang aktif.
14. **SwitchQuery:** rekomendasi perlu data minimum agar pola tipis tidak dianggap kebiasaan; 3; varian sama akan terpecah menjadi dua ukuran.
