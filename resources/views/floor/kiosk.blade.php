<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <title>Order here</title>
    <style>
        body { margin: 0; font-family: ui-sans-serif, system-ui, sans-serif; background: #fff7ed; color: #1c1917; }
        header { padding: 1.25rem; background: #9a3412; color: #fff; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 1rem; padding: 1rem; }
        .card { background: #fff; border-radius: 16px; padding: 1rem; min-height: 120px; box-shadow: 0 8px 24px rgb(0 0 0 / .08); }
        .price { font-size: 1.25rem; font-weight: 700; }
    </style>
</head>
<body>
<header>
    <h1>Self-order kiosk</h1>
    <p>Pay first. Your kitchen ticket prints after payment.</p>
</header>
<div class="grid">
    @foreach ($products as $product)
        @foreach ($product->variants as $variant)
            <article class="card">
                <strong>{{ $product->name }}</strong>
                <div>{{ $variant->name }}</div>
                <div class="price">{{ $variant->price }}</div>
            </article>
        @endforeach
    @endforeach
</div>
</body>
</html>
