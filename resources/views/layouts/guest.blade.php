<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>@yield('title','Sign in') | LINIS</title><link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#16745e">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="LINIS">
    <link rel="icon" type="image/svg+xml" href="/icons/logo.svg">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <script src="{{ asset('assets/pwa.js') }}" defer></script>
    <script src="{{ asset('assets/password-toggle.js') }}" defer></script></head>
<body data-clear-offline-pages="1"><div style="min-height:100vh;background:linear-gradient(135deg,#0b2526 0%,#176a57 100%);display:grid;place-items:center;padding:25px"><div style="width:100%;max-width:460px"><div style="text-align:center;color:white;margin-bottom:20px"><div style="color:#7fe0c0;display:flex;justify-content:center"><x-logo :size="54" /></div><h1 style="margin:8px 0">LINIS</h1><p style="opacity:.85">Barangay Solid Waste Collection &amp; Monitoring</p></div><div class="card" style="padding:30px">
@if(session('status'))<div class="alert good">{{session('status')}}</div>@endif
@if($errors->any())<div class="alert bad">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@yield('content')
</div><p style="text-align:center;color:#c5e8da;font-size:12px;margin-top:20px">Configurable scheduling, local rules and report tracking</p></div></div><script>window.LINIS_VALIDATION_ERRORS = @json($errors->messages());</script>
<script src="{{ asset('assets/form-validation.js') }}" defer></script>
</body></html>
