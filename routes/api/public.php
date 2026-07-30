<?php

use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

#------ Public Product Routes
Route::apiResource('/products', ProductController::class)->only('index', 'show');
