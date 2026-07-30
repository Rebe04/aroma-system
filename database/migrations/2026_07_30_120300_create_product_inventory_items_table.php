<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_inventory_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Entero con signo, no unsigned: las unidades no se parten, y la
            // venta nunca bloquea — el faltante se guarda en negativo y se
            // pinta en rojo, igual que el resto del stock desde Fase 3.
            $table->integer('quantity')->default(0);
            $table->timestamps();

            // La invariante de una sola fila de stock por producto y sucursal.
            // Es el respaldo de las acciones, que ya bloquean la fila.
            $table->unique(['branch_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_inventory_items');
    }
};
