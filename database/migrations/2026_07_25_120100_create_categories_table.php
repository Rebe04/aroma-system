<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('price_per_oz', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        // Partial unique index: name must be unique only among non-deleted
        // categories, matching StoreCategoryRequest/UpdateCategoryRequest's
        // Rule::unique(...)->whereNull('deleted_at'). A plain fluent unique()
        // on `name` would count soft-deleted rows too, so reusing a deleted
        // category's name would pass validation and then throw a raw
        // QueryException on insert instead of the Spanish 422 the plan
        // mandates. Laravel's fluent unique() can't express a WHERE clause,
        // so this is raw SQL using double-quoted identifiers, which both
        // sqlite (tests) and Postgres (prod) accept.
        DB::statement('CREATE UNIQUE INDEX "categories_name_active_unique" ON "categories" ("name") WHERE "deleted_at" IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
