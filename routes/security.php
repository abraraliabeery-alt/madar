<?php

use App\Http\Controllers\Security\SsoController;
use App\Http\Controllers\Security\TwoFactorController;
use Illuminate\Support\Facades\Route;

/*
| Two-factor authentication and company single sign-on (loaded by SecurityServiceProvider, web group).
*/

Route::prefix('sso')->name('sso.')->controller(SsoController::class)->group(function () {
    Route::get('/', 'start')->name('start');
    Route::post('/', 'begin')->middleware('throttle:10,1')->name('begin');
    Route::get('/company/{facility}', 'company')->whereNumber('facility')->middleware('throttle:20,1')->name('company');
    Route::get('/callback', 'callback')->middleware('throttle:30,1')->name('callback');
});

Route::middleware('auth')->controller(TwoFactorController::class)->group(function () {
    Route::get('/account/two-factor', 'setup')->name('two-factor.setup');
    Route::post('/account/two-factor/confirm', 'confirm')->name('two-factor.confirm');
    Route::get('/account/two-factor/recovery-codes', 'recovery')->name('two-factor.recovery');
    Route::post('/account/two-factor/recovery-codes', 'regenerate')->name('two-factor.regenerate');
    Route::post('/account/two-factor/disable', 'disable')->name('two-factor.disable');
    Route::get('/two-factor/challenge', 'challenge')->name('two-factor.challenge');
    Route::post('/two-factor/challenge', 'verify')->middleware('throttle:20,1')->name('two-factor.verify');
});
