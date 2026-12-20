@extends('platform.layouts.default')

@section('page-title', 'Tenant')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body">
            <h3>{{ $tenant->name }}</h3>
            <p>Status {{ $tenant->status }} · Outlets {{ $kpis['outlets'] }} · Sales {{ $kpis['sales'] }}</p>
            <p>Health tenants {{ $health->tenant_count }}</p>
            <form method="post" action="{{ route('platform.tenants.suspend', $tenant) }}">
                @csrf
                <button class="btn btn-danger" type="submit">Suspend</button>
            </form>
        </div>
    </div>
@endsection
