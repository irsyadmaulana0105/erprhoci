<?php

use App\Http\Controllers\DocumentPrintController;
use App\Http\Controllers\Rochi\PrintController;
use App\Http\Controllers\Rochi\PublicPortalController;
use App\Http\Middleware\AllowSameOriginFrame;
use App\Http\Middleware\EnsureAppAccess;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicPortalController::class, 'home'])->name('portal.home');
Route::get('katalog', [PublicPortalController::class, 'catalog'])->name('portal.catalog');
Route::get('katalog/{offering}', [PublicPortalController::class, 'show'])->whereNumber('offering')->name('portal.offering');

// Hanya untuk yang diberi aplikasi Dokumen.
Route::middleware(['auth', EnsureAppAccess::class])->group(function () {
    Route::get('documents/{documentType}/{id}/print', [DocumentPrintController::class, 'show'])
        ->middleware(AllowSameOriginFrame::class)
        ->name('documents.print');

    Route::middleware(AllowSameOriginFrame::class)->group(function () {
        Route::get('cetak/penawaran/{id}', [PrintController::class, 'quotation'])->whereNumber('id')->name('rochi.print.quotation');
        Route::get('cetak/po/{id}', [PrintController::class, 'purchaseOrder'])->whereNumber('id')->name('rochi.print.purchase-order');
        Route::get('cetak/surat-jalan/{id}', [PrintController::class, 'deliveryNote'])->whereNumber('id')->name('rochi.print.delivery-note');
    });
    Route::post('cetak/{type}/{id}/periksa', [PrintController::class, 'markAsChecked'])->whereIn('type', ['penawaran', 'po', 'surat-jalan'])->whereNumber('id')->name('rochi.print.check');
    Route::post('cetak/{type}/{id}/ubah', [PrintController::class, 'update'])->whereIn('type', ['penawaran', 'po', 'surat-jalan'])->whereNumber('id')->name('rochi.print.update');
});
