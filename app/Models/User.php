<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'branch_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'reactivated_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Cuando el usuario dejo de trabajar aqui y cuando volvio.
     *
     * is_active dice si puede entrar hoy; estas dos dicen desde cuando, que es
     * lo que la nomina necesita para no reclamarle los meses que estuvo
     * afuera. Se sellan aqui y no en los controladores porque el interruptor
     * se mueve desde dos sitios —el de la lista de usuarios y el formulario de
     * editar— y ninguno de los dos deberia tener que acordarse de esto.
     *
     * Solo al actualizar: crear a alguien ya deshabilitado no es una baja, es
     * un usuario que todavia no empieza.
     */
    protected static function booted(): void
    {
        static::updating(function (self $user): void {
            if (! $user->isDirty('is_active')) {
                return;
            }

            if ($user->is_active) {
                $user->reactivated_at = now();
            } else {
                $user->deactivated_at = now();
            }
        });
    }

    /**
     * Only users who are allowed to sign in.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function isSuperadmin(): bool
    {
        return $this->role === Role::Superadmin;
    }

    /**
     * Whether this user has authority over another user.
     *
     * Returns false for oneself on purpose: this answers "may I act on
     * someone else", and it is what stops a user from locking themselves
     * out. Self-service actions are authorised separately in UserPolicy.
     */
    public function canManage(self $target): bool
    {
        if ($this->id === $target->id) {
            return false;
        }

        return match ($this->role) {
            Role::Superadmin => true,
            Role::Admin => ! $target->isSuperadmin(),
            Role::Vendedor => false,
        };
    }

    /**
     * Up to two uppercase initials, for the avatar fallback.
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->trim()
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $part) => Str::upper(Str::substr($part, 0, 1)))
            ->implode('');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function compensationProfile(): HasOne
    {
        return $this->hasOne(CompensationProfile::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
