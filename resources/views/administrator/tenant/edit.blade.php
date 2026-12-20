@extends('administrator.layouts.default')

@section('page-title', 'Tenant')

@section('content')
    <div class="card card-flush internal-card mb-8">
        <div class="card-body">
            <form method="post" action="{{ route('administrator.tenant.update') }}">
                @csrf
                @method('put')
                <label class="form-label">Name</label>
                <input name="name" class="form-control mb-4" value="{{ $tenant->name }}" required>
                <label class="form-label">Timezone</label>
                <input name="timezone" class="form-control mb-4" value="{{ $tenant->timezone }}" required>
                <label class="form-label">Currency</label>
                <input name="currency" class="form-control mb-4" value="{{ $tenant->currency }}" required>
                <x-internal.button type="submit">Save</x-internal.button>
            </form>
        </div>
    </div>
    <div class="card card-flush internal-card">
        <div class="card-header"><h3 class="card-title">Outlets</h3></div>
        <div class="card-body">
            <ul>
                @foreach ($outlets as $outlet)
                    <li>{{ $outlet->name }} ({{ $outlet->slug }})</li>
                @endforeach
            </ul>
            <form method="post" action="{{ route('administrator.outlets.store') }}">
                @csrf
                <input name="name" class="form-control mb-4" placeholder="Outlet name" required>
                <x-internal.button type="submit">Add outlet</x-internal.button>
            </form>
        </div>
    </div>
@endsection
