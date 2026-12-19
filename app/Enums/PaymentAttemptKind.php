<?php

namespace App\Enums;

enum PaymentAttemptKind: string
{
    case Capture = 'capture';
    case Refund = 'refund';
}
