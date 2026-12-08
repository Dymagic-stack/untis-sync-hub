<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'app');
Route::view('/app', 'app');
Route::redirect('/api/sync-hub', '/');

Route::view('/swagger', 'swagger');

Route::redirect('/praesentation', '/atiw_sync_hub_praesentation_v2.html');
Route::redirect('/presentation', '/atiw_sync_hub_praesentation_v2.html');
