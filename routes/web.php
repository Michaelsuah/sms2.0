<?php

use App\Http\Controllers\Dev\ComponentGalleryController;
use App\Support\Files\DownloadFileController;
use App\Support\Files\FileStore;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Prompt 04 (ADR 0006): signed, expiring file downloads bound to the school (or "central") and the user.
// Prompt 05: the user's school is resolved from their membership ("tenant:optional"), never from the URL; a link for
// another school then finds no file (TEN-06).
Route::get('/files/{scope}/{file}/{user}', DownloadFileController::class)
    ->middleware(['signed', 'throttle:60,1', 'tenant:optional'])
    ->where(['scope' => '[a-z0-9-]{1,64}', 'file' => '[0-9A-HJKMNP-TV-Z]{26}', 'user' => '[A-Za-z0-9-]{1,64}'])
    ->name(FileStore::DOWNLOAD_ROUTE);

// Prompt 09 task 9: the component gallery, for visual review and browser tests. Local and testing only; the route
// does not exist anywhere else.
if (ComponentGalleryController::enabled()) {
    Route::get('/dev/components', ComponentGalleryController::class)->middleware('throttle:60,1')->name('dev.components');
}
