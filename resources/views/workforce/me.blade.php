@extends('administrator.layouts.default')

@section('page-title', 'My work')

@section('content')
    @if (session('status'))
        <p class="alert alert-success" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="alert alert-danger" role="alert">{{ session('error') }}</p>
    @endif
    @if ($employee)
        <div class="card p-4 mb-4">Employee {{ $employee->employee_number }} · leave {{ $employee->leave_balance }}</div>
        <form method="post" action="{{ route('workforce.clock') }}" class="mb-4">
            @csrf
            @if ($open)
                <input type="hidden" name="action" value="out">
                <button class="btn btn-dark" type="submit">Clock out</button>
            @else
                <input type="hidden" name="action" value="in">
                <button class="btn btn-primary" type="submit">Clock in</button>
            @endif
        </form>
        <form method="post" action="{{ route('workforce.leave') }}" class="card p-4 mb-4">
            @csrf
            <label class="form-label" for="starts_on">Leave start</label>
            <input class="form-control mb-2" id="starts_on" name="starts_on" type="date" required>
            <label class="form-label" for="ends_on">Leave end</label>
            <input class="form-control mb-2" id="ends_on" name="ends_on" type="date" required>
            <label class="form-label" for="days">Days</label>
            <input class="form-control mb-2" id="days" name="days" type="number" step="0.5" min="0.5" required>
            <button class="btn btn-secondary" type="submit">Request leave</button>
        </form>
        @if ($payslips->isEmpty())
            <p role="status">No payslips yet.</p>
        @else
            <table class="table">
                <caption>My payslips</caption>
                @foreach ($payslips as $slip)
                    <tr><td>{{ $slip->status }}</td><td>{{ $slip->net }}</td></tr>
                @endforeach
            </table>
        @endif
    @else
        <p role="status">No employee profile. Ask a manager to enrol you.</p>
    @endif
@endsection
