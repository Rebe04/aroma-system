<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * sales y shifts no tenian ningun indice propio: foreignId()->constrained()
     * crea la restriccion, y PostgreSQL no crea indice por eso. MySQL si, pero
     * produccion es Postgres.
     *
     * WorkTrail::spans() hace MIN/MAX agrupados por user_id sin acotar por
     * fecha, o sea un barrido completo del historico. GET /nomina paso de dos
     * barridos de sales a tres, y GET /nomina/{user}/esquema paso de no tocar
     * sales a barrerla entera, porque su aviso de mora ahora llega por
     * Arrears::forSeller().
     *
     * Los dos indices sirven tambien a Sale::subtotalsByUser(), que ya barria
     * por esas mismas dos columnas.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->index(['user_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'created_at']);
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'opened_at']);
        });
    }
};
