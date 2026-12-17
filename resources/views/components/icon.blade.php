@props(['name'])
<svg {{ $attributes->class(['ico']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('play') <path d="M7 4.5v15L20 12z" fill="currentColor" stroke="none"/> @break
        @case('pause') <path d="M9 5v14m6-14v14" stroke-width="3"/> @break
        @case('home') <path d="m3 10 9-7 9 7v10h-7v-6h-4v6H3z"/> @break
        @case('grid') <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/> @break
        @case('film') <rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 3v18m10-18v18M3 9h4m-4 6h4m10-6h4m-4 6h4"/> @break
        @case('plus') <path d="M12 5v14M5 12h14"/> @break
        @case('check') <path d="m5 12 4 4L19 6"/> @break
        @case('info') <circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/> @break
        @case('search') <circle cx="10.7" cy="10.7" r="6.5"/><path d="m16 16 4 4"/> @break
        @case('close') <path d="m6 6 12 12M18 6 6 18"/> @break
        @case('left') <path d="m14 6-6 6 6 6"/> @break
        @case('right') <path d="m10 6 6 6-6 6"/> @break
        @case('down') <path d="m6 9 6 6 6-6"/> @break
        @case('arrow') <path d="M20 12H4m7-7-7 7 7 7"/> @break
        @case('order') <path d="M4 6h16M4 12h11m-11 6h6"/> @break
        @case('volume') <path d="M3 9h4l5-4v14l-5-4H3zM16 9a4 4 0 0 1 0 6m2.5-8.5a7.5 7.5 0 0 1 0 11"/> @break
        @case('muted') <path d="M3 9h4l5-4v14l-5-4H3zM16 9l5 6m0-6-5 6"/> @break
        @case('captions') <rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 10H8a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1h2m7-4h-2a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1h2"/> @break
        @case('settings') <path d="m10 3-.6 2.5a7 7 0 0 0-1.7 1L5.2 6 3 9.7l1.9 1.8a7 7 0 0 0 0 1L3 14.3 5.2 18l2.5-.5a7 7 0 0 0 1.7 1L10 21h4l.6-2.5a7 7 0 0 0 1.7-1l2.5.5 2.2-3.7-1.9-1.8a7 7 0 0 0 0-1L21 9.7 18.8 6l-2.5.5a7 7 0 0 0-1.7-1L14 3z"/><circle cx="12" cy="12" r="3"/> @break
        @case('fullscreen') <path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/> @break
        @case('bookmark') <path d="M6 4h12v16l-6-4-6 4z"/> @break
    @endswitch
</svg>
