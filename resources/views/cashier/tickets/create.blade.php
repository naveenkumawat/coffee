@extends('cashier.layouts.default')

@section('page-title', 'New POS ticket')

@section('content')
    @if (! $till)
        <div class="alert alert-warning">Open a till before billing.</div>
    @else
        <form method="post" action="{{ route('cashier.tickets.store') }}" class="card card-flush internal-card">
            @csrf
            <div class="card-body">
                <div class="row g-5">
                    <div class="col-md-4">
                        <label class="form-label">Mode</label>
                        <select name="mode" class="form-select">
                            <option value="walk_in">Walk-in</option>
                            <option value="takeaway">Takeaway</option>
                            <option value="quick">Quick bill</option>
                            <option value="dine_in">Dine-in</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Guest name</label>
                        <input class="form-control" name="customer_name" value="Walk-in guest">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Table</label>
                        <select name="cafe_table_id" class="form-select">
                            <option value="">None</option>
                            @foreach ($tables as $table)
                                <option value="{{ $table->id }}">{{ $table->displayLabel() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="table-responsive mt-8">
                    <table class="table">
                        <thead><tr><th>Item</th><th>Qty</th></tr></thead>
                        <tbody>
                            @foreach ($variants as $index => $variant)
                                <tr>
                                    <td>
                                        {{ $variant->product?->name }} / {{ $variant->name }}
                                        <input type="hidden" name="items[{{ $index }}][product_variant_id]" value="{{ $variant->id }}">
                                    </td>
                                    <td><input class="form-control mw-100px" type="number" min="0" name="items[{{ $index }}][quantity]" value="{{ $index === 0 ? 1 : 0 }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <button class="btn btn-primary" type="submit">Create ticket</button>
            </div>
        </form>
    @endif
@endsection
