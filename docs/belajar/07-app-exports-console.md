# Belajar app/Exports dan app/Console

### `app/Exports`
**Peran folder:** mengubah query domain menjadi workbook Excel multi-sheet.
**Konsep Laravel/PHP yang muncul:** concern `FromCollection`, `WithHeadings`, `WithMapping`, `WithTitle`, `WithStyles`, `ShouldAutoSize` milik Laravel Excel; class export memisahkan query, sheet, formatting.

`TransaksiExport.php` menyusun daftar transaksi; `LaporanExport.php` mengorkestrasi sheet time series, revenue ukuran, produk, platform, loyalty, RFM, switch dan ringkasan; `LaporanKasirExport.php` membuat workbook laporan kasir. `Sheets/DetailTransaksiSheet.php`, `RekapKasirSheet.php`, `RingkasanSheet.php`, `TimeSeriesSheet.php`, `RevenueUkuranSheet.php`, `RfmSheet.php`, `SwitchSheet.php`, `SegmenTreatmentSheet.php` masing-masing membentuk data/heading/mapping untuk sheet yang namanya merefleksikan isinya. `Concerns/GayaTabelSoyaCore.php` membagi style tabel/heading.

**Bedah fungsi:** signature pada export Laravel Excel lazim berupa constructor dengan data, `collection(): Collection` atau `sheets(): array`; tiap sheet mengimplementasikan concern sesuai tugas. `map($row): array` memetakan record ke kolom, `headings(): array` menjaga urutan header, `title(): string` memberi nama worksheet. Nilai rupiah harus diformat tanpa mengubah nilai dasar; tanggal perlu WIB. Contoh: satu transaksi lunas Rp20.000 menghasilkan baris detail dengan total sama pada ringkasan.
**Alasan desain:** sheet per topik memudahkan pengguna; alternatif satu sheet lebar sulit dibaca. Filter tanggal/kasir harus diterapkan konsisten pada seluruh sheet.
**Jebakan:** Excel formula injection jika teks user diawali `=`, paginasi UI jangan memotong export, format tanggal salah timezone, dan N+1 saat mapping.
**Latihan:** 1) Fungsi `headings`? 2) Satu transaksi Rp20.000 tampil berapa sebagai total? 3) Apa risiko menghapus filter tanggal pada satu sheet saja?

### `app/Console/Commands`
`ImportLaporan.php` menjalankan importer historis; `ProyeksiUlangLaporan.php` menjalankan projector POS; `SiapkanPreview.php` mengatur konfigurasi preview lokal. Signature command standar `handle(): int` memberi exit code; dependency injection pada handle dilayani container. Proyeksi ulang hanya mengelola prefix `TRX-`, bukan `TR-` historis. `SiapkanPreview` mengubah file konfigurasi/env lokal—jangan menjalankan tanpa memahami target, dan jangan membuka/menyalin rahasia.

**Contoh:** `php artisan laporan:proyeksi-ulang` membangun ulang row POS; hasil seharusnya idempoten. Exit 0 menandakan sukses.
**Jebakan:** command import/proyeksi dapat menulis banyak data; cek koneksi target, transaction boundaries, dan prefix sebelum eksekusi.
**Latihan:** 1) Apa beda importer dan projector? 2) Prefix apa yang aman disentuh projector? 3) Apa yang rusak jika command menghapus row `TR-`?

## Glosarium
**Workbook:** file Excel dengan satu atau lebih worksheet. **Mapping:** transformasi row menjadi kolom. **Idempoten:** pengulangan memberi hasil sama. **Exit code:** status proses command.

## Kunci Jawaban
Header kolom; Rp20.000; laporan antarsheet tidak konsisten.
