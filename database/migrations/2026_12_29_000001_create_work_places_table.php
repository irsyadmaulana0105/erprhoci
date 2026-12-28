<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_places', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedSmallInteger('radius')->default(100);
            $table->timestamps();
        });

        // Namanya disalin, supaya rekap lama tetap terbaca walaupun lokasinya diubah atau dihapus.
        Schema::table('attendances', static function (Blueprint $table) {
            $table->string('in_place', 100)->nullable();
            $table->string('out_place', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropColumns('attendances', ['in_place', 'out_place']);
        Schema::dropIfExists('work_places');
    }
};
