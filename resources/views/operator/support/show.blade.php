@extends('operator.layouts.default')

@section('page-title', 'Ticket')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body">
            <h2>{{ $ticket->subject }}</h2>
            @foreach ($ticket->messages as $message)
                <div class="border rounded p-4 mb-4">
                    <div class="fw-bold">{{ $message->visibility->value }}</div>
                    <div>{{ $message->body }}</div>
                </div>
            @endforeach
            <form method="post" action="{{ route('operator.support.reply', $ticket) }}">
                @csrf
                <textarea name="body" class="form-control mb-4" required></textarea>
                <x-internal.button type="submit">Reply</x-internal.button>
            </form>
        </div>
    </div>
@endsection
