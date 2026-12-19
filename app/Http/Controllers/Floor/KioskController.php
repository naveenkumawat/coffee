<?php

namespace App\Http\Controllers\Floor;

use App\Http\Controllers\Controller;
use App\Models\RegisteredDevice;
use App\Services\Kiosk\KioskService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KioskController extends Controller
{
    public function __construct(private KioskService $kiosk) {}

    public function show(): View
    {
        return view('floor.kiosk', [
            'products' => $this->kiosk->catalog(),
        ]);
    }

    public function catalog(): JsonResponse
    {
        return response()->json([
            'data' => $this->kiosk->catalog()->map(fn ($product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'variants' => $product->variants->map(fn ($variant): array => [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'price' => (string) $variant->price,
                ])->values(),
            ])->values(),
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'idempotency_key' => ['required', 'string', 'max:80'],
        ]);

        /** @var RegisteredDevice $device */
        $device = $request->attributes->get('registered_device');
        $order = $this->kiosk->place($request->user('admin'), $device, $data['items']);

        abort_if($order->preparations()->exists(), 409, 'Unpaid kiosk orders must not reach the kitchen.');

        $paid = $this->kiosk->payAndRelease($order, $request->user('admin'), $data['idempotency_key']);

        return response()->json([
            'data' => [
                'order_id' => $paid->id,
                'token' => substr((string) $paid->order_number, -4),
                'status' => $paid->status?->value,
                'tickets' => $paid->preparations->count(),
            ],
        ], 201);
    }
}
