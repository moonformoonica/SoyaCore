# Ringkasan Audit SoyaCore

Ringkasan ini menyatukan peta proyek dan audit folder 01–11. Urutan temuan mengikuti dampak keamanan, uang/data, lalu kestabilan operasional. Tingkat usaha adalah perkiraan untuk perencanaan, bukan hasil estimasi tim.

## 1. Sepuluh temuan paling kritis

1. **Kritis — earn loyalty dapat tercatat dua kali.** `earnPoinFor()` memeriksa `loyalty_applied_at` sebelum transaksi dan tidak mengunci ulang baris transaksi. Dua pembayaran paralel dapat memberi poin ganda (`app/Services/LoyaltyService.php:18-46`; audit `01-app-services.md`).
2. **Tinggi — login tidak memiliki rate limit aplikasi.** `POST /api/login` terdaftar tanpa throttle, sehingga tebakan kredensial berulang dapat menerbitkan token jika password berhasil ditebak (`routes/api.php:20`; audit `02-app-http-controllers.md`, `08-routes-bootstrap-config.md`).
3. **Tinggi — stored XSS dari data customer/menu/laporan.** Renderer memakai `innerHTML` untuk nilai API yang dapat berasal dari self-order, manager, atau CSV. Sink utama ada pada halaman kasir/transaksi dan SoyaScan/dashboard (`resources/js/kasir/pesanan.js:186-201,375-380,883-901`; `resources/js/manager/transaksi.js:204-235,576-590,707-724`; `resources/js/scan/index.js:182-194`; `resources/js/manager/laporan/index.js:180-220`).
4. **Tinggi — redeem poin dapat diproses ganda.** Status transaksi dan `kode_redeem` diperiksa sebelum lock; hanya saldo loyalty yang dikunci. Dua redeem paralel dapat memotong poin dan menambah reward lebih dari sekali (`app/Services/LoyaltyService.php:51-90,138-150`; audit `01-app-services.md`).
5. **Tinggi — dua manager dapat menonaktifkan/menurunkan satu sama lain.** Pemeriksaan manager aktif terakhir dan penyimpanan perubahan tidak diserialisasi (`app/Http/Controllers/UserController.php:192-224`; audit `02-app-http-controllers.md`).
6. **Tinggi — startup aplikasi menjalankan migration production.** Entrypoint selalu menjalankan `php artisan migrate --force`; perubahan skema berisiko atau kegagalan migration dapat menghambat startup aplikasi (`docker/entrypoint.sh:22-23`; audit `11-deployment.md`).
7. **Sedang — perubahan diskon multi-item tidak atomik.** Detail diperbarui satu per satu, lalu total transaksi disimpan; exception di tengah proses dapat membuat total berbeda dari rincian (`app/Services/TransaksiService.php:17-45,120-163`; audit `01-app-services.md`).
8. **Sedang — impor laporan dapat meninggalkan data kosong/parsial dan menerima angka rusak sebagai nol.** Importer menjalankan `truncate()` sebelum batch insert tanpa transaksi dan langsung melakukan cast nilai numerik (`app/Services/LaporanImporter.php:102-145,200-215`; audit `01-app-services.md`).
9. **Sedang — kegagalan penyimpanan dapat membuat path QRIS yatim.** `hapusQris()` menghapus file sebelum menyimpan `qris_gambar = null`; jika save gagal, DB tetap menunjuk file yang sudah hilang (`app/Http/Controllers/PengaturanTokoController.php:89-99,134-139`; audit `02-app-http-controllers.md`).
10. **Sedang — laporan dapat menggabungkan pelanggan berbeda bernama sama.** Agregasi RFM, Switch, dan laporan memakai nama sebagai kunci meski data dapat memiliki `no_wa` (`app/Services/RfmQuery.php:127-159`; `app/Services/SwitchQuery.php:129-177`; `app/Services/LaporanQuery.php:88-104,536-552`; audit `01-app-services.md`).

Temuan tambahan yang perlu masuk backlog setelah sepuluh prioritas ini: file QRIS belum memiliki penyimpanan persisten yang dinyatakan pada konfigurasi Render (`app/Http/Controllers/PengaturanTokoController.php:75-77`; `render.yaml:4-8`), indeks query transaksi perlu diukur (`database/migrations/2026_07_06_000005_create_transaksi_table.php:18-31`; `app/Services/DaftarTransaksiQuery.php:45-99`), dan export/proyeksi ulang memuat banyak baris ke memori (`app/Exports/TransaksiExport.php:81-86,139-177`; `app/Console/Commands/ProyeksiUlangLaporan.php:29-51`).

## 2. Pola masalah berulang

