@extends('administrator.layouts.default')

@section('page-title', 'My work')

@section('content')
    @if ($employee)
        <div class="card p-4">Employee {{ $employee->employee_number }} leave {{ $employee->leave_balance }}</div>
        <table class="table">
            @foreach ($payslips as $slip)
                <tr><td>{{ $slip->status }}</td><td>{{ $slip->net }}</td></tr>
            @endforeach
        </table>
    @else
        <p>No employee profile.</p>
    @endif
@endsection
