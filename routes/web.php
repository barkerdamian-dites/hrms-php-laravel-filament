<?php

use App\Http\Controllers\ApplicantDocumentController;
use App\Http\Controllers\CareersController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/careers');

Route::controller(CareersController::class)->prefix('careers')->name('careers.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/application-status', 'status')->name('status');
    Route::post('/application-status', 'checkStatus')->middleware('throttle:10,1')->name('check-status');
    Route::get('/application-status/details', 'details')->name('details');
    Route::post('/application-status/details', 'storeDetails')->middleware('throttle:10,1')->name('store-details');
    Route::get('/{jobPosition}', 'show')->name('show');
    Route::get('/{jobPosition}/documents/{file}', 'document')->name('document');
    Route::get('/{jobPosition}/documents/{file}/view', 'wordDocument')->name('word-document');
    Route::post('/{jobPosition}/apply', 'apply')->middleware('throttle:5,1')->name('apply');
});

Route::get('applicants/{applicant}/documents/{document}', [ApplicantDocumentController::class, 'supporting'])
    ->scopeBindings()->name('applicants.supporting-document');

Route::controller(ApplicantDocumentController::class)->prefix('applicants/{applicant}/files/{document}')->name('applicants.')
    ->whereIn('document', ['resume', 'cover-letter'])->group(function () {
        Route::get('/', 'show')->name('document');
        Route::get('/view', 'word')->name('word-document');
    });
