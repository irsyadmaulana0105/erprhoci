<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_user', static fn (Blueprint $table) => $table->json('apps')->nullable());

        // Anggota yang sudah ada tetap bisa membuka semua yang sebelumnya terbuka untuk mereka.
        DB::table('company_user')->update(['apps' => json_encode(['dokumen', 'proyek', 'absensi'])]);

        Schema::create('attendances', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->dateTime('in_at');
            $table->decimal('in_latitude', 10, 7);
            $table->decimal('in_longitude', 10, 7);
            $table->unsignedInteger('in_accuracy');
            $table->dateTime('out_at')->nullable();
            $table->decimal('out_latitude', 10, 7)->nullable();
            $table->decimal('out_longitude', 10, 7)->nullable();
            $table->unsignedInteger('out_accuracy')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
        Schema::dropColumns('company_user', ['apps']);
    }
};
