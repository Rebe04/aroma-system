<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // default(0) porque la tabla ya tiene filas y la columna no admite
            // nulos: las ventas existentes quedan en cero y la migracion de
            // respaldo (120400) les copia el total. Hasta que RegisterSale
            // empiece a escribir subtotal explicitamente, una venta creada
            // desde la app cae con subtotal = 0; el respaldo corre una sola
            // vez y no corrige eso despues. Por eso este esquema no debe
            // llegar a una base viva antes del cambio en RegisterSale.
            $table->decimal('subtotal', 12, 2)->default(0)->after('branch_id');
            $table->decimal('surcharge_total', 12, 2)->default(0)->after('subtotal');
        });

        Schema::table('shifts', function (Blueprint $table) {
            // Nullable: un turno abierto todavia no tiene efectivo esperado.
            $table->decimal('cash_total', 12, 2)->nullable()->after('sales_total');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['subtotal', 'surcharge_total']);
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('cash_total');
        });
    }
};
