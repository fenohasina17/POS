<?php

namespace App\Providers;

use App\Support\CompanyAccess;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CompanyAccess::class);
    }

    public function boot(): void {}
}
