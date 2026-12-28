<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['estimates', 'purchase_orders', 'delivery_notes'] as $table) {
            Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->json('letter')->nullable());
        }

        Schema::table('purchase_orders', static fn (Blueprint $table) => $table->bigInteger('discount_total')->default(0));
        Schema::table('purchase_order_items', static fn (Blueprint $table) => $table->text('specification')->nullable());
        Schema::table('company_profiles', static fn (Blueprint $table) => $table->string('facebook', 100)->nullable());
        Schema::table('document_line_items', static function (Blueprint $table) {
            $table->string('name')->nullable();
            $table->text('description')->nullable()->change();
        });

        DB::table('estimates')->whereNull('last_sent_at')->where('subject', 'Surat Penawaran Harga Barang / Jasa')
            ->update(['subject' => 'Surat Penawaran Harga Barang / Jasa (Quotation)']);

        // Isian awal portal memakai Purchasing sebagai penanda tangan penawaran, sedangkan template V.1 memakai Direktur.
        $seed = (require database_path('data/rhoci/isi.php'));

        DB::table('company_profiles')->whereNotNull('letter')->get(['id', 'letter'])->each(static function (object $profile) use ($seed) {
            $letter = json_decode($profile->letter, true) ?: [];

            if (($letter['quotation_name'] ?? null) !== $seed['letter']['po_maker_name'] || ($letter['quotation_title'] ?? null) !== $seed['letter']['po_maker_title']) {
                return;
            }

            DB::table('company_profiles')->where('id', $profile->id)->update([
                'facebook' => $seed['profile']['facebook'],
                'letter' => json_encode([...$letter, 'quotation_name' => $seed['letter']['quotation_name'], 'quotation_title' => $seed['letter']['quotation_title']]),
            ]);
        });
    }

    public function down(): void
    {
        foreach (['estimates', 'purchase_orders', 'delivery_notes'] as $table) {
            Schema::dropColumns($table, ['letter']);
        }

        Schema::dropColumns('purchase_orders', ['discount_total']);
        Schema::dropColumns('purchase_order_items', ['specification']);
        Schema::dropColumns('company_profiles', ['facebook']);
        Schema::dropColumns('document_line_items', ['name']);
    }
};
