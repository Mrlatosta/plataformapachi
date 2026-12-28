@php
    $pesos = fn ($n) => '$'.number_format($n, 2);
    $fecha = fn ($f) => \Carbon\Carbon::parse($f)->format('d/m/Y');
@endphp
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 1.2cm 1cm 1.5cm 1cm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111827; }
        .encabezado { width: 100%; border-bottom: 2px solid #08cc71; padding-bottom: 6px; margin-bottom: 10px; }
        .encabezado td { vertical-align: middle; }
        h1 { font-size: 14px; margin: 0; }
        h2 { font-size: 11px; margin: 12px 0 4px; color: #2b3a78; }
        .sub { font-size: 10px; color: #374151; margin-top: 2px; }
        table.datos { width: 100%; border-collapse: collapse; }
        table.datos thead { display: table-header-group; }
        table.datos th { background: #08cc71; color: #fff; text-align: left; padding: 3px 4px; }
        table.datos td { padding: 3px 4px; border-bottom: 0.5px solid #e5e7eb; vertical-align: top; }
        table.datos tr { page-break-inside: avoid; }
        table.datos .num, .num { text-align: right; white-space: nowrap; }
        .resumen { width: 55%; margin: 14px 0 0 45%; border-collapse: collapse; font-size: 10px; page-break-inside: avoid; }
        .resumen td { padding: 4px 6px; border-bottom: 0.5px solid #d1d5db; }
        .resumen .total td { font-weight: bold; font-size: 12px; border: 1.5px solid #08cc71; }
        .nota { font-size: 8px; color: #6b7280; margin-top: 10px; }
    </style>
</head>
<body>
    <table class="encabezado">
        <tr>
            <td style="width: 70px;"><img src="{{ public_path('img/pdf/imgbiolabtrans.png') }}" style="width: 60px;"></td>
            <td>
                <h1>Laboratorio de Análisis Clínicos "BIOLAB"</h1>
                <div class="sub">Estado de cuenta</div>
                <div class="sub">Generado el {{ now(config('app.local_timezone'))->format('d/m/Y g:i a') }}</div>
            </td>
            <td style="width: 220px; text-align: right;">
                <strong>{{ $paciente->nombre }}</strong>
                @if ($paciente->telefono)<div>Tel. {{ $paciente->telefono }}</div>@endif
            </td>
        </tr>
    </table>

    @foreach ([['Tickets pendientes', $cuenta['pendientes']], ['Liquidados en los últimos 30 días', $cuenta['liquidados_recientes']]] as [$titulo, $ordenes])
        @continue($loop->index === 1 && $ordenes->isEmpty())
        <h2>{{ $titulo }}</h2>
        @if ($ordenes->isEmpty())
            <p>No hay tickets pendientes de pago.</p>
        @else
            <table class="datos">
                <thead>
                    <tr>
                        <th style="width: 10%;">Folio</th>
                        <th style="width: 10%;">Fecha</th>
                        <th>Estudios</th>
                        <th class="num" style="width: 11%;">Precio</th>
                        <th class="num" style="width: 11%;">Total</th>
                        <th class="num" style="width: 19%;">Abonos</th>
                        <th class="num" style="width: 11%;">Saldo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ordenes as $orden)
                        <tr>
                            <td>{{ $orden['folio'] }}</td>
                            <td>{{ $fecha($orden['fecha']) }}</td>
                            <td>
                                @foreach ($orden['estudios'] as $e)<div>{{ $e['nombre'] }}</div>@endforeach
                                @if ($orden['monto_descuento'] > 0)<div>Descuento</div>@endif
                                @if ($orden['iva'] > 0)<div>IVA</div>@endif
                            </td>
                            <td class="num">
                                @foreach ($orden['estudios'] as $e)<div>{{ $pesos($e['precio']) }}</div>@endforeach
                                @if ($orden['monto_descuento'] > 0)<div>-{{ $pesos($orden['monto_descuento']) }}</div>@endif
                                @if ($orden['iva'] > 0)<div>{{ $pesos($orden['iva']) }}</div>@endif
                            </td>
                            <td class="num">{{ $pesos($orden['total']) }}</td>
                            <td class="num">
                                @forelse ($orden['abonos'] as $a)<div>{{ $fecha($a['fecha']) }} &nbsp; {{ $pesos($a['monto']) }}</div>@empty — @endforelse
                            </td>
                            <td class="num"><strong>{{ $pesos($orden['saldo']) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach

    <table class="resumen">
        <tr><td>Total de tickets pendientes ({{ $cuenta['pendientes']->count() }})</td><td class="num">{{ $pesos($cuenta['total']) }}</td></tr>
        <tr><td>Abonado</td><td class="num">{{ $pesos($cuenta['abonado']) }}</td></tr>
        <tr class="total"><td>SALDO POR PAGAR</td><td class="num">{{ $pesos($cuenta['saldo']) }}</td></tr>
    </table>

    <p class="nota">Los abonos se muestran como están registrados a la fecha en que se generó este documento.</p>
</body>
</html>
