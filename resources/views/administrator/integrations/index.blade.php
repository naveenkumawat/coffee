@extends('administrator.layouts.default')

@section('page-title', 'Integrations')

@section('content')
    <div class="card card-flush internal-card mb-5">
        <div class="card-body">
            <h3>Connections</h3>
            <table class="table">
                <thead><tr><th>Provider</th><th>Kind</th><th>Health</th></tr></thead>
                <tbody>
                    @forelse ($connections as $connection)
                        <tr>
                            <td>{{ $connection->provider }}</td>
                            <td>{{ $connection->kind }}</td>
                            <td>{{ $connection->last_health ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3">No connections. Simulated adapters only.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="card card-flush internal-card">
        <div class="card-body">
            <h3>Trial balance</h3>
            <pre class="mb-0">{{ json_encode($trial, JSON_PRETTY_PRINT) }}</pre>
        </div>
    </div>
@endsection
