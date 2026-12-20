<?php

namespace App\Services\Intelligence;

use App\Models\SupportKbArticle;
use App\Models\SupportTicket;
use Illuminate\Support\Str;

class SupportAssistantService
{
    /**
     * @return array{category: string, article: string|null}
     */
    public function classify(string $subject, string $body = ''): array
    {
        $text = Str::lower($subject.' '.$body);
        $category = match (true) {
            str_contains($text, 'refund') || str_contains($text, 'payment') => 'billing',
            str_contains($text, 'login') || str_contains($text, 'password') => 'account',
            str_contains($text, 'kds') || str_contains($text, 'printer') => 'devices',
            default => 'general',
        };
        $article = SupportKbArticle::query()
            ->where('is_published', true)
            ->where(function ($query) use ($category, $text): void {
                $query->where('slug', 'like', '%'.$category.'%')
                    ->orWhere('title', 'like', '%'.Str::of($text)->explode(' ')->first().'%');
            })
            ->value('slug');

        return ['category' => $category, 'article' => $article];
    }

    public function suggestForTicket(SupportTicket $ticket): array
    {
        return $this->classify((string) $ticket->subject);
    }
}
