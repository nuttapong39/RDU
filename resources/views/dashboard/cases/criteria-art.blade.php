{{-- One drawing for each disease group of the criteria (docs/plans/kpi04-criteria-assessment.md). Decorative: screen readers skip it. --}}
<svg data-criteria-art="{{ $group }}" aria-hidden="true" focusable="false" viewBox="0 0 120 120" xmlns="http://www.w3.org/2000/svg">
@switch($group)
    {{-- throat and tonsils --}}
    @case('throat')
        <path d="M20 52C20 26 38 14 60 14s40 12 40 38-16 54-40 54S20 78 20 52Z" fill="#c2415d"/><path d="M29 50c0-19 13-28 31-28s31 9 31 28c0 22-11 46-31 46S29 72 29 50Z" fill="#7f1d3a"/><path d="M32 40c5-12 15-17 28-17s23 5 28 17l-7 2-6-5-7 4-8-5-8 5-7-4-6 5Z" fill="#fff"/><path d="M56 40h8v14a4 4 0 0 1-8 0Z" fill="#f59fb2"/><ellipse cx="41" cy="60" rx="8" ry="12" fill="#f0718c"/><ellipse cx="79" cy="60" rx="8" ry="12" fill="#f0718c"/><g fill="#fff7d6"><circle cx="39" cy="55" r="2.6"/><circle cx="43" cy="62" r="2.2"/><circle cx="39" cy="67" r="1.8"/><circle cx="81" cy="56" r="2.4"/><circle cx="77" cy="63" r="2.4"/></g><path d="M36 82c4-12 13-15 24-15s20 3 24 15c-6 10-14 14-24 14s-18-4-24-14Z" fill="#fb8ea4"/><path d="M60 72v17" stroke="#d9546f" stroke-width="2.5" stroke-linecap="round"/>
        @break
    {{-- sinuses --}}
    @case('sinus')
    @case('sinus_chronic')
        <path d="M24 56c0-28 15-42 36-42s36 14 36 42c0 30-16 50-36 50S24 86 24 56Z" fill="#fbd5b5"/><path d="M40 38c4-8 14-8 17 0-2 7-14 8-17 0ZM80 38c-4-8-14-8-17 0 2 7 14 8 17 0Z" fill="#e0526f"/><path d="M34 62c3-7 14-7 17 1 1 9-6 16-12 13-5-2-7-8-5-14ZM86 62c-3-7-14-7-17 1-1 9 6 16 12 13 5-2 7-8 5-14Z" fill="#e0526f"/><path d="M60 46v24c-6 0-9 4-6 8h12c3-4 0-8-6-8" fill="#f3b48a" stroke="#c9774c" stroke-width="3.5" stroke-linejoin="round"/><path d="M50 91q10 4 20 0" stroke="#9a3b3b" stroke-width="3.5" fill="none" stroke-linecap="round"/>
        @break
    {{-- ear --}}
    @case('ear')
    @case('ear_fluid')
        <path d="M34 50c0-22 13-36 32-36s31 14 31 33c0 17-10 23-17 32-6 8-5 26-22 26-11 0-17-8-17-16" fill="#f7c4a1"/><path d="M34 50c0-22 13-36 32-36s31 14 31 33c0 17-10 23-17 32-6 8-5 26-22 26-11 0-17-8-17-16" fill="none" stroke="#c9774c" stroke-width="5" stroke-linecap="round"/><path d="M47 51c0-14 8-23 19-23s18 8 18 19c0 12-10 14-14 21" fill="none" stroke="#c9774c" stroke-width="5" stroke-linecap="round"/><circle cx="61" cy="58" r="11" fill="#e0526f"/><circle cx="58" cy="55" r="3.5" fill="#fff" opacity=".7"/><path d="M12 40c6 12 6 24 0 36M22 46c4 8 4 16 0 24" fill="none" stroke="#6d3fd0" stroke-width="4.5" stroke-linecap="round"/>
        @break
    {{-- lungs and bronchi --}}
    @case('lung')
        <path d="M60 12v38" stroke="#6d3fd0" stroke-width="10" stroke-linecap="round"/><path d="M55 20h10M55 29h10M55 38h10" stroke="#c4b5fd" stroke-width="3"/><path d="M48 38C32 34 14 62 14 88c0 14 10 17 20 13 11-4 17-8 17-20V46c0-4-1-7-3-8Z" fill="#f28ba0"/><path d="M72 38c16-4 34 24 34 50 0 14-10 17-20 13-11-4-17-8-17-20V46c0-4 1-7 3-8Z" fill="#f28ba0"/><path d="M60 50 42 64v18M60 50l18 14v18M42 66l-12 10M78 66l12 10M42 78l-8 10M78 78l8 10" fill="none" stroke="#6d3fd0" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
        @break
    {{-- a runny nose --}}
    @case('cold')
        <circle cx="60" cy="58" r="44" fill="#fbd5b5"/><path d="M17 50C18 22 38 12 60 12s42 10 43 38c-15-16-71-16-86 0Z" fill="#3b1d7a"/><path d="M38 57q6 5 12 0M70 57q6 5 12 0" stroke="#4b2e83" stroke-width="4" fill="none" stroke-linecap="round"/><ellipse cx="60" cy="70" rx="9" ry="7" fill="#ee6a7c"/><path d="M55 77c-4 8-3 12 0 12s4-5 2-11Z" fill="#7dd3fc"/><path d="M50 95q10-6 20 0" stroke="#9a3b3b" stroke-width="3.5" fill="none" stroke-linecap="round"/><path d="M99 80h15v22a7 7 0 0 1-15 0Z" fill="#fff" stroke="#6d3fd0" stroke-width="3.5"/><path d="M103 74v-7M110 74v-9" stroke="#a78bfa" stroke-width="3.5" stroke-linecap="round"/>
        @break
    {{-- influenza --}}
    @case('flu')
        <circle cx="54" cy="64" r="38" fill="#fbd5b5"/><path d="M16 58C16 32 34 22 54 22s38 10 38 36c-14-15-62-15-76 0Z" fill="#3b1d7a"/><rect x="30" y="36" width="48" height="14" rx="7" fill="#bae6fd" stroke="#38bdf8" stroke-width="3"/><path d="M35 63q6 5 12 0M62 63q6 5 12 0" stroke="#4b2e83" stroke-width="4" fill="none" stroke-linecap="round"/><circle cx="33" cy="75" r="6" fill="#f58a8a" opacity=".7"/><circle cx="76" cy="75" r="6" fill="#f58a8a" opacity=".7"/><path d="M46 88q9-7 17 0" stroke="#9a3b3b" stroke-width="3.5" fill="none" stroke-linecap="round"/><g stroke="#6d3fd0" stroke-width="4" stroke-linecap="round"><path d="M98 14v7M98 41v7M81 31h7M108 31h7M86 19l5 5M105 38l5 5M110 19l-5 5M91 38l-5 5"/></g><circle cx="98" cy="31" r="11" fill="#a78bfa" stroke="#6d3fd0" stroke-width="3.5"/>
        @break
    {{-- the smallest airways --}}
    @case('bronchiole')
        <path d="M60 8v24" stroke="#6d3fd0" stroke-width="10" stroke-linecap="round"/><path d="M60 32 36 54M60 32l24 22M36 54 22 74M36 54l10 22M84 54l14 20M84 54 74 76" fill="none" stroke="#6d3fd0" stroke-width="7" stroke-linecap="round"/><g fill="#f28ba0" stroke="#d9546f" stroke-width="2.5"><circle cx="15" cy="84" r="9"/><circle cx="29" cy="88" r="9"/><circle cx="20" cy="99" r="9"/><circle cx="41" cy="87" r="8"/><circle cx="54" cy="87" r="8"/><circle cx="47" cy="99" r="8"/><circle cx="67" cy="87" r="8"/><circle cx="80" cy="87" r="8"/><circle cx="73" cy="99" r="8"/><circle cx="92" cy="88" r="9"/><circle cx="106" cy="84" r="9"/><circle cx="100" cy="99" r="9"/></g><path d="M53 16h14M53 24h14" stroke="#c4b5fd" stroke-width="3"/>
        @break
    {{-- the swollen epiglottis above the vocal cords, seen from above --}}
    @case('epiglottis')
        <circle cx="60" cy="60" r="48" fill="#f28ba0"/><circle cx="60" cy="60" r="38" fill="#c2415d"/><path d="M60 50 40 88c6 6 34 6 40 0Z" fill="#4a1024"/><path d="M60 50 40 88l9 4 11-30ZM60 50l20 38-9 4-11-30Z" fill="#fff"/><path d="M28 56c0-22 14-30 32-30s32 8 32 30c-6 6-12 2-16-4-4-7-28-7-32 0-4 6-10 10-16 4Z" fill="#fb8ea4" stroke="#a82643" stroke-width="3.500" stroke-linejoin="round"/><path d="M40 42c5-6 12-8 20-8" stroke="#fff" stroke-width="4" fill="none" stroke-linecap="round" opacity=".75"/><path d="m96 74 18 31H78Z" fill="#fde68a" stroke="#b45309" stroke-width="3.500" stroke-linejoin="round"/><path d="M96 85v9M96 99.500v.1" stroke="#b45309" stroke-width="4" stroke-linecap="round"/>
        @break
@endswitch
</svg>
