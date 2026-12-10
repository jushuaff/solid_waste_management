<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') | {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#16745e">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="LINIS">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <script src="{{ asset('assets/pwa.js') }}" defer></script>
    @if(in_array(auth()->user()->role_code,['superadmin','admin','coordinator','eco_aide','crew'],true))
    <meta name="linis-user" content="{{ auth()->id() }}">
    <meta name="linis-inspection-store" content="{{ route('linis.store','inspections') }}">
    <meta name="linis-sync-token" content="{{ route('linis.sync-token') }}">
    <script src="{{ asset('assets/offline-inspections.js') }}" defer></script>
    @endif
    <script src="{{ asset('assets/password-toggle.js') }}" defer></script>
    <script src="{{ asset('assets/incident-evidence.js') }}" defer></script>
</head>
<body>
<div class="app">
    <aside class="side" id="sidebar">
        <a class="brand" href="{{ route('dashboard') }}"><span class="mark">♻</span><div class="logo-line">LINIS<small>Barangay Solid Waste Collection &amp; Monitoring</small></div></a>
        <nav class="site-nav">
            <div class="navHead">GENERAL</div>
            <a class="navitem {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><span class="ico">▦</span> Dashboard</a>
            <a class="navitem {{ request()->routeIs('schedules.*') ? 'active' : '' }}" href="{{ route('schedules.index') }}"><span class="ico">▣</span> Collection Schedules</a>
            <a class="navitem {{ request()->routeIs('rules.*') ? 'active' : '' }}" href="{{ route('rules.index') }}"><span class="ico">☷</span> Rules &amp; Guidelines</a>
            @if(auth()->user()->role_code!=='eco_aide')
            <a class="navitem {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}"><span class="ico">◎</span> Reports &amp; Tracking</a>
            @endif
            <a class="navitem {{ request()->routeIs('notifications.*')?'active':'' }}" href="{{ route('notifications.index') }}">
                <span class="ico">◷</span> Notifications
                @if(($unreadNotificationCount??0)>0)
                <span class="notification-dot sidebar-unread-dot" title="Unread notifications" aria-label="Unread notifications"></span>
                @endif
            </a>
            @if(in_array(auth()->user()->role_code,['superadmin','admin','coordinator','eco_aide','crew'],true))
                <div class="navHead">LINIS · ECOLOGICAL MONITORING</div>
                @if(in_array(auth()->user()->role_code,['superadmin','admin','coordinator','eco_aide'],true))
                <a class="navitem {{ request()->routeIs('linis.dashboard')?'active':'' }}" href="{{ route('linis.dashboard') }}"><span class="ico">◉</span> Compliance Dashboard</a>
                @endif
                <a class="navitem {{ request()->is('linis/inspections*')?'active':'' }}" href="{{ route('linis.index','inspections') }}"><span class="ico">✓</span> Pickup Inspections</a>
                @if(auth()->user()->role_code!=='crew')
                <a class="navitem {{ request()->is('linis/weigh-ins*')?'active':'' }}" href="{{ route('linis.index','weigh-ins') }}"><span class="ico">▤</span> MRF Weigh-ins</a>
                @endif
                <a class="navitem {{ request()->is('linis/households*')?'active':'' }}" href="{{ route('linis.index','households') }}"><span class="ico">▦</span> Household Registry</a>
            @endif
            @if(auth()->user()->role_code === 'resident')
                <a class="navitem" href="{{ route('reports.create') }}"><span class="ico">＋</span> Report an Incident</a>
            @endif
            @if(in_array(auth()->user()->role_code,['superadmin','admin','coordinator','resident'],true))
            <a class="navitem {{ request()->routeIs('fees.index','fees.generate','fees.payments.*')?'active':'' }}" href="{{route('fees.index')}}">
                <span class="ico">₱</span> Garbage Fee Payments
            </a>
            @endif
            @if(in_array(auth()->user()->role_code,['superadmin','admin','coordinator','resident'],true))
            <a class="navitem {{ request()->routeIs('fees.history.*')?'active':'' }}" href="{{route('fees.history.index')}}">
                <span class="ico">▦</span> {{auth()->user()->role_code==='resident'?'My Payment Tracker':'Payment History'}}
            </a>
            @endif
            @if(in_array(auth()->user()->role_code,['superadmin','admin'],true))
            <a class="navitem {{ request()->routeIs('fees.submissions.*')?'active':'' }}" href="{{route('fees.submissions.index')}}">
                <span class="ico">▣</span> Verify Online Payments
            </a>
            @endif
            @if(in_array(auth()->user()->role_code,['superadmin','admin'],true))
            <a class="navitem {{ request()->routeIs('fees.accounts.*')?'active':'' }}" href="{{route('fees.accounts.index')}}">
                <span class="ico">▣</span> Receiving Accounts
            </a>
            @endif
            @if(auth()->user()->role_code==='superadmin')
            <a class="navitem {{ request()->routeIs('fees.settings.*')?'active':'' }}" href="{{route('fees.settings.index')}}">
                <span class="ico">⚙</span> City Garbage Fee Rates
            </a>
            @endif
            @if(auth()->user()->canManage())
                <div class="navHead">BARANGAY OPERATIONS</div>
                @foreach(['schedules'=>'Manage Schedules','exceptions'=>'Schedule Changes','rules'=>'Publish Local Rules','points'=>'Collection Points'] as $key=>$label)
                    <a class="navitem {{ request()->is('manage/'.$key.'*')?'active':'' }}" href="{{ route('management.index',$key) }}"><span class="ico">▤</span> {{ $label }}</a>
                @endforeach
                @if(auth()->user()->canAdmin())
                <div class="navHead">ADMINISTRATION</div>
                @foreach(['zones'=>'Collection Zones','categories'=>'Waste Categories','users'=>'User Accounts'] as $key=>$label)
                    <a class="navitem {{ request()->is('manage/'.$key.'*')?'active':'' }}" href="{{ route('management.index',$key) }}"><span class="ico">⚙</span> {{ $label }}</a>
                @endforeach
                @endif
            @endif
            <div class="nav-divider"></div>
            <a class="navitem" href="{{ route('profile.edit') }}"><span class="ico">◉</span> My Profile</a>
        </nav>
        <div class="sidefoot"><b>{{ auth()->user()->name }}</b><br>{{ ucwords(str_replace('_',' ',auth()->user()->role_code)) }}<br>
           <form method="POST" action="{{ route('logout') }}">@csrf <button class="btn small outline" style="margin-top:12px">Sign out</button></form>
        </div>
    </aside>
    <main class="main">
        <header class="topbar"><div style="display:flex;align-items:center;gap:11px">
            <button class="btn small mobilemenu" type="button" onclick="document.getElementById('sidebar').classList.toggle('open')" aria-label="Toggle navigation">☰</button>
            <div class="crumb">LINIS / <strong>@yield('title','Dashboard')</strong></div>
            </div><div class="topR">
                <a class="header-notification" href="{{route('notifications.index')}}"
                   title="{{($unreadNotificationCount??0)>0?'You have unread notifications':'Notifications'}}"
                   aria-label="Notifications{{($unreadNotificationCount??0)>0?' — unread updates':''}}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/>
                        <path d="M10 21h4"/>
                    </svg>
                    @if(($unreadNotificationCount??0)>0)
                    <span class="notification-dot" aria-hidden="true"></span>
                    @endif
                </a>
                <span class="tag">● {{ ucwords(str_replace('_',' ',auth()->user()->role_code)) }}</span><span class="avatar" title="{{ auth()->user()->name }}">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</span></div>
        </header>
        <div class="page">
            @if(session('status'))<div class="alert good" role="status">{{ session('status') }}</div>@endif
            @if(session('warning'))<div class="alert bad" role="alert">{{ session('warning') }}</div>@endif
            @if($errors->any())<div class="alert bad" role="alert"><strong>Please correct the following:</strong><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
            @yield('content')
            <p class="footnote">LINIS · Barangay Solid Waste Collection &amp; Monitoring</p>
        </div>
    </main>
</div>
<script>document.addEventListener('click',function(e){const aside=document.getElementById('sidebar');if(window.innerWidth<690&&aside.classList.contains('open')&&!aside.contains(e.target)&&!e.target.closest('.mobilemenu'))aside.classList.remove('open')});</script>
<script>
(function () {
    const menu = document.querySelector('#sidebar .site-nav');
    if (!menu) return;
    let idleTimer;
    menu.addEventListener('scroll', function () {
        menu.classList.add('is-scrolling');
        window.clearTimeout(idleTimer);
        idleTimer = window.setTimeout(function () {
            menu.classList.remove('is-scrolling');
        }, 900);
    }, { passive: true });
}());
</script>
@yield('scripts')
</body></html>
