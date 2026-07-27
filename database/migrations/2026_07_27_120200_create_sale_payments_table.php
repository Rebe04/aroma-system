<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();

            // restrictOnDelete y no cascade: perder como se pago una venta
            // porque alguien borro un medio seria destruir historia. El
            // controlador ademas bloquea el borrado antes de llegar aqui;
            // esto es la red de seguridad de la base.
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();

            $table->decimal('amount', 12, 2);

            // Recargo congelado: tipo, valor vigente al vender y el resultado
            // en pesos. Mismo patron con el que sale_items congela
            // price_per_oz — subir la tasa manana no puede reescribir lo que
            // un cliente pago hoy.
            $table->string('surcharge_type')->nullable();
            $table->decimal('surcharge_value', 12, 2)->nullable();
            $table->decimal('surcharge_amount', 12, 2)->default(0);

            $table->string('reference', 50)->nullable();
            $table->timestamps();

            // Sin unique(sale_id, payment_method_id): dos tarjetas distintas en
            // una misma venta son dos filas del mismo medio con recibos
            // distintos.
            $table->index('sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
    }
};
