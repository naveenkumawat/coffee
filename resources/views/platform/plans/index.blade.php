@extends('platform.layouts.default')

@section('page-title', 'Plans')

@section('content')
    <form method="post" action="{{ route('platform.plans.assign') }}" class="card card-flush internal-card mb-5">
        @csrf
        <div class="card-body d-flex flex-wrap gap-3">
            <select name="tenant_id" class="form-select mw-250px" required>
                @foreach ($tenants as $tenant)
                    <option value="{{ $tenant->id }}">{{ $tenant->name }}</option>
                @endforeach
            </select>
            <select name="plan_id" class="form-select mw-250px" required>
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                @endforeach
            </select>
            <button class="btn btn-primary" type="submit">Assign (manual)</button>
        </div>
    </form>
@endsection
