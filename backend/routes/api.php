<?php

use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'app' => config('app.name'),
        'mode' => \App\Models\IntegrationSetting::epbx()->mode?->value ?? config('epbx.mode', 'mock'),
        'timezone' => config('app.timezone'),
        'timestamp' => now()->toIso8601String(),
    ]);
});
