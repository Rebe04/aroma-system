<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use App\Models\ProductType;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use App\Models\User;
use App\Policies\BranchPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\ExpensePolicy;
use App\Policies\InventoryItemPolicy;
use App\Policies\InventoryLogPolicy;
use App\Policies\PerfumePolicy;
use App\Policies\ProductInventoryItemPolicy;
use App\Policies\ProductInventoryLogPolicy;
use App\Policies\ProductPolicy;
use App\Policies\ProductTypePolicy;
use App\Policies\SalePolicy;
use App\Policies\SettingPolicy;
use App\Policies\ShiftPolicy;
use App\Policies\SupplyInventoryItemPolicy;
use App\Policies\SupplyInventoryLogPolicy;
use App\Policies\SupplyPolicy;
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
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Supply::class, SupplyPolicy::class);
        Gate::policy(Setting::class, SettingPolicy::class);
        Gate::policy(Shift::class, ShiftPolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(SupplyInventoryItem::class, SupplyInventoryItemPolicy::class);
        Gate::policy(SupplyInventoryLog::class, SupplyInventoryLogPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(ProductType::class, ProductTypePolicy::class);
        Gate::policy(ProductInventoryItem::class, ProductInventoryItemPolicy::class);
        Gate::policy(ProductInventoryLog::class, ProductInventoryLogPolicy::class);

        Vite::prefetch(concurrency: 3);
    }
}
