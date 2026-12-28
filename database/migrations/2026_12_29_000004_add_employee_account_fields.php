<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', static function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->unique();
            $table->boolean('must_change_password')->default(false);
        });

        // Teks panjang karena isinya disimpan terenkripsi.
        Schema::table('company_user', static fn (Blueprint $table) => $table->text('nik')->nullable());
    }

    public function down(): void
    {
        Schema::dropColumns('company_user', ['nik']);
        Schema::table('users', static function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'must_change_password']);
        });
    }
};
