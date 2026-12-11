{{--
    The layout of the HTTP error pages. It loads no build assets and no
    outside fonts, so it renders also when the frontend build is missing.
    The colors copy the tokens of resources/css/app.css. If you change a
    token there, change it here too.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('code') · @yield('title') · rustybar</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root {
            color-scheme: light dark;
            --background: #ffffff;
            --surface: #ffffff;
            --foreground: #0a0a0a;
            --muted: #f5f5f5;
            --muted-foreground: #737373;
            --border: #e5e5e5;
            --primary: #171717;
            --primary-foreground: #fafafa;
            --radius: 10px;
            --font-sans: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif;
            --font-mono: ui-monospace, 'SF Mono', 'JetBrains Mono', Menlo, Consolas, monospace;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --background: #0a0a0a;
                --surface: #0a0a0a;
                --foreground: #fafafa;
                --muted: #262626;
                --muted-foreground: #a1a1a1;
                --border: #262626;
                --primary: #fafafa;
                --primary-foreground: #171717;
            }
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            background: var(--background);
            color: var(--foreground);
            font-family: var(--font-sans);
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        main {
            width: 100%;
            max-width: 460px;
            padding: 32px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 28px;
            color: var(--foreground);
            font-size: 14px;
            font-weight: 600;
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 6px;
            background: var(--primary);
            color: var(--primary-foreground);
            font-family: var(--font-mono);
            font-size: 12px;
            font-weight: 700;
        }

        .code {
            margin: 0 0 4px;
            color: var(--muted-foreground);
            font-family: var(--font-mono);
            font-size: 13px;
        }

        h1 { margin: 0 0 8px; font-size: 22px; font-weight: 600; line-height: 1.3; }

        p { margin: 0 0 12px; color: var(--muted-foreground); font-size: 15px; }

        code {
            padding: 1px 5px;
            background: var(--muted);
            border-radius: 4px;
            color: var(--foreground);
            font-family: var(--font-mono);
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        .action {
            display: inline-block;
            margin-top: 12px;
            padding: 8px 14px;
            background: var(--primary);
            border-radius: 6px;
            color: var(--primary-foreground);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
        }

        .action:focus-visible { outline: 2px solid var(--muted-foreground); outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <div class="brand">
            <span class="brand-mark" aria-hidden="true">r</span>
            <span>rustybar</span>
        </div>
        <p class="code">Error @yield('code')</p>
        <h1>@yield('title')</h1>
        @yield('message')
    </main>
</body>
</html>
