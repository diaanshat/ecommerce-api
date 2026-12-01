<?php

namespace App\Providers;

use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use App\Policies\ProductPolicy;
use App\Policies\SellerPolicy;
use Illuminate\Support\Facades\Gate;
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
    // public function boot(): void
    // {
    //     //
    // }
    public function boot(): void
    {
        Gate::before(function (User $user, string $ability) {
            if ($user->isAdmin()) {
                return true;
            }
            return null;
        });
        Gate::policy(Seller::class, SellerPolicy::class);  //عشان نربط الموديل دا ب البوليسي دي 
        Gate::policy(Product::class, ProductPolicy::class);  //عشان نربط الموديل دا ب البوليسي دي 
        Gate::define('access-admin', fn (User $user) => $user->isAdmin());
        Gate::define('access-seller', fn (User $user) => $user->isSeller());
        Gate::define('create-seller-profile', fn (User $user) => $user->isSeller() && ! $user->seller()->exists());
    }
}
