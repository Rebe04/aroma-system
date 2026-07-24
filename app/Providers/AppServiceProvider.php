<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\User;
use App\Policies\BranchPolicy;
use App\Policies\ExpensePolicy;
use App\Policies\InventoryItemPolicy;
use App\Policies\InventoryLogPolicy;
use App\Policies\PerfumePolicy;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Perfume::class, PerfumePolicy::class);
        Gate::policy(InventoryItem::class, InventoryItemPolicy::class);
        Gate::policy(InventoryLog::class, InventoryLogPolicy::class);
        Gate::policy(Expense::class, ExpensePolicy::class);

        Vite::prefetch(concurrency: 3);
    }
}
