<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_payments', function (Blueprint $table): void {
            $table->id();
            // Restrict, no cascade: borrar un usuario no puede llevarse la
            // constancia de lo que se le pago.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('cycle', 7);

            // El esquema aplicado queda congelado junto con su resultado:
            // reimprimir el desprendible de marzo en diciembre tiene que dar
            // el mismo papel aunque el esquema haya cambiado tres veces.
            $table->string('compensation_type');
            $table->decimal('sales_total', 14, 2);
            $table->decimal('base_salary', 12, 2);
            $table->decimal('commission_total', 12, 2);
            $table->decimal('calculated_amount', 12, 2);
            $table->decimal('paid_amount', 12, 2);
            $table->json('breakdown');
            $table->text('note')->nullable();

            $table->timestamp('paid_at');
            $table->foreignId('paid_by_id')->constrained('users')->restrictOnDelete();

            // Un pago no se borra: se anula, que es un estado con autor, fecha
            // y motivo. La fila sigue siendo visible e imprimible a proposito.
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();

            $table->timestamps();

            // Sin unique(user_id, cycle): la regla real es un pago *vigente*
            // por vendedor y ciclo, y un indice no distingue un pago anulado
            // de uno vivo. Con el, un ciclo anulado no se podria volver a
            // pagar. La impone RegisterPayrollPayment en su transaccion.
            $table->index(['user_id', 'cycle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_payments');
    }
};
