<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Now serving</title>
    <style>
        body { margin: 0; background: #0b1220; color: #fff; font-family: ui-sans-serif, system-ui, sans-serif; }
        h1 { text-align: center; font-size: 2.5rem; margin: 1.5rem 0; }
        .board { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; padding: 1rem; }
        .col { background: #152238; border-radius: 20px; padding: 1rem; min-height: 50vh; }
        .token { font-size: 2.4rem; font-weight: 700; padding: .5rem; text-align: center; }
        .ready { color: #4ade80; }
    </style>
    <meta http-equiv="refresh" content="8">
</head>
<body>
<h1>Order tokens</h1>
<div class="board">
    <section class="col">
        <h2>Preparing</h2>
        @foreach ($tokens as $row)
            @if ($row['status'] !== 'ready_for_pickup')
                <div class="token">{{ $row['token'] }}</div>
            @endif
        @endforeach
    </section>
    <section class="col">
        <h2>Ready</h2>
        @foreach ($tokens as $row)
            @if ($row['status'] === 'ready_for_pickup')
                <div class="token ready">{{ $row['token'] }}</div>
            @endif
        @endforeach
    </section>
</div>
</body>
</html>
