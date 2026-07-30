<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_product_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            // Snapshots: el precio y la comision del dia de la venta. Si la
            // nomina preguntara el commission_per_unit de hoy, subirlo
            // reescribiria un mes ya trabajado — y si ese mes ya se pago, la
            // tabla contradiria al desprendible que ya circulo.
            $table->decimal('unit_price', 12, 2);
            $table->decimal('commission_per_unit', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();

            // Explicito: PostgreSQL no indexa las claves foraneas solo, y la
            // nomina barre esta tabla por rango de fecha uniendo con sales.
            $table->index('sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_product_items');
    }
};
