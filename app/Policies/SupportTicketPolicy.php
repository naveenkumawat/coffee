<?php

namespace App\Policies;

use App\Enums\SupportChannel;
use App\Enums\SupportMessageVisibility;
use App\Models\PlatformUser;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;

class SupportTicketPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SupportTicket $ticket): bool
    {
        if ((int) $user->tenant_id !== (int) $ticket->tenant_id) {
            return false;
        }

        if ($user->hasRole('customer')) {
            return $ticket->channel === SupportChannel::Customer
                && $ticket->requester_type === 'customer'
                && (int) $ticket->requester_id === (int) $user->getKey();
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function reply(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket);
    }

    public function addPrivateNote(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket) && ! $user->hasRole('customer');
    }

    public function assign(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket) && $user->isAdministratorRole();
    }

    public function resolve(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket) && ! $user->hasRole('customer');
    }

    public function viewMessage(User $user, SupportTicket $ticket, SupportMessage $message): bool
    {
        if (! $this->view($user, $ticket)) {
            return false;
        }

        if ($user->hasRole('customer') && $message->visibility === SupportMessageVisibility::PrivateNote) {
            return false;
        }

        return true;
    }

    public function platformView(PlatformUser $agent, SupportTicket $ticket): bool
    {
        return $agent->is_active && $ticket->channel === SupportChannel::Merchant;
    }
}
