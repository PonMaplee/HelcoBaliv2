<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PaymentController;

/**
 * [TAG: ROUTING_API]
 * Semua URL API backend didefinisikan di sini.
 * Prefix `/api/` sudah otomatis ditambahkan oleh Laravel.
 */

// [TAG: ROUTE_PRODUCTS] Menampilkan produk (Home / Explore)
Route::get('/products', [ApiController::class, 'getProducts']);
// [TAG: ROUTE_PRODUCTS] Menampilkan spesifik 1 produk (Product Detail)
Route::get('/products/{id}', [ApiController::class, 'getProductById']);

// [TAG: ROUTE_DASHBOARD] ── Dashboard B2B (backend penuh per entity) ──
Route::prefix('dashboard')->group(function () {
    // [TAG: ROUTE_AUTH] Auth publik
    Route::post('/register', [DashboardController::class, 'register']);
    Route::post('/login', [DashboardController::class, 'login']);

    // [TAG: ROUTE_AUTH_JWT] Butuh token
    Route::middleware('jwt')->group(function () {
        Route::get('/me', [DashboardController::class, 'me']);
        Route::get('/snapshot', [DashboardController::class, 'snapshot']);

        // [TAG: ROUTE_PRODUCT_ADMIN] Katalog produk
        Route::get('/products', [DashboardController::class, 'products']);
        Route::post('/products', [DashboardController::class, 'storeProduct']);
        Route::post('/products/seed', [DashboardController::class, 'seedCatalog']);
        Route::put('/products/{id}', [DashboardController::class, 'updateProduct']);
        Route::delete('/products/{id}', [DashboardController::class, 'deleteProduct']);

        // [TAG: ROUTE_STORES] Gerai
        Route::get('/stores', [DashboardController::class, 'stores']);
        Route::patch('/stores/{id}/approve', [DashboardController::class, 'approveStore']);
        Route::patch('/stores/{id}/reject', [DashboardController::class, 'rejectStore']);

        // [TAG: ROUTE_STOCK] Stok
        Route::get('/rows', [DashboardController::class, 'rows']);
        Route::post('/rows', [DashboardController::class, 'storeRow']);

        // [TAG: ROUTE_ORDERS] Pesanan (POS / restok) + approve/reject/ship/receive
        Route::get('/requests', [DashboardController::class, 'requests']);
        Route::post('/requests', [DashboardController::class, 'storeRequest']);
        // [TAG: ROUTE_PAYMENT] Bayar via Midtrans Snap + baca status pembayaran
        Route::post('/requests/{id}/pay', [PaymentController::class, 'charge']);
        Route::get('/requests/{id}/payment', [PaymentController::class, 'status']);
        Route::post('/requests/{id}/approve', [DashboardController::class, 'approveRequest']);
        Route::post('/requests/{id}/reject', [DashboardController::class, 'rejectRequest']);
        Route::post('/requests/{id}/ship', [DashboardController::class, 'shipRequest']);
        Route::post('/requests/{id}/receive', [DashboardController::class, 'receiveRequest']);

        // [TAG: ROUTE_PRODUCTION] Produksi
        Route::get('/production', [DashboardController::class, 'production']);
        Route::post('/production', [DashboardController::class, 'storeProduction']);
        Route::patch('/production/{id}/ready', [DashboardController::class, 'markReady']);

        // [TAG: ROUTE_SHIFT] Shift (laporan + ralat)
        Route::get('/shifts', [DashboardController::class, 'shifts']);
        Route::post('/shifts', [DashboardController::class, 'storeShift']);
        Route::post('/shifts/{id}/revise', [DashboardController::class, 'reviseShift']);

        // [TAG: ROUTE_SETTINGS] Aktivitas & pengaturan
        Route::get('/activities', [DashboardController::class, 'activities']);
        Route::get('/settings', [DashboardController::class, 'settings']);
        Route::put('/settings', [DashboardController::class, 'updateSettings']);

        // [TAG: ROUTE_CHAT] Chat staf gerai ↔ admin (teks + gambar)
        Route::get('/chats', [ChatController::class, 'threads']);
        Route::get('/chats/{storeId}/messages', [ChatController::class, 'messages']);
        Route::post('/chats/{storeId}/messages', [ChatController::class, 'send']);
    });
});

// [TAG: ROUTE_PAYMENT_WEBHOOK] Webhook Midtrans: publik, diverifikasi lewat signature (bukan JWT).
Route::post('/payments/notification', [PaymentController::class, 'notification']);
