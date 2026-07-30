<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            // Sin uuid: el SKU es el codigo que mira una persona, y las rutas
            // usan id como en Insumos. Nullable y unico a la vez: PostgreSQL y
            // SQLite admiten varios NULL bajo un indice unico, asi que un
            // catalogo sin codificar sigue siendo posible.
            $table->string('sku')->nullable()->unique();
            // nullOnDelete y no cascade: borrar un tipo no puede llevarse los
            // productos que clasificaba.
            $table->foreignId('product_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            // No es nullable: "vacio" y "cero" significarian lo mismo, y dos
            // formas de decir lo mismo son una que alguien va a olvidar
            // comparar. Cero quiere decir "este producto no comisiona".
            $table->decimal('commission_per_unit', 12, 2)->default(0);
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index('product_type_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
