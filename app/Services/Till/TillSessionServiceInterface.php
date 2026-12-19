<?php

namespace App\Services\Till;

use App\Models\TillSession;
use App\Models\User;

interface TillSessionServiceInterface
{
    public function open(User $actor, string $openingCash): TillSession;

    public function currentOpen(?int $outletId = null): ?TillSession;

    public function close(TillSession $session, User $actor, string $closingCash, ?string $notes = null): TillSession;
}
