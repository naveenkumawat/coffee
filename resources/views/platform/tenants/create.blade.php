@extends('platform.layouts.default')

@section('page-title', 'Onboard tenant')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body">
            <form method="post" action="{{ route('platform.tenants.store') }}">
                @csrf
                <input name="name" class="form-control mb-4" placeholder="Restaurant name" required>
                <input name="owner_name" class="form-control mb-4" placeholder="Owner name" required>
                <input name="owner_email" type="email" class="form-control mb-4" placeholder="Owner email" required>
                <input name="owner_password" type="password" class="form-control mb-4" placeholder="Owner password" required>
                <button class="btn btn-primary" type="submit">Create</button>
            </form>
        </div>
    </div>
@endsection
