## Audit: app/Services

### Ringkasan

Audit mencakup 14 file di `app/Services`. Pemisahan layanan, parameter binding, validasi domain, transaksi DB, dan helper WIB umumnya jelas. Risiko terbesar ada pada idempotensi Loyalty yang tidak mengunci ulang baris transaksi; request paralel dapat menggandakan earn atau redeem. Penyimpanan diskon multi-baris dan impor CSV juga belum atomik.

### Temuan

| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| 1 | `app/Services/LoyaltyService.php:18-45,198-234` | Kebenaran | Kritis | `earnPoinFor()` memeriksa `loyalty_applied_at` sebelum DB transaction, lalu mengunci hanya saldo loyalty. Dua request bayar paralel dapat sama-sama melihat marker kosong dan memberi poin dua kali. | Saldo poin naik dua kali untuk satu transaksi; kontrak menyatakan pembayaran idempoten (`docs/kontrak-api-kasir-v1-draft.md`, “POST .../tandai-lunas”). | Di dalam transaction, lock dan muat ulang baris transaksi. Periksa marker dari baris terkunci, lalu simpan marker dan saldo dalam transaksi yang sama. |
| 2 | `app/Services/LoyaltyService.php:51-90,138-150` | Kebenaran | Tinggi | `redeemPoin()` memeriksa status dan `kode_redeem` sebelum transaction/lock. Di dalam transaction, service hanya mengunci saldo customer. Dua redeem paralel untuk transaksi sama dapat melewati pemeriksaan stale dan menambah reward/memotong poin dua kali. | Poin pelanggan hilang dan reward ganda pada satu transaksi; kontrak menjamin satu redeem (`docs/kontrak-api-kasir-v1-draft.md`, “POST .../redeem-poin”). | Lock transaksi di dalam transaction. Validasi ulang status dan `kode_redeem` dari instance terkunci sebelum memproses saldo. |
| 3 | `app/Services/TransaksiService.php:17-45,48-69,133-163` | Kebenaran | Sedang | Penerapan diskon menyimpan nilai tiap item satu per satu, lalu menyimpan `transaksi.total`, tanpa DB transaction. Controller memanggil service langsung (`app/Http/Controllers/TransaksiController.php:157-161`, `TransaksiItemController.php:68-105`). | Error di tengah loop dapat meninggalkan diskon parsial dan total lama. Nilai tagihan tidak sama dengan detail. | Bungkus pembacaan dan seluruh penulisan detail serta total dalam satu `DB::transaction()`. Kunci transaksi saat menghitung ulang. |
| 4 | `app/Services/RfmQuery.php:127-159`; `SwitchQuery.php:129-177`; `LaporanQuery.php:88-104,536-552` | Kebenaran | Sedang | Agregasi customer memakai `nama_pelanggan` sebagai key. Tabel laporan juga punya `no_wa` (`database/migrations/2026_07_16_000001_create_laporan_transaksi_table.php:21-22`), tetapi tidak dipakai sebagai identitas. | Dua customer dengan nama sama dapat tergabung dan mengubah frekuensi, segmen, rasa favorit, atau rekomendasi. | Pakai nomor WhatsApp ternormalisasi bila tersedia. Tetapkan fallback dan penanda identitas tidak pasti untuk data historis tanpa nomor. Tambah tes nama duplikat. |
| 5 | `app/Services/LaporanImporter.php:102-145,200-215` | Kebenaran | Sedang | Importer memvalidasi header sebelum `truncate()` (`:109-115`), tetapi tidak memakai transaction untuk truncate dan batch insert. Nilai angka langsung di-cast ke integer/float (`:200-215`), sehingga nilai rusak dapat berubah menjadi nol. | Gagal saat batch dapat meninggalkan tabel kosong/parsial. Angka salah dapat terlihat sebagai data sah. | Validasi seluruh baris sebelum replace. Impor ke staging, lalu ganti tabel tujuan secara atomik dalam DB transaction. |

Contoh diff konseptual untuk temuan 1:

```diff
 DB::transaction(function () use ($transaksi) {
+    $transaksi = Transaksi::query()->lockForUpdate()->findOrFail($transaksi->id);
+    if ($transaksi->loyalty_applied_at !== null) {
+        return;
+    }
     // Hitung dan simpan saldo serta marker dalam transaksi yang sama.
 });
```

Contoh diff konseptual untuk temuan 2:

```diff
 DB::transaction(function () use ($transaksi, $kodeRedeem, $item) {
+    $transaksi = Transaksi::query()->lockForUpdate()->findOrFail($transaksi->id);
+    $this->transaksiService->pastikanPending($transaksi);
+    if ($transaksi->kode_redeem !== null) {
+        throw new ApiException('transaksi_sudah_redeem', 'Transaksi sudah memakai redeem.', 409);
+    }
     // Lanjutkan redeem setelah memeriksa state terkini.
 });
```

