@props(['name'])
<svg {{ $attributes->class(['ico']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('play') <path d="M7 4.5v15L20 12z" fill="currentColor" stroke="none"/> @break
        @case('pause') <path d="M9 5v14m6-14v14" stroke-width="3"/> @break
        @case('home') <path d="m3 10 9-7 9 7v10h-7v-6h-4v6H3z"/> @break
        @case('grid') <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/> @break
        @case('storage') <rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01m4-9h6m-6 9h6"/> @break
        @case('film') <rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 3v18m10-18v18M3 9h4m-4 6h4m10-6h4m-4 6h4"/> @break
        @case('television') <rect x="3" y="7" width="18" height="13" rx="3"/><rect x="6" y="10" width="9" height="7" rx="1.5"/><path d="m8 3 4 4 4-4m2 9h.01m0 4h.01"/> @break
        @case('plus') <path d="M12 5v14M5 12h14"/> @break
        @case('trash') <path d="M3 6h18M9 6V3h6v3M5 6l1 14a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1l1-14M10 10v7m4-7v7"/> @break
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
        @case('user') <circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/> @break
        @case('users') <circle cx="9" cy="7.5" r="3.5"/><path d="M2.5 21v-2a5 5 0 0 1 5-5h3a5 5 0 0 1 5 5v2m1-17a3.5 3.5 0 0 1 0 7m1 3a5 5 0 0 1 4 5v2"/> @break
        @case('upload') <path d="M12 16V3m-5 5 5-5 5 5M4 16v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/> @break
        @case('image') <rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m4 17 4-4 3 3 4-5 6 6"/> @break
        @case('external') <path d="M13 5h6v6m0-6-9 9m-1-7H6a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1v-3"/> @break
        @case('logout') <path d="M10 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5m5-12 4 4-4 4m4-4H9"/> @break
        @case('edit') <path d="m14 5 5 5M4 20l4-1 12-12a2.8 2.8 0 0 0-4-4L4 15z"/> @break
        @case('genre-action') <path d="m13 2-9 12h7l-1 8 10-12h-7l1-8z"/> @break
        @case('genre-animation') <circle cx="7" cy="7" r="3"/><rect x="14" y="4" width="6" height="6" rx="1"/><path d="m12 13 4 7H8z"/> @break
        @case('genre-adventure') <circle cx="12" cy="12" r="9"/><path d="m16 8-2 6-6 2 2-6z"/> @break
        @case('genre-comedy') <circle cx="12" cy="12" r="9"/><path d="M8 10h.01M16 10h.01m-8 4a4.5 4.5 0 0 0 8 0"/> @break
        @case('genre-documentary') <rect x="3" y="6" width="12" height="12" rx="2"/><path d="m15 10 6-3v10l-6-3"/> @break
        @case('genre-drama') <path d="M5 4q7 3 14 0v8c0 4-3 7-7 9-4-2-7-5-7-9zM8 10l2 1m6-1-2 1m-5 5c1.5-2 4.5-2 6 0"/> @break
        @case('genre-fantasy') <path d="m4 20 11-11m-8 8 2 2M17 2v5m-2.5-2.5h5M8 4v4M6 6h4m11 4v4m-2-2h4"/> @break
        @case('genre-fiction') <path d="M12 6c-2.5-2-5.5-2.5-9-2v14c3.5-.5 6.5 0 9 2 2.5-2 5.5-2.5 9-2V4c-3.5-.5-6.5 0-9 2zm0 0v14"/> @break
        @case('genre-sci-fi') <circle cx="12" cy="12" r="6"/><ellipse cx="12" cy="12" rx="11" ry="3" transform="rotate(-32 12 12)"/> @break
        @case('lock')
        @case('genre-mystery') <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3m-4 4v3"/> @break
        @case('genre-crime') <path d="M12 3 4 6v5c0 5 3 8 8 10 5-2 8-5 8-10V6zm0 5 1 2 2 .3-1.5 1.5.3 2.2-1.8-1-1.8 1 .3-2.2L9 10.3l2-.3z"/> @break
        @case('genre-romance') <path d="M12 20c-2-2-8.5-6-8.5-10.6C3.5 5 9 3.5 12 7c3-3.5 8.5-2 8.5 2.4C20.5 14 14 18 12 20z"/> @break
        @case('genre-suspense') <path d="M2 12s4-6 10-6 10 6 10 6-4 6-10 6-10-6-10-6z"/><circle cx="12" cy="12" r="2.5"/> @break
        @case('genre-horror') <path d="M5 20V10a7 7 0 1 1 14 0v10l-3.5-2-3.5 2-3.5-2zM9.5 10.5h.01m5 0h.01"/> @break
    @endswitch
</svg>
