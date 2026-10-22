<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes - DATAella Portal
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return Inertia::render('Inicio', [
        'activeModule' => request('modulo', 'dashboard'),
    ]);
})->name('home');

Route::get('/login', function () {
    return Inertia::render('Auth/Login');
})->name('login');

Route::get('/modulo/{name}', function (string $name) {
    return Inertia::render('Inicio', [
        'activeModule' => $name,
    ]);
})->name('modulo');
