@extends('platform.layouts.default')

@section('page-title', 'Tenants')

@section('content')
    <div class="mb-4">
        <a href="{{ route('platform.tenants.create') }}" class="btn btn-primary">Onboard tenant</a>
    </div>
    <div class="card card-flush internal-card">
        <div class="card-body">
            <table class="table">
                <thead><tr><th>Name</th><th>Slug</th><th>Outlets</th></tr></thead>
                <tbody>
                    @foreach ($tenants as $tenant)
                        <tr>
                            <td>{{ $tenant->name }}</td>
                            <td>{{ $tenant->slug }}</td>
                            <td>{{ $tenant->outlets_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $tenants->links() }}
        </div>
    </div>
@endsection
