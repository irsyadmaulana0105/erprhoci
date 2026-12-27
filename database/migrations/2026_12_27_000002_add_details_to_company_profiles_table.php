<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TEXTS = ['vision', 'mission', 'values', 'clients', 'partners', 'certifications', 'offices'];

    public function up(): void
    {
        Schema::table('company_profiles', function (Blueprint $table) {
            foreach (self::TEXTS as $column) {
                $table->text($column)->nullable();
            }

            $table->string('instagram', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_profiles', function (Blueprint $table) {
            $table->dropColumn([...self::TEXTS, 'instagram']);
        });
    }
};
