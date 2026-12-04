<?php

use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok', 'service' => 'climate-risk-laravel', 'time' => now()->toIso8601String()]));