- **Check-then-act tanpa lock state utama.** Earn, redeem, dan invariant manager aktif melakukan pemeriksaan sebelum perubahan yang aman terhadap request paralel (`app/Services/LoyaltyService.php:18-45,51-90`; `app/Http/Controllers/UserController.php:192-224`).
- **Efek lintas penyimpanan tidak atomik.** Pembaruan beberapa row DB, impor replace, dan penghapusan file QRIS dapat berhenti di tengah sehingga data terkait tidak sinkron (`app/Services/TransaksiService.php:120-163`; `app/Services/LaporanImporter.php:102-145`; `app/Http/Controllers/PengaturanTokoController.php:89-99`).
- **Output teks dinamis belum konsisten di-escape.** Sebagian layar memakai `textContent` atau `escapeHtml`, tetapi beberapa renderer tetap membentuk HTML dari data API (`resources/js/manager/transaksi.js:204-235`; bandingkan `resources/js/manager/loyalty.js:110-118,243-293`).
- **Tes lebih kuat pada alur serial dibanding kondisi paralel/browser.** Audit tidak menemukan tes konkurensi PostgreSQL untuk pembayaran/redeem dan tes browser untuk XSS; login throttle juga belum diuji (`tests/Feature/LoyaltyRedeemTest.php:148-201`; `tests/Feature/AuthTest.php:13-65`; audit `10-tests.md`).
- **Kapasitas data belum dibuktikan di skala produksi.** Export membangun array penuh, proyeksi ulang memuat semua transaksi, dan indeks jalur filter belum dibuktikan dengan query plan (`app/Exports/TransaksiExport.php:81-86,139-177`; `app/Console/Commands/ProyeksiUlangLaporan.php:29-35`; audit `06-database-migrations-seeders.md`, `07-exports-console.md`).

## 3. Rencana perbaikan berurutan

| Urutan | Pekerjaan | Hasil yang dituju | Usaha |
|---|---|---|---|
| 1 | Escape output API pada semua `innerHTML`; utamakan nama customer, menu, catatan, platform, dan data historis. Tambah uji browser untuk payload HTML. | Hilangkan stored XSS lintas halaman kasir, manager, dan SoyaScan. | Sedang |
| 2 | Pindahkan pemeriksaan earn/redeem ke transaksi DB; lock dan muat ulang baris transaksi sebelum memeriksa marker/status, lalu ubah saldo dan transaksi dalam satu transaksi. | Satu pembayaran/redeem paralel hanya berdampak sekali pada poin dan reward. | Sedang |
| 3 | Terapkan rate limiter login berbasis IP dan identitas akun; uji respons 429 serta login sah. | Batasi credential stuffing pada akun manager/kasir. | Kecil |
| 4 | Serialisasi perubahan role/status manager dengan lock bersama, lalu validasi ulang jumlah manager aktif di dalam lock. | Selalu pertahankan minimal satu manager aktif saat perubahan bersamaan. | Sedang |
| 5 | Jadikan diskon multi-item dan importer atomik; validasi seluruh nilai CSV sebelum mengganti data. Simpan perubahan DB penghapusan QRIS dahulu, hapus file setelah commit. | Hindari total/detail parsial, laporan rusak, dan path file yang tidak valid. | Sedang |
| 6 | Pindahkan migration production ke satu release step terkontrol, dengan backup dan pemeriksaan kompatibilitas sebelum service menerima trafik. | Hindari setiap instance web menjalankan migration saat startup. | Sedang |
| 7 | Tentukan object storage/persistent disk untuk QRIS dan buktikan file tetap tersedia sesudah redeploy. | QRIS tetap dapat dimuat setelah container diganti. | Sedang |
| 8 | Konfirmasi aturan identitas data historis tanpa WA; setelah disepakati, ubah agregasi RFM/Switch agar memakai identitas stabil dan uji nama duplikat. | Hindari penggabungan segmen dua customer berbeda. | Besar |
| 9 | Ukur `EXPLAIN ANALYZE` pada PostgreSQL representatif; tambahkan indeks hasil pengukuran dan ubah export/proyeksi besar menjadi chunk/queued bila volume membenarkan. | Jaga respons dan penggunaan memori saat data bertambah. | Besar |
| 10 | Tambahkan integration test concurrency PostgreSQL, browser XSS, kegagalan rollback importer/diskon, dan uji deploy/restart QRIS. | Buktikan perbaikan pada kondisi yang belum dicakup suite saat ini. | Besar |

## 4. Kesiapan production

**Skor: 4/10.** Fondasi fitur dan pemisahan akses cukup matang: route internal memakai Sanctum, mutasi sensitif manager-only, kontrak self-order terdokumentasi, dan feature test mencakup transaksi, loyalty, pembatalan, laporan, serta validasi (`routes/api.php:45-46,118-191`; `docs/kontrak-api-v1.md`; `tests/Feature/TransaksiDiskonTest.php:48-241`; `tests/Feature/OrderApiTest.php:57-344`).

Skor tertahan oleh risiko poin ganda pada race, stored XSS, login tanpa rate limit, dan migration otomatis saat startup (`app/Services/LoyaltyService.php:18-90`; `resources/js/kasir/pesanan.js:375-380`; `routes/api.php:20`; `docker/entrypoint.sh:22-23`). Audit peta mencatat 330 tes lulus dan 22 gagal karena ekstensi `ZipArchive`/GD tidak tersedia; karena itu jalur Excel dan pembuatan QR belum tervalidasi penuh pada lingkungan tersebut (`docs/audit/00-peta-proyek.md:313-315`).

**Kesimpulan:** jangan anggap siap production sebelum temuan 1–6 pada rencana perbaikan ditangani dan pengujian terkait lulus di PostgreSQL/browser dengan ekstensi production tersedia. Skor ini adalah penilaian audit statis, bukan hasil penetration test atau deploy rehearsal.
