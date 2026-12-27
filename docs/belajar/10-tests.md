# Belajar tests

### `tests/TestCase.php`
**Peran file:** base PHPUnit/Laravel untuk test yang memakai boot aplikasi. `setUp/tearDown` menyiapkan fixture umum.
**Konsep:** feature test mengirim HTTP request ke aplikasi; unit test memanggil kelas secara langsung; `RefreshDatabase` mengisolasi DB test; assertion menyatakan perilaku yang dijanjikan.

### Unit tests
`Unit/ExampleTest.php` contoh dasar; `DiskonEngineTest.php` memeriksa rumus/pembatasan dan distribusi rupiah; `KodePesananTest.php` memeriksa format/normalisasi kode; `NomorWaTest.php` memeriksa digit, normalisasi dan kandidat pencarian. Metode `test_*(): void` menjalankan arrange → act → assert. Contoh 10% dari Rp10.000 = Rp1.000. Jangan hanya menguji jalur sukses; tambah batas nol, maksimum, serta rounding.

### Feature tests per kelompok
Auth/user: `AuthTest`, `AkunKasirTest` menguji token, role, akun aktif, manager terakhir dan penghapusan histori. Menu/order: `MenuKategoriTest`, `OrderApiTest`, `SoyaScanOpsiMenuTest` menguji kontrak publik dan opsi. POS: `TransaksiDiskonTest`, `TransaksiFilterTest`, `PembatalanTest`, `BatalRedeemTest` menguji nilai/status/transisi. Loyalty: `LoyaltyRedeemTest`, `LoyaltyPlafonTest`, `LoyaltyRewardKustomTest`, `LoyaltyPengaturanTest` menguji earn/redeem, settings dan plafon. Laporan: `DashboardLaporanTest`, `DashboardRevisiTest`, `LaporanProyeksiTest`, `LaporanKasirTest`, `LaporanImportTest`, `ExportPerHalamanTest` menguji query, tanggal, import/export dan idempotensi. Pengaturan/UI: `PengaturanProfilTokoTest`, `BerandaTest`, `CustomerCariTest` menguji profil, halaman dan lookup.

**Bedah fungsi:** test setup membentuk aktor/model; helper private seperti `manager()`, `transaksiLunas()` mengurangi boilerplate; `$this->actingAs()`/`postJson()` memanggil app; `assertStatus`, `assertJsonPath`, `assertDatabaseHas` membuktikan output/side effect. Signature test umumnya `public function test_nama(): void`; test tidak menghasilkan nilai domain (return void).
**Contoh:** `test_bayar_dua_kali_tidak_menggandakan_omzet` mengunci idempotensi; dua request bayar menghasilkan satu proyeksi nilai transaksi.
**Alasan desain:** nama test berbentuk perilaku; fixture eksplisit memudahkan memahami skenario. Alternatif mock semua dependency akan melewatkan integrasi DB/route.
**Jebakan:** test lulus karena setup salah, assertion terlalu umum, tanggal bergantung jam nyata, atau test share state. Jalankan sesuai instruksi proyek `php artisan test` saja.
**Latihan:** 1) Beda unit dan feature? 2) Hasil omzet setelah bayar dua kali? 3) Apa risiko test hanya memeriksa status 200?

## Glosarium
**Arrange-act-assert:** susun kondisi, jalankan aksi, cek hasil. **Fixture:** data test. **Idempotensi:** aksi ulang tidak menggandakan efek. **Assertion:** pemeriksaan hasil.

## Kunci Jawaban
Unit memanggil unit kode, feature menjalankan integrasi aplikasi; omzet satu kali; bug data/izin tetap bisa lolos.
