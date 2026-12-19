@extends('administrator.layouts.default')

@section('page-title', 'Procurement')

@section('content')
    <div class="row g-5 mb-5">
        <div class="col-md-4"><div class="card card-flush internal-card"><div class="card-body">On-hand value<br><strong>{{ $valuation['on_hand'] }}</strong></div></div></div>
        <div class="col-md-4"><div class="card card-flush internal-card"><div class="card-body">Lot value<br><strong>{{ $valuation['lot_value'] }}</strong></div></div></div>
        <div class="col-md-4"><div class="card card-flush internal-card"><div class="card-body">Open payables<br><strong>{{ $valuation['payables'] }}</strong></div></div></div>
    </div>
    <form method="post" action="{{ route('administrator.procurement.suppliers.store') }}" class="d-flex gap-3 mb-5">
        @csrf
        <input class="form-control" name="name" required placeholder="Supplier">
        <button class="btn btn-primary" type="submit">Add supplier</button>
    </form>
    <div class="card card-flush internal-card">
        <div class="card-body">
            <h4>Reorder suggestions</h4>
            <ul>
                @forelse ($reorder as $row)
                    <li>{{ $row['name'] }} — stock {{ $row['current_stock'] }} / reorder {{ $row['reorder_level'] }}</li>
                @empty
                    <li>None</li>
                @endforelse
            </ul>
            <h4 class="mt-6">Purchase orders</h4>
            <table class="table">
                <thead><tr><th>Number</th><th>Supplier</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td>{{ $order->number }}</td>
                            <td>{{ $order->supplier?->name }}</td>
                            <td>{{ $order->status }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $orders->links() }}
        </div>
    </div>
@endsection
