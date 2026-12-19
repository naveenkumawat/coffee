<?php

namespace App\Enums;

enum SupportChannel: string
{
    case Customer = 'customer';
    case Outlet = 'outlet';
    case Merchant = 'merchant';
}
