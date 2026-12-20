<?php

namespace App\Services\Support;

use App\Models\PlatformUser;
use App\Models\SupportKbArticle;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

interface SupportTicketServiceInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload, User|PlatformUser $requester): SupportTicket;

    public function reply(SupportTicket $ticket, string $body, User|PlatformUser $author, bool $privateNote = false, ?UploadedFile $attachment = null): SupportMessage;

    public function assign(SupportTicket $ticket, int $assigneeId): SupportTicket;

    public function resolve(SupportTicket $ticket): SupportTicket;

    public function close(SupportTicket $ticket): SupportTicket;

    public function escalateIfDue(SupportTicket $ticket): void;

    public function escalate(SupportTicket $ticket): SupportTicket;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function publishArticle(array $payload): SupportKbArticle;

    /**
     * @return LengthAwarePaginator<int, SupportTicket>
     */
    public function paginateForRequester(User $user, int $perPage = 10): LengthAwarePaginator;

    /**
     * @return Collection<int, SupportKbArticle>
     */
    public function publishedArticles(?string $audience = null): Collection;
}
