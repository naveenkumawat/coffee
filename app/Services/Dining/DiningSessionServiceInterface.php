<?php

namespace App\Services\Dining;

use App\Models\CafeTable;
use App\Models\DiningRoundDraft;
use App\Models\DiningSession;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

interface DiningSessionServiceInterface
{
    /**
     * @param  array{guest_count?: int|null}  $options
     */
    public function startSession(
        CafeTable $table,
        ?User $customer = null,
        ?User $openedBy = null,
        array $options = [],
    ): DiningSession;

    /**
     * @param  list<array{add_on_id: int, quantity: int}>  $addOns
     */
    public function addDraftItem(
        DiningSession $session,
        int $productVariantId,
        int $quantity,
        ?User $customer = null,
        array $addOns = [],
    ): DiningRoundDraft;

    public function updateDraftItem(
        DiningSession $session,
        DiningRoundDraft $draft,
        int $quantity,
    ): DiningRoundDraft;

    public function removeDraftItem(DiningSession $session, DiningRoundDraft $draft): void;

    public function clearDrafts(DiningSession $session): void;

    /**
     * Place a dining round from drafts. Waiter/operator/owner/manager actors auto-accept
     * (F2 consumption + station tickets). Customer self-order stays Pending until acceptRound.
     */
    public function placeRound(DiningSession $session, User $actor, ?string $customerNotes = null): Order;

    /**
     * Accept a Pending dining round (Pending → Accepted) via canonical OrderService.
     * Triggers F2 sale consumption and preparation ticket creation.
     */
    public function acceptRound(DiningSession $session, Order $order, User $actor): Order;

    /**
     * @return array{
     *     subtotal: string,
     *     discount: string,
     *     discounts: list<array{name: string, code: ?string, type: string, amount: string}>,
     *     taxable: string,
     *     tax: string,
     *     total: string,
     *     tax_enabled: bool,
     *     tax_label: ?string,
     *     tax_percent: ?string,
     *     tax_inclusive: bool,
     *     rounds: list<array{order_id: int, round_number: int, status: string, subtotal: string, total: string}>
     * }
     */
    public function runningBill(DiningSession $session): array;

    /**
     * @return array{
     *     subtotal: string,
     *     discount: string,
     *     discounts: list<array{name: string, code: ?string, type: string, amount: string}>,
     *     taxable: string,
     *     tax: string,
     *     total: string,
     *     tax_enabled: bool,
     *     tax_label: ?string,
     *     tax_percent: ?string,
     *     tax_inclusive: bool,
     *     rounds: list<array{order_id: int, round_number: int, status: string, subtotal: string, total: string}>,
     *     finalized: bool
     * }
     */
    public function displayBill(DiningSession $session): array;

    /**
     * @return array{
     *     subtotal: string,
     *     discount: string,
     *     discounts: list<array{name: string, code: ?string, type: string, amount: string}>,
     *     taxable: string,
     *     tax: string,
     *     total: string,
     *     tax_enabled: bool,
     *     tax_label: ?string,
     *     tax_percent: ?string,
     *     tax_inclusive: bool,
     *     rounds: list<array{order_id: int, round_number: int, status: string, subtotal: string, total: string}>,
     *     finalized: bool
     * }
     */
    public function finalizedBill(DiningSession $session): array;

    public function requestBill(DiningSession $session, User $actor): DiningSession;

    public function generateFinalBill(DiningSession $session, User $actor): DiningSession;

    public function setPaymentMethod(DiningSession $session, string $paymentMethodApiKey): DiningSession;

    public function changePaymentMethod(
        DiningSession $session,
        string $paymentMethodApiKey,
        ?User $actor = null,
    ): DiningSession;

    public function uploadPaymentProof(DiningSession $session, User $actor, UploadedFile $file): DiningSession;

    public function submitPaymentTransactionId(DiningSession $session, User $actor, string $transactionId): DiningSession;

    public function rejectPaymentProof(DiningSession $session, User $actor, ?string $notes = null): DiningSession;

    public function confirmPayment(DiningSession $session, User $actor): DiningSession;

    public function markCashReceived(DiningSession $session, User $actor): DiningSession;

    /**
     * Mark a dining round as delivered to the table (Served).
     * Does not complete payment or close the session.
     */
    public function markRoundServed(DiningSession $session, Order $order, User $actor): Order;

    /**
     * Cancel a dining round under the L1.2 matrix. Idempotent when already Cancelled.
     * Does not clear served_at; Served rounds are blocked (void/comp deferred).
     */
    public function cancelRound(
        DiningSession $session,
        Order $order,
        User $actor,
        ?string $reason = null,
        ?string $notes = null,
    ): Order;

    public function closeSession(DiningSession $session, User $actor, ?string $reason = null): DiningSession;

    public function reopenSession(DiningSession $session, User $actor, ?string $note = null): DiningSession;

    /**
     * @return Collection<int, array{table: CafeTable, state: string, session: ?DiningSession}>
     */
    public function tableOperationalStates(): Collection;

    /**
     * @return Collection<int, array{
     *     table: CafeTable,
     *     state: string,
     *     display_state: string,
     *     display_state_label: string,
     *     session: ?DiningSession,
     *     session_summary: ?array<string, mixed>
     * }>
     */
    public function tableOperationalStatesForWaiter(): Collection;

    public function findActiveForCustomer(User $customer): ?DiningSession;

    public function findActiveForTable(CafeTable $table): ?DiningSession;

    public function transferToTable(DiningSession $session, CafeTable $table, User $actor): DiningSession;

    public function mergeInto(DiningSession $source, DiningSession $target, User $actor): DiningSession;

    /**
     * @param  list<int>  $orderIds
     */
    public function splitOrders(DiningSession $session, CafeTable $table, array $orderIds, User $actor): DiningSession;
}
