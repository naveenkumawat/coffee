<?php

namespace App\Services\Floor;

use App\Models\CafeTable;
use App\Models\TableReservation;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    /**
     * @param  array{guest_name: string, guest_phone?: string|null, covers?: int, starts_at: string, ends_at: string}  $data
     */
    public function book(CafeTable $table, array $data, User $actor): TableReservation
    {
        $starts = Carbon::parse($data['starts_at']);
        $ends = Carbon::parse($data['ends_at']);

        if ($ends->lessThanOrEqualTo($starts)) {
            throw ValidationException::withMessages(['ends_at' => 'Reservation must end after it starts.']);
        }

        $overlap = TableReservation::query()
            ->where('cafe_table_id', $table->getKey())
            ->where('status', 'booked')
            ->where('starts_at', '<', $ends)
            ->where('ends_at', '>', $starts)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['cafe_table_id' => 'That table is already reserved for this time.']);
        }

        return TableReservation::query()->create([
            'outlet_id' => $actor->outlet_id,
            'cafe_table_id' => $table->getKey(),
            'guest_name' => $data['guest_name'],
            'guest_phone' => $data['guest_phone'] ?? null,
            'covers' => (int) ($data['covers'] ?? 2),
            'starts_at' => $starts,
            'ends_at' => $ends,
            'status' => 'booked',
        ]);
    }

    public function markNoShow(TableReservation $reservation): TableReservation
    {
        $reservation->forceFill(['status' => 'no_show'])->save();

        return $reservation;
    }

    public function enqueueWaitlist(string $partyName, int $covers, User $actor): WaitlistEntry
    {
        return WaitlistEntry::query()->create([
            'outlet_id' => $actor->outlet_id,
            'party_name' => $partyName,
            'covers' => $covers,
            'status' => 'waiting',
            'queued_at' => now(),
        ]);
    }
}
