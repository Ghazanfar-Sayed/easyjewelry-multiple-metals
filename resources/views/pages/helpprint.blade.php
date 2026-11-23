{{-- FTA plan F23: the whole user manual, or the auditor guide, on one printable page (Pages\HelpController). --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $title }} | {{ \App\Support\SoftwareIdentity::productVersion() }}</title>
  <style>
    :root { --ink: #1f2933; --muted: #616e7c; --line: #d9dee3; --head: #f3f5f7; --bg: #ffffff; }
    @media (prefers-color-scheme: dark) { :root { --ink: #e4e7eb; --muted: #9aa5b1; --line: #3e4c59; --head: #1f2933; --bg: #12181f; } }
    body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: var(--ink); background: var(--bg); line-height: 1.5; margin: 0 auto; max-width: 52rem; padding: 2rem 1rem; }
    header { border-bottom: 2px solid var(--line); margin-bottom: 1.5rem; padding-bottom: .5rem; }
    header p { color: var(--muted); margin: .25rem 0 0; }
    h1 { font-size: 1.7rem; margin: 2rem 0 .75rem; }
    h2 { font-size: 1.3rem; margin: 1.5rem 0 .5rem; }
    h3 { font-size: 1.1rem; margin: 1.2rem 0 .4rem; }
    table { border-collapse: collapse; width: 100%; margin: .5rem 0 1rem; font-size: .92rem; }
    th, td { border: 1px solid var(--line); padding: .3rem .5rem; text-align: left; vertical-align: top; }
    th { background: var(--head); }
    code { background: var(--head); padding: 0 .25rem; border-radius: 3px; }
    .manual-chapter + .manual-chapter { break-before: page; }
    .print { float: right; }
    @media print { .print { display: none; } body { max-width: none; padding: 0; } :root { --ink: #000; --bg: #fff; --head: #f0f0f0; --line: #999; } }
  </style>
</head>
<body>
  <header>
    <button class="print" onclick="window.print()">Print / save as PDF</button>
    <strong>{{ $title }}</strong>
    <p>{{ \App\Support\SoftwareIdentity::productVersion() }} · {{ cfg('company_name') }} · {{ date('d/m/Y') }}</p>
  </header>
  {!! $html !!}
</body>
</html>
