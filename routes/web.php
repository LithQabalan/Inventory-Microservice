<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/metrics', function() { return response('# HELP inventory_requests_total Total inventory requests
# TYPE inventory_requests_total counter
inventory_requests_total 1', 200, ['Content-Type' => 'text/plain']); });
