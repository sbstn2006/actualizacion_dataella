<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $columns = ['classification', 'price', 'type', 'product_range', 'unit'];
        $existingColumns = array_filter($columns, static fn (string $column): bool => Schema::hasColumn('products', $column));

        if ($existingColumns !== []) {
            throw new LogicException('Ya existen columnas comerciales en [products]: '.implode(', ', $existingColumns).'.');
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->string('classification', 100)->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('type', 100)->nullable();
            $table->string('product_range', 100)->nullable();
            $table->string('unit', 50)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $columns = ['classification', 'price', 'type', 'product_range', 'unit'];

        foreach ($columns as $column) {
            if (Schema::hasColumn('products', $column)
                && DB::table('products')->whereNotNull($column)->exists()) {
                throw new LogicException("No se puede revertir la migración: hay productos con [{$column}] informado.");
            }
        }

        $existingColumns = array_values(array_filter(
            $columns,
            static fn (string $column): bool => Schema::hasColumn('products', $column),
        ));

        if ($existingColumns !== []) {
            Schema::table('products', function (Blueprint $table) use ($existingColumns): void {
                $table->dropColumn($existingColumns);
            });
        }
    }
};
