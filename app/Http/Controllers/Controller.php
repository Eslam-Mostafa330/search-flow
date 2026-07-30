<?php

namespace App\Http\Controllers;

use App\Traits\ApiPagination;
use App\Traits\ApiResponse;

abstract class Controller
{
    use ApiResponse, ApiPagination;
}
