@extends('platform.layouts.default')

@section('page-title', 'Knowledge base')

@section('content')
    <form method="post" action="{{ route('platform.kb.store') }}" class="card card-flush internal-card mb-5">
        @csrf
        <div class="card-body">
            <input class="form-control mb-3" name="title" required placeholder="Title">
            <select name="audience" class="form-select mb-3">
                <option value="customer">Customer</option>
                <option value="staff">Staff</option>
                <option value="merchant">Merchant</option>
            </select>
            <textarea class="form-control mb-3" name="body" rows="4" required></textarea>
            <button class="btn btn-primary" type="submit">Publish</button>
        </div>
    </form>
    <div class="card card-flush internal-card">
        <div class="card-body">
            @foreach ($articles as $article)
                <p><strong>{{ $article->title }}</strong> · {{ $article->audience }}</p>
            @endforeach
            {{ $articles->links() }}
        </div>
    </div>
@endsection
