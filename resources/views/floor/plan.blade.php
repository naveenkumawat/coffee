<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Floor plan</title>
    <style>
        body { margin: 0; font-family: ui-sans-serif, system-ui, sans-serif; background: #f4f4f5; }
        header { padding: 1rem 1.25rem; background: #18181b; color: #fff; }
        .wrap { display: grid; grid-template-columns: 2fr 1fr; gap: 1rem; padding: 1rem; }
        @media (max-width: 800px) { .wrap { grid-template-columns: 1fr; } }
        .card { background: #fff; border-radius: 16px; padding: 1rem; }
        .tables { display: flex; flex-wrap: wrap; gap: .75rem; }
        .table { min-width: 132px; min-height: 88px; border-radius: 12px; background: #e4e4e7; padding: .75rem; }
    </style>
</head>
<body>
<header><h1>Floor occupancy</h1></header>
<div class="wrap">
    <section class="card">
        <h2>Tables</h2>
        <div class="tables">
            @foreach ($tables as $row)
                <div class="table">
                    <strong>{{ $row['table']->displayLabel() }}</strong>
                    <div>{{ $row['display_state_label'] ?? $row['state'] }}</div>
                </div>
            @endforeach
        </div>
    </section>
    <aside>
        <section class="card" style="margin-bottom:1rem">
            <h2>Reservations</h2>
            @forelse ($reservations as $reservation)
                <p>{{ $reservation->guest_name }}</p>
            @empty
                <p>No bookings.</p>
            @endforelse
        </section>
        <section class="card">
            <h2>Waitlist</h2>
            @forelse ($waitlist as $entry)
                <p>{{ $entry->party_name }} ({{ $entry->covers }})</p>
            @empty
                <p>Empty.</p>
            @endforelse
        </section>
    </aside>
</div>
</body>
</html>
