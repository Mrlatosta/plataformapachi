<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Recordatorio: cuando le toca al paciente repetir el estudio y si ya se le contacto. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reporte_estudio', function (Blueprint $table) {
            $table->date('repetir_el')->nullable()->index();
            $table->timestamp('repetir_contactado_at')->nullable();
            $table->foreignId('repetir_contactado_por')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reporte_estudio', function (Blueprint $table) {
            $table->dropConstrainedForeignId('repetir_contactado_por');
            $table->dropColumn(['repetir_el', 'repetir_contactado_at']);
        });
    }
};
