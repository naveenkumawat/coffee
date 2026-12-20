<?php

namespace App\Models;

class VisitFeedback extends AbstractModel
{
    protected $table = 'visit_feedback';

    protected $fillable = [
        'tenant_id', 'customer_id', 'order_id', 'nps', 'comment', 'support_ticket_id',
    ];
}
