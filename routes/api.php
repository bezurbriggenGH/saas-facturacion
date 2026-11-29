<?php

use App\Enums\Permission;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MercadoPagoWebhookController;
use App\Http\Controllers\PaymentSettingsController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Públicas
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
Route::post('/webhooks/mercadopago/{tenant}', MercadoPagoWebhookController::class)
    ->whereNumber('tenant')
    ->name('webhooks.mercadopago');

// Con sesión: cada ruta pide un permiso (RBAC) y todas las consultas quedan limitadas a la empresa del usuario.
Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/users', [UserController::class, 'index'])->can(Permission::USERS_MANAGE);
    Route::post('/users', [UserController::class, 'store'])->can(Permission::USERS_MANAGE);

    Route::put('/settings/payments', [PaymentSettingsController::class, 'update'])->can(Permission::SETTINGS_MANAGE);

    Route::get('/customers', [CustomerController::class, 'index'])->can(Permission::CUSTOMERS_VIEW);
    Route::post('/customers', [CustomerController::class, 'store'])->can(Permission::CUSTOMERS_MANAGE);
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->can(Permission::CUSTOMERS_VIEW);
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->whereNumber('customer')->can(Permission::CUSTOMERS_MANAGE);
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->whereNumber('customer')->can(Permission::CUSTOMERS_MANAGE);

    Route::get('/invoices', [InvoiceController::class, 'index'])->can(Permission::INVOICES_VIEW);
    Route::post('/invoices', [InvoiceController::class, 'store'])->can(Permission::INVOICES_CREATE);
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->can(Permission::INVOICES_VIEW);
    Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->whereNumber('invoice')->can(Permission::INVOICES_CREATE);
    Route::post('/invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->whereNumber('invoice')->can(Permission::INVOICES_ISSUE);
    Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void'])->whereNumber('invoice')->can(Permission::INVOICES_VOID);
    Route::post('/invoices/{invoice}/checkout', [InvoiceController::class, 'checkout'])->whereNumber('invoice')->can(Permission::INVOICES_CHARGE);
    Route::get('/invoices/{invoice}/audit', [InvoiceController::class, 'audit'])->whereNumber('invoice')->can(Permission::INVOICES_VIEW);

    Route::get('/reports/sales', [ReportController::class, 'sales'])->can(Permission::REPORTS_VIEW);
});
