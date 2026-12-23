<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — RDU Dashboard</title>
    @include('partials.fonts')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Sidebar state — set before render to avoid FOUC --}}
    <script>
        (function () {
            var stored = localStorage.getItem('rduSidebar');
            var isDesktop = window.innerWidth >= 992;
            var state = stored || (isDesktop ? 'open' : 'closed');
            document.documentElement.setAttribute('data-sidebar', state);
            // Meeting mode (PCT): menu hidden, text larger. Remembered per browser, applied before paint.
            if (localStorage.getItem('rduMeeting') === '1') document.documentElement.classList.add('meeting-mode');
        })();
    </script>
</head>
<body class="rdu-bg text-slate-900 font-sans antialiased overflow-x-hidden">

@php
    $userName   = auth()->user()?->name ?? 'Guest';
    $userInitial = strtoupper(mb_substr($userName, 0, 1));
    $userEmail   = auth()->user()?->email ?? '';
    // What the person can do here, not a job title: an admin, someone an admin allowed to edit drug code sets, or anyone else.
    $userRole    = Gate::allows('manage-settings') ? 'ผู้ดูแลระบบ'
        : (\App\Services\DrugCodeSetService::userCanEdit(auth()->user()) ? 'ผู้ตั้งค่ารหัสยา' : 'ผู้ใช้งาน');
@endphp

{{-- ============ SIDEBAR OVERLAY (shown when open on mobile) ============ --}}
<div id="sidebarOverlay" onclick="rduToggleSidebar()" aria-hidden="true"></div>

