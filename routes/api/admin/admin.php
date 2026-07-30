<?php

use App\Http\Controllers\Api\Admin\ProductController;
use Illuminate\Support\Facades\Route;

#------ Product Routes
Route::apiResource('/products', ProductController::class)->except('show');
