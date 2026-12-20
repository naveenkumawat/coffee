<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Menu board</title>
    <style>
        body { margin: 0; background: #111; color: #f8f5f0; font-family: ui-sans-serif, system-ui, sans-serif; }
        h1 { text-align: center; }
        .empty { text-align: center; padding: 4rem; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); gap: 1rem; padding: 1rem; }
        article { background: #1c1c1c; border-radius: 12px; padding: 1rem; }
    </style>
    <meta http-equiv="refresh" content="30">
</head>
<body>
<h1>Today’s menu</h1>
@if ($empty)
    <p class="empty" role="status">No published items. Check the catalog.</p>
@else
    <div class="grid">
        @foreach ($categories as $category)
            <article>
                <h2>{{ $category->name ?? 'Category' }}</h2>
                @forelse ($category->menuItems ?? [] as $item)
                    <p>{{ $item->name }}</p>
                @empty
                    <p>No items in this category.</p>
                @endforelse
            </article>
        @endforeach
    </div>
@endif
</body>
</html>
