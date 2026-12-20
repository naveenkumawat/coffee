@extends('administrator.layouts.default')

@section('page-title', 'Named reports')

@section('content')
    <nav class="mb-4" aria-label="Report list">
        @foreach ($reports as $id => $report)
            <a class="btn btn-sm btn-light mb-1" href="{{ route('administrator.reports.named.index', ['code' => $id]) }}">{{ $report['title'] }}</a>
        @endforeach
    </nav>
    @if ($empty)
        <p role="status">No rows for this report yet.</p>
    @else
        <pre class="card p-4">{{ json_encode($result, JSON_PRETTY_PRINT) }}</pre>
    @endif
@endsection
