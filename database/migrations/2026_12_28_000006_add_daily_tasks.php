<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_tasks', static function (Blueprint $table) {
            // Tugas harian tidak punya proyek.
            $table->unsignedBigInteger('project_id')->nullable()->change();
            $table->text('notes')->nullable();
            $table->text('result')->nullable();
            $table->timestamp('reported_at')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('project_tasks')->whereNull('project_id')->delete();

        Schema::table('project_tasks', static function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')->nullable(false)->change();
            $table->dropColumn(['notes', 'result', 'reported_at']);
        });
    }
};
