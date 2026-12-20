@extends('administrator.layouts.default')

@section('page-title', 'Outlet edge sync')

@section('content')
    <div class="d-flex gap-5 mb-5">
        <div class="card p-4">Status {{ $dashboard['status'] }}</div>
        <div class="card p-4">Pending {{ $dashboard['pending_outbox'] }}</div>
        <div class="card p-4">Applied {{ $dashboard['applied'] }}</div>
        <div class="card p-4">Conflicts {{ $dashboard['conflicts'] }}</div>
    </div>
    <form method="post" action="{{ route('administrator.edge-sync.reconnect') }}">
        @csrf
        <button type="submit" class="btn btn-primary">Reconnect and sync</button>
    </form>
@endsection
