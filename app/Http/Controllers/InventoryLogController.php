<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class InventoryLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', InventoryLog::class);

        // Un Validator explicito, sin lanzar: $request->validate() redirige a
        // url()->previous() en un fallo, pero Inertia manda
        // X-Requested-With en cada visita, asi que StartSession::storeCurrentUrl
        // nunca actualiza _previous.url en estas peticiones. El redirect caia
        // entonces en la ultima carga de pagina completa, no en la URL con
        // filtros que el usuario tenia armada, y los borraba todos por un
        // solo campo invalido. Aqui no se redirige nunca: se renderiza la
        // misma pagina, aplicando solo los campos que si validaron.
        $validator = Validator::make($request->query(), [
            'branch' => ['nullable', 'integer'],
            'perfume' => ['nullable', 'integer'],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'La fecha "Hasta" no puede ser anterior a "Desde".',
            'from.date_format' => 'Ingresa una fecha válida en "Desde".',
            'to.date_format' => 'Ingresa una fecha válida en "Hasta".',
        ]);

        $fieldErrors = $validator->errors();

        // Un campo invalido no debe tirar los demas: si "hasta" viene
        // invertido, branch/perfume/user siguen aplicandose porque ya
        // pasaron su propia regla.
        $valid = fn (string $key): ?string => $fieldErrors->has($key) ? null : $request->query($key);

        $branchId = (int) ($valid('branch') ?? 0);
        $perfumeId = (int) ($valid('perfume') ?? 0);
        $userId = (int) ($valid('user') ?? 0);
        [$from, $to] = BusinessDay::range($valid('from'), $valid('to'));

        $logs = InventoryLog::query()
            ->with([
                'user:id,name',
                'inventoryItem.branch:id,name',
                'inventoryItem.perfume:id,name,uuid',
            ])
            ->when($branchId > 0, fn ($q) => $q->whereHas('inventoryItem', fn ($i) => $i->where('branch_id', $branchId)))
            ->when($perfumeId > 0, fn ($q) => $q->whereHas('inventoryItem', fn ($i) => $i->where('perfume_id', $perfumeId)))
            ->when($userId > 0, fn ($q) => $q->where('inventory_logs.user_id', $userId))
            ->when($from !== null, fn ($q) => $q->where('inventory_logs.created_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('inventory_logs.created_at', '<=', $to))
            ->latest('inventory_logs.created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (InventoryLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Usuario eliminado',
                'branch' => $log->inventoryItem->branch?->name ?? 'Sucursal eliminada',
                'perfume' => $log->inventoryItem->perfume?->name ?? 'Perfume eliminado',
                'uuid' => $log->inventoryItem->perfume?->uuid,
                'quantity_before' => $log->quantity_before,
                'quantity_after' => $log->quantity_after,
                'delta' => number_format((float) $log->quantity_after - (float) $log->quantity_before, 2, '.', ''),
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('Inventory/Logs', [
            'logs' => $logs,
            'filters' => [
                'branch' => $branchId ?: null,
                'perfume' => $perfumeId ?: null,
                'user' => $userId ?: null,
                // Lo que el usuario escribio, valido o no: si la peticion se
                // rechaza solo por el rango invertido, los campos de fecha no
                // vuelven a quedar en blanco.
                'from' => $request->query('from') ?: null,
                'to' => $request->query('to') ?: null,
            ],
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'perfumes' => Perfume::orderBy('name')->get(['id', 'name']),
            // Todos los usuarios activos, no solo los que movieron algo: una
            // lista que cambia con los datos hace imposible distinguir "este
            // usuario no movio nada" de "este usuario no existe".
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name']),
            'today' => BusinessDay::today(),
            // Siempre presente aunque una recarga parcial de LogFilters no lo
            // pida: no viene de la sesion (no hay redirect que la llene), asi
            // que sin forzarlo aqui un `only` que no lo incluya lo dejaria
            // afuera de la respuesta.
            'filterErrors' => Inertia::always(
                collect($fieldErrors->messages())->map(fn (array $messages) => $messages[0])->all()
            ),
        ]);
    }
}
