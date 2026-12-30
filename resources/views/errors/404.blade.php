<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>404 · Page Not Found · SdachKoFX</title>
  <script>
    (function(){var t=localStorage.getItem('kofx-theme')||localStorage.getItem('fx-theme');if(t==='light')document.documentElement.classList.add('light');})();
  </script>
  <style>
    :root{--base:#0A0D14;--surface:#111621;--line:#242C3D;--text:#FFFFFF;--muted:#8B94A7;--brand:#5E9FE8;}
    html.light{--base:#F7F8FA;--surface:#FFFFFF;--line:#E4E7EE;--text:#141821;--muted:#6B7385;--brand:#2783DE;}
    *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:var(--base);color:var(--text);font-family:Inter,system-ui,sans-serif}
    .box{max-width:440px;width:100%;text-align:center;background:var(--surface);border:1px solid var(--line);border-radius:20px;padding:36px 28px}
    .badge{display:inline-flex;align-items:center;gap:8px;padding:6px 12px;border-radius:999px;background:rgba(94,159,232,.14);color:var(--brand);font-size:12px;font-weight:700;margin-bottom:16px}
    h1{margin:0 0 8px;font-size:48px;line-height:1;letter-spacing:-0.03em}
    h2{margin:0 0 10px;font-size:18px;font-weight:600}
    p{margin:0 0 24px;color:var(--muted);font-size:14px;line-height:1.6}
    .actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
    a{display:inline-flex;align-items:center;justify-content:center;padding:10px 18px;border-radius:10px;text-decoration:none;font-size:13px;font-weight:600}
    .primary{background:var(--brand);color:#fff}.ghost{border:1px solid var(--line);color:var(--text)}
  </style>
</head>
<body>
  <div class="box">
    <span class="badge">SK · SdachKoFX</span>
    <h1>404</h1>
    <h2>Page not found</h2>
    <p>The page you are looking for does not exist or may have been moved.</p>
    <div class="actions">
      <a class="primary" href="{{ auth()->check() ? route('dashboard') : route('home') }}">{{ auth()->check() ? 'Back to Dashboard' : 'Back to Home' }}</a>
      <a class="ghost" href="javascript:history.back()">Go Back</a>
    </div>
  </div>
</body>
</html>
