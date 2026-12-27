<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            // Harga disimpan dalam sen, jadi integer biasa hanya cukup sampai sekitar Rp21 juta.
            $table->bigInteger('price')->default(0)->change();
            $table->text('description')->nullable()->change();
            $table->string('category', 100)->nullable()->index();
            $table->string('unit', 30)->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_published')->default(false);
            $table->boolean('show_price')->default(true);
        });

        Schema::table('company_profiles', function (Blueprint $table) {
            $table->boolean('is_public')->default(false);
            $table->string('tagline', 160)->nullable();
            $table->text('about')->nullable();
            $table->text('services')->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->string('cover_image')->nullable();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('estimate_id')->nullable()->constrained('estimates')->nullOnDelete();
            $table->string('number', 50);
            $table->string('name');
            $table->string('location')->nullable();
            $table->string('status')->default('planned');
            $table->date('start_date');
            $table->date('end_date');
            $table->text('notes')->nullable();
            $this->blameAndTimestamps($table);
            $table->unique(['company_id', 'number']);
        });

        Schema::create('project_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedInteger('sort')->default(0);
            $this->blameAndTimestamps($table);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('number', 50);
            $table->date('date');
            $table->date('expected_date')->nullable();
            $table->string('status')->default('draft');
            $table->string('currency_code', 3);
            $table->text('delivery_address')->nullable();
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('tax_total')->default(0);
            $table->bigInteger('total')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $this->blameAndTimestamps($table);
            $table->unique(['company_id', 'number']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('unit', 30)->nullable();
            $table->bigInteger('unit_price')->default(0);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('delivery_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('estimate_id')->nullable()->constrained('estimates')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('number', 50);
            $table->date('date');
            $table->string('status')->default('draft');
            $table->string('recipient_name')->nullable();
            $table->string('recipient_phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('driver_name')->nullable();
            $table->string('vehicle_number', 20)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('received_by')->nullable();
            $this->blameAndTimestamps($table);
            $table->unique(['company_id', 'number']);
        });

        Schema::create('delivery_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('unit', 30)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->dateTime('remind_at');
            $table->dateTime('done_at')->nullable();
            $this->blameAndTimestamps($table);
        });

        Schema::create('reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('key', 150);
            $table->timestamp('sent_at');
            $table->unique(['company_id', 'key']);
        });
    }

    public function down(): void
    {
        foreach (['reminder_deliveries', 'reminders', 'delivery_note_items', 'delivery_notes', 'purchase_order_items', 'purchase_orders', 'project_tasks', 'projects'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('company_profiles', function (Blueprint $table) {
            $table->dropColumn(['is_public', 'tagline', 'about', 'services', 'whatsapp', 'cover_image']);
        });

        // Tipe price dan description dibiarkan lebar supaya data yang sudah masuk tidak terpotong.
        Schema::table('offerings', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'unit', 'image', 'is_published', 'show_price']);
        });
    }

    private function blameAndTimestamps(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamps();
    }
};
