@extends('administrator.layouts.default')

@section('page-title', 'Audit trail')

@section('content')
    <div class="card card-flush internal-card">
        <div class="card-body">
            <table class="table">
                <thead><tr><th>When</th><th>Action</th><th>Subject</th></tr></thead>
                <tbody>
                    @foreach ($events as $event)
                        <tr>
                            <td>{{ $event->created_at }}</td>
                            <td>{{ $event->action }}</td>
                            <td>{{ $event->subject_type }} #{{ $event->subject_id }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $events->links() }}
        </div>
    </div>
@endsection
