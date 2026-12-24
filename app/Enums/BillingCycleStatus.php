<?php

namespace App\Enums;

enum BillingCycleStatus: string
{
    case Open = 'open';
    case Invoiced = 'invoiced';
}
