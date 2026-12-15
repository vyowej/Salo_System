<?php

namespace App\Providers;

use App\Support\Storage\LocalPublicImageStore;
use App\Support\Storage\PublicImageStore;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PublicImageStore::class, static fn (): PublicImageStore => new LocalPublicImageStore);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
