@php
    $difference = $payment->difference();
    $money = fn (float $value): string => '$ '.number_format($value, 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Desprendible {{ $payment->folio() }}</title>
    <style>
        @page { margin: 1.5cm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; padding-bottom: 12px; }
        .brand { font-size: 18px; font-weight: bold; }
        .doc { text-align: right; }
        .doc .kind { font-size: 12px; letter-spacing: 1px; color: #6b7280; }
        .doc .folio { font-size: 16px; font-weight: bold; font-family: DejaVu Sans Mono, monospace; }
        .rule { border-top: 2px solid #1f2937; height: 1px; }
        .meta td { padding: 3px 0; }
        .meta .k { color: #6b7280; width: 22%; }
        .lines th { text-align: left; font-size: 9px; letter-spacing: 1px; color: #6b7280;
                    border-bottom: 1px solid #d1d5db; padding: 6px 0; }
        .lines td { padding: 5px 0; border-bottom: 1px solid #f3f4f6; }
        .lines .amount { text-align: right; font-family: DejaVu Sans Mono, monospace; }
        .lines .detail { display: block; font-size: 9px; color: #6b7280; }
        .total td { padding-top: 10px; font-size: 15px; font-weight: bold; border-top: 2px solid #1f2937; }
        .sign { margin-top: 50px; }
        .sign td { padding-top: 26px; border-top: 1px solid #9ca3af; text-align: center;
                   font-size: 9px; color: #6b7280; }
        .foot { margin-top: 18px; font-size: 9px; color: #6b7280; }
        .voided { position: absolute; top: 38%; left: 12%; font-size: 76px; font-weight: bold;
                  color: #dc2626; opacity: 0.16; letter-spacing: 8px; }
        .voided-note { margin-top: 10px; padding: 8px; border: 1px solid #dc2626;
                       color: #dc2626; font-size: 10px; }
    </style>
</head>
<body>
    @if ($payment->isVoided())
        {{-- Marca de agua sin rotar: dompdf no aplica transform de forma fiable. --}}
        <div class="voided">ANULADO</div>
    @endif

    <table class="head">
        <tr>
            <td>
                @if ($branding['logo'])
                    <img src="{{ $branding['logo'] }}" alt="" style="height: 42px; margin-bottom: 6px;">
                @endif
                <div class="brand">{{ $branding['name'] }}</div>
                @if ($branding['nit'])
                    <div style="color: #6b7280;">NIT {{ $branding['nit'] }}</div>
                @endif
            </td>
            <td class="doc">
                <div class="kind">DESPRENDIBLE DE PAGO</div>
                <div class="folio">{{ $payment->folio() }}</div>
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    <table class="meta">
        <tr>
            <td class="k">Empleado</td><td>{{ $payment->user->name }}</td>
            <td class="k">Ciclo</td><td>{{ $cycleLabel }}</td>
        </tr>
        <tr>
            <td class="k">Esquema</td><td>{{ $payment->compensation_type->label() }}</td>
            <td class="k">Pagado</td><td>{{ $payment->paid_at->timezone(config('aroma.timezone'))->format('d/m/Y') }}</td>
        </tr>
    </table>

    <table class="lines" style="margin-top: 14px;">
        <thead>
            <tr><th>CONCEPTO</th><th style="text-align: right;">VALOR</th></tr>
        </thead>
        <tbody>
            @foreach ($payment->breakdown as $line)
                <tr>
                    <td>
                        {{ $line['concepto'] }}
                        @if ($line['detalle'])
                            <span class="detail">{{ $line['detalle'] }}</span>
                        @endif
                    </td>
                    <td class="amount">{{ $money((float) $line['monto']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td style="text-align: right; font-weight: bold;">Calculado</td>
                <td class="amount" style="font-weight: bold;">{{ $money((float) $payment->calculated_amount) }}</td>
            </tr>
            @if ($difference != 0.0)
                <tr>
                    <td>
                        Ajuste
                        @if ($payment->note)
                            <span class="detail">{{ $payment->note }}</span>
                        @endif
                    </td>
                    <td class="amount">{{ ($difference < 0 ? '− ' : '+ ').$money(abs($difference)) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <table class="total">
        <tr>
            <td>TOTAL PAGADO</td>
            <td class="amount" style="text-align: right; font-family: DejaVu Sans Mono, monospace;">
                {{ $money((float) $payment->paid_amount) }}
            </td>
        </tr>
    </table>

    <div class="foot">
        Ventas del ciclo {{ $money((float) $payment->sales_total) }}
        @if ($payment->paidBy)
            · Registró: {{ $payment->paidBy->name }}
        @endif
    </div>

    @if ($payment->isVoided())
        <div class="voided-note">
            <strong>Este desprendible quedó sin efecto.</strong>
            Motivo: {{ $payment->void_reason }}.
            Anulado el {{ $payment->voided_at->timezone(config('aroma.timezone'))->format('d/m/Y') }}.
        </div>
    @else
        <table class="sign">
            <tr><td style="width: 55%;">Firma del empleado</td><td style="width: 8%;"></td><td>Documento</td></tr>
        </table>
    @endif
</body>
</html>