{{-- ================== SIDEBAR ================== --}}
<aside id="rduSidebar" aria-label="เมนูหลัก">

        {{-- Brand Header --}}
        <div class="px-4 py-4 border-b border-slate-200 flex-shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-14 h-14 rounded-full flex items-center justify-center flex-shrink-0 ring-1 ring-slate-200 bg-white p-0.5">
                    <x-facility-logo :facility="$facility" class="w-full h-full object-contain rounded-full" />
                </div>
                <div class="min-w-0">
                    <div class="text-sm font-bold text-slate-800 leading-snug">
                        RDU Dashboard
                        <span class="text-[.65rem] font-medium text-slate-400 ml-1">V.1.0</span>
                    </div>
                    @if($facility['configured'])
                        <div class="text-slate-500 text-xs leading-tight mt-0.5">{{ $facility['shortTitle'] }}</div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Navigation --}}
        <nav class="flex-1 px-3 py-3 overflow-y-auto sidebar-scroll text-sm" aria-label="เมนูหลัก">

            {{-- Section: Main --}}
            <div class="text-slate-500 text-[.7rem] font-semibold tracking-wide px-3 pt-1 pb-1.5">
                เมนูหลัก
            </div>

            <a href="{{ route('dashboard') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('dashboard') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]">dashboard</span>
                <span>ภาพรวม {{ $activeKpiCount }} ตัวชี้วัด</span>
            </a>

            <a href="{{ route('dashboard.counting-methods') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('dashboard.counting-methods') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('dashboard.counting-methods') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]" aria-hidden="true">menu_book</span>
                <span>วิธีนับทุกตัวชี้วัด</span>
            </a>

            <a href="{{ route('cases.index') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('cases.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('cases.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]" aria-hidden="true">fact_check</span>
                <span>เคสที่ต้องทบทวน</span>
            </a>

            <a href="{{ route('plans.index') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('plans.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('plans.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]" aria-hidden="true">checklist</span>
                <span>แผนแก้ไขและติดตาม</span>
            </a>

            <a href="{{ route('drug-code-sets.index') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('drug-code-sets.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('drug-code-sets.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]" aria-hidden="true">medication</span>
                <span>ตั้งค่ารหัสยา</span>
                @if(($unconfiguredKpiCount ?? 0) > 0)
                    <span class="ml-auto text-[.65rem] font-bold px-1.5 py-0.5 rounded-full bg-slate-200 text-slate-700"
                          title="ตัวชี้วัดที่ยังไม่ตั้งค่า {{ $unconfiguredKpiCount }} ตัว">{{ $unconfiguredKpiCount }}</span>
                @endif
            </a>

            {{-- KPI Groups --}}
            @if(isset($kpiByCategory))
                @foreach($categories as $catKey => $catLabel)
                    @if($kpiByCategory->has($catKey))
                        <div class="pt-4 pb-0.5">
                            <div class="text-slate-500 text-[.7rem] font-semibold tracking-wide px-3 mb-1">
                                {{ $catLabel }}
                            </div>
                            <div class="divide-y divide-slate-100 mx-1">
                            @foreach($kpiByCategory[$catKey] as $item)
                                @php
                                    $isActive = request()->routeIs('dashboard.kpi')
                                        && request()->route('code') === $item['indicator']->code;
                                    [$statusDot, $statusText] = match($item['status']) {
                                        'pass'    => ['bg-emerald-500', 'ผ่านเกณฑ์'],
                                        'warning' => ['bg-amber-500', 'ใกล้เป้าหมาย'],
                                        'fail'    => ['bg-red-500', 'ไม่ผ่านเกณฑ์'],
                                        'not_configured' => ['bg-slate-300 ring-1 ring-slate-400', 'ยังไม่ตั้งค่า'],
                                        default   => ['bg-slate-300', 'ไม่มีข้อมูล'],
                                    };
                                @endphp
                                <a href="{{ \App\Support\KpiLink::to($item['indicator']->code) }}"
                                   title="{{ $item['indicator']->code }} — {{ $item['indicator']->name }}"
                                   class="flex items-start gap-2.5 px-3 py-2 transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-500
                                          {{ $isActive ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
                                   aria-current="{{ $isActive ? 'page' : 'false' }}">

                                    <span class="w-2 h-2 mt-1.5 rounded-full flex-shrink-0 {{ $statusDot }}" role="img" aria-label="{{ $statusText }}"></span>

                                    <span class="font-mono text-xs font-semibold flex-shrink-0 leading-snug">{{ $item['indicator']->code }}</span>
                                    {{-- Short label, up to two lines; the full name is in the link's title. --}}
                                    <span class="text-xs leading-snug line-clamp-2 min-w-0">{{ $item['indicator']->shortName() }}</span>
                                    @if(($item['source'] ?? 'hosxp') === 'hdc')
                                        <span class="ml-auto flex-shrink-0 text-[.6rem] font-bold px-1 rounded bg-hdc/10 text-hdc-ink" title="แสดงผลจาก HDC (ยังไม่มี query HOSxP)">HDC</span>
                                    @endif
                                </a>
                            @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif

            {{-- Divider --}}
            @can('manage-settings')
            <div class="border-t border-slate-200 my-3 mx-1"></div>

            {{-- Section: Settings --}}
            <div class="text-slate-500 text-[.7rem] font-semibold tracking-wide px-3 pb-1.5">
                ตั้งค่าระบบ
            </div>

            <a href="{{ route('admin.database.show') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('admin.database.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('admin.database.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]">storage</span>
                <span>ตั้งค่าฐานข้อมูล HOSxP</span>
            </a>

            <a href="{{ route('admin.drug-code-editors.index') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('admin.drug-code-editors.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('admin.drug-code-editors.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]">manage_accounts</span>
                <span>ผู้ตั้งค่ารหัสยา</span>
            </a>

            <a href="{{ route('admin.case-reviewers.index') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('admin.case-reviewers.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('admin.case-reviewers.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]" aria-hidden="true">rule</span>
                <span>ผู้ทบทวนเคส</span>
            </a>

            <a href="{{ route('admin.facility.show') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('admin.facility.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('admin.facility.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]">apartment</span>
                <span>ข้อมูลสถานบริการ</span>
            </a>

            <a href="{{ route('admin.provider-id.show') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('admin.provider-id.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('admin.provider-id.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]">badge</span>
                <span>Provider ID</span>
            </a>

            <a href="{{ route('admin.moph-alert.show') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('admin.moph-alert.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('admin.moph-alert.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]" aria-hidden="true">notifications_active</span>
                <span>MOPH ALERT</span>
            </a>

            <a href="{{ route('admin.history.index') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('admin.history.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('admin.history.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]" aria-hidden="true">history</span>
                <span>ประวัติการแก้ไข</span>
            </a>

            @php
                $versionAttention = (app(\App\Services\HosxpAccessStatus::class)->currentProblems() !== [] ? 1 : 0)
                    + (app(\App\Services\UpdateCheckService::class)->available() ? 1 : 0);
            @endphp
            <a href="{{ route('admin.version.show') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('admin.version.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('admin.version.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]" aria-hidden="true">system_update_alt</span>
                <span>รุ่นของระบบ</span>
                @if($versionAttention > 0)
                    <span data-version-badge class="ml-auto min-w-[1.25rem] rounded-full bg-amber-500 px-1.5 text-center text-xs font-semibold leading-5 text-white" aria-label="มี {{ $versionAttention }} เรื่องที่ต้องดู">{{ $versionAttention }}</span>
                @endif
            </a>

            @can('view-installations')
            <a href="{{ route('admin.installations.index') }}"
               class="flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
                      {{ request()->routeIs('admin.installations.*') ? 'bg-indigo-50 text-indigo-700 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
               aria-current="{{ request()->routeIs('admin.installations.*') ? 'page' : 'false' }}">
                <span class="msi text-[1.1rem]">lan</span>
                <span>ทะเบียนการติดตั้ง</span>
            </a>
            @endcan
            @endcan
        </nav>

        {{-- User Section --}}
        <div class="px-3 py-3 border-t border-slate-200 flex-shrink-0">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                        class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm text-slate-600 hover:bg-red-50 hover:text-red-600 transition-colors duration-150 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500">
                    <span class="msi text-[1.1rem]">logout</span>
                    ออกจากระบบ
                </button>
            </form>
        </div>
    </aside>

    {{-- ============ MAIN AREA ============ --}}
    <div id="rduMain">

        {{-- Topbar --}}
        <header class="bg-white border-b border-slate-200 px-4 lg:px-6 py-3 flex items-center gap-3 flex-shrink-0 sticky top-0 z-20">
            {{-- Sidebar Toggle (all breakpoints) --}}
            <button type="button"
                    class="w-9 h-9 rounded-lg text-slate-500 hover:bg-blue-50 hover:text-blue-600 flex items-center justify-center cursor-pointer transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                    onclick="rduToggleSidebar()"
                    aria-label="เปิด/ปิดเมนู"
                    aria-controls="rduSidebar">
                <span class="msi sidebar-toggle-icon">menu_open</span>
            </button>

            {{-- Meeting mode: for projecting the page at the PCT meeting. Esc leaves it. --}}
            <button type="button" data-meeting-toggle aria-pressed="false"
                    class="order-last md:order-none inline-flex items-center gap-1.5 rounded-lg border border-violet-200 bg-white px-3 py-1.5 text-sm font-semibold text-violet-800 hover:bg-violet-50 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-500">
                <span class="msi" aria-hidden="true">present_to_all</span>
                <span data-meeting-label class="hidden sm:inline">โหมดประชุม</span>
            </button>

            {{-- Breadcrumb --}}
            <nav class="hidden sm:flex items-center gap-1.5 text-sm text-slate-500 min-w-0 flex-1" aria-label="breadcrumb">
                <a href="{{ route('dashboard') }}" class="hover:text-blue-600 flex items-center gap-1 transition-colors flex-shrink-0">
                    <span class="msi text-[1rem]">home</span>
                    <span>หน้าหลัก</span>
                </a>
                <span class="msi text-slate-300 text-[.9rem] flex-shrink-0">chevron_right</span>
                <span class="text-slate-800 font-semibold truncate min-w-0" title="@yield('title', 'Dashboard')">@yield('title', 'Dashboard')</span>
            </nav>

            {{-- Right side --}}
            <div class="ml-auto flex items-center gap-1.5">
                <div class="hidden md:block text-right leading-tight pr-2">
                    <div id="tbDate" class="text-xs font-semibold text-blue-600">—</div>
                    <div id="tbTime" class="text-[.68rem] text-slate-500 tabular-nums">—</div>
                </div>
                <div class="hidden sm:flex items-center gap-2 px-2 py-1 rounded-lg border border-transparent">
                    <div class="w-8 h-8 rounded-full bg-gradient-to-br from-blue-500 to-emerald-500 flex items-center justify-center text-white text-xs font-bold flex-shrink-0 select-none">
                        {{ $userInitial }}
                    </div>
                    <div class="hidden md:block leading-tight">
                        <div class="text-xs font-semibold text-slate-800">{{ $userName }}</div>
                        <div class="text-[.68rem] text-slate-500 flex items-center gap-1" data-user-role="{{ $userRole }}">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span>
                            {{ $userRole }}
                        </div>
                    </div>
                </div>
            </div>
        </header>

        {{-- HOSxP not configured: say so instead of letting every KPI silently read as "no data" --}}
        @unless(request()->routeIs('admin.database.*') || app(\App\Services\DatabaseConfigService::class)->hasConfig())
            <div class="mx-4 lg:mx-6 mt-3 p-3 bg-amber-50 border border-amber-200 text-amber-900 rounded-lg text-sm flex items-center gap-2" role="alert">
                <span class="msi text-amber-600" aria-hidden="true">link_off</span>
                <span>ยังไม่ได้เชื่อมต่อฐานข้อมูล HOSxP — ตัวชี้วัดทั้งหมดจะแสดงเป็น "ไม่มีข้อมูล" จนกว่าจะตั้งค่าการเชื่อมต่อ
                    @can('manage-settings')
                        <a href="{{ route('admin.database.show') }}" class="font-semibold underline">ตั้งค่าตอนนี้</a>
                    @else
                        (กรุณาแจ้งผู้ดูแลระบบ)
                    @endcan
                </span>
            </div>
        @endunless

        {{-- Flash Messages --}}
        @if(session('success'))
            <div class="mx-4 lg:mx-6 mt-3 p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-lg text-sm flex items-center gap-2" role="alert">
                <span class="msi text-emerald-500">check_circle</span>
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="mx-4 lg:mx-6 mt-3 p-3 bg-red-50 border border-red-200 text-red-800 rounded-lg text-sm flex items-center gap-2" role="alert">
                <span class="msi text-red-500">error</span>
                {{ session('error') }}
            </div>
        @endif
        @if(session('info'))
            <div class="mx-4 lg:mx-6 mt-3 p-3 bg-blue-50 border border-blue-200 text-blue-800 rounded-lg text-sm flex items-center gap-2" role="alert">
                <span class="msi text-blue-500">info</span>
                {{ session('info') }}
            </div>
        @endif
        @if($errors->any())
            <div class="mx-4 lg:mx-6 mt-3 p-3 bg-red-50 border border-red-200 text-red-800 rounded-lg text-sm flex items-start gap-2" role="alert">
                <span class="msi text-red-500">error</span>
                <div>
                    @foreach($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Page Content --}}
        <main class="flex-1 px-4 lg:px-6 py-5">
            @if(! $facility['configured'] && ! request()->routeIs('admin.facility.*'))
                @can('manage-settings')
                    <div data-facility-warning class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 flex flex-wrap items-center gap-2" role="status">
                        <span class="msi text-[1.1rem]" aria-hidden="true">info</span>
                        ยังไม่ได้ตั้งค่าข้อมูลสถานบริการ (ชื่อ จังหวัด รหัสหน่วยบริการ โลโก้)
                        <a href="{{ route('admin.facility.show') }}" class="font-semibold underline underline-offset-2 cursor-pointer">ไปตั้งค่า</a>
                    </div>
                @endcan
            @endif
            @include('partials.setup-banner')
            @include('partials.update-notice')
            @include('partials.access-notice')
            @yield('content')
        </main>
    </div>

<script>
/* Sidebar toggle — works on all breakpoints, persists to localStorage */
function rduToggleSidebar() {
    var html = document.documentElement;
    var next = html.getAttribute('data-sidebar') === 'open' ? 'closed' : 'open';
    html.setAttribute('data-sidebar', next);
    localStorage.setItem('rduSidebar', next);
}
function rduCloseSidebar() {
    document.documentElement.setAttribute('data-sidebar', 'closed');
    localStorage.setItem('rduSidebar', 'closed');
}
/* Meeting mode: the class on <html> is set in <head>; this keeps the button, the storage and Esc in step with it. */
function rduSetMeeting(on) {
    var html = document.documentElement;
    html.classList.toggle('meeting-mode', on);
    try { localStorage.setItem('rduMeeting', on ? '1' : '0'); } catch (e) {}
    document.querySelectorAll('[data-meeting-toggle]').forEach(function (b) {
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        var label = b.querySelector('[data-meeting-label]');
        if (label) label.textContent = on ? 'ออกจากโหมดประชุม (Esc)' : 'โหมดประชุม';
    });
}
document.addEventListener('DOMContentLoaded', function () {
    rduSetMeeting(document.documentElement.classList.contains('meeting-mode'));
    document.querySelectorAll('[data-meeting-toggle]').forEach(function (b) {
        b.addEventListener('click', function () { rduSetMeeting(!document.documentElement.classList.contains('meeting-mode')); });
    });
});
/* Escape: leaves meeting mode first; otherwise closes the mobile menu */
document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (document.documentElement.classList.contains('meeting-mode')) { rduSetMeeting(false); return; }
    if (window.innerWidth < 992) rduCloseSidebar();
});
/* Auto-close on mobile when clicking a sidebar link */
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('#rduSidebar a').forEach(function (a) {
        a.addEventListener('click', function () {
            if (window.innerWidth < 992) rduCloseSidebar();
        });
    });
});

/* Live clock (Thai พ.ศ.) */
(function () {
    const dateEl = document.getElementById('tbDate'), timeEl = document.getElementById('tbTime');
    const days = ['อาทิตย์','จันทร์','อังคาร','พุธ','พฤหัสบดี','ศุกร์','เสาร์'];
    const months = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
    function tick() {
        const n = new Date();
        const d = n.getDate(), m = months[n.getMonth()], y = n.getFullYear() + 543;
        const hh = String(n.getHours()).padStart(2,'0'), mm = String(n.getMinutes()).padStart(2,'0'), ss = String(n.getSeconds()).padStart(2,'0');
        if (dateEl) dateEl.textContent = `${days[n.getDay()]} ${d} ${m} ${y}`;
        if (timeEl) timeEl.textContent = `${hh}:${mm}:${ss} น.`;
    }
    tick(); setInterval(tick, 1000);
})();
</script>

@stack('scripts')
</body>
</html>
