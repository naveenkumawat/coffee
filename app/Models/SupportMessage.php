<?php

namespace App\Models;

use App\Enums\SupportMessageVisibility;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportMessage extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'ticket_id',
        'author_type',
        'author_id',
        'visibility',
        'body',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visibility' => SupportMessageVisibility::class,
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupportAttachment::class, 'message_id');
    }
}
