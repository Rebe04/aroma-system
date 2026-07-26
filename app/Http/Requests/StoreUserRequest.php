<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    /**
     * Whether the actor has authority to create users at all.
     *
     * This has to live here and not only in the controller: FormRequest
     * validation runs before the controller body, so without this check a
     * Vendedor — whose assignableRoles() is always empty — would be caught
     * by the role whitelist in rules() below and get a 422 instead of the
     * 403 their lack of authority actually calls for.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            // Checked against the whole table, soft deleted rows included,
            // so restoring a user can never collide with a newer account.
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')],

            'role' => ['required', Rule::in($this->assignableRoleValues())],
            'password' => ['required', 'confirmed', Password::defaults()],
            'is_active' => ['boolean'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.in' => 'No tienes permiso para asignar ese rol.',
            'email.unique' => 'Ya existe un usuario con ese correo.',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function assignableRoleValues(): array
    {
        return array_map(
            fn (Role $role): string => $role->value,
            $this->user()->role->assignableRoles(),
        );
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower((string) $this->input('email')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
