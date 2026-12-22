{{-- A drawn patient (flat, in the system's violet) for the empty corners of the case window. Decorative: screen readers skip it. --}}
<svg data-patient-art aria-hidden="true" focusable="false" viewBox="0 0 150 124" xmlns="http://www.w3.org/2000/svg" class="{{ $class ?? 'h-full w-full' }}">
    <ellipse cx="75" cy="114" rx="58" ry="7" fill="#ddd2f7" opacity=".7"/>
    {{-- floating pluses --}}
    <path d="M20 34h10M25 29v10" stroke="#a78bfa" stroke-width="3" stroke-linecap="round"/>
    <path d="M122 18h8M126 14v8" stroke="#c4b5fd" stroke-width="2.5" stroke-linecap="round"/>
    <circle cx="132" cy="60" r="3" fill="#ddd6fe"/>
    <circle cx="14" cy="70" r="2.5" fill="#ddd6fe"/>
    {{-- shoulders in a pyjama top --}}
    <path d="M28 114c0-26 20-36 47-36s47 10 47 36z" fill="#8b5cf6"/>
    <path d="M75 78v36" stroke="#6d3fd0" stroke-width="2"/>
    <circle cx="75" cy="92" r="2" fill="#ede9fe"/><circle cx="75" cy="104" r="2" fill="#ede9fe"/>
    {{-- neck, head, hair --}}
    <rect x="66" y="62" width="18" height="18" rx="7" fill="#f3c19a"/>
    <circle cx="75" cy="44" r="26" fill="#fbd5b5"/>
    <path d="M49 42c-1-22 51-24 52 0-9-10-42-10-52 0z" fill="#3b1d7a"/>
    {{-- ice pack on the forehead --}}
    <g transform="rotate(-6 75 31)"><rect x="58" y="25" width="34" height="11" rx="5" fill="#bae6fd" stroke="#38bdf8" stroke-width="1.5"/><path d="M66 30.5h18" stroke="#fff" stroke-width="2" stroke-linecap="round" opacity=".8"/></g>
    {{-- tired eyes, flushed cheeks --}}
    <path d="M62 47q4 3.5 8 0M80 47q4 3.5 8 0" fill="none" stroke="#4b2e83" stroke-width="2.2" stroke-linecap="round"/>
    <circle cx="59" cy="55" r="4.5" fill="#f9a8a8" opacity=".65"/><circle cx="91" cy="55" r="4.5" fill="#f9a8a8" opacity=".65"/>
    {{-- thermometer in the mouth --}}
    <path d="M70 60q5 2 10 0" fill="none" stroke="#9a3b3b" stroke-width="2" stroke-linecap="round"/>
    <rect x="76" y="58" width="30" height="5" rx="2.5" fill="#fff" stroke="#c4b5fd" stroke-width="1.2" transform="rotate(14 76 60)"/>
    <circle cx="104" cy="67" r="3.2" fill="#ef4444" transform="rotate(14 76 60)"/>
    {{-- a drop of sweat --}}
    <path d="M110 34c5 8 5 13 0 15-5-2-5-7 0-15z" fill="#7dd3fc"/>
    {{-- blanket --}}
    <path d="M20 116c0-14 18-22 55-22s55 8 55 22z" fill="#c4b5fd"/>
    <path d="M20 108c14-6 34-9 55-9s41 3 55 9" fill="none" stroke="#a78bfa" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="1 7"/>
</svg>
