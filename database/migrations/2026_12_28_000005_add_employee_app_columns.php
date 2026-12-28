<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_user', static fn (Blueprint $table) => $table->string('employee_number', 40)->nullable());

        Schema::table('cash_entries', static function (Blueprint $table) {
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rejected_reason', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cash_entries', static function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_by');
            $table->dropColumn('rejected_reason');
        });
        Schema::dropColumns('company_user', ['employee_number']);
    }
};
