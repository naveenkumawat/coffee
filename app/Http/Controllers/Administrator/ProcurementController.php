<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Inventory\InventoryReportingServiceInterface;
use App\Services\Procurement\ProcurementServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProcurementController extends Controller
{
    public function __construct(
        private ProcurementServiceInterface $procurement,
        private InventoryReportingServiceInterface $reporting,
    ) {}

    public function index(): View
    {
        abort_unless(request()->user('admin')?->canManageIngredients(), 403);

        return view('administrator.procurement.index', [
            'suppliers' => Supplier::query()->orderBy('name')->get(),
            'orders' => PurchaseOrder::query()->with('supplier')->latest()->paginate(20),
            'reorder' => $this->reporting->reorderSuggestions(),
            'valuation' => $this->reporting->valuation(),
        ]);
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        abort_unless($request->user('admin')?->canManageIngredients(), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        Supplier::query()->create($validated);

        return redirect()->route('administrator.procurement.index');
    }
}
