@extends('administrator.layouts.default')

@section('page-title', 'Outlet devices')

@section('content')
    @if ($issuedToken)
        <div class="alert alert-info">Device token (shown once): {{ $issuedToken }}</div>
    @endif
    <form method="post" action="{{ route('administrator.devices.store') }}" class="d-flex gap-3 mb-5">
        @csrf
        <input class="form-control mw-250px" name="name" required placeholder="Counter iPad">
        <select class="form-select mw-150px" name="kind">
            <option value="pos">POS</option>
            <option value="kds">KDS</option>
            <option value="kiosk">Kiosk</option>
            <option value="token">Token</option>
            <option value="printer">Printer</option>
        </select>
        <button class="btn btn-primary" type="submit">Register</button>
    </form>
    <div class="card card-flush internal-card">
        <div class="card-body">
            <table class="table">
                <thead><tr><th>Name</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($devices as $device)
                        <tr>
                            <td>{{ $device->name }}</td>
                            <td>{{ $device->status }}</td>
                            <td>
                                @if ($device->status === 'active')
                                    <form method="post" action="{{ route('administrator.devices.revoke', $device) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-danger" type="submit">Revoke</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $devices->links() }}
        </div>
    </div>
@endsection
