# Belajar app/Models

Model Eloquent memetakan tabel, atribut yang boleh diisi, tipe cast, serta relasi. Baca migrasi sebagai sumber bentuk fisik tabel.

### `app/Models/User.php`
**Peran file:** identitas akun untuk Sanctum dan relasi kasir/manager (`User.php:1-70`).
**Konsep Laravel/PHP yang muncul:** `$fillable` allowlist mass assignment; `casts(): array` menyembunyikan password dan cast boolean/tanggal; `HasApiTokens` memberi token Sanctum.
**Bedah fungsi:** `casts(): array` memetakan atribut ke tipe; return array dipakai Eloquent saat baca/tulis. Relasi dan trait mengikuti konvensi Laravel.
**Contoh:** `is_active=1` dibaca boolean true; password tetap tidak diserialisasi.
**Jebakan:** jangan tambahkan password/token ke output atau `$fillable` sembarangan.
**Latihan:** 1) Apa guna cast? 2) Nilai `is_active=1` terbaca apa? 3) Apa dampak menghapus hidden password?

### `Transaksi.php` dan `DetailTransaksi.php`
`Transaksi` menyimpan header order dan mendefinisikan relasi `customer(): BelongsTo`, `user(): BelongsTo`, `dibayarOleh(): BelongsTo`, `detailTransaksi(): HasMany`, `pembatalan(): HasMany`, `pembatalanItem(): HasManyThrough`; `labelSumber(): string` memberi label channel dan `kasirTerhitung(): ?User` menentukan kasir pelapor (`Transaksi.php:80-150`). Eloquent `belongsTo` berarti FK ada di transaksi; `hasMany` berarti FK ada di anak. `$fillable/$casts` berada sekitar 52-78.
`DetailTransaksi` memiliki `transaksi(): BelongsTo` dan `menu(): BelongsTo`; fillable/casts mencakup snapshot harga, qty, opsi minuman, serta nilai diskon (`DetailTransaksi.php:33-65`). Snapshot menjaga histori meskipun menu berubah.
**Contoh:** qty 2 × Rp5.000 = Rp10.000 sebelum diskon. Jangan menganggap harga katalog terbaru sebagai harga historis.
**Jebakan:** mengubah relasi FK atau snapshot dapat merusak laporan dan histori; eager load untuk daftar.
**Latihan:** 1) Foreign key transaksi ada di sisi mana untuk detail? 2) Harga Rp5.000 qty 2 berapa? 3) Apa yang rusak jika harga detail selalu dihitung dari Menu?

### Model katalog, customer, loyalty, dan koreksi
`Kategori` memiliki `menu(): HasMany`; `Menu` punya `kategori(): BelongsTo` dan `detailTransaksi(): HasMany`, fillable/casts (`Kategori.php:21-27`, `Menu.php:28-49`).
`Customer` mendefinisikan `loyalty(): HasOne` dan `transaksi(): HasMany` (`Customer.php:25-38`). `Loyalty` punya `customer(): BelongsTo`, `sudahKedaluwarsa(): bool`, `poinBerlaku(): int`, `hanguskanBilaKedaluwarsa(): void`, `bukaUntuk(Customer): self` (`Loyalty.php:49-100`). Method status membaca tanggal masa berlaku; mutasi saldo harus dilakukan dalam transaksi terkunci oleh service.
`Pembatalan` punya `transaksi`, `user`, `items`; `PembatalanItem` punya `pembatalan`, `detailTransaksi` (`Pembatalan.php:47-60`, `PembatalanItem.php:36-43`). Ini audit trail, bukan hard delete.
`KatalogRedeem` punya `updatedBy(): BelongsTo`; casts menjaga plafon/metadata bertipe (`KatalogRedeem.php:36-67`).
**Jebakan:** saldo poin dan transaksi adalah uang/nilai bernilai; jangan memutasi dari accessor yang dipanggil saat render.
**Latihan:** 1) `HasOne` apa maknanya pada Customer-Loyalty? 2) Saldo berlaku 10, kedaluwarsa: apa yang harus terjadi? 3) Apa risiko mengganti pembatalan dengan delete?

### Model pengaturan dan proyeksi laporan
`PengaturanToko`: `updatedBy(): BelongsTo`, `current(): self`, `jam(?string): ?string`, `qrisUrl(): ?string` (`PengaturanToko.php:43-75`). `PengaturanLoyalty`: `updatedBy(): BelongsTo`, `current(): self`, `rupiahPerPoin(): int` (`PengaturanLoyalty.php:36-55`). Static `current` mengabstraksi row pengaturan tunggal.
`LaporanTransaksi`, `LaporanRfm`, `LaporanRevenueUkuran`, `LaporanSwitch` adalah model tabel proyeksi/import; deklarasi fillable/casts masing-masing ada di `LaporanTransaksi.php:39-70`, `LaporanRfm.php:33-52`, `LaporanRevenueUkuran.php:27-40`, `LaporanSwitch.php:31-48`. Angka dan tanggal dicast agar konsumsi query/Excel konsisten. `TR-` adalah historis impor, `TRX-` hasil POS—jangan mencampurnya saat re-proyeksi.

**Konsep:** relationship Eloquent membangun query; cast mengubah representasi; fillable membatasi mass assignment; accessor method memberi nilai hasil.
**Latihan:** 1) Apa fungsi `$fillable`? 2) Berapa rupiah untuk 5 poin pada rate Rp1.000/poin? 3) Apa risiko projector menghapus semua prefix termasuk `TR-`?

## Glosarium
**Eloquent:** ORM Laravel. **FK:** foreign key. **Cast:** konversi atribut otomatis. **Mass assignment:** pengisian atribut model sekaligus. **Proyeksi:** bentuk baca yang disusun dari transaksi utama.

## Kunci Jawaban
Allowlist kolom mass assignment; Rp5.000; data historis CSV hilang.
