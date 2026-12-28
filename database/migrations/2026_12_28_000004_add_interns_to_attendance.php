<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_user', static fn (Blueprint $table) => $table->string('member_type', 20)->default('karyawan'));

        Schema::table('attendances', static function (Blueprint $table) {
            // Disalin saat absen, supaya rekap lama tidak pindah kelompok ketika anak magang diangkat jadi karyawan.
            $table->string('member_type', 20)->default('karyawan');
            $table->text('activity')->nullable();
            $table->text('learning')->nullable();
            $table->text('obstacle')->nullable();
            $table->string('correction', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropColumns('attendances', ['member_type', 'activity', 'learning', 'obstacle', 'correction']);
        Schema::dropColumns('company_user', ['member_type']);
    }
};
