<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kiến thức · ERP.Core</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; background: #f6f8f7; color: #20352e; }
        header { display: flex; justify-content: space-between; padding: 16px 24px; background: #fff; border-bottom: 1px solid #ddd; }
        main { max-width: 1000px; margin: 24px auto; padding: 0 16px; }
        .grid { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
        .card { background: #fff; border: 1px solid #dde3e0; border-radius: 12px; padding: 20px; }
        .side { flex: 1 1 260px; } .content { flex: 3 1 420px; }
        label { display: block; margin: 12px 0 4px; font-weight: 600; }
        input, select, textarea { width: 100%; padding: 10px; border: 1px solid #bbc8c2; border-radius: 8px; font: inherit; }
        button, .btn { display: inline-block; margin-top: 12px; padding: 10px 18px; border: 0; border-radius: 8px; background: #19664c; color: #fff; text-decoration: none; cursor: pointer; }
        a { color: #19664c; }
        .error { color: #b00020; } .notice { background: #e6f4ea; padding: 12px; border-radius: 8px; }
        .tag { background: #fff3cd; padding: 2px 8px; border-radius: 6px; font-size: 13px; }
        .text { white-space: pre-wrap; overflow-wrap: anywhere; }
    </style>
</head>
<body>
<header>
    <strong><a href="{{ route('modules.knowledge.index') }}">ERP.CORE · Kiến thức</a></strong>
    <form method="post" action="{{ route('logout') }}">
        @csrf
        <span>{{ auth()->user()->email }}</span>
        <button style="margin:0 0 0 12px">Đăng xuất</button>
    </form>
</header>
<main>
    @if (session('status'))
        <p class="notice">{{ session('status') }}</p>
    @endif
    @yield('content')
</main>
</body>
</html>
