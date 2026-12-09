<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API Docs — Karta &amp; Co. Barbershop Queue &amp; Booking System</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #faf7f2;
        }
        .docs-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 20px;
            background: #1b3b2b;
            color: #faf7f2;
            font-size: 14px;
        }
        .docs-topbar a {
            color: #f3e8d2;
            text-decoration: none;
            font-weight: 600;
        }
        .docs-topbar a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <header class="docs-topbar">
        <span>Karta &amp; Co. Barbershop &middot; OpenAPI 3.1 Interactive Reference</span>
        <nav>
            <a href="{{ route('docs.openapi') }}">openapi.json</a>
            &nbsp;&middot;&nbsp;
            <a href="{{ route('booking.index') }}">&larr; Back to Live Demo</a>
        </nav>
    </header>

    <script
        id="api-reference"
        data-url="{{ $specUrl }}"
    ></script>
    <script src="https://cdn.jsdelivr.net/npm/@scalar/api-reference"></script>
</body>
</html>
