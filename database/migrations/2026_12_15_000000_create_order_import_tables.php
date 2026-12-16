<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_import_files', function (Blueprint $table): void {
            $table->id();
            $table->string('filename');
            $table->char('sha256', 64)->unique();
            $table->string('stored_path');
            $table->string('source', 20);
            $table->string('location')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->json('notes')->nullable();
            $table->json('extraction')->nullable();
            $table->timestamps();
        });

        Schema::create('order_import_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_import_file_id')->constrained()->cascadeOnDelete();
            $table->string('pages')->nullable();
            $table->string('document_type', 30);
            $table->string('type');
            $table->string('payment');
            $table->string('location')->nullable();
            $table->date('order_date')->nullable();
            $table->string('order_id')->nullable()->index();
            $table->string('customer_id')->nullable();
            $table->string('customer_name')->nullable();
            $table->json('lines');
            $table->json('reading_issues')->nullable();
            $table->json('issues')->nullable();
            $table->string('status', 20)->default('review')->index();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_import_orders');
        Schema::dropIfExists('order_import_files');
    }
};
