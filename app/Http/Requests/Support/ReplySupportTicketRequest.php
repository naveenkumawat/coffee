<?php

namespace App\Http\Requests\Support;

use App\Http\Requests\AbstractRequest;

class ReplySupportTicketRequest extends AbstractRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'private_note' => ['sometimes', 'boolean'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ];
    }
}
