<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'company_profiles' => ['letter'],
        'document_line_items' => ['unit'],
        'estimates' => ['attention', 'subject', 'lead_time', 'payment_scheme', 'delivery_terms', 'warranty', 'checked_hash'],
        'purchase_orders' => ['attention', 'quote_reference', 'payment_terms', 'checked_hash'],
        'purchase_order_items' => ['code'],
        'delivery_notes' => ['client_po_number', 'department', 'shipping_method', 'checked_hash'],
        'delivery_note_items' => ['code', 'condition'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                foreach ($columns as $column) {
                    match ($column) {
                        'letter' => $blueprint->json($column)->nullable(),
                        'lead_time', 'payment_scheme', 'delivery_terms', 'warranty', 'payment_terms' => $blueprint->text($column)->nullable(),
                        'unit' => $blueprint->string($column, 30)->nullable(),
                        'code', 'client_po_number' => $blueprint->string($column, 60)->nullable(),
                        'checked_hash' => $blueprint->string($column, 64)->nullable(),
                        'subject', 'condition' => $blueprint->string($column)->nullable(),
                        default => $blueprint->string($column, 120)->nullable(),
                    };
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::dropColumns($table, $columns);
        }
    }
};
