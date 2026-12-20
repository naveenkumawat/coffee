<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\CafeTable;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\Entitlement\EntitlementServiceInterface;
use App\Services\Payment\PaymentServiceInterface;
use App\Services\Pos\PosBillingServiceInterface;
use App\Services\Till\TillSessionServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TicketController extends Controller
{
    public function __construct(
        private PosBillingServiceInterface $pos,
        private TillSessionServiceInterface $tills,
        private PaymentServiceInterface $payments,
        private EntitlementServiceInterface $entitlements,
    ) {}

    public function create(): View
    {
        $this->entitlements->assertFeature('pos');

        return view('cashier.tickets.create', [
            'panel' => 'cashier',
            'till' => $this->tills->currentOpen(),
            'variants' => ProductVariant::query()->where('is_available', true)->with('product')->orderBy('id')->limit(50)->get(),
            'tables' => CafeTable::query()->where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->entitlements->assertFeature('pos');
        $till = $this->tills->currentOpen();
        abort_if($till === null, 422, 'Open a till before billing.');

        $validated = $request->validate([
            'mode' => ['required', 'in:walk_in,takeaway,dine_in,quick'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'cafe_table_id' => ['nullable', 'integer'],
            'promo_code' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        $validated['items'] = array_values(array_filter(
            $validated['items'],
            fn (array $item): bool => (int) ($item['quantity'] ?? 0) > 0,
        ));

        if ($validated['items'] === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one item.',
            ]);
        }

        $order = $this->pos->createTicket($request->user('admin'), $validated, $till);

        return redirect()->route('cashier.tickets.show', $order);
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        return view('cashier.tickets.show', [
            'panel' => 'cashier',
            'order' => $order->load('items', 'paymentAttempts'),
            'remaining' => $this->payments->remainingDue($order),
            'till' => $this->tills->currentOpen(),
        ]);
    }

    public function void(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->pos->voidTicket($order, $request->user('admin'), $validated['reason'] ?? null);

        return redirect()->route('cashier.dashboard');
    }
}
