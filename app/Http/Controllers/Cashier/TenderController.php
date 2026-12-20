<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Entitlement\EntitlementServiceInterface;
use App\Services\Payment\PaymentServiceInterface;
use App\Services\Till\TillSessionServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TenderController extends Controller
{
    public function __construct(
        private PaymentServiceInterface $payments,
        private TillSessionServiceInterface $tills,
        private EntitlementServiceInterface $entitlements,
    ) {}

    public function store(Request $request, Order $order): RedirectResponse
    {
        $this->entitlements->assertFeature('pos');
        $this->authorize('view', $order);

        $validated = $request->validate([
            'method' => ['required', 'in:cash,manual_upi'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'idempotency_key' => ['nullable', 'string', 'max:191'],
        ]);

        if (($validated['method'] === 'cash' || $validated['method'] === 'manual_upi') && count($request->all()) && $request->boolean('split')) {
            $this->entitlements->assertFeature('split_tender');
        }

        $till = $this->tills->currentOpen();

        $this->payments->captureTender($order, $request->user('admin'), [
            'method' => $validated['method'],
            'amount' => (string) $validated['amount'],
            'idempotency_key' => $validated['idempotency_key'] ?? (string) Str::uuid(),
            'till_session_id' => $till?->getKey(),
        ]);

        return redirect()->route('cashier.tickets.show', $order);
    }

    public function refund(Request $request, Order $order): RedirectResponse
    {
        $this->entitlements->assertFeature('refunds');
        $this->authorize('view', $order);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:191'],
        ]);

        $this->payments->refundTender($order, $request->user('admin'), [
            'amount' => (string) $validated['amount'],
            'reason' => $validated['reason'] ?? null,
            'idempotency_key' => $validated['idempotency_key'] ?? (string) Str::uuid(),
        ]);

        return redirect()->route('cashier.tickets.show', $order);
    }
}
