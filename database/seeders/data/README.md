# Canonical Laporan CSV Dataset (`database/seeders/data`)

Folder ini berisi 4 file CSV historis kanonik yang dibaca oleh `App\Services\LaporanImporter` (`php artisan laporan:import` / `Database\Seeders\LaporanSeeder`).

## Konvensi Format

- Encoding: **UTF-8 (tanpa BOM)**
- Line ending: **`LF` (`\n`) dengan trailing newline di akhir file**
- Jangan menimpa file-file ini dengan ekspor lama (13 kolom / 9 kolom / 8 baris / 33 baris).

## Daftar File & Checksum

| File | Baris × Kolom | Ukuran (bytes) | SHA-256 |
| --- | --- | --- | --- |
| `Data_Transaksi_Bersih.csv` | 882 × 15 | 95025 | `71d37cee1003a94d0d586993cc89a930e0b1821bd87e8aa5305cbab7fa0beb09` |
| `Data_Revenue_Ukuran.csv` | 6 × 5 | 236 | `1e7155d5eb88b8f2bdb52ae816ae8e0bc689a199e896726777cef925977d9360` |
| `Data_RFM_Pelanggan.csv` | 345 × 12 | 16611 | `07382e7460f6dd62502a7f1ebaaa7ad23459bc4cc4e463852fe7599cb7ba678b` |
| `Data_Switch_Ukuran.csv` | 35 × 10 | 4333 | `9aaf9e80f673e9dcb4c34b915b8ecf0e74d27344d1c3f7782d72092df0d63979` |

## Metrik Terverifikasi

### 1. `Data_Transaksi_Bersih.csv` (882 × 15)

- Kolom: `ID Transaksi`, `Tanggal`, `Platform`, `Nama Pelanggan`, `No WhatsApp`, `Nama Produk`, `Rasa`, `Ukuran`, `Jumlah (pcs)`, `Harga Satuan (Rp)`, `Total (Rp)`, `Poin Loyalty`, `Catatan`, `Hari`, `Urutan_Hari`.
- `LaporanImporter::SPEC` memetakan 13 kolom; `Hari` dan `Urutan_Hari` diabaikan saat impor.
- Cakupan waktu: **52 tanggal aktif** (`2026-06-01`–`2026-07-30`).
- Total keseluruhan: **1.078 pcs**, **Rp 26.257.000**, **21.192 poin**, **345 nama pelanggan unik**.
- `No WhatsApp`: **0/882 terisi** (seluruh baris kosong).
- Pemisahan berdasarkan `Catatan`:
  - Minuman (`Catatan` kosong): **657 baris**, **752 pcs**, **Rp 21.192.000**, **21.192 poin** (aturan `total // 1000`, 0 selisih).
  - Non-minuman (`Catatan = "Non-minuman"`): **225 baris**, **326 pcs**, **Rp 5.065.000**, **0 poin** (`Cup`: Rp 4.785.000; `Pack`: Rp 280.000).
- Breakdown bulanan:
  - Juni 2026: **419 baris**, **526 pcs**, **Rp 12.831.000**, **10.466 poin**.
  - Juli 2026: **463 baris**, **552 pcs**, **Rp 13.426.000**, **10.726 poin**.
- Pemeriksaan duplikat (atribut identik kecuali `ID Transaksi`): **1 pasangan** — `TR-JUL2026-0429` dan `TR-JUL2026-0432` (`2026-07-01`, `QRIS`, pelanggan disamarkan `A***`, `Soya Dark Choco`, 1 pcs, Rp 29.000).
- Kolom `Platform` mencampur metode pembayaran (`Tunai`, `QRIS`, `Transfer`) dan kanal pengiriman (`GrabFood`, `ShopeeFood`, `GoFood`).

### 2. `Data_Revenue_Ukuran.csv` (6 × 5)

- Kolom: `Ukuran`, `Jumlah_Terjual`, `Total_Revenue`, `Jumlah_Transaksi`, `Rata_rata_Transaksi`.
- Cakupan **khusus minuman**: **752 pcs**, **657 transaksi**, **Rp 21.192.000** (`Reguler`, `Large`, `1000 ml`, `250 ml`, `500 ml`, `Hot`).
- **Tidak mencakup** item non-minuman (`Cup` Rp 4.785.000 dan `Pack` Rp 280.000).

### 3. `Data_RFM_Pelanggan.csv` (345 × 12)

- Kolom: `Nama Pelanggan`, `Recency`, `Frekuensi_Kedatangan`, `Total_Pcs_Dibeli`, `Monetary`, `Total_Poin_Loyalty`, `Frequency`, `R_Score`, `F_Score`, `M_Score`, `RFM_Total`, `Segmen`.
- Tanggal acuan `Recency`: **`2026-07-31`** (`max(Tanggal) + 1 hari`).
- Distribusi segmen:
  - `Pelanggan Baru`: **122** (Rp 3.399.000)
  - `Butuh Perhatian`: **108** (Rp 9.813.000)
  - `Potensial`: **94** (Rp 6.961.000)
  - `Loyal`: **21** (Rp 6.084.000)
- `Frekuensi_Kedatangan` dihitung dari **jumlah baris transaksi** (0 selisih terhadap baris), bukan tanggal unik (**185 selisih** terhadap distinct dates).
- Kolom `Frequency` (float) mengikuti rumus `round(0.6 * Frekuensi_Kedatangan + 0.4 * Total_Pcs_Dibeli, 1)` (0 selisih).

### 4. `Data_Switch_Ukuran.csv` (35 × 10)

- Kolom: `Nama Pelanggan`, `Rasa Favorit`, `Ukuran Saat Ini`, `Beli Reguler (pcs)`, `Beli Large (pcs)`, `Beli Botol (pcs)`, `Total Transaksi`, `Qty per Kunjungan`, `Total Belanja (Rp)`, `Rekomendasi`.
- Ringkasan: **27 `Reguler`**, **8 `Large`**, total belanja **Rp 4.158.000**.
- Bandingkan dengan perhitungan live `App\Services\SwitchQuery`: aturan seragam (`botol == 0 && max(reguler, large) >= 3`, non-minuman dikeluarkan, `Hot` digabung `Reguler`) menghasilkan **40** pelanggan (31 `Reguler`, 9 `Large`, Rp 4.472.000), mencakup seluruh 35 baris CSV ditambah 5 pelanggan lain yang memenuhi syarat.

## Batasan Impor & Perlindungan PII

- `LaporanImporter` **tidak** membuat atau mengisi baris di tabel `customer` atau `loyalty`; data hanya diimpor ke 4 tabel `laporan_*`.
- Nama pelanggan di file CSV tidak disamarkan untuk menjaga kompatibilitas agregasi dan pengujian impor historis. **Dilarang** menuliskan nama pelanggan asli dari CSV ke dalam README, laporan, grafik, atau dokumentasi publik — selalu gunakan agregat, pola anomali, atau inisial tersamar (contoh: `A***`, `D***`, `N***`).
