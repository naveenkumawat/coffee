@extends('platform.layouts.default')

@section('page-title', 'Merchant ticket')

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
            <form method="post" action="{{ route('platform.support.reply', $ticket) }}">
                @csrf
                <textarea name="body" class="form-control mb-4" required></textarea>
                <label class="form-check mb-4">
                    <input type="checkbox" name="private_note" value="1" class="form-check-input">
                    <span class="form-check-label">Private note</span>
                </label>
                <button class="btn btn-primary" type="submit">Reply</button>
            </form>
        </div>
    </div>
@endsection
