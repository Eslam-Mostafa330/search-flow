<?php

use App\Http\Controllers\Api\Admin\AuthController;
use Illuminate\Support\Facades\Route;

#------ Admin Authentication Routes
Route::post('/login', [AuthController::class, 'login']);
