<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Maquila: laboratorios clientes, su lista de precios y los pagos de sus ordenes.
 *  - laboratorio_precios: solo los precios distintos al de BIOLAB.
 *  - pagos: abonos a una orden (no un simple si/no) para poder reutilizarlos en
 *    los estados de cuenta por paciente. Un pago no se borra: se anula.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laboratorios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('contacto')->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('email')->nullable();
            // Solo si entra al portal de resultados
            $table->string('usuario', 100)->nullable()->unique();
            $table->string('password')->nullable();
            $table->boolean('activo')->default(true);
            // PNG en base64: el disco de Railway se borra en cada despliegue
            $table->longText('logo')->nullable();
            $table->timestamps();
        });

        Schema::create('laboratorio_precios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laboratorio_id')->constrained('laboratorios')->cascadeOnDelete();
            $table->foreignId('estudio_id')->constrained('estudios')->cascadeOnDelete();
            $table->decimal('precio', 10, 2);
            $table->timestamps();

            $table->unique(['laboratorio_id', 'estudio_id']);
        });

        Schema::table('reportes', function (Blueprint $table) {
            // Un laboratorio con ordenes no se borra (se desactiva)
            $table->foreignId('laboratorio_id')->nullable()->constrained('laboratorios')->restrictOnDelete();
        });

        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporte_id')->constrained('reportes')->cascadeOnDelete();
            $table->decimal('monto', 10, 2);
            $table->timestamp('pagado_at');
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('anulado_at')->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['reporte_id', 'anulado_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
        Schema::table('reportes', fn (Blueprint $table) => $table->dropConstrainedForeignId('laboratorio_id'));
        Schema::dropIfExists('laboratorio_precios');
        Schema::dropIfExists('laboratorios');
    }
};
