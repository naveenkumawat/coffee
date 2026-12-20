@extends('platform.layouts.default')

@section('page-title', 'Platform')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body">
            <p>Tenants: {{ $tenantCount }}</p>
            <p>Open merchant tickets: {{ $openMerchantTickets }}</p>
        </div>
    </div>
@endsection
