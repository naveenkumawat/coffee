<?php

namespace App\Services\Wallet;

use App\Models\GiftCard;
use App\Models\GiftCardRedemption;
use App\Models\StoreCreditAccount;
use App\Models\StoreCreditTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreCreditService
{
    public function account(User $customer, string $kind = 'store_credit'): StoreCreditAccount
    {
        return StoreCreditAccount::query()->firstOrCreate(
            ['customer_id' => $customer->getKey(), 'kind' => $kind],
            ['balance' => '0.00'],
        );
    }

    public function credit(User $customer, string $amount, string $idempotencyKey, string $kind = 'store_credit', ?string $notes = null): StoreCreditAccount
    {
        return $this->mutate($customer, $amount, 'credit', $idempotencyKey, $kind, $notes);
    }

    public function debit(User $customer, string $amount, string $idempotencyKey, string $kind = 'store_credit', ?string $notes = null): StoreCreditAccount
    {
        return $this->mutate($customer, $amount, 'debit', $idempotencyKey, $kind, $notes);
    }

    /**
     * @return array{card: GiftCard, code: string}
     */
    public function issueGiftCard(string $amount, ?User $customer = null): array
    {
        $code = strtoupper(Str::random(12));
        $card = GiftCard::query()->create([
            'code_hash' => hash('sha256', $code),
            'balance' => $this->money($amount),
            'status' => 'active',
            'issued_to_customer_id' => $customer?->getKey(),
        ]);

        return ['card' => $card, 'code' => $code];
    }

    public function redeemGiftCard(string $code, string $amount, string $idempotencyKey): GiftCard
    {
        return DB::transaction(function () use ($code, $amount, $idempotencyKey): GiftCard {
            $prior = GiftCardRedemption::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($prior !== null) {
                return GiftCard::query()->findOrFail($prior->gift_card_id);
            }

            $card = GiftCard::query()->where('code_hash', hash('sha256', $code))->lockForUpdate()->first();
            if ($card === null || $card->status !== 'active') {
                throw ValidationException::withMessages(['gift_card' => 'Gift card is not active.']);
            }

            $take = $this->money($amount);
            if (bccomp($take, (string) $card->balance, 2) > 0) {
                throw ValidationException::withMessages(['amount' => 'Gift card balance is insufficient.']);
            }

            $remaining = bcsub((string) $card->balance, $take, 2);
            $card->forceFill([
                'balance' => $remaining,
                'status' => bccomp($remaining, '0', 2) === 0 ? 'depleted' : 'active',
                'last_redemption_key' => $idempotencyKey,
            ])->save();

            GiftCardRedemption::query()->create([
                'gift_card_id' => $card->getKey(),
                'amount' => $take,
                'idempotency_key' => $idempotencyKey,
            ]);

            return $card;
        });
    }

    protected function mutate(User $customer, string $amount, string $type, string $idempotencyKey, string $kind, ?string $notes): StoreCreditAccount
    {
        $money = $this->money($amount);
        if (bccomp($money, '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => 'Amount must be positive.']);
        }

        return DB::transaction(function () use ($customer, $money, $type, $idempotencyKey, $kind, $notes): StoreCreditAccount {
            $existing = StoreCreditTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return StoreCreditAccount::query()->findOrFail($existing->store_credit_account_id);
            }

            $account = StoreCreditAccount::query()
                ->where('customer_id', $customer->getKey())
                ->where('kind', $kind)
                ->lockForUpdate()
                ->first() ?? $this->account($customer, $kind);

            $next = $type === 'credit'
                ? bcadd((string) $account->balance, $money, 2)
                : bcsub((string) $account->balance, $money, 2);

            if (bccomp($next, '0', 2) < 0) {
                throw ValidationException::withMessages(['balance' => 'Store credit cannot go negative.']);
            }

            $account->forceFill(['balance' => $next])->save();
            StoreCreditTransaction::query()->create([
                'store_credit_account_id' => $account->getKey(),
                'type' => $type,
                'amount' => $money,
                'idempotency_key' => $idempotencyKey,
                'notes' => $notes,
            ]);

            return $account->fresh() ?? $account;
        });
    }

    protected function money(string $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
