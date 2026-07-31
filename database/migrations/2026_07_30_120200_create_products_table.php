<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            // Sin uuid: el SKU es el codigo que mira una persona, y las rutas
            // usan id como en Insumos.
            $table->string('sku')->nullable();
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

        // Partial unique index: sku must be unique only among non-deleted
        // products, matching StoreProductRequest/UpdateProductRequest's
        // Rule::unique(...)->whereNull('deleted_at'). A plain fluent unique()
        // on `sku` would count soft-deleted rows too, so reusing a deleted
        // product's sku would pass validation and then throw a raw
        // QueryException on insert instead of the Spanish 422 the plan
        // mandates. Laravel's fluent unique() can't express a WHERE clause,
        // so this is raw SQL using double-quoted identifiers, which both
        // sqlite (tests) and Postgres (prod) accept.
        //
        // Un catalogo sin codificar sigue siendo posible: un indice unico,
        // parcial o no, nunca considera dos NULL iguales entre si, en
        // PostgreSQL ni en SQLite. No hace falta agregar "sku IS NOT NULL"
        // al WHERE para permitir varios productos activos sin sku.
        DB::statement('CREATE UNIQUE INDEX "products_sku_active_unique" ON "products" ("sku") WHERE "deleted_at" IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
