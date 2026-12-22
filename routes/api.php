<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/health', function () {
    try {
        DB::select('select 1');
        $database = 'ok';
    } catch (\Throwable $e) {
        report($e); 
        $database = 'down';
    }

    $healthy = $database === 'ok';

    return response()->json([
        'status'   => $healthy ? 'ok' : 'error',
        'app'      => config('app.name'),
        'database' => $database,
        'time'     => now()->toIso8601String(),
    ], $healthy ? 200 : 503);
})->name('health');