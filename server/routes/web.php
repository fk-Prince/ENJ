<?php

use App\Enums\Website;
use App\Http\Controllers\MicrosoftLoginController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request) => redirect()->away(Website::ofHost($request)->url()));

// Enter this address in the Entra ID app registration, for the domain of each website.
Route::get('auth/microsoft/callback', [MicrosoftLoginController::class, 'callback'])
    ->middleware('throttle:30,1')->name('microsoft.callback');
