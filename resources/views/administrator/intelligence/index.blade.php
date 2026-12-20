@extends('administrator.layouts.default')

@section('page-title', 'Intelligence')

@section('content')
    <div class="card p-4 mb-4">Sales {{ $sales['sales'] }} orders {{ $sales['orders'] }}</div>
    <p class="text-muted">Read-only assistant. Recommendations need human approval. No automatic purchases, refunds, prices or payroll.</p>
    <form method="post" action="{{ route('administrator.intelligence.ask') }}">
        @csrf
        <input name="question" class="form-control mb-2" maxlength="500">
        <button class="btn btn-primary" type="submit">Ask</button>
    </form>
    @if (session('assistant'))
        <div class="card p-4 mt-4" role="status">{{ session('assistant') }}</div>
    @endif
    @if (session('blocked'))
        <p class="alert alert-danger" role="alert">That question was blocked.</p>
    @endif
@endsection

