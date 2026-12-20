<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Services\Entitlement\EntitlementServiceInterface;
use App\Services\Till\TillSessionServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TillController extends Controller
{
    public function __construct(
        private TillSessionServiceInterface $tills,
        private EntitlementServiceInterface $entitlements,
    ) {}

    public function open(Request $request): RedirectResponse
    {
        $this->entitlements->assertFeature('pos');
        $validated = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0'],
        ]);

        $this->tills->open($request->user('admin'), (string) $validated['opening_cash']);

        return redirect()->route('cashier.dashboard');
    }

    public function close(Request $request): RedirectResponse
    {
        $this->entitlements->assertFeature('pos');
        $validated = $request->validate([
            'closing_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $till = $this->tills->currentOpen();
        abort_if($till === null, 404);

        $this->tills->close($till, $request->user('admin'), (string) $validated['closing_cash'], $validated['notes'] ?? null);

        return redirect()->route('cashier.dashboard');
    }
}
