<?php

namespace App\Services\Rochi;

/**
 * Kalimat baku dari template surat RHOCI V.1. Kata di dalam kurung kurawal diganti otomatis saat surat dibuka.
 */
class LetterText
{
    /** Pilihan pertama dipakai sebagai isian awal penawaran baru. */
    public const NOTES = [
        'lead_time' => [
            '14 - 21 hari kerja setelah Purchase Order (PO) dan Down Payment (DP) kami terima.',
            '7 - 14 hari kerja setelah Purchase Order (PO) dan Down Payment (DP) kami terima.',
            '30 hari kerja setelah Purchase Order (PO) dan Down Payment (DP) kami terima.',
            '1 - 3 hari kerja setelah Purchase Order (PO) kami terima, selama stok tersedia.',
        ],
        'payment_scheme' => [
            'DP 50% saat penerbitan PO, dan pelunasan 50% setelah barang diterima / BAST ditandatangani.',
            'DP 30% saat penerbitan PO, dan pelunasan 70% setelah barang diterima / BAST ditandatangani.',
            'Pembayaran 100% setelah barang diterima / BAST ditandatangani.',
        ],
        'delivery_terms' => [
            'Harga sudah termasuk PPN 11% dan biaya pengiriman (Franco {kota}).',
            'Harga sudah termasuk PPN 11%, belum termasuk biaya pengiriman.',
            'Harga belum termasuk PPN 11% dan biaya pengiriman (Franco {kota}).',
        ],
        'warranty' => [
            'Garansi unit dan pekerjaan selama 12 bulan terhitung sejak serah terima pekerjaan (BAST).',
            'Garansi unit dan pekerjaan selama 6 bulan terhitung sejak serah terima pekerjaan (BAST).',
            'Garansi mengikuti ketentuan resmi dari pabrikan.',
        ],
    ];

    public const NOTE_LABELS = [
        'lead_time' => 'Waktu pengerjaan atau pengiriman',
        'payment_scheme' => 'Skema pembayaran',
        'delivery_terms' => 'Kondisi pengiriman dan pajak',
        'warranty' => 'Garansi',
    ];

    public const VALIDITY = 'Penawaran harga ini berlaku selama {hari} hari kalender sejak tanggal surat diterbitkan.';

    public const SUBJECT = 'Surat Penawaran Harga Barang / Jasa (Quotation)';

    /**
     * @return array<string, string>
     */
    public static function defaults(string $type): array
    {
        return [...self::COLUMNS, ...match ($type) {
            'penawaran' => self::QUOTATION,
            'po' => self::PURCHASE_ORDER,
            default => self::DELIVERY_NOTE,
        }];
    }

    /**
     * @return list<string>
     */
    public static function noteChoices(string $key): array
    {
        $custom = auth()->user()?->currentCompany?->profile?->letter['note_presets'][$key] ?? '';
        $custom = array_values(array_filter(array_map(trim(...), explode("\n", (string) $custom))));

        return $custom ?: self::NOTES[$key];
    }

    private const COLUMNS = [
        'col_number' => 'No.',
        'col_quantity' => 'Qty',
        'col_unit' => 'Satuan',
        'col_condition' => 'Keterangan / Kondisi',
        'total_subtotal' => 'Subtotal',
        'total_discount' => 'Diskon',
        'total_tax' => 'PPN {ppn}',
        'total_grand' => 'GRAND TOTAL',
    ];

    private const QUOTATION = [
        'col_code' => 'Kode / Tipe',
        'col_item' => 'Deskripsi Barang / Jasa & Spesifikasi',
        'tag_number' => 'Nomor',
        'tag_reference' => 'Referensi',
        'tag_attachment' => 'Lampiran',
        'tag_subject' => 'Perihal',
        'to' => 'Kepada Yth.',
        'place' => 'di Tempat',
        'greeting' => 'Dengan hormat,',
        'opening' => 'Menindaklanjuti permintaan penawaran / kebutuhan proyek dari {klien}, bersama ini kami dari {perusahaan} mengajukan penawaran harga terbaik untuk pengadaan barang/jasa dengan rincian sebagai berikut:',
        'notes_title' => 'Note:',
        'label_validity' => 'Masa Berlaku Penawaran:',
        'label_lead_time' => 'Waktu Pengerjaan / Pengiriman (Lead Time):',
        'label_payment_scheme' => 'Skema Pembayaran (Term of Payment):',
        'label_delivery_terms' => 'Kondisi Pengiriman & Pajak:',
        'label_warranty' => 'Garansi & Layanan Purna Jual:',
        'closing' => 'Demikian surat penawaran harga ini kami sampaikan. Apabila Bapak/Ibu memerlukan informasi teknis lebih lanjut atau diskusi penyesuaian spesifikasi, silakan menghubungi tim kami melalui {kontak}. Atas perhatian dan kepercayaan Bapak/Ibu, kami ucapkan terima kasih.',
        'regards' => 'Hormat kami,',
    ];

