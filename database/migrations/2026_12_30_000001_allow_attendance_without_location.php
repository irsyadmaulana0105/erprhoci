<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Absen yang ditambahkan superadmin tidak punya lokasi.
        $this->change(isNullable: true);
    }

    public function down(): void
    {
        DB::table('attendances')->whereNull('in_latitude')->update(['in_latitude' => 0, 'in_longitude' => 0, 'in_accuracy' => 0]);
        $this->change(isNullable: false);
    }

    private function change(bool $isNullable): void
    {
        Schema::table('attendances', static function (Blueprint $table) use ($isNullable) {
            $table->decimal('in_latitude', 10, 7)->nullable($isNullable)->change();
            $table->decimal('in_longitude', 10, 7)->nullable($isNullable)->change();
            $table->unsignedInteger('in_accuracy')->nullable($isNullable)->change();
        });
    }
};
