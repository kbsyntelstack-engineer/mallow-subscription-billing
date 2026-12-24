<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use Illuminate\Http\Request;

abstract class Controller
{
    /** The tenant resolved by the AuthenticateMerchant middleware. */
    protected function merchant(Request $request): Merchant
    {
        return $request->attributes->get('merchant');
    }
}
