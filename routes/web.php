<?php

use App\Support\Files\DownloadFileController;
use App\Support\Files\FileStore;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Prompt 04 (ADR 0006): signed, expiring file downloads bound to the school (or "central") and the user.
Route::get('/files/{scope}/{file}/{user}', DownloadFileController::class)
    ->middleware(['signed', 'throttle:60,1'])
    ->where(['scope' => '[a-z0-9-]{1,64}', 'file' => '[0-9A-HJKMNP-TV-Z]{26}', 'user' => '[A-Za-z0-9-]{1,64}'])
    ->name(FileStore::DOWNLOAD_ROUTE);
