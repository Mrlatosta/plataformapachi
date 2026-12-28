<?php

namespace App\Http\Controllers;

use App\Models\Estudio;
use App\Models\Laboratorio;
use App\Models\Pago;
use App\Models\Reporte;
use App\Services\CuentaLaboratorio;
use App\Services\ReportePdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Maquila: laboratorios clientes, precios, pagos y estado de cuenta. */
class LaboratorioController extends Controller
{
    private const LOGO_ANCHO = 600;
    private const LOGO_PIXELES_MAXIMOS = 25_000_000; // evita agotar memoria

    public function page()
    {
        $saldos = CuentaLaboratorio::saldos();

        return Inertia::render('Laboratorios/Index', [
            'laboratorios' => Laboratorio::withCount('precios')->orderBy('nombre')->get()->map(fn (Laboratorio $l) => [
                ...$l->toArray(),
                'logo_url' => self::logoUrl($l),
                'ordenes' => $saldos[$l->id]['ordenes'] ?? 0,
                'saldo' => $saldos[$l->id]['saldo'] ?? 0,
            ]),
        ]);
    }

    /** Para elegirlo en la captura (Administrador y Recepcion): sin usuario ni datos de cobro. */
    public function opciones()
    {
        return Laboratorio::with('precios:id,laboratorio_id,estudio_id,precio')->orderBy('nombre')->get()
            ->map(fn (Laboratorio $l) => [
                'id' => $l->id,
                'nombre' => $l->nombre,
                'activo' => $l->activo,
                'precios' => (object) $l->precios->mapWithKeys(fn ($p) => [$p->estudio_id => (float) $p->precio])->all(),
            ]);
    }

    public function show(Request $request, int $id)
    {
        $laboratorio = Laboratorio::findOrFail($id);
        $propios = $laboratorio->precios()->pluck('precio', 'estudio_id');

        return Inertia::render('Laboratorios/Show', [
            'laboratorio' => [...$laboratorio->toArray(), 'logo_url' => self::logoUrl($laboratorio)],
            'cuenta' => fn () => CuentaLaboratorio::mes($laboratorio, $this->mes($request)),
            'precios' => fn () => Estudio::orderBy('nombre')->get(['id', 'nombre', 'precio'])->map(fn (Estudio $e) => [
                'estudio_id' => $e->id,
                'nombre' => $e->nombre,
                'precio_biolab' => (float) $e->precio,
                'precio' => isset($propios[$e->id]) ? (float) $propios[$e->id] : null,
            ]),
        ]);
    }

