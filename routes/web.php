<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UtangController;

// ── PUBLIC ROUTES (walang authentication required) ──

// Root route - login, or the first page of who is logged in
Route::get('/', fn () => redirect()->route(auth()->user()?->homeRoute() ?? 'login'));

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');       // owner: email + password
Route::post('/login/pin', [AuthController::class, 'loginPin'])->name('login.pin'); // tindera: name + pin
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// ── OWNER AND TINDERA (a tindera only reaches her own store) ──
Route::middleware(['auth', 'store'])->group(function () {

    // POS - the selling page
    Route::get('/pos', [PosController::class, 'index'])->name('pos');
    Route::get('/products/barcode/{barcode}', [ProductController::class, 'lookupByBarcode'])->name('products.barcode');
    Route::get('/products/{product}/photo', [ProductController::class, 'photo'])->name('products.photo');
    Route::post('/products/{product}/available', [ProductController::class, 'setAvailable'])->name('products.available'); // sold-out switch
    Route::post('/products/{product}/low', [ProductController::class, 'setLow'])->name('products.low'); // "almost out", for the buying list

    // Sales
    Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
    Route::post('/sales', [SaleController::class, 'store'])->name('sales.store');
    Route::post('/sales/{sale}/void', [SaleController::class, 'void'])->name('sales.void');

    // Utang (credit)
    Route::get('/utang', [UtangController::class, 'index'])->name('utang.index');
    Route::post('/utang/{utang}/pay', [UtangController::class, 'pay'])->name('utang.pay');
});

// ── OWNER ONLY ──
Route::middleware(['auth', 'owner'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Stores - no delete, only deactivate
    Route::get('/stores', [StoreController::class, 'index'])->name('stores.index');
    Route::post('/stores', [StoreController::class, 'store'])->name('stores.store');
    Route::put('/stores/{store}', [StoreController::class, 'update'])->name('stores.update');
    Route::post('/stores/{store}/switch', [StoreController::class, 'switch'])->name('stores.switch');

    // Staff and the owner's own account
    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
    Route::put('/staff/{user}', [StaffController::class, 'update'])->name('staff.update');
    Route::put('/account', [StaffController::class, 'updateAccount'])->name('account.update');

    // Suppliers
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
    Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

    // Products
    Route::middleware('store')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/name/{barcode}', [ProductController::class, 'findName'])->name('products.name'); // name of a new barcode
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::post('/products/{product}/stock', [ProductController::class, 'addStock'])->name('products.stock');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    });
});
