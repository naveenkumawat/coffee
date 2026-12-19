@extends('cashier.layouts.default')

@section('page-title', 'Cashier till')

@section('content')
    <div class="card card-flush internal-card mb-5">
        <div class="card-body">
            @if ($till)
                <p class="mb-3">Till #{{ $till->id }} open with {{ $till->opening_cash }} opening cash.</p>
                <form method="post" action="{{ route('cashier.till.close') }}" class="d-flex flex-wrap gap-3">
                    @csrf
                    <input class="form-control mw-150px" name="closing_cash" type="number" step="0.01" min="0" required placeholder="Closing cash">
                    <input class="form-control" name="notes" placeholder="Notes">
                    <button class="btn btn-dark" type="submit">Close till</button>
                </form>
                <a class="btn btn-primary mt-4" href="{{ route('cashier.tickets.create') }}">New ticket</a>
            @else
                <form method="post" action="{{ route('cashier.till.open') }}" class="d-flex flex-wrap gap-3">
                    @csrf
                    <input class="form-control mw-150px" name="opening_cash" type="number" step="0.01" min="0" required placeholder="Opening cash">
                    <button class="btn btn-primary" type="submit">Open till</button>
                </form>
            @endif
        </div>
    </div>
@endsection
