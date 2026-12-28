<?php

use App\Enums\Rochi\PortalApp;
use App\Http\Controllers\DocumentPrintController;
use App\Http\Controllers\Rochi\AttendancePosterController;
use App\Http\Controllers\Rochi\EmployeePrintController;
use App\Http\Controllers\Rochi\PortalLinkController;
use App\Http\Controllers\Rochi\PrintController;
use App\Http\Controllers\Rochi\PublicPortalController;
use App\Http\Middleware\AllowSameOriginFrame;
use App\Http\Middleware\EnsureAppAccess;
use App\Http\Middleware\EnsureOwnPassword;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicPortalController::class, 'home'])->name('portal.home');

// Alamat pendek tiap aplikasi, misalnya /dokumen. Hak aksesnya diperiksa di halaman tujuan.
Route::get('{app}', [PortalLinkController::class, 'open'])
    ->middleware('auth')
    ->whereIn('app', ['portal', 'absen', 'absensi', ...array_map(static fn (PortalApp $app) => $app->path(), PortalApp::cases())])
    ->name('portal.app');

// Pengingat dan bookmark lama masih memakai alamat sebelum tiap aplikasi dipisah.
Route::get('company/{company}/{path}', [PortalLinkController::class, 'moved'])
    ->whereNumber('company')
    ->where('path', '(' . implode('|', array_keys(PortalLinkController::MOVED)) . ')(/.*)?');

// Hak bukanya diperiksa per surat: pemiliknya, superadmin, atau pengelola kas.
Route::middleware(['auth', EnsureOwnPassword::class])->group(function () {
    Route::get('cetak/qr-absen', AttendancePosterController::class)->name('rochi.print.attendance-poster');
    Route::get('cetak/surat-keterangan/{id}', [EmployeePrintController::class, 'certificate'])->whereNumber('id')->name('rochi.print.certificate');
    Route::get('cetak/kwitansi/{id}', [EmployeePrintController::class, 'receipt'])->whereNumber('id')->name('rochi.print.receipt');
});

// Hanya untuk yang diberi aplikasi Dokumen.
Route::middleware(['auth', EnsureOwnPassword::class, EnsureAppAccess::class])->group(function () {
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
