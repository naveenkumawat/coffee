@extends('platform.layouts.default')

@section('page-title', 'Merchant support')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body">
            <table class="table">
                <thead><tr><th>Subject</th><th>Tenant</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td>{{ $ticket->subject }}</td>
                            <td>{{ $ticket->tenant_id }}</td>
                            <td>{{ $ticket->status->value }}</td>
                            <td><a href="{{ route('platform.support.show', $ticket) }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No merchant tickets.</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $tickets->links() }}
        </div>
    </div>
@endsection
