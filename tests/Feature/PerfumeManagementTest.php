<?php

use App\Models\Perfume;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

it('refuses the perfume list to a vendedor', function () {
    $this->actingAs($this->vendedor)->get('/perfumes')->assertForbidden();
});

it('shows the list to an admin', function () {
    Perfume::factory()->create(['name' => 'Ámbar Real']);

    $this->actingAs($this->admin)
        ->get('/perfumes')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Perfumes/Index', false)
            ->has('perfumes.data', 1)
            ->where('perfumes.data.0.name', 'Ámbar Real'));
});

it('lets an admin create a perfume and auto-assigns a uuid', function () {
    $this->actingAs($this->admin)->post('/perfumes', [
        'name' => 'Sándalo Místico',
        'description' => 'Amaderado intenso.',
        'is_active' => true,
    ])->assertRedirect(route('perfumes.index'));

    $perfume = Perfume::where('name', 'Sándalo Místico')->first();
    expect($perfume)->not->toBeNull()->and($perfume->uuid)->not->toBeNull();
});

it('validates the name is required', function () {
    $this->actingAs($this->admin)->post('/perfumes', ['name' => ''])->assertSessionHasErrors('name');
});

it('lets an admin update a perfume', function () {
    $perfume = Perfume::factory()->create();

    $this->actingAs($this->admin)
        ->patch("/perfumes/{$perfume->id}", ['name' => 'Nuevo Nombre', 'is_active' => false])
        ->assertRedirect(route('perfumes.index'));

    expect($perfume->fresh())->name->toBe('Nuevo Nombre')->is_active->toBeFalse();
});

it('soft deletes a perfume', function () {
    $perfume = Perfume::factory()->create();

    $this->actingAs($this->admin)->delete("/perfumes/{$perfume->id}")->assertRedirect();

    expect(Perfume::find($perfume->id))->toBeNull();
});
