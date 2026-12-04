<?php

use Illuminate\Support\Facades\Route;

// L'API n'a pas de pages web : la racine répond simplement que le service est en ligne.
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'status' => 'ok']));
