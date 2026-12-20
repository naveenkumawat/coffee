@extends('administrator.layouts.default')

@section('page-title', 'Ticket')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body">
            <h2 class="mb-2">{{ $ticket->subject }}</h2>
            <p class="text-muted">{{ $ticket->channel->value }} · {{ $ticket->status->value }} · {{ $ticket->severity->value }}</p>
            @foreach ($ticket->messages as $message)
                <div class="border rounded p-4 mb-4">
                    <div class="fw-bold">{{ $message->visibility->value }} · {{ $message->author_type }}</div>
                    <div>{{ $message->body }}</div>
                </div>
            @endforeach
            <form method="post" action="{{ route('administrator.support.reply', $ticket) }}" enctype="multipart/form-data">
                @csrf
                <textarea name="body" class="form-control mb-4" required></textarea>
                <label class="form-check mb-4">
                    <input type="checkbox" name="private_note" value="1" class="form-check-input">
                    <span class="form-check-label">Private note</span>
                </label>
                <input type="file" name="attachment" class="form-control mb-4">
                <x-internal.button type="submit">Reply</x-internal.button>
            </form>
            <form method="post" action="{{ route('administrator.support.resolve', $ticket) }}" class="mt-4">
                @csrf
                <x-internal.button variant="dark" type="submit">Resolve</x-internal.button>
            </form>
        </div>
    </div>
@endsection
