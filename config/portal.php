<?php

return [

    // Kosongkan untuk memakai perusahaan pertama yang mengaktifkan halaman publik.
    'company_id' => env('PORTAL_COMPANY_ID'),

    'show_accounting_menu' => env('PORTAL_SHOW_ACCOUNTING_MENU', false),

    // Bagian tengah nomor surat, misalnya 001/PO/RHOCI/XII/2026.
    'letter_code' => env('PORTAL_LETTER_CODE', 'RHOCI'),

    // PPN yang ditambahkan ke setiap penawaran, dalam persen. Isi 0 kalau tidak ada PPN.
    'quotation_tax_rate' => (float) env('PORTAL_QUOTATION_TAX_RATE', 11),

    'reader' => [
        // Kosongkan untuk memakai lokasi pemasangan yang umum. Hanya diperlukan untuk foto dan PDF hasil scan.
        'tesseract' => env('TESSERACT_PATH'),
    ],

    'reminders' => [
        'days_before' => (int) env('PORTAL_REMINDER_DAYS_BEFORE', 3),
        'days_until_delivery_confirmation' => (int) env('PORTAL_REMINDER_DELIVERY_DAYS', 2),
        // Jam mulai pengiriman menurut zona waktu perusahaan.
        'send_from_hour' => (int) env('PORTAL_REMINDER_HOUR', 7),
    ],

];
