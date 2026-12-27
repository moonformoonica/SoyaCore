# Belajar app/Support

Helper domain stateless mengonsentrasikan aturan kecil agar konsisten di API, service, query, dan export.

### `WaktuToko.php`
**Peran file:** pusat konversi timestamp aplikasi UTC ke tanggal operasional WIB (`app/Support/WaktuToko.php:1-100`).
**Konsep:** static utility methods tidak butuh instance; `Carbon` memanipulasi tanggal; `DateTimeInterface` menerima Carbon maupun DateTime.
**Bedah fungsi:** `sekarang(): Carbon`, `tanggalHariIni(): string`, `tanggal(?DateTimeInterface): ?string`, `awalHari(string): Carbon`, `akhirHari(string): Carbon`, `awalMingguIni(): Carbon`, `rentangPreset(string): ?array`. Masukan waktu UTC diproyeksikan ke kalender Asia/Jakarta; jangan memakai `whereDate` untuk kolom timestamp.
**Contoh:** waktu `2026-08-01 18:00 UTC` menjadi tanggal WIB `2026-08-02`.
**Jebakan:** tanggal tanpa konversi timezone bisa masuk hari laporan berbeda.
**Latihan:** 1) Mengapa helper dipusatkan? 2) Tanggal WIB untuk 18:00 UTC? 3) Apa akibat menghapus timezone set?

### Normalisasi input dan kategori
`NomorWa.php`: `normalisasi(string): string`, `digit(string): string`, `kandidatCari(string): array` mengubah variasi nomor ke bentuk konsisten dan kandidat pencarian. `PolaCari.php`: `teks(string): string`, `escape(string): string` menangani input LIKE supaya `%`/`_` tidak menjadi wildcard tak disengaja. `KodePesanan.php`: `berikutnya(): string`, `dariUrutan(int): string`, `normalisasi(string): string`; serialisasi kode jangan dianggap pengganti constraint unik DB. `PlatformPembayaran.php`: `dari(?string): ?string`, `perluDinormalkan(?string): bool`; samakan metode pembayaran ke platform laporan. `GolonganUkuran.php`: `dari`, `kunci`, `semua`, `labelBaku`, `urutan` mengelompokkan ejaan ukuran. Semua method stateless dan mengembalikan nilai baru.

### Menu, loyalty, treatment, kalender
`OpsiMinuman.php`: `daftarSugar`, `daftarIce`, `pemanis`, `keteranganPemanis`, `kodeSugar`, `kodeIce`, `bisaPilihSugar`, `bisaPilihIce`, `pastikanBoleh`, `alasanSugar`, `alasanIce`, `labelSugar`, `labelIce`, `daftar`; memvalidasi pilihan sesuai ukuran dan menampilkan label. `pastikanBoleh(?string ukuran, ?string sugar, ?string ice, string labelMenu): void` melempar error domain jika opsi tidak tersedia. `LoyaltyRedemptionCatalog.php`: `defaults`, `all`, `dariBaris`, `bawaan`, `find`, `kodeTersedia` menyatukan reward bawaan dan DB. `SegmenTreatment.php`: `untuk`, `semua`, `denganJumlah` memasangkan segmen RFM dengan treatment/saran; jangan simpulkan hubungan kausal dari label segmen. `KalenderIndonesia.php`: namaHari/tanggalSingkat/labelHarian/labelMingguan/labelBulanan menerima Carbon dan mengeluarkan label lokal.

### File output/QR
`NamaFileLaporan::susun(string $judul, ?string $mulai, ?string $selesai, ?string $imbuhan=null): string` membentuk nama berkas yang aman dan mudah dikenali. `QrMenu::url(): string`, `svg(int): string`, `png(int): string` membentuk URL/representasi QR; ukuran harus dibatasi di Request. Input ukuran 256 memberi gambar dengan ukuran yang diminta, tetapi format image juga tergantung driver.

**Alasan desain:** satu helper menjadi single source of truth; alternatif menyalin parsing membuat API dan export berbeda. Contoh Rp, tanggal, dan kode harus tetap diuji di unit test.
**Jebakan:** helper tidak menggantikan validasi boundary, database uniqueness, atau encoding output.
**Latihan:** 1) Fungsi `escape` membantu apa? 2) Waktu UTC 18:00 tanggal 1 Agustus jatuh tanggal berapa di WIB? 3) Apa yang rusak jika tiap service punya konversi tanggal sendiri?

## Glosarium
**Stateless:** tidak menyimpan state antarpanggilan. **LIKE wildcard:** `%` cocok banyak karakter, `_` satu karakter. **Timezone:** aturan konversi waktu. **Treatment:** tindakan pemasaran yang dipetakan ke segmen.

## Kunci Jawaban
Mencegah input pencarian menjadi wildcard; 2 Agustus; hasil agregat berbeda antarservice.
