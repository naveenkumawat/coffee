@extends('cashier.layouts.default')

@section('page-title', 'Ticket '.$order->order_number)

@section('content')
    <div class="card card-flush internal-card mb-5">
        <div class="card-body">
            <p>Total {{ $order->total_amount }} · Remaining {{ $remaining }} · Status {{ $order->status?->label() }}</p>
            <ul>
                @foreach ($order->items as $item)
                    <li>{{ $item->product_name }} × {{ $item->quantity }}</li>
                @endforeach
            </ul>
            <h4 class="mt-6">Tenders</h4>
            <ul>
                @foreach ($order->paymentAttempts as $attempt)
                    <li>{{ $attempt->kind?->value ?? 'capture' }} {{ $attempt->provider }} {{ $attempt->amount }} ({{ $attempt->status?->value }})</li>
                @endforeach
            </ul>
            @if ((float) $remaining > 0)
                <form method="post" action="{{ route('cashier.tickets.tenders.store', $order) }}" class="d-flex flex-wrap gap-3 mt-4">
                    @csrf
                    <select name="method" class="form-select mw-150px">
                        <option value="cash">Cash</option>
                        <option value="manual_upi">Manual UPI</option>
                    </select>
                    <input class="form-control mw-150px" name="amount" type="number" step="0.01" min="0.01" value="{{ $remaining }}" required>
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <button class="btn btn-primary" type="submit">Record tender</button>
                </form>
            @endif
            @if (auth('admin')->user()?->hasPermission('orders.refund'))
                <form method="post" action="{{ route('cashier.tickets.refunds.store', $order) }}" class="d-flex flex-wrap gap-3 mt-4">
                    @csrf
                    <input class="form-control mw-150px" name="amount" type="number" step="0.01" min="0.01" required>
                    <input class="form-control" name="reason" placeholder="Reason">
                    <button class="btn btn-warning" type="submit">Refund</button>
                </form>
            @endif
            @if (auth('admin')->user()?->hasPermission('pos.void') && $order->status?->value === 'pending_payment')
                <form method="post" action="{{ route('cashier.tickets.void', $order) }}" class="mt-4">
                    @csrf
                    <button class="btn btn-danger" type="submit">Void ticket</button>
                </form>
            @endif
        </div>
    </div>
@endsection
