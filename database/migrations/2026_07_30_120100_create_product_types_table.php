<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_types', function (Blueprint $table): void {
            $table->id();
            // Unico sobre toda la tabla, borrados incluidos. Un indice parcial
            // (WHERE deleted_at IS NULL) resolveria el otro lado, pero
            // Blueprint no lo expresa de forma portable entre PostgreSQL y
            // SQLite. La consecuencia asumida: el nombre de un tipo borrado
            // queda tomado, y el formulario lo dice con un mensaje claro en
            // vez de reventar con un 500.
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_types');
    }
};
