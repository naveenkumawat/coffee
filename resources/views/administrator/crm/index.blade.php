@extends('administrator.layouts.default')

@section('page-title', 'Customer 360')

@section('content')
    <div class="d-flex gap-5 mb-5">
        <div class="card p-4">CLV {{ $analytics['clv'] }}</div>
        <div class="card p-4">Churn risk {{ $analytics['churn_risk'] }}</div>
        <div class="card p-4">NPS {{ $analytics['nps_average'] ?? '—' }}</div>
        <div class="card p-4">Dispatches {{ $analytics['dispatches'] }}</div>
    </div>
    <div class="card card-flush internal-card">
        <div class="card-body">
            <table class="table">
                <thead><tr><th>Customer</th><th>Segment</th><th>RFM</th></tr></thead>
                <tbody>
                    @forelse ($profiles as $profile)
                        <tr>
                            <td><a href="{{ route('administrator.crm.show', $profile->customer_id) }}">#{{ $profile->customer_id }}</a></td>
                            <td>{{ $profile->rfm_segment }}</td>
                            <td>{{ $profile->rfm_recency_days }} / {{ $profile->rfm_frequency }} / {{ $profile->rfm_monetary }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3">No CRM profiles yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $profiles->links() }}
        </div>
    </div>
@endsection