    private const PURCHASE_ORDER = [
        'col_code' => 'Kode / Tipe',
        'col_item' => 'Deskripsi Barang / Jasa & Spesifikasi',
        'title' => 'PURCHASE ORDER (PO)',
        'tag_number' => 'No. PO:',
        'tag_date' => 'Tanggal PO:',
        'party_title' => 'KEPADA VENDOR / SUPPLIER',
        'tag_attention' => 'UP / PIC:',
        'tag_phone' => 'Telp / WA:',
        'tag_email' => 'Email:',
        'order_title' => 'INFORMASI ORDER & PENGIRIMAN',
        'tag_quote_reference' => 'Ref. Penawaran:',
        'tag_project' => 'Proyek / Divisi:',
        'tag_expected_date' => 'Batas Pengiriman:',
        'tag_payment_terms' => 'Syarat Pembayaran:',
        'tag_delivery_address' => 'Alamat Pengiriman (Ship To):',
        'tag_notes' => 'Catatan:',
        'opening' => 'Berdasarkan surat penawaran harga dari pihak Bapak/Ibu, bersama ini kami menerbitkan Purchase Order (PO) untuk pengadaan barang/jasa dengan rincian sebagai berikut:',
        'terms_title' => 'Syarat & Ketentuan Order (Terms & Conditions):',
        'term_1_label' => 'Nomor Referensi PO:',
        'term_1' => 'Harap mencantumkan Nomor PO di atas pada Surat Jalan (Delivery Order), Invoice, dan Faktur Pajak.',
        'term_2_label' => 'Kualitas & Garansi:',
        'term_2' => 'Barang/jasa harus sesuai spesifikasi teknis, baru (100% original), dan bergaransi sesuai kesepakatan.',
        'term_3_label' => 'Keterlambatan & Penolakan:',
        'term_3' => '{perusahaan} berhak menolak barang yang rusak/tidak sesuai spesifikasi atau mengenakan penalti keterlambatan sesuai kesepakatan.',
        'term_4_label' => 'Dokumen Penagihan:',
        'term_4' => 'Pembayaran diproses setelah kami menerima dokumen lengkap (Invoice asli, Surat Jalan bertanda tangan penerima, Copy PO, dan Faktur Pajak).',
        'vendor_sign' => "KONFIRMASI VENDOR,\nDiterima & Disetujui oleh,",
        'vendor_sign_foot' => 'Nama, Jabatan & Stempel',
        'maker_sign' => 'DIBUAT OLEH,',
        'approver_sign' => 'DISETUJUI OLEH,',
    ];

    private const DELIVERY_NOTE = [
        'col_code' => 'Kode / Part No.',
        'col_item' => 'Nama Barang & Spesifikasi',
        'title' => 'SURAT JALAN (DELIVERY ORDER)',
        'tag_number' => 'No. Surat Jalan:',
        'tag_date' => 'Tanggal Kirim:',
        'party_title' => 'KEPADA / TUJUAN PENGIRIMAN (CLIENT)',
        'tag_recipient' => 'UP / Penerima:',
        'tag_phone' => 'Telp / WA:',
        'tag_department' => 'Departemen / Area:',
        'order_title' => 'INFORMASI REFERENSI & EKSPEDISI',
        'tag_client_po_number' => 'No. PO Client:',
        'tag_project' => 'No. Kontrak / Proyek:',
        'tag_quotation' => 'No. Penawaran:',
        'tag_shipping_method' => 'Metode Pengiriman:',
        'tag_driver' => 'Nama Pengemudi / Ekspedisi:',
        'tag_vehicle' => 'No. Polisi:',
        'tag_notes' => 'Catatan:',
        'opening' => 'Harap diterima dengan baik barang / perlengkapan yang dikirimkan oleh {perusahaan} dengan rincian sebagai berikut:',
        'terms_title' => 'Catatan Pemeriksaan & Serah Terima Barang:',
        'term_1_label' => 'Pemeriksaan Fisik:',
        'term_1' => 'Barang di atas telah diperiksa jumlah dan kondisi fisiknya pada saat serah terima di lokasi tujuan.',
        'term_2_label' => 'Klaim & Ketidaksesuaian:',
        'term_2' => 'Apabila terdapat kekurangan jumlah atau kerusakan fisik, harap segera dicatat pada kolom keterangan di atas dan dilaporkan maksimal 1×24 jam setelah barang diterima.',
        'term_3_label' => 'Distribusi Lembar Surat Jalan:',
        'term_3' => 'Lembar 1 (Putih): Client | Lembar 2 (Merah/Copy): Arsip {perusahaan} (wajib dikembalikan bertanda tangan & berstempel).',
        'receiver_sign' => 'DITERIMA OLEH,',
        'receiver_sign_foot' => 'Nama, Jabatan & Stempel',
        'driver_sign' => 'PENGIRIM / KURIR / DRIVER,',
        'driver_sign_foot' => 'Nama & Tanda Tangan',
        'sender_sign' => 'HORMAT KAMI (PENGIRIM),',
    ];
}
