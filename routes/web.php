<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home');

if (app()->environment('local', 'testing')) {
    Route::get('/__cine/verify', function () {
        $marker = DB::table('environment_checks')->where('name', 'installation')->value('value');
        abort_unless(is_string($marker), 503);

        return response()->json([
            'application' => 'cine-laravel',
            'revision' => config('cine.revision'),
            'database_marker' => $marker,
        ])->header('Cache-Control', 'private, no-store');
    });
}
