<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Application bindings are deliberately explicit at their consumers.
    }

    public function boot(): void
    {
        // Keep source-data imports and model artefacts free of implicit global state.
    }
}
