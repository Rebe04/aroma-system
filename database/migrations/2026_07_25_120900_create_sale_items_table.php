<?php

// database/migrations/2026_07_25_120900_create_sale_items_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('container_id')->constrained('supplies')->cascadeOnDelete();
            $table->foreignId('perfume_id')->constrained()->cascadeOnDelete();
            $table->decimal('ounces', 10, 2);
            $table->unsignedInteger('pheromone_drops')->default(0);
            $table->decimal('price_per_oz', 12, 2);
            $table->decimal('container_price', 12, 2);
            $table->decimal('pheromone_price_per_drop', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->string('ounce_source')->default('manual');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
