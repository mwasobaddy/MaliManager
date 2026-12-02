<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Payments\HandleRentStkCallback;
use App\Http\Controllers\Controller;
use Botnetdobbs\Mpesa\Contracts\CallbackResponder;
use Illuminate\Http\Request;

class RentStkCallbackController extends Controller
{
    public function store(Request $request, CallbackResponder $responder)
    {
        app(HandleRentStkCallback::class)->handle($request);

        return $responder->success();
    }
}
