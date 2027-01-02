<?php

declare(strict_types=1);

use App\Modules\Purchasing\Http\Controllers\PayablesController;
use App\Modules\Purchasing\Http\Controllers\PaymentBatchController;
use App\Modules\Purchasing\Http\Controllers\PurchaseOrderController;
use App\Modules\Purchasing\Http\Controllers\PurchaseRequestController;
use App\Modules\Purchasing\Http\Controllers\SupplierApiController;
use App\Modules\Purchasing\Http\Controllers\SupplierConnectionController;
use App\Modules\Purchasing\Http\Controllers\SupplierController;
use App\Modules\Purchasing\Http\Controllers\SupplierInvoiceController;
use App\Modules\Purchasing\Http\Controllers\SupplierPortalController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    // The signature is the permission (minted only for people who can see the request or order).
    Route::get('purchasing/photos/{photo}/file', [PurchaseRequestController::class, 'file'])
        ->whereUuid('photo')->middleware(['signed', 'throttle:120,1'])->name('purchasing.photos.file');
    Route::get('purchasing/supplier-documents/{document}/file', [SupplierController::class, 'file'])
        ->whereUuid('document')->middleware(['signed', 'throttle:60,1'])->name('purchasing.supplier-documents.file');
    Route::get('purchasing/supplier-invoices/{invoice}/file', [SupplierInvoiceController::class, 'file'])
        ->whereUuid('invoice')->middleware(['signed', 'throttle:120,1'])->name('purchasing.supplier-invoices.file');

    // The supplier API: a supplier's own system, with the key the company approved (Sprint 24D).
    Route::middleware('throttle:120,1')->prefix('supplier-api')->group(function (): void {
        Route::get('me', [SupplierApiController::class, 'me'])->name('purchasing.api.me');
        Route::get('orders', [SupplierApiController::class, 'orders'])->name('purchasing.api.orders');
        Route::get('orders/{order}', [SupplierApiController::class, 'order'])->whereUuid('order')->name('purchasing.api.order');
        Route::post('orders/{order}/answer', [SupplierApiController::class, 'answer'])->whereUuid('order')->name('purchasing.api.answer');
        Route::post('orders/{order}/messages', [SupplierApiController::class, 'message'])->whereUuid('order')->name('purchasing.api.message');
        Route::post('orders/{order}/invoice', [SupplierApiController::class, 'invoice'])->whereUuid('order')->name('purchasing.api.invoice');
    });

    // The supplier portal: the private link is the key (Sprint 23B).
    Route::middleware('throttle:signing')->group(function (): void {
        Route::get('supplier-links/{token}/connections', [SupplierConnectionController::class, 'portal'])->name('purchasing.portal.connections');
        Route::post('supplier-links/{token}/connections', [SupplierConnectionController::class, 'request'])->name('purchasing.portal.connections.request');
        Route::post('supplier-links/{token}/connections/{connection}/reveal', [SupplierConnectionController::class, 'reveal'])->whereUuid('connection')->name('purchasing.portal.connections.reveal');
        Route::post('supplier-links/{token}/connections/{connection}/rotate', [SupplierConnectionController::class, 'rotate'])->whereUuid('connection')->name('purchasing.portal.connections.rotate');
        Route::put('supplier-links/{token}/connections/{connection}/webhook', [SupplierConnectionController::class, 'webhook'])->whereUuid('connection')->name('purchasing.portal.connections.webhook');
        Route::get('supplier-links/{token}', [SupplierPortalController::class, 'home'])->name('purchasing.portal.home');
        Route::post('supplier-links/{token}/bank', [SupplierPortalController::class, 'bank'])->name('purchasing.portal.bank');
        Route::put('supplier-links/{token}/details', [SupplierPortalController::class, 'details'])->name('purchasing.portal.details');
        Route::post('supplier-links/{token}/documents', [SupplierPortalController::class, 'document'])->name('purchasing.portal.documents');
        Route::get('supplier-links/{token}/orders/{order}', [SupplierPortalController::class, 'order'])->whereUuid('order')->name('purchasing.portal.order');
        Route::get('supplier-links/{token}/orders/{order}/pdf', [SupplierPortalController::class, 'pdf'])->whereUuid('order')->name('purchasing.portal.pdf');
        Route::post('supplier-links/{token}/orders/{order}/answer', [SupplierPortalController::class, 'answer'])->whereUuid('order')->name('purchasing.portal.answer');
        Route::post('supplier-links/{token}/orders/{order}/messages', [SupplierPortalController::class, 'message'])->whereUuid('order')->name('purchasing.portal.message');
        Route::post('supplier-links/{token}/orders/{order}/invoice', [SupplierPortalController::class, 'invoice'])->whereUuid('order')->name('purchasing.portal.invoice');
    });

    Route::middleware(['auth:sanctum', 'member'])->group(function (): void {
        Route::get('purchasing/settings', [PurchaseOrderController::class, 'settings'])->name('purchasing.settings');

        Route::get('purchasing/connections', [SupplierConnectionController::class, 'index'])->name('purchasing.connections.index');
        Route::post('purchasing/connections', [SupplierConnectionController::class, 'store'])->middleware('throttle:30,1')->name('purchasing.connections.store');
        Route::post('purchasing/connections/{connection}/approve', [SupplierConnectionController::class, 'approve'])->whereUuid('connection')->name('purchasing.connections.approve');
        Route::put('purchasing/connections/{connection}/status', [SupplierConnectionController::class, 'status'])->whereUuid('connection')->name('purchasing.connections.status');
        Route::get('purchasing/connections/{connection}/deliveries', [SupplierConnectionController::class, 'deliveries'])->whereUuid('connection')->name('purchasing.connections.deliveries');
        Route::post('purchasing/webhook-deliveries/{delivery}/resend', [SupplierConnectionController::class, 'resend'])->whereUuid('delivery')->middleware('throttle:30,1')->name('purchasing.deliveries.resend');
        Route::put('purchasing/settings', [PurchaseOrderController::class, 'saveSettings'])->name('purchasing.settings.update');

        Route::post('purchasing/photos', [PurchaseRequestController::class, 'uploadPhoto'])->middleware('throttle:60,1')->name('purchasing.photos.store');
        Route::post('purchasing/photos/{photo}/read', [PurchaseRequestController::class, 'readPhoto'])->whereUuid('photo')->middleware('throttle:ai')->name('purchasing.photos.read');

        Route::get('purchasing/suppliers', [SupplierController::class, 'index'])->name('purchasing.suppliers.index');
        Route::get('purchasing/suppliers/search', [SupplierController::class, 'search'])->name('purchasing.suppliers.search');
        Route::post('purchasing/suppliers', [SupplierController::class, 'store'])->middleware('throttle:60,1')->name('purchasing.suppliers.store');
        Route::get('purchasing/suppliers/{supplier}', [SupplierController::class, 'show'])->whereUuid('supplier')->name('purchasing.suppliers.show');
        Route::patch('purchasing/suppliers/{supplier}', [SupplierController::class, 'update'])->whereUuid('supplier')->name('purchasing.suppliers.update');
        Route::post('purchasing/suppliers/{supplier}/documents', [SupplierController::class, 'document'])->whereUuid('supplier')->middleware('throttle:60,1')->name('purchasing.suppliers.documents');
        Route::post('purchasing/suppliers/{supplier}/bank', [SupplierController::class, 'bank'])->whereUuid('supplier')->middleware(['throttle:invitations', 'recent-auth'])->name('purchasing.suppliers.bank');
        Route::post('purchasing/bank-accounts/{account}/verify', [SupplierController::class, 'verifyBank'])->whereUuid('account')->middleware('recent-auth')->name('purchasing.bank.verify');
        Route::post('purchasing/bank-accounts/{account}/reject', [SupplierController::class, 'rejectBank'])->whereUuid('account')->name('purchasing.bank.reject');
        Route::post('purchasing/suppliers/{supplier}/link', [SupplierController::class, 'link'])->whereUuid('supplier')->middleware('throttle:invitations')->name('purchasing.suppliers.link');
        Route::post('purchasing/orders/{order}/messages', [SupplierController::class, 'message'])->whereUuid('order')->middleware('throttle:invitations')->name('purchasing.orders.messages');

        Route::get('purchasing/supplier-invoices', [SupplierInvoiceController::class, 'index'])->name('purchasing.supplier-invoices.index');
        Route::post('purchasing/supplier-invoices', [SupplierInvoiceController::class, 'store'])->middleware('throttle:60,1')->name('purchasing.supplier-invoices.store');
        Route::get('purchasing/supplier-invoices/{invoice}', [SupplierInvoiceController::class, 'show'])->whereUuid('invoice')->name('purchasing.supplier-invoices.show');
        Route::patch('purchasing/supplier-invoices/{invoice}', [SupplierInvoiceController::class, 'update'])->whereUuid('invoice')->name('purchasing.supplier-invoices.update');
        Route::post('purchasing/supplier-invoices/{invoice}/confirm', [SupplierInvoiceController::class, 'confirm'])->whereUuid('invoice')->name('purchasing.supplier-invoices.confirm');
        Route::post('purchasing/supplier-invoices/{invoice}/reject', [SupplierInvoiceController::class, 'reject'])->whereUuid('invoice')->middleware('throttle:invitations')->name('purchasing.supplier-invoices.reject');
        Route::post('purchasing/supplier-invoices/{invoice}/messages', [SupplierInvoiceController::class, 'message'])->whereUuid('invoice')->middleware('throttle:invitations')->name('purchasing.supplier-invoices.messages');

        // Paying suppliers (Sprint R3, ADR-0169).
        Route::get('purchasing/to-pay', [PayablesController::class, 'index'])->name('purchasing.to-pay.index');
        Route::get('purchasing/to-pay/suppliers', [PayablesController::class, 'suppliers'])->name('purchasing.to-pay.suppliers');
        Route::post('purchasing/to-pay/ready', [PayablesController::class, 'ready'])->middleware('throttle:60,1')->name('purchasing.to-pay.ready');
        Route::post('purchasing/supplier-invoices/{invoice}/paid', [PayablesController::class, 'paid'])->whereUuid('invoice')->middleware('throttle:60,1')->name('purchasing.to-pay.paid');
        Route::post('purchasing/supplier-invoices/{invoice}/undo-paid', [PayablesController::class, 'undo'])->whereUuid('invoice')->name('purchasing.to-pay.undo');
        Route::get('purchasing/payment-batches', [PaymentBatchController::class, 'index'])->name('purchasing.batches.index');
        Route::post('purchasing/payment-batches', [PaymentBatchController::class, 'store'])->middleware('throttle:60,1')->name('purchasing.batches.store');
        Route::get('purchasing/payment-batches/{batch}', [PaymentBatchController::class, 'show'])->whereUuid('batch')->name('purchasing.batches.show');
        Route::delete('purchasing/payment-batches/{batch}', [PaymentBatchController::class, 'destroy'])->whereUuid('batch')->name('purchasing.batches.destroy');
        Route::delete('purchasing/payment-batches/{batch}/invoices/{invoice}', [PaymentBatchController::class, 'removeInvoice'])->whereUuid(['batch', 'invoice'])->name('purchasing.batches.remove-invoice');
        Route::get('purchasing/payment-batches/{batch}/bank-file.csv', [PaymentBatchController::class, 'bankFile'])->whereUuid('batch')->middleware('throttle:20,1')->name('purchasing.batches.bank-file');
        Route::post('purchasing/payment-batches/{batch}/sent', [PaymentBatchController::class, 'sent'])->whereUuid('batch')->name('purchasing.batches.sent');
        Route::post('purchasing/payment-batches/{batch}/paid', [PaymentBatchController::class, 'paid'])->whereUuid('batch')->name('purchasing.batches.paid');

        Route::get('purchasing/requests', [PurchaseRequestController::class, 'index'])->name('purchasing.requests.index');
        Route::post('purchasing/requests', [PurchaseRequestController::class, 'store'])->middleware('throttle:60,1')->name('purchasing.requests.store');
        Route::get('purchasing/requests/{purchaseRequest}', [PurchaseRequestController::class, 'show'])->whereUuid('purchaseRequest')->name('purchasing.requests.show');
        Route::put('purchasing/requests/{purchaseRequest}', [PurchaseRequestController::class, 'update'])->whereUuid('purchaseRequest')->middleware('throttle:120,1')->name('purchasing.requests.update');
        Route::post('purchasing/requests/{purchaseRequest}/submit', [PurchaseRequestController::class, 'submit'])->whereUuid('purchaseRequest')->name('purchasing.requests.submit');
        Route::post('purchasing/requests/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])->whereUuid('purchaseRequest')->name('purchasing.requests.cancel');
        Route::post('purchasing/requests/{purchaseRequest}/order', [PurchaseOrderController::class, 'fromRequest'])->whereUuid('purchaseRequest')->name('purchasing.requests.order');

        Route::get('purchasing/orders', [PurchaseOrderController::class, 'index'])->name('purchasing.orders.index');
        Route::post('purchasing/orders', [PurchaseOrderController::class, 'store'])->middleware('throttle:60,1')->name('purchasing.orders.store');
        Route::get('purchasing/orders/{order}', [PurchaseOrderController::class, 'show'])->whereUuid('order')->name('purchasing.orders.show');
        Route::put('purchasing/orders/{order}', [PurchaseOrderController::class, 'update'])->whereUuid('order')->middleware('throttle:120,1')->name('purchasing.orders.update');
        Route::post('purchasing/orders/{order}/send', [PurchaseOrderController::class, 'send'])->whereUuid('order')->middleware('throttle:invitations')->name('purchasing.orders.send');
        Route::get('purchasing/orders/{order}/pdf', [PurchaseOrderController::class, 'pdf'])->whereUuid('order')->middleware('throttle:60,1')->name('purchasing.orders.pdf');
        Route::post('purchasing/orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->whereUuid('order')->name('purchasing.orders.cancel');
        Route::post('purchasing/orders/{order}/close', [PurchaseOrderController::class, 'close'])->whereUuid('order')->name('purchasing.orders.close');
        Route::post('purchasing/orders/{order}/receive', [PurchaseOrderController::class, 'receive'])->whereUuid('order')->name('purchasing.orders.receive');
    });
});
