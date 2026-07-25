<?php

use App\Models\Branch;
use App\Models\Expense;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
    $this->branch = Branch::factory()->create();
});

it('refuses the expense list to a vendedor', function () {
    $this->actingAs($this->vendedor)->get('/gastos')->assertForbidden();
});

it('shows the list to an admin', function () {
    Expense::factory()->create(['branch_id' => $this->branch->id, 'concept' => 'Alcohol etílico 5L']);

    $this->actingAs($this->admin)
        ->get('/gastos')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Expenses/Index', false)
            ->has('expenses.data', 1)
            ->where('expenses.data.0.concept', 'Alcohol etílico 5L'));
});

it('lets an admin record an expense with an optional quantity', function () {
    $this->actingAs($this->admin)->post('/gastos', [
        'branch_id' => $this->branch->id,
        'category' => 'alcohol',
        'concept' => 'Alcohol etílico',
        'amount' => 12500.50,
        'quantity' => 5,
        'unit' => 'L',
        'spent_at' => '2026-07-20',
    ])->assertRedirect(route('expenses.index'));

    $expense = Expense::where('concept', 'Alcohol etílico')->first();
    expect($expense)->not->toBeNull()
        ->and((float) $expense->amount)->toBe(12500.50)
        ->and($expense->user_id)->toBe($this->admin->id)
        ->and((float) $expense->quantity)->toBe(5.0)
        ->and($expense->unit)->toBe('L');
});

it('rejects an unknown category and a non-positive amount', function () {
    $this->actingAs($this->admin)->post('/gastos', [
        'branch_id' => $this->branch->id,
        'category' => 'inexistente',
        'concept' => 'X',
        'amount' => 0,
        'spent_at' => '2026-07-20',
    ])->assertSessionHasErrors(['category', 'amount']);
});

it('soft deletes an expense', function () {
    $expense = Expense::factory()->create(['branch_id' => $this->branch->id]);

    $this->actingAs($this->admin)->delete("/gastos/{$expense->id}")->assertRedirect();

    expect(Expense::find($expense->id))->toBeNull();
});

it('survives a soft-deleted branch on the expense list', function () {
    $branch = Branch::factory()->create(['name' => 'Centro']);
    Expense::factory()->create(['branch_id' => $branch->id, 'concept' => 'Alcohol etílico 5L']);
    $branch->delete();

    $this->actingAs($this->admin)
        ->get('/gastos')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Expenses/Index', false)
            ->where('expenses.data.0.branch', 'Sucursal eliminada'));
});