    private function validar(Request $request, ?Laboratorio $actual = null): array
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:255',
            'contacto' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'usuario' => 'nullable|string|max:100|unique:laboratorios,usuario'.($actual ? ",{$actual->id}" : ''),
            // Al ponerle usuario por primera vez tambien necesita contraseña
            'password' => ($actual?->password ? 'nullable' : 'nullable|required_with:usuario').'|string|min:6',
            'activo' => 'boolean',
            'logo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:4096',
            'quitar_logo' => 'boolean',
        ], [
            'nombre.required' => 'El nombre del laboratorio es obligatorio',
            'email.email' => 'El correo no es válido',
            'usuario.unique' => 'Este usuario ya está en uso',
            'password.required_with' => 'Si le das usuario para el portal, ponle también una contraseña',
            'password.min' => 'La contraseña debe tener al menos 6 caracteres',
            'logo.mimes' => 'El logo debe ser JPG, PNG o WebP',
            'logo.max' => 'El logo pesa demasiado; usa uno de menos de 4 MB',
            'logo.uploaded' => 'No se pudo subir el logo; usa uno de menos de 2 MB',
        ]);

        $repetido = Laboratorio::when($actual, fn ($q) => $q->whereKeyNot($actual->id))->get(['id', 'nombre'])
            ->first(fn (Laboratorio $l) => Str::lower(Str::ascii(Str::squish($l->nombre))) === Str::lower(Str::ascii(Str::squish($datos['nombre']))));
        if ($repetido) {
            throw ValidationException::withMessages(['nombre' => "Ya existe «{$repetido->nombre}»."]);
        }

        return $datos;
    }

    private function guardar(Laboratorio $laboratorio, array $datos, ?UploadedFile $logo): void
    {
        $quitarLogo = (bool) ($datos['quitar_logo'] ?? false);
        unset($datos['logo'], $datos['quitar_logo']);

        if (blank($datos['password'] ?? null)) {
            unset($datos['password']);
        }
        // Quitarle el usuario lo saca del portal
        if (array_key_exists('usuario', $datos) && blank($datos['usuario'])) {
            $datos['usuario'] = null;
            $datos['password'] = null;
        }

        $laboratorio->fill($datos);
        if ($logo) {
            $laboratorio->logo = $this->procesarLogo($logo);
        } elseif ($quitarLogo) {
            $laboratorio->logo = null;
        }
        $laboratorio->save();
    }

    public function store(Request $request)
    {
        $this->guardar(new Laboratorio, $this->validar($request), $request->file('logo'));

        return back();
    }

    // POST tambien para editar: PHP no lee archivos en PUT
    public function update(Request $request, int $id)
    {
        $laboratorio = Laboratorio::findOrFail($id);
        $this->guardar($laboratorio, $this->validar($request, $laboratorio), $request->file('logo'));

        return back();
    }

    public function destroy(int $id)
    {
        $laboratorio = Laboratorio::findOrFail($id);

        if ($laboratorio->reportes()->exists()) {
            throw ValidationException::withMessages([
                'laboratorio' => 'Este laboratorio tiene órdenes registradas. Desactívalo en lugar de borrarlo para no perder sus cuentas.',
            ]);
        }

        $laboratorio->delete();

        return back();
    }

    /** Reemplaza la lista de precios propia. Sin precio (null) se cobra el de BIOLAB. */
    public function precios(Request $request, int $id)
    {
        $laboratorio = Laboratorio::findOrFail($id);
        $datos = $request->validate([
            'precios' => 'present|array',
            'precios.*.estudio_id' => 'required|integer|distinct|exists:estudios,id',
            'precios.*.precio' => 'required|numeric|min:0|max:999999',
        ], [
            'precios.*.precio.*' => 'Cada precio debe ser un número mayor o igual a 0',
        ]);

        DB::transaction(function () use ($laboratorio, $datos) {
            $laboratorio->precios()->whereNotIn('estudio_id', collect($datos['precios'])->pluck('estudio_id'))->delete();
            foreach ($datos['precios'] as $fila) {
                $laboratorio->precios()->updateOrCreate(['estudio_id' => $fila['estudio_id']], ['precio' => $fila['precio']]);
            }
        });

        return back();
    }

    /**
     * Interruptor Pagado / No pagado de una orden de maquila. "Pagado" abona lo que
     * falta; "No pagado" anula sus abonos (quedan registrados como anulados).
     */
    public function pago(Request $request, int $id)
    {
        $pagado = $request->validate(['pagado' => 'required|boolean'])['pagado'];

        DB::transaction(function () use ($id, $pagado, $request) {
            // El candado evita abonar dos veces con doble clic
            $reporte = Reporte::whereNotNull('laboratorio_id')->lockForUpdate()->findOrFail($id);
            $reporte->load(['estudios', 'pagos']);

            if (! $pagado) {
                $reporte->pagos()->update(['anulado_at' => now(), 'anulado_por' => $request->user()->id]);
            } elseif ($reporte->saldo > 0) {
                Pago::create([
                    'reporte_id' => $reporte->id,
                    'monto' => $reporte->saldo,
                    'pagado_at' => now(),
                    'registrado_por' => $request->user()->id,
                ]);
            }
        });

        return back();
    }

    public function estadoCuentaPdf(Request $request, int $id)
    {
        $laboratorio = Laboratorio::findOrFail($id);
        $mes = $this->mes($request);

        $pdf = Pdf::loadView('pdf.estado_cuenta_laboratorio', [
            'laboratorio' => $laboratorio,
            'cuenta' => CuentaLaboratorio::mes($laboratorio, $mes),
        ])->setPaper('letter', 'portrait');
        ReportePdf::numerarPaginas($pdf, 8);

        return $pdf->download('Estado de cuenta - '.Str::slug($laboratorio->nombre).' - '.$mes.'.pdf');
    }

    private function mes(Request $request): string
    {
        $mes = (string) $request->query('mes');

        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mes) ? $mes : now(config('app.local_timezone'))->format('Y-m');
    }

    private static function logoUrl(Laboratorio $laboratorio): ?string
    {
        return $laboratorio->logo ? 'data:image/png;base64,'.$laboratorio->logo : null;
    }

    /** PNG reducido: DomPDF lo lee siempre y conserva la transparencia. */
    private function procesarLogo(UploadedFile $archivo): string
    {
        $info = @getimagesize($archivo->getRealPath());
        $imagen = $info && $info[0] * $info[1] <= self::LOGO_PIXELES_MAXIMOS
            ? @imagecreatefromstring($archivo->get())
            : false;

        if (! $imagen) {
            throw ValidationException::withMessages(['logo' => 'No pudimos leer el logo o es demasiado grande. Usa un JPG, PNG o WebP más pequeño.']);
        }

        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $escala = min(1, self::LOGO_ANCHO / max($ancho, $alto));
        $w = max(1, (int) round($ancho * $escala));
        $h = max(1, (int) round($alto * $escala));

        $nueva = imagecreatetruecolor($w, $h);
        imagealphablending($nueva, false);
        imagesavealpha($nueva, true);
        imagecopyresampled($nueva, $imagen, 0, 0, 0, 0, $w, $h, $ancho, $alto);

        ob_start();
        imagepng($nueva, null, 9);

        return base64_encode(ob_get_clean());
    }
}
