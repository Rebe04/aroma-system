<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /**
     * Whether the actor has authority over this particular target.
     *
     * Same reasoning as StoreUserRequest::authorize(): validation runs
     * before the controller body, so this has to be checked first or a
     * Vendedor (assignableRoles() empty) would be caught by the role
     * whitelist and get a 422 instead of the 403 their lack of authority
     * over the target actually calls for.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('user'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($this->route('user')->id),
            ],
            'role' => ['required', Rule::in($this->assignableRoleValues())],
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
