@php
    $fontSvc     = app(\App\Services\FontService::class);
    $fontCurrent = $fontSvc->current();
    // The default fonts are bundled (resources/css/fonts.css); Google Fonts is asked only for a font the hospital picked itself.
    $fontUrl     = $fontSvc->stylesheetUrl(array_diff([$fontCurrent['sans'], $fontCurrent['mono']], [\App\Services\FontService::DEFAULT_SANS, \App\Services\FontService::DEFAULT_MONO]));
    $fontSansStack = $fontSvc->sansStack($fontCurrent['sans']);
    $fontMonoStack = $fontSvc->monoStack($fontCurrent['mono']);
@endphp
@vite('resources/css/fonts.css')
@if($fontUrl)
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ $fontUrl }}" rel="stylesheet">
@endif
@php $fontScale = $fontSvc->scale(); @endphp
{{-- the weight level is built from integers by FontService, never from input --}}
<style>:root{--font-sans:{!! $fontSansStack !!};--font-mono:{!! $fontMonoStack !!};}@if($fontScale !== \App\Services\FontService::DEFAULT_SCALE) html{font-size:{{ $fontScale }}%;}@endif @if($withWeight ?? true){!! $fontSvc->weightCss() !!}@endif</style>
<script>window.RDU_FONT_SANS = @json($fontSansStack); window.RDU_FONT_MONO = @json($fontMonoStack); window.RDU_FONT_SCALE = {{ (float) $fontScale / 100 }};</script>
