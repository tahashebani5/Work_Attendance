<?php

namespace App\Providers;

use App\Services\SijilApi;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SijilApi::class);
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');
    }
}
