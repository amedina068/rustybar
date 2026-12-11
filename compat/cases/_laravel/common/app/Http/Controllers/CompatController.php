<?php

namespace App\Http\Controllers;

use App\Compat\CompatCheckoutException;
use App\Compat\Sdk;

/**
 * The HTTP scenario. POST /compat/checkout throws, and the exception handler
 * of Laravel reports the exception to the SDK.
 */
class CompatController extends Controller
{
    public function checkout(): never
    {
        Sdk::prepare();
        $this->compatCheckout();
    }

    private function compatCheckout(): never
    {
        throw new CompatCheckoutException('compat laravel checkout failed');
    }
}
