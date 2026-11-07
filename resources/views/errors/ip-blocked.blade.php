{{-- IP Blocking (App\Http\Middleware\EnsureIpAllowed): shown before the session starts, so no app layout, no assets. --}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Access not allowed</title>
<style>
  :root { color-scheme: light dark; }
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f4f5f7; color: #1d1f23; }
  main { max-width: 440px; margin: 16px; padding: 32px 28px; background: #fff; border: 1px solid #e2e3e6; border-radius: 12px; text-align: center; }
  h1 { font-size: 1.35rem; margin: 0 0 10px; }
  p { margin: 0 0 12px; color: #4b5059; }
  code { display: inline-block; padding: 3px 10px; border-radius: 6px; background: #f0f1f3; font-size: 1rem; color: #1d1f23; }
  @media (prefers-color-scheme: dark) {
    body { background: #15171a; color: #e8e9ea; }
    main { background: #1e2125; border-color: #30343a; }
    p { color: #a0a6af; }
    code { background: #2a2e33; color: #e8e9ea; }
  }
</style>
</head>
<body>
<main>
  <h1>Access from your network is not allowed</h1>
  <p>This site cannot be opened from your current internet connection or location.</p>
  <p>If you need access, send this address to the administrator:</p>
  <p><code>{{ $ip }}</code></p>
</main>
</body>
</html>
