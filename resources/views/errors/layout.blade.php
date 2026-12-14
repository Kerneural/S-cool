<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') &mdash; {{ config('app.name', 'S-cool') }}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            background-color: #F8FAFC;
            color: #0F172A;
            font-family: "Be Vietnam Pro", ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: #0F172A;
            font-weight: 700;
            font-size: 18px;
            letter-spacing: -0.02em;
            margin-bottom: 24px;
        }
        .card {
            width: 100%;
            max-width: 460px;
            background-color: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 20px;
            padding: 36px 28px;
            text-align: center;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 8px 24px rgba(15, 23, 42, 0.04);
        }
        .icon-wrap {
            width: 60px;
            height: 60px;
            margin: 0 auto 20px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .icon-brand { background-color: #F0FDFA; color: #0F766E; border: 1px solid #CCFBF1; }
        .icon-amber { background-color: #FFFBEB; color: #B45309; border: 1px solid #FDE68A; }
        .icon-rose  { background-color: #FFF1F2; color: #BE123C; border: 1px solid #FECDD3; }
        h1 {
            margin: 0 0 10px;
            font-size: 20px;
            line-height: 1.35;
            font-weight: 700;
            color: #0F172A;
            letter-spacing: -0.015em;
        }
        p {
            margin: 0 auto 28px;
            max-width: 360px;
            font-size: 14px;
            line-height: 1.65;
            color: #475569;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 18px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            font-family: inherit;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }
        .btn:focus-visible {
            outline: 2px solid #0F766E;
            outline-offset: 2px;
        }
        .btn-primary {
            background-color: #0F766E;
            color: #FFFFFF;
            border: 1px solid #0F766E;
        }
        .btn-primary:hover {
            background-color: #115E59;
            border-color: #115E59;
        }
        .btn-secondary {
            background-color: #FFFFFF;
            color: #0F172A;
            border: 1px solid #CBD5E1;
        }
        .btn-secondary:hover {
            background-color: #F1F5F9;
        }
    </style>
</head>
<body>
    <a href="{{ url('/') }}" class="brand" aria-label="{{ config('app.name', 'S-cool') }}">
        <svg width="34" height="34" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <rect width="48" height="48" rx="12" fill="#0F766E"/>
            <path d="M33 19C33 14.5817 29.4183 11 25 11H19C14.5817 11 11 14.5817 11 19C11 23.4183 14.5817 27 19 27H22" fill="none" stroke="#F0FDFA" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M15 29C15 33.4183 18.5817 37 23 37H29C33.4183 37 37 33.4183 37 29C37 24.5817 33.4183 21 29 21H26" fill="none" stroke="#5EEAD4" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="24" cy="24" r="1.8" fill="#F0FDFA"/>
        </svg>
        <span>{{ config('app.name', 'S-cool') }}</span>
    </a>

    <main class="card" role="main">
        <div class="icon-wrap @yield('icon_class', 'icon-brand')" aria-hidden="true">
            @yield('icon')
        </div>

        <h1>@yield('heading')</h1>
        <p>@yield('message')</p>

        <div class="actions">
            @yield('actions')
        </div>
    </main>
</body>
</html>
