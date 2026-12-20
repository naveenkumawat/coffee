@extends('administrator.layouts.default')

@section('page-title', 'Workforce')

@section('content')
    <div class="d-flex gap-5 mb-5">
        <div class="card p-4">Headcount {{ $kpis['headcount'] }}</div>
        <div class="card p-4">Hours {{ $kpis['hours'] }}</div>
        <div class="card p-4">Labour {{ $kpis['labour_cost'] }}</div>
    </div>
    <p class="text-muted">Payroll rules are configurable. This is not a claim of statutory compliance. Salary is recorded, not paid through a bank.</p>
    @if ($payslips->isEmpty())
        <p role="status">No payslips yet.</p>
    @else
        <table class="table">
            <caption>Recent payslips</caption>
            <thead><tr><th>Status</th><th>Net</th></tr></thead>
            <tbody>
                @foreach ($payslips as $slip)
                    <tr><td>{{ $slip->status }}</td><td>{{ $slip->net }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection

