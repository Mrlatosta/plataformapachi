<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario de reactivos y consumibles.
 *  - La existencia es la suma de los movimientos (entradas +, salidas -).
 *  - estudio_insumos: gasto aproximado por estudio. Solo sirve para estimar;
 *    capturar un estudio NO descuenta existencias.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insumos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('unidad', 30);
            $table->decimal('stock_minimo', 12, 3)->default(0);
            $table->decimal('costo_unitario', 12, 4)->default(0);
            $table->boolean('cadena_frio')->default(false);
            $table->boolean('activo')->default(true);
            $table->string('notas', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('insumo_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insumo_id')->constrained('insumos')->restrictOnDelete();
            $table->string('tipo', 10); // entrada | salida | ajuste
            $table->decimal('cantidad', 12, 3); // con signo
            $table->string('lote', 60)->nullable();
            $table->date('caducidad')->nullable();
            $table->string('motivo')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['insumo_id', 'created_at']);
        });

        Schema::create('estudio_insumos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estudio_id')->constrained('estudios')->cascadeOnDelete();
            $table->foreignId('insumo_id')->constrained('insumos')->cascadeOnDelete();
            $table->decimal('cantidad', 12, 3);
            $table->timestamps();

            $table->unique(['estudio_id', 'insumo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estudio_insumos');
        Schema::dropIfExists('insumo_movimientos');
        Schema::dropIfExists('insumos');
    }
};
