<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laravel Playground</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #0a0a0a;
            color: #e5e5e5;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        .container { text-align: center; }
        h1 { font-size: 3rem; font-weight: 300; margin-bottom: 0.5rem; }
        p { color: #888; font-size: 1.1rem; }
        code {
            background: #1a1a1a;
            border: 1px solid #333;
            border-radius: 4px;
            padding: 2px 6px;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Hello World</h1>
        <p>Laravel {{ app()->version() }} &mdash; PHP {{ PHP_VERSION }}</p>
    </div>
</body>
</html>
