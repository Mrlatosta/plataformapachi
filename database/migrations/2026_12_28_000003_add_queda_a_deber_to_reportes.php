<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas por paciente: solo se registra la excepcion. Las ordenes anteriores (y
 * las nuevas sin esta marca) se dan por pagadas, porque nunca se guardo su cobro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reportes', fn (Blueprint $table) => $table->boolean('queda_a_deber')->default(false)->index());
    }

    public function down(): void
    {
        Schema::table('reportes', fn (Blueprint $table) => $table->dropColumn('queda_a_deber'));
    }
};
