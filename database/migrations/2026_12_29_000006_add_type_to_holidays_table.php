<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', static function (Blueprint $table) {
            $table->string('type', 20)->default('nasional')->after('date');
        });

        // Tanggal merah langsung terisi. Cuti bersama tidak, karena perusahaan yang memutuskan ikut atau tidak.
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach (require resource_path('data/hari-libur.php') as $year) {
                DB::table('holidays')->insertOrIgnore(array_map(static fn (string $date, string $name) => [
                    'company_id' => $companyId, 'date' => $date, 'type' => 'nasional', 'name' => $name, 'created_at' => now(), 'updated_at' => now(),
                ], array_keys($year['nasional']), $year['nasional']));
            }
        }
    }

    public function down(): void
    {
        Schema::table('holidays', static function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
