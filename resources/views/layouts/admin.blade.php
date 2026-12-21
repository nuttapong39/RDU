{{-- First-time setup (docs/mockups/setup-wizard.html, design b): a two-panel card like the login page,
     the steps on the left and the step itself on the right. --}}
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'ตัวช่วยติดตั้ง') — RDU Dashboard</title>
    @include('partials.fonts')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="rdu-bg min-h-screen text-slate-900 font-sans antialiased flex items-center justify-center md:p-6">

<div class="w-full max-w-6xl grid md:grid-cols-[320px_minmax(0,1fr)] bg-white md:rounded-2xl md:border border-slate-200 md:shadow-xl overflow-hidden md:min-h-[600px]">

    <aside class="bg-gradient-to-br from-violet-100 to-violet-300 px-5 py-7">
        <div class="w-[104px] h-[104px] mx-auto mb-3 rounded-full bg-white border border-violet-200 p-1.5 grid place-items-center overflow-hidden">
            <x-facility-logo :facility="$facility" class="w-full h-full object-contain rounded-full" />
        </div>
        <div class="text-center text-lg font-bold text-violet-900">ตัวช่วยติดตั้ง</div>
        <div class="text-center text-[.7rem] tracking-wide uppercase text-violet-800 mb-4">Rational Drug Use (RDU) Dashboard</div>

        <nav aria-label="ขั้นตอนการติดตั้ง" data-setup-steps>
            <ol class="bg-white/65 rounded-xl p-1.5 text-sm">
                @foreach($setupSteps as $step)
                    @php
                        $current = $setupOpenToVisitor && request()->routeIs($step['route']);
                        $linked  = $setupOpenToVisitor && $step['enabled'];
                        $tag     = $linked ? 'a' : 'span';
                    @endphp
                    <li>
                        <{{ $tag }} @if($linked) href="{{ $step['href'] }}" @endif @if($current) aria-current="step" @endif
                            class="flex items-center gap-2.5 rounded-lg px-3 py-2 {{ $current ? 'bg-indigo-50 text-indigo-700 font-semibold' : ($linked ? 'text-slate-700 hover:bg-white' : 'text-slate-500') }} {{ $linked ? 'focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500' : '' }}">
                            <b class="w-6 h-6 flex-none rounded-full grid place-items-center text-xs border {{ $current ? 'bg-indigo-600 border-indigo-600 text-white' : ($step['done'] ? 'bg-emerald-600 border-emerald-600 text-white' : 'bg-white border-slate-300') }}">{{ $step['done'] ? '✓' : $step['n'] }}</b>
                            <span>{{ $step['title'] }}@if($step['done'])<span class="sr-only"> เสร็จแล้ว</span>@endif</span>
                        </{{ $tag }}>
                    </li>
                @endforeach
                <li class="flex items-center gap-2.5 px-3 py-2 text-slate-500">
                    <b class="w-6 h-6 flex-none rounded-full grid place-items-center text-xs border bg-white border-slate-300">6</b>
                    <span>เสร็จสิ้น</span>
                </li>
            </ol>
        </nav>

        @if($setupOpenToVisitor && ! request()->routeIs('setup.index'))
            <a href="{{ route('setup.index') }}" class="block text-center mt-4 text-sm font-medium text-violet-900 underline underline-offset-2">ดูภาพรวมขั้นตอน</a>
        @endif
    </aside>

    <main class="min-w-0 bg-[#fcfbff] px-5 py-7 md:px-8">
        @foreach(['success' => 'bg-green-50 border-green-200 text-green-800', 'error' => 'bg-red-50 border-red-200 text-red-800', 'info' => 'bg-indigo-50 border-indigo-200 text-indigo-800'] as $flash => $style)
            @if(session($flash))
                <div class="mb-5 p-4 border rounded-lg text-sm {{ $style }}" role="alert">{{ session($flash) }}</div>
            @endif
        @endforeach
        @include('partials.update-notice')

        @yield('content')
    </main>
</div>

@stack('scripts')
</body>
</html>
