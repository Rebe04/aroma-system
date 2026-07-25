<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->decimal('opening_float', 12, 2)->default(0);
            $table->decimal('counted_amount', 12, 2)->nullable();
            $table->decimal('sales_total', 12, 2)->nullable();
            $table->unsignedInteger('sales_count')->nullable();
            $table->decimal('difference', 12, 2)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'closed_at']);
        });

        // Partial unique index: at most one OPEN shift (closed_at IS NULL) per
        // user. This is the real concurrency backstop for OpenShift — a plain
        // lockForUpdate()->exists() check locks nothing when zero rows match,
        // so on Postgres two concurrent opens for a user with no open shift
        // would both pass the check and insert duplicates without this.
        // Laravel's fluent unique() can't express a WHERE clause, so this is
        // raw SQL using double-quoted identifiers, which both sqlite (tests)
        // and Postgres (prod) accept.
        DB::statement('CREATE UNIQUE INDEX "shifts_user_id_open_unique" ON "shifts" ("user_id") WHERE "closed_at" IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
