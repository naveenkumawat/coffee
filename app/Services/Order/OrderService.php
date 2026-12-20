<?php

namespace App\Services\Order;

use App\Enums\CustomerRewardStatus;
use App\Enums\CustomerRewardType;
use App\Enums\OrderFulfilmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Events\Order\OrderCashReceived;
use App\Events\Order\OrderPaymentProofReceived;
use App\Events\Order\OrderPaymentProofRejected;
use App\Events\Order\OrderPlaced;
use App\Events\Order\OrderStatusChanged;
use App\Models\CustomerReward;
use App\Models\DiningSession;
use App\Models\LoyaltyReward;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\ProductVariant;
use App\Models\User;
use App\Repositories\CafeTable\CafeTableRepositoryInterface;
use App\Repositories\Order\OrderRepositoryInterface;
use App\Services\AddOn\AddOnServiceInterface;
use App\Services\Attribution\AttributionServiceInterface;
use App\Services\Dining\DiningRoundCancellationPolicy;
use App\Services\Loyalty\LoyaltyRewardServiceInterface;
use App\Services\Loyalty\LoyaltyServiceInterface;
use App\Services\OrderInventory\OrderInventoryConsumptionServiceInterface;
use App\Services\OrderPreparation\OrderPreparationServiceInterface;
use App\Services\OrderSecurity\OrderSecurityServiceInterface;
use App\Services\Payment\PaymentEligibilityServiceInterface;
use App\Services\Payment\PaymentMethodCatalog;
use App\Services\Promotion\PromotionServiceInterface;
use App\Services\Referral\ReferralServiceInterface;
use App\Services\Tax\TaxCalculatorInterface;
use App\Services\WebsiteSetting\WebsiteSettingServiceInterface;
use App\Support\AddOnConfiguration;
use App\Transfers\Order\OrderStatusTransitionTransferInterface;
use App\Transfers\Order\OrderTransferInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService implements OrderServiceInterface
{
    public function __construct(
        protected OrderRepositoryInterface $orders,
        protected CafeTableRepositoryInterface $cafeTables,
        protected WebsiteSettingServiceInterface $websiteSettings,
        protected TaxCalculatorInterface $taxCalculator,
        protected PaymentEligibilityServiceInterface $paymentEligibility,
        protected PaymentMethodCatalog $paymentMethods,
        protected OrderSecurityServiceInterface $orderSecurity,
        protected PromotionServiceInterface $promotions,
        protected ReferralServiceInterface $referrals,
        protected OrderPreparationServiceInterface $preparations,
        protected OrderInventoryConsumptionServiceInterface $inventoryConsumption,
        protected AddOnServiceInterface $addOns,
        protected DiningRoundCancellationPolicy $diningCancellation,
        protected AttributionServiceInterface $attribution,
        protected LoyaltyServiceInterface $loyalty,
        protected LoyaltyRewardServiceInterface $loyaltyRewards,
    ) {}

    public function store(User $actor, OrderTransferInterface $data): Order
    {
        try {
            return DB::transaction(function () use ($actor, $data): Order {
                $customerId = $data->getCustomerId();
                $customer = null;

                if ($customerId !== null) {
                    $customer = $this->orders->findActiveCustomer($customerId);

                    if (! $customer) {
                        throw ValidationException::withMessages([
                            'customer_id' => 'Only active customer accounts can be linked to an order.',
                        ]);
                    }
                }

                $preparedItems = $this->prepareItems($data->getItems());

                if ($preparedItems === []) {
                    throw ValidationException::withMessages([
                        'items' => 'At least one order item is required.',
                    ]);
                }

                $subtotal = $this->sumLineSubtotals($preparedItems);

                $fulfilmentMethod = OrderFulfilmentMethod::tryFrom((string) ($data->getFulfilmentMethod() ?: OrderFulfilmentMethod::Takeaway->value))
                    ?? OrderFulfilmentMethod::Takeaway;

                $pricedItems = array_map(static fn (array $item): array => [
                    'product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
                    'product_variant_id' => isset($item['product_variant_id']) ? (int) $item['product_variant_id'] : null,
                    'product_category_id' => isset($item['product_category_id']) ? (int) $item['product_category_id'] : null,
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => (string) $item['unit_price'],
                    'line_subtotal' => (string) $item['line_subtotal'],
                    'base_unit_price' => (string) ($item['base_unit_price'] ?? $item['unit_price']),
                    'base_line_subtotal' => (string) ($item['base_line_subtotal'] ?? $item['line_subtotal']),
                    'addon_line_subtotal' => (string) ($item['addon_line_subtotal'] ?? '0.00'),
                    'add_ons' => array_map(static function (array $addOn) use ($item): array {
                        $qty = (int) ($item['quantity'] ?? 1);

                        return [
                            'add_on_id' => isset($addOn['add_on_id']) ? (int) $addOn['add_on_id'] : null,
                            'line_subtotal' => bcmul((string) ($addOn['line_total'] ?? '0'), (string) $qty, 2),
                        ];
                    }, is_array($item['add_ons'] ?? null) ? $item['add_ons'] : []),
                ], $preparedItems);

                $freeDrinkBenefit = '0.00';
                $freeDrinkOriginal = '0.00';
                $referralCouponDiscount = '0.00';
                $freeDrinkResolved = null;
                $lockedFreeDrink = null;
                $lockedCoupon = null;
                $itemsForPromotions = $pricedItems;

                if ($customer instanceof User && $data->getReferralFreeDrinkRewardId() !== null && $data->getReferralCouponRewardId() !== null) {
                    throw ValidationException::withMessages([
                        'reward_id' => 'Only one referral reward can be used per order.',
                    ]);
                }

                if ($customer instanceof User && $data->getReferralFreeDrinkRewardId() !== null) {
                    $lockedFreeDrink = CustomerReward::query()
                        ->whereKey($data->getReferralFreeDrinkRewardId())
                        ->where('user_id', $customer->getKey())
                        ->lockForUpdate()
                        ->first();

                    if ($lockedFreeDrink === null) {
                        throw ValidationException::withMessages([
                            'reward_id' => 'That reward is not available.',
                        ]);
                    }

                    $this->referrals->assertRewardUsable($lockedFreeDrink);
                    $freeDrinkResolved = $this->referrals->resolveFreeDrinkBenefit($lockedFreeDrink, $pricedItems);

                    if ($freeDrinkResolved === null) {
                        throw ValidationException::withMessages([
                            'reward_id' => 'Add the free drink item to your cart before applying this reward.',
                        ]);
                    }

                    $freeDrinkBenefit = $freeDrinkResolved['benefit'];
                    $freeDrinkOriginal = $freeDrinkResolved['original_amount'];
                    $itemsForPromotions = $this->reduceItemsByFreeDrink($pricedItems, $freeDrinkResolved);
                }

                if ($customer instanceof User && $data->getReferralCouponRewardId() !== null) {
                    $lockedCoupon = CustomerReward::query()
                        ->whereKey($data->getReferralCouponRewardId())
                        ->where('user_id', $customer->getKey())
                        ->lockForUpdate()
                        ->first();

                    if ($lockedCoupon === null) {
                        throw ValidationException::withMessages([
                            'referral_coupon' => 'That referral reward code is not valid.',
                        ]);
                    }

                    $this->referrals->assertRewardUsable($lockedCoupon);
                    $afterFreeDrink = bcsub($subtotal, $freeDrinkOriginal, 2);
                    if (bccomp($afterFreeDrink, '0', 2) < 0) {
                        $afterFreeDrink = '0.00';
                    }
                    $referralCouponDiscount = $this->referrals->resolveCouponBenefit($lockedCoupon, $afterFreeDrink);

                    if (bccomp($referralCouponDiscount, '0', 2) <= 0) {
                        throw ValidationException::withMessages([
                            'referral_coupon' => 'Your cart does not meet the minimum for this reward.',
                        ]);
                    }
                }

                $promotionResult = $this->promotions->assertAndEvaluateForCheckout([
                    'customer' => $customer,
                    'fulfilment' => $fulfilmentMethod,
                    'promo_code' => $data->getPromoCode(),
                    'items' => $itemsForPromotions,
                ]);

                $promoDiscount = $promotionResult['discount_total'];
                // discount_total includes promo + referral coupon; free drink benefit is separate (does not reduce GST basis)
                $discountTotal = bcadd($promoDiscount, $referralCouponDiscount, 2);

                $gstBasisBeforeLoyalty = bcsub($subtotal, $discountTotal, 2);
                if (bccomp($gstBasisBeforeLoyalty, '0', 2) < 0) {
                    $gstBasisBeforeLoyalty = '0.00';
                }

                $loyaltyDiscount = '0.00';
                $loyaltySnapshot = null;
                $loyaltyRewardId = null;
                $loyaltyPointsCost = null;

                if ($customer instanceof User && $data->getLoyaltyRewardId() !== null) {
                    $reward = LoyaltyReward::query()
                        ->with(['products', 'productCategories', 'addOns'])
                        ->find($data->getLoyaltyRewardId());

                    if ($reward === null) {
                        throw ValidationException::withMessages([
                            'loyalty_reward_id' => 'That loyalty reward is not available.',
                        ]);
                    }

                    $loyaltyEvaluation = $this->loyaltyRewards->assertAndEvaluateForCheckout(
                        $reward,
                        $customer,
                        $gstBasisBeforeLoyalty,
                        $pricedItems,
                        bccomp($promoDiscount, '0', 2) > 0,
                    );

                    $loyaltyDiscount = $loyaltyEvaluation['discount_amount'];
                    $loyaltySnapshot = $loyaltyEvaluation['snapshot'];
                    $loyaltyRewardId = (int) $reward->getKey();
                    $loyaltyPointsCost = (int) $loyaltyEvaluation['points_cost'];
                }

                $gstBasis = bcsub($gstBasisBeforeLoyalty, $loyaltyDiscount, 2);
                if (bccomp($gstBasis, '0', 2) < 0) {
                    $gstBasis = '0.00';
                }

                $payable = bcsub($gstBasis, $freeDrinkBenefit, 2);
                if (bccomp($payable, '0', 2) < 0) {
                    $payable = '0.00';
                }

                $tax = $this->taxCalculator->calculateForPayableAndGstBasis($payable, $gstBasis);
                $deliveryFeeAmount = null;
                $totalAmount = $this->taxCalculator->payableTotal($tax, $deliveryFeeAmount);
                $placedAt = now();
                $dailySequence = $this->orders->nextDailySequenceForDate(Carbon::instance($placedAt));

                $paymentMethod = PaymentMethod::Manual;
                if ($customer instanceof User) {
                    $paymentMethod = $this->paymentEligibility->assertAllowed(
                        $customer,
                        $fulfilmentMethod,
                        $data->getPaymentMethod() ?: PaymentMethod::Manual->apiKey(),
                    );
                } elseif (filled($data->getPaymentMethod())) {
                    $staffMethod = PaymentMethod::tryFromApiKey($data->getPaymentMethod())
                        ?? PaymentMethod::tryFrom($data->getPaymentMethod());
                    if ($staffMethod !== null && ! $staffMethod->isOnline()) {
                        $paymentMethod = $staffMethod;
                    }
                }

                $cafeTableId = null;
                $tableNameSnapshot = null;

                if ($fulfilmentMethod === OrderFulfilmentMethod::DineIn) {
                    if (! $this->websiteSettings->dineInEnabled()) {
                        throw ValidationException::withMessages([
                            'fulfilment_method' => 'Dine-in ordering is not available.',
                        ]);
                    }

                    $tableId = $data->getCafeTableId();
                    $table = $tableId !== null ? $this->cafeTables->findActiveById($tableId) : null;

                    if ($table === null) {
                        throw ValidationException::withMessages([
                            'cafe_table_id' => 'Select a valid active table for dine-in.',
                        ]);
                    }

                    $cafeTableId = (int) $table->getKey();
                    $tableNameSnapshot = $table->snapshotLabel();
                }

                $order = $this->orders->create([
                    'order_number' => $this->formatOrderNumber(Carbon::instance($placedAt), $dailySequence),
                    'order_date' => $placedAt->toDateString(),
                    'daily_sequence' => $dailySequence,
                    'customer_id' => $customerId,
                    'customer_name' => $data->getCustomerName() ?: $customer?->name,
                    'customer_email' => $data->getCustomerEmail() ?: $customer?->email,
                    'customer_phone' => $data->getCustomerPhone() ?: $customer?->phone,
                    'pickup_name' => $fulfilmentMethod === OrderFulfilmentMethod::Takeaway
                        ? ($data->getPickupName() ?: $data->getCustomerName() ?: $customer?->name)
                        : null,
                    'pickup_phone' => $fulfilmentMethod === OrderFulfilmentMethod::Takeaway
                        ? ($data->getPickupPhone() ?: $data->getCustomerPhone() ?: $customer?->phone)
                        : null,
                    'assigned_barista_id' => null,
                    'checkout_token' => $data->getCheckoutToken(),
                    'status' => OrderStatus::PendingPayment->value,
                    'subtotal' => $subtotal,
                    'discount_total' => $discountTotal,
                    'loyalty_reward_id' => $loyaltyRewardId,
                    'loyalty_reward_name_snapshot' => is_array($loyaltySnapshot) ? ($loyaltySnapshot['name'] ?? null) : null,
                    'loyalty_reward_type_snapshot' => is_array($loyaltySnapshot) ? ($loyaltySnapshot['reward_type'] ?? null) : null,
                    'loyalty_reward_points_cost_snapshot' => $loyaltyPointsCost,
                    'loyalty_discount_amount' => $loyaltyDiscount,
                    'loyalty_reward_description_snapshot' => is_array($loyaltySnapshot) ? ($loyaltySnapshot['description'] ?? null) : null,
                    'loyalty_reward_snapshot' => $loyaltySnapshot,
                    'tax_enabled_snapshot' => $tax->enabled,
                    'tax_label_snapshot' => $tax->enabled ? $tax->label : null,
                    'tax_percent_snapshot' => $tax->enabled ? $tax->percent : null,
                    'tax_inclusive_snapshot' => $tax->enabled ? $tax->inclusive : false,
                    'taxable_amount' => $tax->taxableAmount,
                    'tax_amount' => $tax->taxAmount,
                    'total_amount' => $totalAmount,
                    'customer_notes' => $data->getCustomerNotes(),
                    'pickup_notes' => $fulfilmentMethod === OrderFulfilmentMethod::Takeaway ? $data->getPickupNotes() : null,
                    'fulfilment_method' => $fulfilmentMethod->value,
                    'cafe_table_id' => $cafeTableId,
                    'table_name_snapshot' => $tableNameSnapshot,
                    'delivery_address' => $fulfilmentMethod === OrderFulfilmentMethod::Delivery ? $data->getDeliveryAddress() : null,
                    'delivery_phone' => $fulfilmentMethod === OrderFulfilmentMethod::Delivery ? $data->getDeliveryPhone() : null,
                    'delivery_contact_name' => $fulfilmentMethod === OrderFulfilmentMethod::Delivery ? $data->getDeliveryContactName() : null,
                    'delivery_notes' => $fulfilmentMethod === OrderFulfilmentMethod::Delivery
                        ? ($data->getDeliveryNotes() ?: $data->getPickupNotes())
                        : null,
                    'delivery_provider' => null,
                    'delivery_fee_amount' => null,
                    'delivery_tracking_reference' => null,
                    'payment_method' => $paymentMethod->value,
                    'payment_status' => PaymentStatus::Pending->value,
                    'placed_at' => $placedAt,
                    'payment_expires_at' => in_array($fulfilmentMethod, [
                        OrderFulfilmentMethod::Takeaway,
                        OrderFulfilmentMethod::Delivery,
                    ], true)
                        ? Carbon::instance($placedAt)->addMinutes(
                            max(1, (int) config('coffee.orders.pending_payment_expiry_minutes', 120)),
                        )
                        : null,
                ]);

                $this->orders->createItems($order, array_map(static fn (array $item): array => [
                    'product_id' => $item['product_id'] ?? null,
                    'product_variant_id' => $item['product_variant_id'] ?? null,
                    'recipe_id' => $item['recipe_id'] ?? null,
                    'preparation_station' => $item['preparation_station'] ?? null,
                    'product_name' => $item['product_name'],
                    'variant_name' => $item['variant_name'],
                    'customer_ingredient_summary' => $item['customer_ingredient_summary'] ?? null,
                    'unit_price' => $item['unit_price'],
                    'quantity' => $item['quantity'],
                    'line_subtotal' => $item['line_subtotal'],
                    'attribution' => $item['attribution'] ?? null,
                    'add_ons' => $item['add_ons'] ?? [],
                ], $preparedItems));
                $this->persistOrderPromotions($order, $promotionResult['discounts']);
                $this->persistAndRedeemRewards(
                    $order,
                    $lockedFreeDrink,
                    $freeDrinkResolved,
                    $lockedCoupon,
                    $referralCouponDiscount,
                );

                if ($loyaltyRewardId !== null && $loyaltyPointsCost !== null && $loyaltySnapshot !== null) {
                    $redeemResult = $this->loyalty->redeemForOrder($order, $loyaltyPointsCost, $loyaltySnapshot);

                    if (! $redeemResult['redeemed']) {
                        throw ValidationException::withMessages([
                            'loyalty_reward_id' => 'Unable to redeem loyalty points for this reward. Please try again.',
                        ]);
                    }
                }

                $this->orders->createStatusHistory($order, [
                    'from_status' => null,
                    'to_status' => OrderStatus::PendingPayment->value,
                    'changed_by' => $actor->getKey(),
                    'notes' => 'Order created.',
                ]);

                $order = $order->fresh([
                    'customer',
                    'assignedBarista',
                    'items.recipe.lines.ingredient.brand',
                    'promotions',
                    'rewardRedemptions',
                    'statusHistory.changedBy',
                ]);

                OrderPlaced::dispatch($order);

                return $order;
            }, 5);
        } catch (QueryException $exception) {
            $token = $data->getCheckoutToken();
            if ($token && $this->isDuplicateCheckoutToken($exception)) {
                $existing = $this->orders->findByCheckoutToken($token);
                if ($existing instanceof Order) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    public function transition(Order $order, User $actor, OrderStatusTransitionTransferInterface $data): Order
    {
        return DB::transaction(function () use ($order, $actor, $data): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $currentStatus = $locked->status;
            $nextStatus = OrderStatus::from((string) $data->getStatus());

            if (! $currentStatus instanceof OrderStatus) {
                throw ValidationException::withMessages([
                    'status' => 'The current order status is invalid.',
                ]);
            }

            if ($currentStatus === $nextStatus) {
                throw ValidationException::withMessages([
                    'status' => 'The order is already in the selected status.',
                ]);
            }

            if (
                $locked->isDiningRound()
                && in_array($nextStatus, [OrderStatus::Cancelled, OrderStatus::Rejected], true)
            ) {
                $locked->loadMissing('diningSession');
                $session = $locked->diningSession;
                if (! $session instanceof DiningSession) {
                    throw ValidationException::withMessages([
                        'status' => 'Dining round cancellation requires an active dining session.',
                    ]);
                }

                if ($nextStatus === OrderStatus::Rejected) {
                    throw ValidationException::withMessages([
                        'status' => 'Dining rounds cannot be rejected; cancel the round instead.',
                    ]);
                }

                $this->diningCancellation->assertMayCancel(
                    $session,
                    $locked,
                    $actor,
                    reason: null,
                    notes: $data->getNotes(),
                );
            }

            $allowedStatuses = $this->availableTransitions($locked, $actor);

            if (! array_key_exists($nextStatus->value, $allowedStatuses)) {
                throw ValidationException::withMessages([
                    'status' => 'The selected status transition is not allowed.',
                ]);
            }

            if (
                $nextStatus === OrderStatus::PaymentConfirmed
                && ! $locked->isCashPayment()
                && ! $locked->hasManualPaymentEvidence()
            ) {
                throw ValidationException::withMessages([
                    'status' => 'UPI payment confirmation requires a submitted Transaction ID / UTR (or historical payment screenshot).',
                ]);
            }

            if (
                $nextStatus === OrderStatus::PaymentConfirmed
                && ! $locked->isCashPayment()
                && $locked->hasPaymentTransactionId()
            ) {
                $duplicate = $this->findConflictingPaymentTransaction(
                    (string) $locked->payment_transaction_id,
                    excludeOrderId: (int) $locked->getKey(),
                );

                if ($duplicate !== null) {
                    throw ValidationException::withMessages([
                        'status' => 'This Transaction ID / UTR is already linked to another order and cannot confirm payment.',
                    ]);
                }
            }

            if (
                $nextStatus === OrderStatus::PaymentConfirmed
                && $locked->payment_status === PaymentStatus::Confirmed
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Payment is already confirmed for this order.',
                ]);
            }

            $attributes = ['status' => $nextStatus->value];

            match ($nextStatus) {
                OrderStatus::PaymentConfirmed => $attributes['payment_confirmed_at'] = $locked->payment_confirmed_at ?: now(),
                OrderStatus::Accepted => $attributes['accepted_at'] = $locked->accepted_at ?: now(),
                OrderStatus::Preparing => $attributes['preparing_at'] = $locked->preparing_at ?: now(),
                OrderStatus::ReadyForPickup => $attributes['ready_for_pickup_at'] = $locked->ready_for_pickup_at ?: now(),
                OrderStatus::Completed => $attributes['completed_at'] = $locked->completed_at ?: now(),
                OrderStatus::Cancelled => $attributes['cancelled_at'] = $locked->cancelled_at ?: now(),
                OrderStatus::Rejected => $attributes['rejected_at'] = $locked->rejected_at ?: now(),
                default => null,
            };

            if ($nextStatus === OrderStatus::PaymentConfirmed) {
                if ($locked->isCashPayment()) {
                    $attributes['payment_status'] = PaymentStatus::Confirmed->value;
                    $attributes['payment_proof_rejection_notes'] = null;
                    $attributes['payment_confirmed_at'] = $locked->payment_confirmed_at ?: now();

                    if ($locked->payment_received_by_id === null) {
                        $attributes['payment_received_by_id'] = $actor->getKey();
                    }
                } else {
                    return $this->confirmManualUpiPayment($locked, $actor, $data->getNotes());
                }
            }

            if (
                $actor->hasRole(UserRole::Barista)
                && in_array($nextStatus, [OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::ReadyForPickup, OrderStatus::Completed], true)
                && ! $locked->assigned_barista_id
            ) {
                $attributes['assigned_barista_id'] = $actor->getKey();
            }

            $wasUnpaid = $locked->payment_status !== PaymentStatus::Confirmed;

            $locked = $this->orders->update($locked, $attributes);
            $this->orders->createStatusHistory($locked, [
                'from_status' => $currentStatus->value,
                'to_status' => $nextStatus->value,
                'changed_by' => $actor->getKey(),
                'notes' => $data->getNotes(),
            ]);

            if ($nextStatus === OrderStatus::Accepted) {
                $accepted = $locked->fresh(['items.recipe.lines.ingredient', 'preparations']);
                $this->inventoryConsumption->consumeForAcceptedOrder($accepted, $actor);
                $this->preparations->createTicketsForOrder($accepted->fresh(['items', 'preparations']));
            }

            if (in_array($nextStatus, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
                $terminal = $locked->fresh(['preparations', 'items']);
                // Capture prep progress before tickets are force-cancelled.
                $mayReverseInventory = ! $this->inventoryConsumption->hasMaterialPreparationStarted($terminal);
                $this->preparations->cancelTicketsForOrder($terminal, $actor);

                if ($mayReverseInventory) {
                    $this->inventoryConsumption->reverseForCancelledOrder($terminal, $actor);
                }

                if ($wasUnpaid) {
                    $this->restoreRewardsForUnpaidTerminalOrder($locked);
                    $this->loyalty->restoreRedemptionForOrder($locked);
                }
            }

            $locked = $locked->fresh([
                'customer',
                'assignedBarista',
                'items.recipe.lines.ingredient.brand',
                'statusHistory.changedBy',
                'preparations',
                'rewardRedemptions',
            ]);

            OrderStatusChanged::dispatch(
                $locked,
                $currentStatus,
                $nextStatus,
                $data->getNotes(),
            );

            return $locked;
        });
    }

    public function canCustomerCancel(Order $order, User $customer): bool
    {
        return $customer->hasRole('customer') && $order->canCustomerCancel($customer);
    }

    public function cancelPendingPaymentByCustomer(Order $order, User $customer): Order
    {
        return DB::transaction(function () use ($order, $customer): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (
                $locked->status === OrderStatus::Cancelled
                && (int) $locked->customer_id === (int) $customer->getKey()
                && ! $locked->isDiningRound()
            ) {
                return $this->freshCancelledOrder($locked);
            }

            if (! $this->canCustomerCancel($locked, $customer)) {
                throw ValidationException::withMessages([
                    'order' => 'This order can no longer be cancelled.',
                ]);
            }

            return $this->cancelUnpaidPendingRetail(
                $locked,
                $customer,
                source: 'customer',
                reason: 'customer_cancelled_before_payment',
                notes: 'customer_cancelled_before_payment',
            );
        });
    }

    public function expirePendingPaymentOrder(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === OrderStatus::Cancelled) {
                return $this->freshCancelledOrder($locked);
            }

            if (! $this->isEligibleForPendingPaymentExpiry($locked)) {
                return $locked->fresh([
                    'customer',
                    'items',
                    'statusHistory.changedBy',
                    'rewardRedemptions',
                ]) ?? $locked;
            }

            return $this->cancelUnpaidPendingRetail(
                $locked,
                actor: null,
                source: 'system',
                reason: 'payment_timeout',
                notes: 'payment_timeout',
            );
        });
    }

    public function expireDuePendingPaymentOrders(int $limit = 100): int
    {
        $ids = $this->duePendingPaymentOrderQuery()
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->pluck('id');

        $cancelled = 0;

        foreach ($ids as $id) {
            $order = Order::query()->find($id);
            if ($order === null) {
                continue;
            }

            $before = $order->status;
            $result = $this->expirePendingPaymentOrder($order);
            if ($before !== OrderStatus::Cancelled && $result->status === OrderStatus::Cancelled) {
                $cancelled++;
            }
        }

        return $cancelled;
    }

    public function expireDuePendingPaymentOrdersForCustomer(User $customer): int
    {
        $ids = $this->duePendingPaymentOrderQuery()
            ->where('customer_id', $customer->getKey())
            ->orderBy('id')
            ->limit(50)
            ->pluck('id');

        $cancelled = 0;

        foreach ($ids as $id) {
            $order = Order::query()->find($id);
            if ($order === null) {
                continue;
            }

            $before = $order->status;
            $result = $this->expirePendingPaymentOrder($order);
            if ($before !== OrderStatus::Cancelled && $result->status === OrderStatus::Cancelled) {
                $cancelled++;
            }
        }

        return $cancelled;
    }

    /**
     * @param  Order  $locked  Must already be lockForUpdate()'d inside a transaction
     */
    protected function cancelUnpaidPendingRetail(
        Order $locked,
        ?User $actor,
        string $source,
        string $reason,
        ?string $notes,
    ): Order {
        $currentStatus = $locked->status;
        if (! $currentStatus instanceof OrderStatus) {
            throw ValidationException::withMessages([
                'status' => 'The current order status is invalid.',
            ]);
        }

        if ($currentStatus !== OrderStatus::PendingPayment) {
            throw ValidationException::withMessages([
                'order' => 'Only unpaid pending payment orders can use this cancellation path.',
            ]);
        }

        if ($locked->payment_status === PaymentStatus::Confirmed || $locked->payment_confirmed_at !== null) {
            throw ValidationException::withMessages([
                'order' => 'Paid orders cannot be cancelled through this path.',
            ]);
        }

        if ($locked->isDiningRound()) {
            throw ValidationException::withMessages([
                'order' => 'Dining rounds cannot use retail pending-payment cancellation.',
            ]);
        }

        $wasUnpaid = $locked->payment_status !== PaymentStatus::Confirmed;

        $locked = $this->orders->update($locked, [
            'status' => OrderStatus::Cancelled->value,
            'cancelled_at' => $locked->cancelled_at ?: now(),
            'cancellation_source' => $source,
            'cancellation_reason' => $reason,
        ]);

        $this->orders->createStatusHistory($locked, [
            'from_status' => $currentStatus->value,
            'to_status' => OrderStatus::Cancelled->value,
            'changed_by' => $actor?->getKey(),
            'notes' => $notes,
        ]);

        $terminal = $locked->fresh(['preparations', 'items']);
        $mayReverseInventory = ! $this->inventoryConsumption->hasMaterialPreparationStarted($terminal);
        $this->preparations->cancelTicketsForOrder($terminal, $actor);

        if ($mayReverseInventory) {
            $this->inventoryConsumption->reverseForCancelledOrder($terminal, $actor);
        }

        if ($wasUnpaid) {
            $this->restoreRewardsForUnpaidTerminalOrder($locked);
            $this->loyalty->restoreRedemptionForOrder($locked);
        }

        $locked = $this->freshCancelledOrder($locked);

        OrderStatusChanged::dispatch(
            $locked,
            $currentStatus,
            OrderStatus::Cancelled,
            $notes,
        );

        return $locked;
    }

    protected function isEligibleForPendingPaymentExpiry(Order $order): bool
    {
        if ($order->isDiningRound()) {
            return false;
        }

        if ($order->status !== OrderStatus::PendingPayment) {
            return false;
        }

        if ($order->payment_status === PaymentStatus::Confirmed || $order->payment_confirmed_at !== null) {
            return false;
        }

        // Submitted Manual UPI Transaction ID awaiting staff verification must not auto-cancel.
        if ($order->payment_status === PaymentStatus::AwaitingReview && $order->hasManualPaymentEvidence()) {
            return false;
        }

        if (! in_array($order->fulfilment_method, [
            OrderFulfilmentMethod::Takeaway,
            OrderFulfilmentMethod::Delivery,
        ], true)) {
            return false;
        }

        return $order->isPaymentWindowExpired();
    }

    /**
     * @return Builder<Order>
     */
    protected function duePendingPaymentOrderQuery()
    {
        $minutes = max(1, (int) config('coffee.orders.pending_payment_expiry_minutes', 120));
        $legacyCutoff = now()->subMinutes($minutes);

        return Order::query()
            ->whereNull('dining_session_id')
            ->where('status', OrderStatus::PendingPayment->value)
            ->where('payment_status', '!=', PaymentStatus::Confirmed->value)
            ->where('payment_status', '!=', PaymentStatus::AwaitingReview->value)
            ->whereNull('payment_confirmed_at')
            ->whereIn('fulfilment_method', [
                OrderFulfilmentMethod::Takeaway->value,
                OrderFulfilmentMethod::Delivery->value,
            ])
            ->where(function ($query) use ($legacyCutoff): void {
                $query->where(function ($inner): void {
                    $inner->whereNotNull('payment_expires_at')
                        ->where('payment_expires_at', '<=', now());
                })->orWhere(function ($inner) use ($legacyCutoff): void {
                    $inner->whereNull('payment_expires_at')
                        ->where('placed_at', '<=', $legacyCutoff);
                });
            });
    }

    protected function freshCancelledOrder(Order $order): Order
    {
        return $order->fresh([
            'customer',
            'assignedBarista',
            'items.recipe.lines.ingredient.brand',
            'statusHistory.changedBy',
            'preparations',
            'rewardRedemptions',
        ]) ?? $order;
    }

    public function voidUnpaidRetailOrder(Order $order, User $actor, ?string $notes = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $notes): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === OrderStatus::Cancelled) {
                return $this->freshCancelledOrder($locked);
            }

            return $this->cancelUnpaidPendingRetail(
                $locked,
                $actor,
                'pos_void',
                'void',
                $notes ?? 'POS void',
            );
        });
    }

    public function cancelDiningRound(Order $order, User $actor, ?string $notes = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $notes): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isDiningRound()) {
                throw ValidationException::withMessages([
                    'order' => 'Only dining rounds can use dining cancellation.',
                ]);
            }

            if ($locked->status === OrderStatus::Cancelled) {
                return $locked->fresh([
                    'preparations',
                    'items',
                    'statusHistory.changedBy',
                    'diningSession',
                ]) ?? $locked;
            }

            if ($locked->status instanceof OrderStatus && $locked->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'order' => 'This round is already closed and cannot be cancelled.',
                ]);
            }

            $currentStatus = $locked->status;
            if (! $currentStatus instanceof OrderStatus) {
                throw ValidationException::withMessages([
                    'status' => 'The current order status is invalid.',
                ]);
            }

            $wasUnpaid = $locked->payment_status !== PaymentStatus::Confirmed;

            $locked = $this->orders->update($locked, [
                'status' => OrderStatus::Cancelled->value,
                'cancelled_at' => $locked->cancelled_at ?: now(),
            ]);

            $this->orders->createStatusHistory($locked, [
                'from_status' => $currentStatus->value,
                'to_status' => OrderStatus::Cancelled->value,
                'changed_by' => $actor->getKey(),
                'notes' => $notes,
            ]);

            $terminal = $locked->fresh(['preparations', 'items']);
            $mayReverseInventory = ! $this->inventoryConsumption->hasMaterialPreparationStarted($terminal);
            $this->preparations->cancelTicketsForOrder($terminal, $actor);

            if ($mayReverseInventory) {
                $this->inventoryConsumption->reverseForCancelledOrder($terminal, $actor);
            }

            if ($wasUnpaid) {
                $this->restoreRewardsForUnpaidTerminalOrder($locked);
                $this->loyalty->restoreRedemptionForOrder($locked);
            }

            $locked = $locked->fresh([
                'customer',
                'assignedBarista',
                'items.recipe.lines.ingredient.brand',
                'statusHistory.changedBy',
                'preparations',
                'rewardRedemptions',
                'diningSession',
                'servedBy',
            ]);

            OrderStatusChanged::dispatch(
                $locked,
                $currentStatus,
                OrderStatus::Cancelled,
                $notes,
            );

            return $locked;
        });
    }

    public function uploadPaymentProof(Order $order, User $customer, string $transactionId): Order
    {
        return DB::transaction(function () use ($order, $customer, $transactionId): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ((int) $locked->customer_id !== (int) $customer->getKey()) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'You can only submit a Transaction ID for your own orders.',
                ]);
            }

            if ($locked->isCashPayment()) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'Cash orders do not use UPI Transaction IDs.',
                ]);
            }

            if ($locked->payment_method?->isOnline()) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'Online gateway payments do not use Manual UPI Transaction IDs.',
                ]);
            }

            if (! $this->paymentMethods->isEnabled(PaymentMethod::Manual)) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'Manual UPI payments are currently unavailable.',
                ]);
            }

            if ($locked->payment_status === PaymentStatus::Confirmed || $locked->payment_confirmed_at !== null) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'This order is already paid.',
                ]);
            }

            if ($locked->payment_status === PaymentStatus::AwaitingReview && $locked->hasManualPaymentEvidence()) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'A Transaction ID / UTR is already awaiting verification. You can submit again only after staff rejects it.',
                ]);
            }

            if (! $locked->canSubmitManualPaymentEvidence()) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'Transaction ID can only be submitted while the order is awaiting payment confirmation.',
                ]);
            }

            $normalized = $this->normalizePaymentTransactionId($transactionId);

            if ($normalized === null) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'Enter a valid UPI Transaction ID / UTR.',
                ]);
            }

            $this->orderSecurity->assertPaymentProofUploadAllowed($customer, $locked);

            $conflict = $this->findConflictingPaymentTransaction($normalized, excludeOrderId: (int) $locked->getKey());

            if ($conflict !== null) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'This Transaction ID / UTR is already in use on another order.',
                ]);
            }

            $isResubmission = $locked->hasManualPaymentEvidence()
                || $locked->payment_status === PaymentStatus::Rejected;

            $locked = $this->orders->update($locked, [
                'payment_transaction_id' => $normalized,
                'payment_proof_uploaded_at' => now(),
                'payment_status' => PaymentStatus::AwaitingReview->value,
                'payment_proof_rejection_notes' => null,
            ])->fresh([
                'customer',
                'items',
                'statusHistory.changedBy',
            ]);

            OrderPaymentProofReceived::dispatch($locked, $isResubmission);

            return $locked;
        });
    }

    public function confirmManualUpiPayment(Order $order, User $actor, ?string $notes = null): Order
    {
        if (! $actor->canManageOrders() && ! $actor->canOperateOrders()) {
            throw ValidationException::withMessages([
                'payment' => 'Only administrators or operators can verify a Manual UPI payment.',
            ]);
        }

        return DB::transaction(function () use ($order, $actor, $notes): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isCashPayment()) {
                throw ValidationException::withMessages([
                    'payment' => 'Cash orders are marked received separately.',
                ]);
            }

            if ($locked->payment_method?->isOnline()) {
                throw ValidationException::withMessages([
                    'payment' => 'Online gateway payments are confirmed by the payment provider.',
                ]);
            }

            if ($locked->payment_status === PaymentStatus::Confirmed || $locked->payment_confirmed_at !== null) {
                return $locked->fresh([
                    'customer',
                    'assignedBarista',
                    'paymentReceivedBy',
                    'items.recipe.lines.ingredient.brand',
                    'statusHistory.changedBy',
                    'promotions',
                    'rewardRedemptions',
                ]) ?? $locked;
            }

            if (in_array($locked->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'Payment cannot be verified on a cancelled or rejected order.',
                ]);
            }

            if (! $locked->hasManualPaymentEvidence()) {
                throw ValidationException::withMessages([
                    'payment' => 'UPI payment confirmation requires a submitted Transaction ID / UTR (or historical payment screenshot).',
                ]);
            }

            if ($locked->hasPaymentTransactionId()) {
                $duplicate = $this->findConflictingPaymentTransaction(
                    (string) $locked->payment_transaction_id,
                    excludeOrderId: (int) $locked->getKey(),
                );

                if ($duplicate !== null) {
                    throw ValidationException::withMessages([
                        'payment' => 'This Transaction ID / UTR is already linked to another order and cannot confirm payment.',
                    ]);
                }
            }

            $currentStatus = $locked->status;
            $attributes = [
                'payment_status' => PaymentStatus::Confirmed->value,
                'payment_confirmed_at' => $locked->payment_confirmed_at ?: now(),
                'payment_received_by_id' => $actor->getKey(),
                'payment_proof_rejection_notes' => null,
            ];

            if ($locked->hasPaymentTransactionId() && ! filled($locked->payment_reference)) {
                $attributes['payment_reference'] = $locked->payment_transaction_id;
            }

            if ($currentStatus === OrderStatus::PendingPayment) {
                $attributes['status'] = OrderStatus::PaymentConfirmed->value;
            }

            $locked = $this->orders->update($locked, $attributes);
            $historyNotes = filled($notes)
                ? $notes
                : 'Manual UPI Transaction ID verified.';

            if ($currentStatus === OrderStatus::PendingPayment) {
                $this->orders->createStatusHistory($locked, [
                    'from_status' => OrderStatus::PendingPayment->value,
                    'to_status' => OrderStatus::PaymentConfirmed->value,
                    'changed_by' => $actor->getKey(),
                    'notes' => $historyNotes,
                ]);
            }

            $locked = $locked->fresh([
                'customer',
                'assignedBarista',
                'paymentReceivedBy',
                'items.recipe.lines.ingredient.brand',
                'statusHistory.changedBy',
                'promotions',
                'rewardRedemptions',
            ]);

            if ($currentStatus === OrderStatus::PendingPayment) {
                OrderStatusChanged::dispatch(
                    $locked,
                    OrderStatus::PendingPayment,
                    OrderStatus::PaymentConfirmed,
                    $historyNotes,
                );
            }

            return $locked;
        });
    }

    public function rejectPaymentProof(Order $order, User $actor, ?string $notes = null): Order
    {
        if (! $actor->canManageOrders() && ! $actor->canOperateOrders()) {
            throw ValidationException::withMessages([
                'payment_proof' => 'Only administrators or operators can reject a Manual UPI submission.',
            ]);
        }

        if ($order->status !== OrderStatus::PendingPayment) {
            throw ValidationException::withMessages([
                'payment_proof' => 'Payment evidence can only be rejected while the order is pending payment.',
            ]);
        }

        if (! $order->hasManualPaymentEvidence()) {
            throw ValidationException::withMessages([
                'payment_proof' => 'This order does not have a submitted Transaction ID or payment screenshot.',
            ]);
        }

        return DB::transaction(function () use ($order, $actor, $notes): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::PendingPayment) {
                throw ValidationException::withMessages([
                    'payment_proof' => 'Payment evidence can only be rejected while the order is pending payment.',
                ]);
            }

            if ($locked->payment_status === PaymentStatus::Confirmed || $locked->payment_confirmed_at !== null) {
                throw ValidationException::withMessages([
                    'payment_proof' => 'Cannot reject proof after payment is confirmed.',
                ]);
            }

            if (! $locked->hasManualPaymentEvidence()) {
                throw ValidationException::withMessages([
                    'payment_proof' => 'This order does not have a submitted Transaction ID or payment screenshot.',
                ]);
            }

            $customerFacingReason = filled($notes)
                ? trim($notes)
                : 'We could not verify that Transaction ID. Please check it in your payment app and submit again.';

            $locked = $this->orders->update($locked, [
                'payment_status' => PaymentStatus::Rejected->value,
                'payment_proof_rejection_notes' => $customerFacingReason,
            ]);

            $this->orders->createStatusHistory($locked, [
                'from_status' => OrderStatus::PendingPayment->value,
                'to_status' => OrderStatus::PendingPayment->value,
                'changed_by' => $actor->getKey(),
                'notes' => 'Manual UPI Transaction ID rejected.'.(filled($notes) ? ' '.$notes : ''),
            ]);

            $locked = $locked->fresh([
                'customer',
                'assignedBarista',
                'items.recipe.lines.ingredient.brand',
                'statusHistory.changedBy',
            ]);

            OrderPaymentProofRejected::dispatch($locked, $customerFacingReason);

            return $locked;
        });
    }

    protected function normalizePaymentTransactionId(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = preg_replace('/\s+/', '', trim($value)) ?? '';

        if ($normalized === '' || strlen($normalized) < 6 || strlen($normalized) > 64) {
            return null;
        }

        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_]*$/', $normalized)) {
            return null;
        }

        return $normalized;
    }

    protected function findConflictingPaymentTransaction(string $transactionId, int $excludeOrderId): ?Order
    {
        return Order::query()
            ->where('payment_transaction_id', $transactionId)
            ->whereKeyNot($excludeOrderId)
            ->where(function ($query): void {
                $query->where('payment_status', PaymentStatus::Confirmed->value)
                    ->orWhere('payment_status', PaymentStatus::AwaitingReview->value)
                    ->orWhereNotNull('payment_confirmed_at');
            })
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value])
            ->first();
    }

    public function markCashReceived(Order $order, User $actor): Order
    {
        if (! $actor->canManageOrders() && ! $actor->canOperateOrders() && ! $actor->hasPermission('pos.tender')) {
            throw ValidationException::withMessages([
                'payment' => 'You are not allowed to mark cash as received.',
            ]);
        }

        return DB::transaction(function () use ($order, $actor): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isCashPayment()) {
                throw ValidationException::withMessages([
                    'payment' => 'Only cash orders can be marked as cash received.',
                ]);
            }

            if ($locked->payment_status === PaymentStatus::Confirmed) {
                throw ValidationException::withMessages([
                    'payment' => 'Cash has already been marked as received for this order.',
                ]);
            }

            if (in_array($locked->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'Cash cannot be marked received on a cancelled or rejected order.',
                ]);
            }

            $currentStatus = $locked->status;
            $attributes = [
                'payment_status' => PaymentStatus::Confirmed->value,
                'payment_confirmed_at' => $locked->payment_confirmed_at ?: now(),
                'payment_received_by_id' => $actor->getKey(),
            ];

            if ($currentStatus === OrderStatus::PendingPayment) {
                $attributes['status'] = OrderStatus::PaymentConfirmed->value;
            }

            $locked = $this->orders->update($locked, $attributes);

            if ($currentStatus === OrderStatus::PendingPayment) {
                $this->orders->createStatusHistory($locked, [
                    'from_status' => OrderStatus::PendingPayment->value,
                    'to_status' => OrderStatus::PaymentConfirmed->value,
                    'changed_by' => $actor->getKey(),
                    'notes' => 'Cash received.',
                ]);
            }

            $locked = $locked->fresh([
                'customer',
                'assignedBarista',
                'paymentReceivedBy',
                'items.recipe.lines.ingredient.brand',
                'statusHistory.changedBy',
            ]);

            if ($currentStatus === OrderStatus::PendingPayment) {
                OrderStatusChanged::dispatch(
                    $locked,
                    OrderStatus::PendingPayment,
                    OrderStatus::PaymentConfirmed,
                    'Cash received.',
                );
            } else {
                OrderCashReceived::dispatch($locked, $actor);
            }

            return $locked;
        });
    }

    public function confirmGatewayPayment(Order $order, PaymentAttempt $attempt, PaymentMethod $method): Order
    {
        return DB::transaction(function () use ($order, $attempt, $method): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->payment_status === PaymentStatus::Confirmed) {
                return $locked->fresh([
                    'customer',
                    'assignedBarista',
                    'items',
                    'statusHistory.changedBy',
                ]) ?? $locked;
            }

            if (in_array($locked->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'Paid provider settlement requires admin reconciliation for a cancelled order.',
                ]);
            }

            $currentStatus = $locked->status;
            $attributes = [
                'payment_method' => $method->value,
                'payment_status' => PaymentStatus::Confirmed->value,
                'payment_confirmed_at' => $locked->payment_confirmed_at ?: now(),
                'payment_reference' => $attempt->provider_payment_id ?: $attempt->provider_order_id,
            ];

            if ($currentStatus === OrderStatus::PendingPayment) {
                $attributes['status'] = OrderStatus::PaymentConfirmed->value;
            }

            $locked = $this->orders->update($locked, $attributes);

            if ($currentStatus === OrderStatus::PendingPayment) {
                $this->orders->createStatusHistory($locked, [
                    'from_status' => OrderStatus::PendingPayment->value,
                    'to_status' => OrderStatus::PaymentConfirmed->value,
                    'changed_by' => null,
                    'notes' => 'Online payment confirmed ('.$method->label().').',
                ]);
            }

            $locked = $locked->fresh([
                'customer',
                'assignedBarista',
                'items',
                'statusHistory.changedBy',
                'promotions',
                'rewardRedemptions',
            ]);

            if ($currentStatus === OrderStatus::PendingPayment) {
                OrderStatusChanged::dispatch(
                    $locked,
                    OrderStatus::PendingPayment,
                    OrderStatus::PaymentConfirmed,
                    'Online payment confirmed ('.$method->label().').',
                );
            }

            return $locked;
        });
    }

    public function availableTransitions(Order $order, User $actor): array
    {
        $currentStatus = $order->status;

        if (! $currentStatus instanceof OrderStatus || $currentStatus->isTerminal()) {
            return [];
        }

        $isCash = $order->isCashPayment();

        $workflow = match ($currentStatus) {
            OrderStatus::PendingPayment => $isCash
                ? [OrderStatus::PaymentConfirmed, OrderStatus::Accepted, OrderStatus::Cancelled, OrderStatus::Rejected]
                : [OrderStatus::PaymentConfirmed, OrderStatus::Cancelled, OrderStatus::Rejected],
            OrderStatus::PaymentConfirmed => [OrderStatus::Accepted, OrderStatus::Cancelled, OrderStatus::Rejected],
            OrderStatus::Pending => [OrderStatus::Accepted, OrderStatus::Cancelled, OrderStatus::Rejected],
            OrderStatus::Accepted => [OrderStatus::Preparing, OrderStatus::Cancelled],
            OrderStatus::Preparing => [OrderStatus::ReadyForPickup, OrderStatus::Cancelled],
            OrderStatus::ReadyForPickup => [OrderStatus::Completed],
            OrderStatus::Completed, OrderStatus::Cancelled, OrderStatus::Rejected => [],
        };

        if ($order->isDiningRound()) {
            return $this->diningAvailableTransitions($order, $actor, $workflow);
        }

        if ($actor->canManageOrders()) {
            return collect($workflow)->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->label()])->all();
        }

        if (! $actor->canOperateOrders()) {
            return [];
        }

        $operatorAllowed = array_filter(
            $workflow,
            fn (OrderStatus $status): bool => in_array(
                $status,
                [OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::ReadyForPickup, OrderStatus::Completed],
                true,
            ),
        );

        return collect($operatorAllowed)->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->label()])->all();
    }

    /**
     * @param  list<OrderStatus>  $workflow
     * @return array<string, string>
     */
    protected function diningAvailableTransitions(Order $order, User $actor, array $workflow): array
    {
        $order->loadMissing('diningSession');
        $session = $order->diningSession;

        $statuses = $workflow;

        if ($session instanceof DiningSession) {
            $decision = $this->diningCancellation->evaluate($session, $order, $actor);

            $statuses = array_values(array_filter(
                $statuses,
                static fn (OrderStatus $status): bool => ! in_array($status, [OrderStatus::Cancelled, OrderStatus::Rejected], true),
            ));

            if ($decision['can_cancel']) {
                $statuses[] = OrderStatus::Cancelled;
            }
        } elseif ($actor->canManageOrders()) {
            // Fallback: keep manager workflow without cancel expansion when session missing.
            $statuses = $workflow;
        } else {
            $statuses = array_values(array_filter(
                $workflow,
                static fn (OrderStatus $status): bool => ! in_array($status, [OrderStatus::Cancelled, OrderStatus::Rejected], true),
            ));
        }

        if ($actor->canManageOrders()) {
            return collect($statuses)->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->label()])->all();
        }

        if ($actor->canOperateOrders()) {
            $operatorAllowed = array_filter(
                $statuses,
                fn (OrderStatus $status): bool => in_array(
                    $status,
                    [
                        OrderStatus::Accepted,
                        OrderStatus::Preparing,
                        OrderStatus::ReadyForPickup,
                        OrderStatus::Completed,
                        OrderStatus::Cancelled,
                    ],
                    true,
                ),
            );

            return collect($operatorAllowed)->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->label()])->all();
        }

        // Waiters may Accept a Pending dining round (commercial acceptance), not run station prep.
        if ($actor->canOperateDining() && $order->status === OrderStatus::Pending) {
            $waiterAllowed = array_filter(
                $statuses,
                static fn (OrderStatus $status): bool => $status === OrderStatus::Accepted,
            );

            return collect($waiterAllowed)->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->label()])->all();
        }

        return [];
    }

    /**
     * @param  list<array{product_variant_id: int, quantity: int}>  $items
     */
    public function placeDiningRound(User $actor, DiningSession $session, array $items, ?string $customerNotes = null): Order
    {
        return DB::transaction(function () use ($actor, $session, $items, $customerNotes): Order {
            $preparedItems = $this->prepareItems($items);

            if ($preparedItems === []) {
                throw ValidationException::withMessages([
                    'items' => 'At least one order item is required.',
                ]);
            }

            $subtotal = $this->sumLineSubtotals($preparedItems);

            $customer = $session->customer;

            // Dining rounds are operational units only: snapshot merchandise prices/tax for
            // kitchen prep display. Session-level promotions apply once at final bill.
            $discountTotal = '0.00';
            $gstBasis = $subtotal;
            $tax = $this->taxCalculator->calculateForPayableAndGstBasis($gstBasis, $gstBasis);
            $totalAmount = $this->taxCalculator->payableTotal($tax);
            $placedAt = now();
            $dailySequence = $this->orders->nextDailySequenceForDate(Carbon::instance($placedAt));
            $roundNumber = ((int) $session->orders()->max('dining_round_number')) + 1;

            $order = $this->orders->create([
                'order_number' => $this->formatOrderNumber(Carbon::instance($placedAt), $dailySequence),
                'order_date' => $placedAt->toDateString(),
                'daily_sequence' => $dailySequence,
                'customer_id' => $session->customer_id,
                'placed_by_user_id' => $actor->getKey(),
                'customer_name' => $session->customer_name_snapshot ?: $customer?->name,
                'customer_email' => $customer?->email,
                'customer_phone' => $session->customer_phone_snapshot ?: $customer?->phone,
                'pickup_name' => null,
                'pickup_phone' => null,
                'assigned_barista_id' => null,
                'checkout_token' => null,
                'status' => OrderStatus::Pending->value,
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'tax_enabled_snapshot' => $tax->enabled,
                'tax_label_snapshot' => $tax->enabled ? $tax->label : null,
                'tax_percent_snapshot' => $tax->enabled ? $tax->percent : null,
                'tax_inclusive_snapshot' => $tax->enabled ? $tax->inclusive : false,
                'taxable_amount' => $tax->taxableAmount,
                'tax_amount' => $tax->taxAmount,
                'total_amount' => $totalAmount,
                'customer_notes' => $customerNotes,
                'pickup_notes' => null,
                'fulfilment_method' => OrderFulfilmentMethod::DineIn->value,
                'cafe_table_id' => $session->cafe_table_id,
                'dining_session_id' => $session->getKey(),
                'dining_round_number' => $roundNumber,
                'table_name_snapshot' => $session->table_name_snapshot,
                'delivery_address' => null,
                'delivery_phone' => null,
                'delivery_contact_name' => null,
                'delivery_notes' => null,
                'delivery_provider' => null,
                'delivery_fee_amount' => null,
                'delivery_tracking_reference' => null,
                'payment_method' => PaymentMethod::Manual->value,
                // Subordinate / non-revenue: dining payment lives on the session only.
                'payment_status' => PaymentStatus::Pending->value,
                'placed_at' => $placedAt,
                'accepted_at' => null,
            ]);

            $this->orders->createItems($order, array_map(static fn (array $item): array => [
                'product_id' => $item['product_id'] ?? null,
                'product_variant_id' => $item['product_variant_id'] ?? null,
                'recipe_id' => $item['recipe_id'] ?? null,
                'preparation_station' => $item['preparation_station'] ?? null,
                'product_name' => $item['product_name'],
                'variant_name' => $item['variant_name'],
                'customer_ingredient_summary' => $item['customer_ingredient_summary'] ?? null,
                'unit_price' => $item['unit_price'],
                'quantity' => $item['quantity'],
                'line_subtotal' => $item['line_subtotal'],
                'attribution' => $item['attribution'] ?? null,
                'add_ons' => $item['add_ons'] ?? [],
            ], $preparedItems));
            $this->orders->createStatusHistory($order, [
                'from_status' => null,
                'to_status' => OrderStatus::Pending->value,
                'changed_by' => $actor->getKey(),
                'notes' => 'Dining round '.$roundNumber.' placed — awaiting staff acceptance.',
            ]);

            $order = $order->fresh([
                'customer',
                'assignedBarista',
                'items.recipe.lines.ingredient.brand',
                'promotions',
                'rewardRedemptions',
                'statusHistory.changedBy',
                'diningSession',
                'preparations',
            ]);

            // Sale consumption + prep tickets start on Accept (canonical F2 boundary).
            OrderPlaced::dispatch($order);

            return $order;
        }, 5);
    }

    protected function prepareItems(array $items): array
    {
        $prepared = [];
        $configurationKeys = [];

        foreach ($items as $index => $item) {
            $variantId = (int) ($item['product_variant_id'] ?? 0);
            $quantity = (int) ($item['quantity'] ?? 0);

            if ($variantId <= 0 || $quantity <= 0) {
                continue;
            }

            $rawAddOns = is_array($item['add_ons'] ?? null) ? $item['add_ons'] : [];
            $configurationKey = AddOnConfiguration::hash($variantId, $rawAddOns);

            if (in_array($configurationKey, $configurationKeys, true)) {
                throw ValidationException::withMessages([
                    "items.$index.product_variant_id" => 'Duplicate product configurations are not allowed in the same order.',
                ]);
            }

            $variant = $this->validateVariant($variantId, $index);
            $configurationKeys[] = $configurationKey;

            $product = $variant->product;
            $station = $product?->preparation_station;

            if ($product?->is_active && $station === null) {
                throw ValidationException::withMessages([
                    "items.$index.product_variant_id" => 'This product must have a preparation station before it can be ordered.',
                ]);
            }

            $resolvedAddOns = $this->addOns->resolveSelectionForProduct($product, $rawAddOns);
            $baseUnitPrice = $this->normalizeMoney((string) $variant->price);
            $baseLineSubtotal = bcmul($baseUnitPrice, (string) $quantity, 2);
            $addonLineSubtotal = '0.00';

            foreach ($resolvedAddOns as $addOnRow) {
                $addonLineSubtotal = bcadd(
                    $addonLineSubtotal,
                    bcmul((string) $addOnRow['line_total'], (string) $quantity, 2),
                    2,
                );
            }

            $lineSubtotal = bcadd($baseLineSubtotal, $addonLineSubtotal, 2);

            $prepared[] = [
                'product_id' => $product?->getKey(),
                'product_category_id' => $product?->product_category_id,
                'product_variant_id' => $variant->getKey(),
                'recipe_id' => $variant->recipe?->getKey(),
                'preparation_station' => $station?->value,
                'product_name' => $product?->name ?? 'Product',
                'variant_name' => $variant->name,
                'customer_ingredient_summary' => $product?->customer_ingredient_summary,
                'unit_price' => $baseUnitPrice,
                'quantity' => $quantity,
                'line_subtotal' => $lineSubtotal,
                'base_unit_price' => $baseUnitPrice,
                'base_line_subtotal' => $baseLineSubtotal,
                'addon_line_subtotal' => $addonLineSubtotal,
                'add_ons' => $resolvedAddOns,
                'attribution' => $this->attribution->snapshotForOrderItem(
                    is_array($item['attribution'] ?? null) ? $item['attribution'] : null,
                ),
            ];
        }

        return $prepared;
    }

    /**
     * @param  list<array{promotion_id: int, name: string, code: ?string, discount_type: string, discount_value: string, amount: string}>  $discounts
     */
    protected function persistOrderPromotions(Order $order, array $discounts): void
    {
        foreach (array_values($discounts) as $index => $discount) {
            $order->promotions()->create([
                'promotion_id' => $discount['promotion_id'],
                'name_snapshot' => $discount['name'],
                'code_snapshot' => $discount['code'],
                'discount_type_snapshot' => $discount['discount_type'],
                'discount_value_snapshot' => $discount['discount_value'],
                'discount_amount' => $discount['amount'],
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * @param  array{benefit: string, original_amount: string, preserved_taxable: string, product_id: ?int, variant_id: ?int, quantity: int}|null  $freeDrinkResolved
     */
    protected function persistAndRedeemRewards(
        Order $order,
        ?CustomerReward $freeDrink,
        ?array $freeDrinkResolved,
        ?CustomerReward $coupon,
        string $couponDiscount,
    ): void {
        if ($freeDrink !== null && $freeDrinkResolved !== null) {
            $order->rewardRedemptions()->create([
                'customer_reward_id' => $freeDrink->getKey(),
                'reward_type' => CustomerRewardType::FreeDrink,
                'source_referral_id' => $freeDrink->source_referral_id,
                'description_snapshot' => $freeDrink->displayTitle(),
                'benefit_amount' => $freeDrinkResolved['benefit'],
                'original_amount' => $freeDrinkResolved['original_amount'],
                'preserved_taxable_amount' => $freeDrinkResolved['preserved_taxable'],
                'product_id' => $freeDrink->product_id,
                'variant_id' => $freeDrink->variant_id,
                'product_name_snapshot' => $freeDrink->product_name_snapshot,
                'variant_name_snapshot' => $freeDrink->variant_name_snapshot,
                'quantity' => $freeDrinkResolved['quantity'],
            ]);

            $freeDrink->forceFill([
                'status' => CustomerRewardStatus::Redeemed,
                'redeemed_order_id' => $order->getKey(),
                'redeemed_at' => now(),
            ])->save();
        }

        if ($coupon !== null && bccomp($couponDiscount, '0', 2) > 0) {
            $order->rewardRedemptions()->create([
                'customer_reward_id' => $coupon->getKey(),
                'reward_type' => CustomerRewardType::Coupon,
                'source_referral_id' => $coupon->source_referral_id,
                'description_snapshot' => $coupon->displayTitle(),
                'benefit_amount' => $couponDiscount,
                'original_amount' => $couponDiscount,
                'preserved_taxable_amount' => null,
                'coupon_code_snapshot' => $coupon->coupon_code,
                'discount_type_snapshot' => $coupon->discount_type,
                'discount_value_snapshot' => $coupon->discount_value,
            ]);

            $coupon->forceFill([
                'status' => CustomerRewardStatus::Redeemed,
                'redeemed_order_id' => $order->getKey(),
                'redeemed_at' => now(),
            ])->save();
        }
    }

    /**
     * Restore redeemed rewards when an unpaid order is cancelled/rejected.
     * Idempotent: already-available/expired rewards are left alone.
     */
    protected function restoreRewardsForUnpaidTerminalOrder(Order $order): void
    {
        $order->loadMissing('rewardRedemptions.reward');

        foreach ($order->rewardRedemptions as $redemption) {
            $reward = $redemption->reward;

            if ($reward === null) {
                continue;
            }

            /** @var CustomerReward $lockedReward */
            $lockedReward = CustomerReward::query()->whereKey($reward->getKey())->lockForUpdate()->first();

            if ($lockedReward === null) {
                continue;
            }

            if ($lockedReward->status !== CustomerRewardStatus::Redeemed) {
                continue;
            }

            if ((int) $lockedReward->redeemed_order_id !== (int) $order->getKey()) {
                continue;
            }

            if ($lockedReward->isExpiredAt(now())) {
                $lockedReward->forceFill([
                    'status' => CustomerRewardStatus::Expired,
                    'redeemed_order_id' => null,
                    'redeemed_at' => null,
                ])->save();

                continue;
            }

            $lockedReward->forceFill([
                'status' => CustomerRewardStatus::Available,
                'redeemed_order_id' => null,
                'redeemed_at' => null,
            ])->save();
        }
    }

    /**
     * @param  list<array{product_id: ?int, product_variant_id?: ?int, product_category_id?: ?int, quantity: int, unit_price: string, line_subtotal: string}>  $items
     * @param  array{original_amount: string, product_id: ?int, variant_id: ?int}  $freeDrink
     * @return list<array{product_id: ?int, product_variant_id?: ?int, product_category_id?: ?int, quantity: int, unit_price: string, line_subtotal: string}>
     */
    protected function reduceItemsByFreeDrink(array $items, array $freeDrink): array
    {
        $remaining = $freeDrink['original_amount'];
        $productId = $freeDrink['product_id'];
        $variantId = $freeDrink['variant_id'];
        $adjusted = [];

        foreach ($items as $item) {
            $itemProductId = isset($item['product_id']) ? (int) $item['product_id'] : null;
            $itemVariantId = isset($item['product_variant_id']) ? (int) $item['product_variant_id'] : null;
            $lineSubtotal = (string) $item['line_subtotal'];

            $matches = ($productId === null || $itemProductId === $productId)
                && ($variantId === null || $itemVariantId === $variantId);

            if ($matches && bccomp($remaining, '0', 2) > 0) {
                $take = bccomp($lineSubtotal, $remaining, 2) <= 0 ? $lineSubtotal : $remaining;
                $lineSubtotal = bcsub($lineSubtotal, $take, 2);
                $remaining = bcsub($remaining, $take, 2);
            }

            if (bccomp($lineSubtotal, '0', 2) <= 0) {
                continue;
            }

            $adjusted[] = [
                ...$item,
                'line_subtotal' => $lineSubtotal,
            ];
        }

        return $adjusted;
    }

    protected function validateVariant(int $variantId, int $index): ProductVariant
    {
        $variant = $this->orders->findOrderableVariant($variantId);

        if (
            ! $variant
            || ! $variant->is_active
            || ! $variant->is_available
            || ! $variant->product
            || ! $variant->product->is_active
            || ! $variant->product->is_available
        ) {
            throw ValidationException::withMessages([
                "items.$index.product_variant_id" => 'Only active and available product variants can be ordered.',
            ]);
        }

        return $variant;
    }

    protected function sumLineSubtotals(array $items): string
    {
        return collect($items)->reduce(
            fn (string $carry, array $item): string => bcadd($carry, (string) $item['line_subtotal'], 2),
            '0.00',
        );
    }

    protected function normalizeMoney(string $value): string
    {
        return bcdiv($value, '1', 2);
    }

    protected function formatOrderNumber(Carbon $placedAt, int $dailySequence): string
    {
        return sprintf('CC-%s-%s', $placedAt->format('dmy'), str_pad((string) $dailySequence, 4, '0', STR_PAD_LEFT));
    }

    protected function isDuplicateCheckoutToken(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');

        return $sqlState === '23000'
            && str_contains($exception->getMessage(), 'orders_checkout_token_unique');
    }
}
