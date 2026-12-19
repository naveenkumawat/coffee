@extends('operator.layouts.default')

@section('page-title', 'Support')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body">
            <table class="table internal-table">
                <thead><tr><th>Subject</th><th>Channel</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td>{{ $ticket->subject }}</td>
                            <td>{{ $ticket->channel->value }}</td>
                            <td>{{ $ticket->status->value }}</td>
                            <td><a href="{{ route('operator.support.show', $ticket) }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No tickets.</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $tickets->links() }}
        </div>
    </div>
@endsection
