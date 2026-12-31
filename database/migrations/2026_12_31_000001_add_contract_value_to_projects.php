<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kosong berarti nilainya diambil dari penawaran asal proyek.
        Schema::table('projects', static fn (Blueprint $table) => $table->unsignedBigInteger('contract_value')->nullable()->after('location'));
    }

    public function down(): void
    {
        Schema::table('projects', static fn (Blueprint $table) => $table->dropColumn('contract_value'));
    }
};
