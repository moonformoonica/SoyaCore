<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\KategoriController;
use App\Http\Controllers\LaporanKasirController;
use App\Http\Controllers\LoyaltyController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PembatalanController;
use App\Http\Controllers\PengaturanLoyaltyController;
use App\Http\Controllers\PengaturanTokoController;
use App\Http\Controllers\TransaksiController;
use App\Http\Controllers\TransaksiItemController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

// Publik (kontrak v1 self-order, locked: jangan ubah bentuk respons)
Route::get('/menu', [MenuController::class, 'katalog']);
Route::post('/order', [OrderController::class, 'store']);
Route::get('/loyalty/{nomorWa}', [LoyaltyController::class, 'show']);

// Polling tiap 4 detik per pelanggan di WiFi toko (satu IP); 180/menit memuat ~12 pelanggan paralel.
Route::get('/order/{kodePesanan}', [OrderController::class, 'status'])
    ->middleware('throttle:180,1');

// QRIS live untuk SoyaScan (karena `qris_url` di POST /order hanya snapshot saat order dibuat).
Route::get('/toko', [PengaturanTokoController::class, 'publik']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/me', [AuthController::class, 'me']);
    Route::patch('/me', [AuthController::class, 'updateProfil']);
    Route::post('/me/password', [AuthController::class, 'ubahPassword']);

    // Read: kasir & manager (`/menu-internal` flat + nonaktif; `/menu` milik katalog publik v1).
    Route::apiResource('kategori', KategoriController::class)
        ->only(['index', 'show'])
        ->parameters(['kategori' => 'kategori']);
    Route::get('menu-internal', [MenuController::class, 'index']);
    Route::apiResource('menu', MenuController::class)
        ->only(['show'])
        ->parameters(['menu' => 'menu']);

    Route::get('customers/cari', [CustomerController::class, 'cari']);

    // Alur transaksi kasir (kasir & manager)
    Route::apiResource('transaksi', TransaksiController::class)
        ->only(['index', 'store', 'show'])
        ->parameters(['transaksi' => 'transaksi']);
    Route::post('transaksi/{transaksi}/items', [TransaksiItemController::class, 'store']);
    Route::patch('transaksi/{transaksi}/items/{item}', [TransaksiItemController::class, 'update']);
    Route::delete('transaksi/{transaksi}/items/{item}', [TransaksiItemController::class, 'destroy']);
    Route::post('transaksi/{transaksi}/diskon', [TransaksiController::class, 'diskon']);
    Route::post('transaksi/{transaksi}/redeem-poin', [TransaksiController::class, 'redeemPoin']);
    Route::delete('transaksi/{transaksi}/redeem-poin', [TransaksiController::class, 'batalRedeem']);
    Route::post('transaksi/{transaksi}/bayar', [TransaksiController::class, 'bayar']);
    Route::post('transaksi/{transaksi}/tandai-lunas', [TransaksiController::class, 'bayar']);
    Route::post('transaksi/{transaksi}/batal', [TransaksiController::class, 'batal']);

    Route::post('transaksi/{transaksi}/pembatalan', [PembatalanController::class, 'store']);
    Route::get('transaksi/{transaksi}/pembatalan', [PembatalanController::class, 'index']);

    Route::get('pengaturan/loyalty', [PengaturanLoyaltyController::class, 'show']);
    Route::get('pengaturan/loyalty/katalog', [PengaturanLoyaltyController::class, 'katalog']);
    Route::get('pengaturan/toko', [PengaturanTokoController::class, 'show']);

    // Dashboard ringkas untuk kasir & manager.
    Route::prefix('dashboard')->group(function () {
        Route::get('meta', [DashboardController::class, 'meta']);
        Route::get('ringkasan', [DashboardController::class, 'ringkasan']);
        Route::get('produk-terlaris', [DashboardController::class, 'produkTerlaris']);
    });

    // Manager-only
    Route::middleware('role:manager')->group(function () {
        Route::apiResource('kategori', KategoriController::class)
            ->only(['store', 'update', 'destroy'])
            ->parameters(['kategori' => 'kategori']);
        Route::apiResource('menu', MenuController::class)
            ->only(['store', 'update', 'destroy'])
            ->parameters(['menu' => 'menu']);

        Route::patch('pengaturan/loyalty', [PengaturanLoyaltyController::class, 'update']);
        Route::patch('pengaturan/loyalty/katalog/{kode}', [PengaturanLoyaltyController::class, 'updateKatalog']);
        Route::post('pengaturan/loyalty/katalog', [PengaturanLoyaltyController::class, 'storeKatalog']);
        Route::delete('pengaturan/loyalty/katalog/{kode}', [PengaturanLoyaltyController::class, 'destroyKatalog']);

        Route::patch('pengaturan/toko', [PengaturanTokoController::class, 'update']);

        Route::prefix('dashboard')->group(function () {
            Route::get('time-series', [DashboardController::class, 'timeSeries']);
            Route::get('revenue-ukuran', [DashboardController::class, 'revenueUkuran']);
            Route::get('platform', [DashboardController::class, 'platform']);
            Route::get('loyalty', [DashboardController::class, 'loyalty']);
            Route::get('rfm', [DashboardController::class, 'rfm']);
            Route::get('switch', [DashboardController::class, 'switch']);
        });

        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::patch('users/{user}', [UserController::class, 'update']);
        Route::delete('users/{user}', [UserController::class, 'destroy']);
        Route::post('users/{user}/password', [UserController::class, 'resetPassword']);

        Route::get('laporan/kasir', [LaporanKasirController::class, 'index']);
        Route::get('pembatalan', [PembatalanController::class, 'semua']);

        // Di bawah `laporan/` agar tidak bertabrakan dengan `GET transaksi/{transaksi}`.
        Route::get('laporan/export', [ExportController::class, 'export']);
        Route::get('laporan/kasir/export', [ExportController::class, 'kasir']);
        Route::get('laporan/transaksi/export', [ExportController::class, 'transaksi']);

        Route::post('pengaturan/toko/qris', [PengaturanTokoController::class, 'uploadQris']);
        Route::delete('pengaturan/toko/qris', [PengaturanTokoController::class, 'hapusQris']);
        Route::get('pengaturan/toko/qr-menu', [PengaturanTokoController::class, 'qrMenu']);
    });
});
