## Audit: app/Http/Controllers

### Ringkasan

Audit mencakup 16 controller. Otorisasi manager dipusatkan di route, controller memakai FormRequest tervalidasi, dan resource memuat relasi untuk mencegah N+1 pada respons detail. Risiko utama: endpoint login publik tidak menunjukkan rate limit, pemeriksaan manager aktif terakhir rentan race, dan penghapusan QRIS mendahului penyimpanan perubahan DB.

### Temuan

| # | File:baris | Dimensi | Keparahan | Temuan | Dampak | Saran perbaikan |
|---|-----------|---------|-----------|--------|--------|-----------------|
| 1 | `app/Http/Controllers/AuthController.php:17-35`; `routes/api.php:20` | Keamanan | Tinggi | `login()` memverifikasi password lalu langsung membuat token. Route `POST /login` tidak menyatakan middleware throttle. Tanpa pembatasan request, endpoint publik dapat menerima tebakan kredensial berulang. | Credential stuffing dapat mengambil akun manager/kasir dan membuat token Sanctum. | Tambahkan rate limit login berbasis kombinasi IP dan identitas akun. Kembalikan error generik dan uji respons `429`. |
| 2 | `app/Http/Controllers/UserController.php:68-80,192-224` | Kebenaran | Tinggi | Update akun memeriksa manager aktif lain lewat query `exists()`, lalu menyimpan perubahan secara terpisah. Dua manager dapat serentak menurunkan/nonaktifkan akun satu sama lain setelah masing-masing melihat manager lain masih aktif. | Semua manager dapat menjadi nonaktif; fungsi manager-only terkunci sampai akses DB manual. | Serialisasi perubahan manager dalam transaction dengan penguncian baris/lock khusus yang konsisten sebelum cek dan update. Tambah integration test dua koneksi. |
| 3 | `app/Http/Controllers/PengaturanTokoController.php:89-99,134-139` | Kebenaran | Sedang | `hapusQris()` menghapus file dari disk lebih dulu, lalu mengosongkan `qris_gambar` dan menyimpan model. Jika penyimpanan DB gagal setelah file terhapus, DB tetap menunjuk file yang sudah tidak ada. | QRIS publik mengembalikan URL rusak sampai manager mengunggah ulang. | Simpan perubahan DB dahulu; hapus file lama setelah save berhasil. Jalankan penghapusan file setelah commit dan tangani kegagalan hapus sebagai cleanup tertunda. |

Contoh diff konseptual temuan 1:

```diff
-Route::post('/login', [AuthController::class, 'login']);
+Route::post('/login', [AuthController::class, 'login'])
+    ->middleware('throttle:login');
```

Contoh diff konseptual temuan 2:

```diff
+DB::transaction(function () use ($user, $data) {
+    // Ambil lock bersama untuk operasi perubahan role/status manager.
+    // Muat ulang user dan hitung ulang jumlah manager aktif setelah lock.
+    $this->pastikanMasihAdaManagerAktif($user->fresh(), $data);
+    $user->fresh()->update($data);
+});
```

Contoh diff konseptual temuan 3:

```diff
-$this->hapusBerkas($toko->qris_gambar);
+$lama = $toko->qris_gambar;
 $toko->qris_gambar = null;
 $toko->save();
+$this->hapusBerkas($lama);
```

Contoh di atas konseptual. Lock manager harus mencegah dua request serentak melewati cek yang sama; transaksi DB biasa tanpa lock yang sama belum cukup.

### Yang sudah baik

- Endpoint manager ditaruh dalam grup `auth:sanctum` dan `role:manager`; controller tidak mengandalkan parameter request untuk menentukan role (`routes/api.php:45-46,118-191`).
- Login mengembalikan pesan yang sama untuk email/password salah dan memeriksa akun nonaktif sebelum membuat token (`app/Http/Controllers/AuthController.php:17-35`). Update profil/password hanya memakai field tervalidasi (`:51-68`).
- `CustomerController` eager-load loyalty, membatasi jumlah hasil, mengikat nilai pada `whereRaw`, dan meng-escape pola cari (`app/Http/Controllers/CustomerController.php:17-59`).
- Endpoint publik status SoyaScan hanya mengembalikan `status`, bukan nama, nomor WA, atau detail transaksi (`app/Http/Controllers/OrderController.php:71-110`); ini sejalan dengan kontrak v1 (`docs/kontrak-api-v1.md`, bagian status order).
- Order response memuat menu sekali melalui relasi, lalu membentuk item response dari data tersebut (`app/Http/Controllers/OrderController.php:18-49`).
- Endpoint item mencari detail melalui relasi transaksi, sehingga ID item dari transaksi lain ditolak (`app/Http/Controllers/TransaksiItemController.php:73-105`).
- QRIS menerima gambar JPG/JPEG/PNG dengan batas 2 MB (`app/Http/Requests/UploadQrisRequest.php:16-25`); controller menyimpan melalui disk `public` dan menghapus file lama hanya setelah upload baru tersimpan di DB (`app/Http/Controllers/PengaturanTokoController.php:71-86`).
- User manager memakai data tervalidasi, menghapus token setelah password reset/nonaktif, melindungi akun sendiri, dan mempertahankan histori kasir (`app/Http/Controllers/UserController.php:53-140,161-224`).
- Pembatalan dan laporan kasir menggunakan eager loading serta pagination pada daftar global (`app/Http/Controllers/PembatalanController.php:61-93`).

### Tes yang kurang

- Tidak ditemukan tes rate limit untuk login berulang dari IP/akun yang sama (`tests/Feature/AuthTest.php`).
- Tidak ditemukan tes konkurensi yang menonaktifkan/menurunkan dua manager terakhir secara bersamaan (`tests/Feature/AkunKasirTest.php`).
- Tidak ditemukan tes kegagalan save pengaturan toko setelah file QRIS dihapus, termasuk pemeriksaan file tetap dapat diakses (`tests/Feature/PengaturanProfilTokoTest.php`, `tests/Feature/SoyaScanOpsiMenuTest.php`).
- Tes bayar kedua berjalan berurutan; tidak menguji dua request bayar simultan (`tests/Feature/LoyaltyRedeemTest.php:185-201`). Ini terkait jalur controller pembayaran dan race yang dicatat pada audit `app/Services`.

### Pertanyaan untuk Monica

- Apakah ada rate limit login di reverse proxy/hosting yang tidak tercatat di repo? Jika ya, catat konfigurasi dan batasnya agar perlindungan dapat diverifikasi.
- Apakah penghapusan file QRIS harus gagal tertutup bila object storage tidak dapat dihapus, atau cukup dicatat untuk cleanup ulang?
- Apakah pengelolaan manager pernah dilakukan serentak oleh lebih dari satu manager? Aturan minimum satu manager aktif tetap perlu perlindungan atomik walau frekuensinya rendah.
