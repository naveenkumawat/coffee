@extends('administrator.layouts.default')

@section('page-title', 'Head office')

@section('content')
    <div class="d-flex gap-5 mb-5">
        <div class="card p-4">Outlets {{ $kpis['outlets'] }}</div>
        <div class="card p-4">Orders {{ $kpis['orders'] }}</div>
        <div class="card p-4">Sales {{ $kpis['sales'] }}</div>
    </div>
    <div class="card card-flush internal-card">
        <div class="card-body">
            <table class="table">
                <thead><tr><th>Outlet</th><th>Orders</th><th>Sales</th></tr></thead>
                <tbody>
                    @foreach ($kpis['by_outlet'] as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['orders'] }}</td>
                            <td>{{ $row['sales'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
