<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CompensationProfile;
use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\PaymentMethod;
use App\Models\PayrollPayment;
use App\Models\Perfume;
use App\Models\ProductType;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'initials' => $user->initials(),
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'branch' => $user->branch === null ? null : [
                        'id' => $user->branch->id,
                        'name' => $user->branch->name,
                    ],
                    'can' => [
                        'viewUsers' => $user->can('viewAny', User::class),
                        'createUsers' => $user->can('create', User::class),
                        'viewBranches' => $user->can('viewAny', Branch::class),
                        'viewPerfumes' => $user->can('viewAny', Perfume::class),
                        'viewStock' => $user->can('viewAny', InventoryItem::class),
                        'restock' => $user->can('restock', InventoryItem::class),
                        'viewInventoryLogs' => $user->can('viewAny', InventoryLog::class),
                        'viewExpenses' => $user->can('viewAny', Expense::class),
                        'viewPayroll' => $user->can('viewAny', CompensationProfile::class),
                        'viewPayrollPayments' => $user->can('viewAny', PayrollPayment::class),
                        'manageCategories' => $user->can('viewAny', Category::class),
                        'managePaymentMethods' => $user->can('viewAny', PaymentMethod::class),
                        'manageSupplies' => $user->can('viewAny', Supply::class),
                        // Una sola bandera para las dos pantallas de catalogo
                        // (Productos y Tipos de producto): son los mismos roles
                        // y la misma seccion, y dos banderas que siempre se
                        // mueven juntas son dos sitios donde olvidar una.
                        'manageProducts' => $user->can('viewAny', ProductType::class),
                        'viewSettings' => $user->can('viewAny', Setting::class),
                        'operatePos' => $user->can('open', Shift::class),
                        'viewShifts' => $user->can('viewAny', Shift::class),
                        'adjustStock' => $user->can('adjust', InventoryItem::class),
                    ],
                    'openShiftUuid' => $user->branch_id === null ? null : Shift::query()
                        ->where('user_id', $user->id)->open()->value('uuid'),
                ],
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
