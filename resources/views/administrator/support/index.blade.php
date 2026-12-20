@extends('administrator.layouts.default')

@section('page-title', 'Support')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body pt-6">
            <form method="post" action="{{ route('administrator.support.store') }}" class="mb-8">
                @csrf
                <div class="row g-4">
                    <div class="col-md-3">
                        <select name="channel" class="form-select" required>
                            <option value="outlet">Outlet</option>
                            <option value="merchant">Merchant / platform</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <input name="subject" class="form-control" placeholder="Subject" required>
                    </div>
                    <div class="col-md-5">
                        <input name="body" class="form-control" placeholder="Details" required>
                    </div>
                </div>
                <x-internal.button type="submit" class="mt-4">Create ticket</x-internal.button>
            </form>
            <table class="table internal-table">
                <thead>
                    <tr><th>Subject</th><th>Channel</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td>{{ $ticket->subject }}</td>
                            <td>{{ $ticket->channel->value }}</td>
                            <td>{{ $ticket->status->value }}</td>
                            <td><a href="{{ route('administrator.support.show', $ticket) }}">Open</a></td>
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
