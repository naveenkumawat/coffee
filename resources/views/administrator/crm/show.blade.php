@extends('administrator.layouts.default')

@section('page-title', 'Customer 360')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body">
            <h3>{{ $snapshot['name'] }}</h3>
            <p>{{ $snapshot['email'] }} · {{ $snapshot['phone'] }}</p>
            <p>Segment {{ $snapshot['rfm']['segment'] }} · Points {{ $snapshot['loyalty']['available_points'] }} · Tier {{ $snapshot['loyalty']['tier'] }}</p>
        </div>
    </div>
@endsection
