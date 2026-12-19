<?php

namespace App\Enums;

enum SupportTicketStatus: string
{
    case Open = 'open';
    case PendingCustomer = 'pending_customer';
    case PendingMerchant = 'pending_merchant';
    case PendingInternal = 'pending_internal';
    case WaitingThirdParty = 'waiting_third_party';
    case Escalated = 'escalated';
    case Resolved = 'resolved';
    case Closed = 'closed';
}
