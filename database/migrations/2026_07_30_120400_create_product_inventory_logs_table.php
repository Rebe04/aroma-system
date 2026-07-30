<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_inventory_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_inventory_item_id')->constrained()->cascadeOnDelete();
            // nullOnDelete: borrar al usuario no puede borrar la constancia de
            // lo que movio. La pantalla lo muestra como "Usuario eliminado".
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('quantity_before');
            $table->integer('quantity_after');
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_inventory_logs');
    }
};
