<?php

namespace App\Http\Controllers;

use App\Exports\PayrollReportExport;
use App\Models\PayrollPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayrollExportController extends Controller
{
    public function show(Request $request): BinaryFileResponse
    {
        $this->authorize('export', PayrollPayment::class);

        // Los mismos filtros que el historial: dos formularios de filtros son
        // dos formularios que pueden discrepar.
        $filters = $request->validate([
            'seller' => ['nullable', 'integer'],
            'from' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            // after_or_equal y no gte: para valores no numericos gte compara
            // longitud de cadena, y todo ciclo 'YYYY-MM' mide 7 caracteres,
            // asi que nunca rechazaria nada. after_or_equal interpreta ambos
            // lados como fecha ('2026-07' -> 2026-07-01) y ordena de verdad.
            'to' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/', 'after_or_equal:from'],
        ]);

        // Igual que el historial: el booleano se lee con boolean(), que
        // entiende 1, 0, "true" y "false", y no con la regla de validacion
        // boolean, que solo acepta 0 y 1 y rechazaba la forma que manda el
        // navegador.
        $voided = $request->boolean('voided');

        $payments = PayrollPayment::query()
            ->with(['user:id,name', 'paidBy:id,name'])
            ->when(isset($filters['seller']), fn (Builder $query) => $query->where('user_id', $filters['seller']))
            ->when(isset($filters['from']), fn (Builder $query) => $query->where('cycle', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $query) => $query->where('cycle', '<=', $filters['to']))
            ->unless($voided, fn (Builder $query) => $query->live())
            ->orderBy('cycle')
            ->orderBy('user_id')
            ->get();

        $export = new PayrollReportExport($payments, [
            'range' => $this->rangeLabel($filters),
            'generatedBy' => $request->user()->name,
            'generatedAt' => Carbon::now(config('aroma.timezone'))->format('d/m/Y'),
        ]);

        return Excel::download($export, $this->filename($filters, $payments->first()?->user->name));
    }

    /** @param array<string, mixed> $filters */
    private function rangeLabel(array $filters): string
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        return match (true) {
            $from !== null && $to !== null => "Ciclos {$from} a {$to}",
            $from !== null => "Desde {$from}",
            $to !== null => "Hasta {$to}",
            default => 'Todos los ciclos',
        };
    }

    /** @param array<string, mixed> $filters */
    private function filename(array $filters, ?string $sellerName): string
    {
        $parts = ['nomina'];

        if (isset($filters['seller']) && $sellerName !== null) {
            $parts[] = str($sellerName)->slug()->value();
        }

        if (isset($filters['from']) && isset($filters['to'])) {
            $parts[] = $filters['from'].'_'.$filters['to'];
        } elseif (isset($filters['from'])) {
            $parts[] = $filters['from'];
        } elseif (isset($filters['to'])) {
            $parts[] = $filters['to'];
        }

        return implode('-', $parts).'.xlsx';
    }
}
