<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('company_user')->where('employee_number', '')->update(['employee_number' => null]);

        // Diperiksa semua dulu, supaya migrasi tidak berhenti di tengah.
        $this->refuseDuplicates('estimates', 'estimate_number', 'Nomor penawaran');
        $this->refuseDuplicates('company_user', 'employee_number', 'Nomor karyawan');
        $this->refuseDuplicates('company_profiles', null, 'Profil perusahaan');

        // Sisa keanggotaan dari akun atau perusahaan yang sudah dihapus.
        DB::table('company_user')
            ->whereNotExists(static fn ($query) => $query->from('users')->whereColumn('users.id', 'company_user.user_id'))
            ->orWhereNotExists(static fn ($query) => $query->from('companies')->whereColumn('companies.id', 'company_user.company_id'))
            ->delete();

        Schema::table('estimates', static fn (Blueprint $table) => $table->unique(['company_id', 'estimate_number']));
        Schema::table('company_profiles', static fn (Blueprint $table) => $table->unique('company_id'));
        Schema::table('company_user', static function (Blueprint $table) {
            $table->unique(['company_id', 'employee_number']);
            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        // Rekap absen tidak ikut hilang ketika sebuah akun dihapus.
        Schema::table('attendances', static function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', static function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('company_user', static function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropForeign(['user_id']);
            $table->dropUnique(['company_id', 'employee_number']);
        });
        // Kunci asing company_id tetap butuh indeks sebelum indeks uniknya dilepas.
        Schema::table('company_profiles', static fn (Blueprint $table) => $table->index('company_id'));
        Schema::table('company_profiles', static fn (Blueprint $table) => $table->dropUnique(['company_id']));
        Schema::table('estimates', static fn (Blueprint $table) => $table->index('company_id'));
        Schema::table('estimates', static fn (Blueprint $table) => $table->dropUnique(['company_id', 'estimate_number']));
    }

    private function refuseDuplicates(string $table, ?string $column, string $label): void
    {
        $columns = array_filter(['company_id', $column]);
        $double = DB::table($table)
            ->select($columns)
            ->when($column, static fn ($query) => $query->whereNotNull($column))
            ->groupBy($columns)
            ->havingRaw('count(*) > 1')
            ->get();

        if ($double->isNotEmpty()) {
            throw new RuntimeException("{$label} ada yang dobel: " . $double->pluck($column ?? 'company_id')->join(', ') . '. Bedakan dulu di portal, lalu jalankan pemasangan lagi. Belum ada data yang diubah.');
        }
    }
};
