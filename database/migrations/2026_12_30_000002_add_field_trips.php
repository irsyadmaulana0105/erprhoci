<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dinas luar memakai alur pengajuan yang sama dengan sakit, izin, dan cuti.
        Schema::table('leave_requests', static function (Blueprint $table) {
            $table->string('destination', 150)->nullable()->after('end_date');
            $table->time('start_time')->nullable()->after('destination');
            $table->foreignId('project_id')->nullable()->after('start_time')->constrained()->nullOnDelete();
        });

        Schema::table('attendances', static function (Blueprint $table) {
            $table->foreignId('leave_request_id')->nullable()->after('late_minutes')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', static fn (Blueprint $table) => $table->dropConstrainedForeignId('leave_request_id'));

        // Kode sebelum fitur ini tidak mengenal jenis dinas.
        DB::table('leave_requests')->where('type', 'dinas')->delete();
        Schema::table('leave_requests', static function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn(['destination', 'start_time']);
        });
    }
};