Contoh diff konseptual untuk temuan 3:

```diff
 public function terapkanDiskon(...): Transaksi
 {
+    return DB::transaction(function () use ($transaksi, $tipe, $nilai, $maksPotongan) {
         // Baca detail, tulis diskon semua item, lalu simpan total.
+    });
 }
```

Contoh diff konseptual untuk temuan 5:

```diff
-DB::table($spec['tabel'])->truncate();
-// Masukkan batch langsung ke tabel tujuan.
+DB::transaction(function () use ($spec, $barisTervalidasi) {
+    DB::table($spec['tabel'])->truncate();
+    DB::table($spec['tabel'])->insert($barisTervalidasi);
+});
```

Diff di atas contoh arah perbaikan; impor tetap perlu mempertahankan batching dan validasi seluruh file.

### Yang sudah baik

- `OrderService` memvalidasi nomor WA, item kosong, qty integer positif, menu aktif, dan opsi minuman sebelum menyimpan (`app/Services/OrderService.php:20-45,79-113`). Customer, saldo awal, transaksi, dan item dibuat dalam DB transaction (`:29-75`).
- Nilai dinamis pada `whereRaw` diikat sebagai parameter; fragmen SQL bersifat tetap (`app/Services/DaftarTransaksiQuery.php:141-159`, `TransaksiHistorisQuery.php:160-181`, `LoyaltyService.php:292-301`). Tidak ditemukan interpolasi input user ke SQL pada layanan yang diperiksa.
- `LaporanProjector` memuat relasi sebelum iterasi dan memakai kode prefix POS terpisah (`app/Services/LaporanProjector.php:49-70,95-117`), menjaga baris historis `TR-` tetap utuh sesuai aturan repo. Tes mengunci perilaku ini (`tests/Feature/LaporanProyeksiTest.php:170-204`).
- Batas laporan kasir memakai `WaktuToko` (`app/Services/LaporanKasirQuery.php:124-141,157-169`). `whereDate()` pada layanan laporan diterapkan ke kolom `tanggal` bertipe `date`, bukan datetime (`app/Services/LaporanQuery.php:558-572`, `database/migrations/2026_07_16_000001_create_laporan_transaksi_table.php:19`).
- Query top loyalty memakai `limit()`, dan produk terlaris membatasi hasil setelah memasukkan menu tanpa penjualan (`app/Services/LaporanQuery.php:382-420,466-494,536-552`).
- Importer memeriksa header sebelum truncate dan mengabaikan kolom CSV tambahan (`app/Services/LaporanImporter.php:109-115,153-197`). Tes mencakup pemetaan header dan impor ulang (`tests/Feature/LaporanImportTest.php:73-145`).
- Pembatalan saldo, status, dokumen, dan proyeksi berada dalam DB transaction; saldo loyalty memakai `lockForUpdate()` (`app/Services/PembatalanService.php:52-113,396-405`).

### Tes yang kurang

- Tidak ditemukan tes pembayaran paralel pada transaksi yang sama; tes idempotensi hanya mengirim request kedua secara berurutan (`tests/Feature/LoyaltyRedeemTest.php:185-201`).
- Tidak ditemukan tes redeem paralel pada transaksi sama; tes yang ada menguji alur berurutan (`tests/Feature/LoyaltyRedeemTest.php:148-183`).
- Tidak ditemukan tes dua customer bernama sama dengan nomor WA berbeda untuk RFM, switch, ringkasan, dan top loyalty (`tests/Feature/DashboardRevisiTest.php`, `tests/Feature/DashboardLaporanTest.php`).
- Tidak ditemukan tes rollback tabel tujuan jika import gagal setelah header valid atau setelah batch pertama. Tidak ditemukan tes nilai angka CSV nonnumerik (`tests/Feature/LaporanImportTest.php:73-145`).
- Tidak ditemukan tes kegagalan penyimpanan di tengah pembaruan diskon multi-item (`tests/Feature/TransaksiDiskonTest.php`).

### Pertanyaan untuk Monica

- Apakah data historis tanpa nomor WA boleh dikelompokkan berdasarkan nama, atau perlu ditandai sebagai identitas ambigu?
- Apakah importer harus menolak seluruh file saat menemukan satu angka rusak, atau ada aturan normalisasi angka yang harus dipertahankan?
- Apakah PostgreSQL tersedia untuk integration test dengan dua koneksi dan verifikasi `lockForUpdate()`? Repo menetapkan SQLite lokal dan PostgreSQL production (`AGENTS.md`); deployment tidak diperiksa dalam audit read-only ini.
