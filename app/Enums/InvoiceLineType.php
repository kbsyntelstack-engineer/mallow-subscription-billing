<?php

namespace App\Enums;

enum InvoiceLineType: string
{
    case Base = 'base';
    case Usage = 'usage';
}
