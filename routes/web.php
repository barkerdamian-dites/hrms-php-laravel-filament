<?php

use App\Http\Controllers\CareersController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/careers');

Route::controller(CareersController::class)->prefix('careers')->name('careers.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{jobPosition}', 'show')->name('show');
    Route::get('/{jobPosition}/documents/{file}', 'document')->name('document');
    Route::get('/{jobPosition}/documents/{file}/view', 'wordDocument')->name('word-document');
    Route::post('/{jobPosition}/apply', 'apply')->middleware('throttle:5,1')->name('apply');
});
