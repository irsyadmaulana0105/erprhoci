<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_settings', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->time('in_time')->nullable();
            $table->time('out_time')->nullable();
            $table->time('intern_in_time')->nullable();
            $table->time('intern_out_time')->nullable();
            $table->unsignedSmallInteger('tolerance')->default(0);
            $table->json('work_days')->nullable();
            // Hari sebelum tanggal ini tidak dihitung alpa, karena jam kerjanya belum berlaku.
            $table->date('counts_from')->nullable();
            $table->json('disabled_features')->nullable();
            $table->string('signer_name')->nullable();
            $table->string('signer_title')->nullable();
            $table->timestamps();
        });

        Schema::create('holidays', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('name', 100);
            $table->timestamps();
            $table->unique(['company_id', 'date']);
        });

        Schema::create('leave_requests', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('reason', 1000);
            $table->string('attachment')->nullable();
            $table->string('status', 20)->default('menunggu');
            $table->string('decision_note', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'user_id', 'start_date']);
        });

        Schema::create('work_certificates', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('number', 60);
            $table->date('date');
            $table->string('purpose')->nullable();
            // Disalin saat terbit, supaya surat lama tidak berubah ketika jabatan atau penanda tangannya diganti.
            $table->string('name');
            $table->string('job_title');
            $table->string('employee_number', 40)->nullable();
            $table->string('member_type', 20);
            $table->date('start_date');
            $table->string('signer_name');
            $table->string('signer_title');
            $table->timestamps();
            $table->unique(['company_id', 'number']);
        });

        // Disimpan saat absen, supaya rekap lama tidak berubah ketika jam kerja diganti.
        Schema::table('attendances', static fn (Blueprint $table) => $table->unsignedSmallInteger('late_minutes')->nullable());

        Schema::table('cash_entries', static function (Blueprint $table) {
            $table->bigInteger('requested_amount')->nullable();
            $table->string('bank_account')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('transfer_proof')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cash_entries', static function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['requested_amount', 'bank_account', 'approved_at', 'transfer_proof']);
        });
        Schema::dropColumns('attendances', ['late_minutes']);
        Schema::dropIfExists('work_certificates');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('employee_settings');
    }
};
