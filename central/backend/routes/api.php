<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PosPriceController;
use App\Http\Controllers\ProductReportController;
use App\Http\Controllers\RestaurantController;
use App\Http\Controllers\SellerReportController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\ScopeToCompany;
use App\Http\Controllers\SessionsController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\TerminalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Middleware\ValidateCentralApiKey;
use Illuminate\Support\Facades\Route;

// Health check (public — pour monitoring)
Route::get('/health', function () {
    try {
        \DB::connection()->getPdo();
        $dbStatus = 'ok';
    } catch (\Exception $e) {
        $dbStatus = 'error';
    }

    $status = $dbStatus === 'ok' ? 'healthy' : 'degraded';
    return response()->json([
        'status'    => $status,
        'db'        => $dbStatus,
        'terminals' => \App\Models\Terminal::count(),
        'timestamp' => now()->toISOString(),
    ], $status === 'healthy' ? 200 : 503);
})->name('health');

// ── Authentification dashboard ────────────────────────────────────────────────
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me',      [AuthController::class, 'me']);
});

// ── Enrôlement d'une nouvelle caisse (install.sh) ─────────────────────────────
// Identifiants admin du siège → clé API partagée. Throttle strict : endpoint
// public qui vérifie un mot de passe, cible naturelle du brute-force.
Route::post('/terminals/enroll', [EnrollmentController::class, 'enroll'])
    ->middleware('throttle:5,1');

// ── Endpoints appelés par les terminaux POS ───────────────────────────────────
// Authentifiés par la clé API partagée (CENTRAL_API_KEY)
Route::middleware(ValidateCentralApiKey::class)->group(function () {
    Route::post('/sync/receive',          [SyncController::class, 'receive']);
    Route::post('/sync/heartbeat',        [SyncController::class, 'heartbeat']);
    Route::post('/sync/import-historical',[SyncController::class, 'importHistorical']);
    Route::get('/catalog',                [CatalogController::class, 'index']);
    Route::get('/catalog/images/{ref}',   [CatalogController::class, 'image']);
    Route::get('/branding',               [CompanyController::class, 'branding']);
    Route::post('/sync/prices',           [PosPriceController::class, 'receive']);
});

// ── Endpoints pour le dashboard siège ────────────────────────────────────────
// Authentifiés par token Sanctum (utilisateurs du siège)
// Consultation : limitée aux sociétés autorisées pour l'utilisateur. Toute
// route de lecture des ventes doit rester dans ce groupe.
Route::middleware(['auth:sanctum', ScopeToCompany::class])->group(function () {
    Route::get('/company-options',      [CompanyController::class, 'options']);
    Route::get('/dashboard',            [DashboardController::class, 'index']);
    Route::get('/terminals',                          [TerminalController::class, 'index']);
    Route::get('/terminals/{terminal}',               [TerminalController::class, 'show']);

    Route::get('/alerts',                  [AlertController::class, 'index']);
    Route::get('/alerts/counts',           [AlertController::class, 'counts']);
    Route::post('/alerts/{alert}/resolve', [AlertController::class, 'resolve']);

    Route::get('/export/sales',    [ExportController::class, 'sales']);
    Route::get('/export/sellers',  [ExportController::class, 'sellers']);
    Route::get('/export/products', [ExportController::class, 'products']);

    Route::get('/sales',                [SalesController::class,        'index']);
    Route::get('/sales/{id}/lines',     [SalesController::class,        'lines']);
    Route::get('/sessions',             [SessionsController::class,     'index']);
    Route::get('/products/report',      [ProductReportController::class,'index']);
    Route::get('/restaurants',          [RestaurantController::class,   'index']);
    Route::get('/sellers/report',       [SellerReportController::class, 'index']);
    Route::get('/pos-prices',           [PosPriceController::class,     'index']);
});

// Gestion utilisateurs, terminaux, sociétés et catalogue — admin uniquement
Route::middleware(['auth:sanctum', RequireAdmin::class])->group(function () {
    Route::post('/terminals',                       [TerminalController::class, 'store']);
    Route::post('/terminals/{terminal}/rotate-key', [TerminalController::class, 'rotateKey']);
    Route::delete('/terminals/{terminal}',          [TerminalController::class, 'destroy']);

    Route::get('/users',            [UserController::class, 'index']);
    Route::post('/users',           [UserController::class, 'store']);
    Route::put('/users/{user}',     [UserController::class, 'update']);
    Route::delete('/users/{user}',  [UserController::class, 'destroy']);

    Route::get('/categories',           [CategoryController::class, 'index']);
    Route::post('/categories',          [CategoryController::class, 'store']);
    Route::put('/categories/{category}',[CategoryController::class, 'update']);
    Route::delete('/categories/{category}',[CategoryController::class, 'destroy']);

    // Sociétés (marques) : identité visuelle des caisses
    Route::get('/companies',              [CompanyController::class, 'index']);
    Route::post('/companies',             [CompanyController::class, 'store']);
    Route::post('/companies/preview',     [CompanyController::class, 'preview']);
    Route::put('/companies/{company}',    [CompanyController::class, 'update']);
    Route::delete('/companies/{company}', [CompanyController::class, 'destroy']);
    Route::post('/companies/{company}/restore', [CompanyController::class, 'restore']);

    Route::get('/catalog-products',           [ProductController::class, 'index']);
    Route::post('/catalog-products',          [ProductController::class, 'store']);
    Route::put('/catalog-products/{product}', [ProductController::class, 'update']);
    Route::delete('/catalog-products/{product}',[ProductController::class, 'destroy']);
    Route::post('/catalog-products/import',   [ProductController::class, 'import']);
    Route::get('/catalog-products/{product}/image',    [ProductController::class, 'showImage']);
    Route::post('/catalog-products/{product}/image',   [ProductController::class, 'uploadImage']);
    Route::delete('/catalog-products/{product}/image', [ProductController::class, 'deleteImage']);
});
