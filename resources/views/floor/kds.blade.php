<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $station->label() }} KDS</title>
    <style>
        body { margin: 0; font-family: ui-sans-serif, system-ui, sans-serif; background: #111; color: #f5f5f5; }
        header { padding: 1rem 1.25rem; display: flex; justify-content: space-between; align-items: center; background: #1c1c1c; }
        h1 { margin: 0; font-size: 1.5rem; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 1rem; padding: 1rem; }
        .ticket { background: #222; border-radius: 16px; padding: 1rem; min-height: 180px; }
        .ticket.is-delayed { outline: 3px solid #f59e0b; }
        .ticket form { display: flex; gap: .5rem; flex-wrap: wrap; margin-top: 1rem; }
        button { min-height: 44px; padding: .6rem 1rem; border: 0; border-radius: 10px; font-size: 1rem; }
        .bump { background: #16a34a; color: #fff; }
        .recall { background: #2563eb; color: #fff; }
        .delay { background: #b45309; color: #fff; }
    </style>
</head>
<body>
<header>
    <h1>{{ $station->label() }} display</h1>
    <span>{{ now()->format('H:i') }}</span>
</header>
<div class="grid">
    @forelse ($tickets as $ticket)
        <article class="ticket @if($ticket->delayed_alert_at) is-delayed @endif">
            <strong>#{{ $ticket->order?->order_number }}</strong>
            <p>{{ $ticket->status?->label() }} · priority {{ $ticket->priority }}</p>
            <ul>
                @foreach ($ticket->items() as $item)
                    <li>{{ $item->quantity }} × {{ $item->product_name }}</li>
                @endforeach
            </ul>
            <form method="post">
                @csrf
                @if ($ticket->status?->value === 'preparing' || $ticket->status?->value === 'accepted')
                    <button class="bump" formmethod="post" formaction="{{ route('kds.bump', $ticket) }}">Bump</button>
                @endif
                @if ($ticket->status?->value === 'ready')
                    <button class="recall" formmethod="post" formaction="{{ route('kds.recall', $ticket) }}">Recall</button>
                @endif
                <button class="delay" formmethod="post" formaction="{{ route('kds.delay', $ticket) }}">Delay</button>
            </form>
        </article>
    @empty
        <p style="padding:1.5rem">No tickets.</p>
    @endforelse
</div>
</body>
</html>
