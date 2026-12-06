<?php

use App\Console\Commands\ReadGaugeCamera;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', fn() => view('welcome'));

// Latest annotated gauge camera shot (cropped to the gauge only)
Route::get('/gauge/snapshot', function () {
    abort_unless(Storage::disk('local')->exists(ReadGaugeCamera::SNAPSHOT_PATH), 404);

    return response(Storage::disk('local')->get(ReadGaugeCamera::SNAPSHOT_PATH), 200, [
        'Content-Type'  => 'image/jpeg',
        'Cache-Control' => 'no-store',
    ]);
});
