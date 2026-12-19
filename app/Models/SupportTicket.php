<?php

namespace App\Models;

use App\Enums\SupportChannel;
use App\Enums\SupportSeverity;
use App\Enums\SupportTicketStatus;
use Database\Factories\SupportTicketFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SupportTicket extends AbstractModel
{
    /** @use HasFactory<SupportTicketFactory> */
    use HasFactory;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'outlet_id',
        'channel',
        'status',
        'severity',
        'category',
        'subject',
        'requester_type',
        'requester_id',
        'assignee_id',
        'sla_policy_id',
        'first_response_due_at',
        'resolution_due_at',
        'first_responded_at',
        'resolved_at',
        'closed_at',
        'order_id',
        'payment_attempt_id',
        'dining_session_id',
        'source',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => SupportChannel::class,
            'status' => SupportTicketStatus::class,
            'severity' => SupportSeverity::class,
            'first_response_due_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'ticket_id');
    }

    public function latestPublicMessage(): HasOne
    {
        return $this->hasOne(SupportMessage::class, 'ticket_id')->ofMany(
            ['id' => 'max'],
            fn ($query) => $query->where('visibility', 'public'),
        );
    }
}
