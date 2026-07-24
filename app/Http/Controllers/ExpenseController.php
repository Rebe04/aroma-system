<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseCategory;
use App\Http\Requests\StoreExpenseRequest;
use App\Http\Requests\UpdateExpenseRequest;
use App\Models\Branch;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Expense::class);

        $search = trim((string) $request->string('search'));
        $branchId = (int) $request->integer('branch');
        $category = $request->string('category')->toString();

        $expenses = Expense::query()
            ->with(['branch:id,name', 'user:id,name'])
            ->when($search !== '', fn (Builder $q) => $q->where('concept', 'like', "%{$search}%"))
            ->when($branchId > 0, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(ExpenseCategory::tryFrom($category) !== null, fn (Builder $q) => $q->where('category', $category))
            ->latest('spent_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Expense $expense) => [
                'id' => $expense->id,
                'branch' => $expense->branch?->name ?? 'Sucursal eliminada',
                'user' => $expense->user?->name ?? '—',
                'category' => $expense->category->value,
                'category_label' => $expense->category->label(),
                'category_tone' => $expense->category->tone(),
                'concept' => $expense->concept,
                'amount' => $expense->amount,
                'quantity' => $expense->quantity,
                'unit' => $expense->unit,
                'spent_at' => $expense->spent_at->toIso8601String(),
            ]);

        return Inertia::render('Expenses/Index', [
            'expenses' => $expenses,
            'filters' => ['search' => $search, 'branch' => $branchId ?: null, 'category' => $category],
            'branches' => Branch::active()->orderBy('name')->get(['id', 'name']),
            'categories' => ExpenseCategory::options(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Expense::class);

        return Inertia::render('Expenses/Create', [
            'branches' => Branch::active()->orderBy('name')->get(['id', 'name']),
            'categories' => ExpenseCategory::options(),
        ]);
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        $request->user()->expenses()->create($request->validated());

        return to_route('expenses.index')->with('success', 'Gasto registrado.');
    }

    public function edit(Expense $expense): Response
    {
        $this->authorize('update', $expense);

        return Inertia::render('Expenses/Edit', [
            'expense' => [
                'id' => $expense->id,
                'branch_id' => $expense->branch_id,
                'category' => $expense->category->value,
                'concept' => $expense->concept,
                'amount' => $expense->amount,
                'quantity' => $expense->quantity,
                'unit' => $expense->unit,
                'spent_at' => $expense->spent_at->toDateString(),
            ],
            'branches' => Branch::active()->orderBy('name')->get(['id', 'name']),
            'categories' => ExpenseCategory::options(),
        ]);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $expense->update($request->validated());

        return to_route('expenses.index')->with('success', 'Gasto actualizado.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->authorize('delete', $expense);

        $expense->delete();

        return to_route('expenses.index')->with('success', 'Gasto eliminado.');
    }
}
