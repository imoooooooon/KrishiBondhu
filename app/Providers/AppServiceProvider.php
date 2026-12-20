<?php

namespace App\Providers;

use App\Services\CartService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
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
        // The number on the header's cart icon, on every page of a signed-in account (one small query).
        View::composer('cart._icon', fn ($view) => $view->with('cartCount', Auth::user() ? app(CartService::class)->itemCount(Auth::user()) : 0));
    }
}
