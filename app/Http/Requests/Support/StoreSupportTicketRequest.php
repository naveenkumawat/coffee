<?php

namespace App\Http\Requests\Support;

use App\Enums\SupportChannel;
use App\Enums\SupportSeverity;
use App\Http\Requests\AbstractRequest;
use Illuminate\Validation\Rule;

class StoreSupportTicketRequest extends AbstractRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'channel' => ['required', Rule::enum(SupportChannel::class)],
            'severity' => ['nullable', Rule::enum(SupportSeverity::class)],
            'category' => ['nullable', 'string', 'max:64'],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:5000'],
            'order_id' => ['nullable', 'integer'],
            'payment_attempt_id' => ['nullable', 'integer'],
            'dining_session_id' => ['nullable', 'integer'],
        ];
    }
}
