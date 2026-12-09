<?php

use Illuminate\Support\Facades\Route;

// Bu sunucu sadece API. Kök adres framework sayfası göstermesin.
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'status' => 'ok']));
