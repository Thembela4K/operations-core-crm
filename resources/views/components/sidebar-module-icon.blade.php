@props(['name'])

<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" data-module-icon="{{ $name }}">
    @switch($name)
        @case('dashboard')
            <rect x="3" y="3" width="7" height="7" rx="1.2"/><rect x="14" y="3" width="7" height="7" rx="1.2"/><rect x="3" y="14" width="7" height="7" rx="1.2"/><rect x="14" y="14" width="7" height="7" rx="1.2"/>
            @break
        @case('reports')
            <path d="M4 4v16h16M8 15l4-5 4 2 4-6" /><path d="M17 6h3v3"/>
            @break
        @case('audit')
            <circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2M4 5v4h4"/>
            @break
        @case('clients')
            <rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10" r="1.6"/><path d="M5.8 15a2.8 2.8 0 0 1 5.4 0M14 9h4m-4 4h4"/>
            @break
        @case('projects')
            <path d="M3 6a2 2 0 0 1 2-2h4l3 3h7a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" /><path d="M7 12h10m-10 4h7"/>
            @break
        @case('operations')
            <rect x="3" y="3" width="6" height="6" rx="1"/><rect x="15" y="3" width="6" height="6" rx="1"/><rect x="9" y="15" width="6" height="6" rx="1"/><path d="M6 9v3h12V9m-6 3v3"/>
            @break
        @case('suppliers')
            <path d="M3 6h11v11H3zm11 4h4l3 3v4h-7"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/>
            @break
        @case('finance')
            <path d="M20 8V6a2 2 0 0 0-2-2H6a3 3 0 0 0 0 6h14a1 1 0 0 1 1 1v7a2 2 0 0 1-2 2H6a3 3 0 0 1-3-3V7"/><path d="M21 13h-6a2 2 0 0 0 0 4h6m-5-2h.01"/>
            @break
        @case('invoices')
            <path d="M6 3h8l4 4v14l-3-2-3 2-3-2-3 2zm8 0v5h4M9 11h6m-6 4h6"/>
            @break
        @case('people')
            <circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 4v2"/>
            @break
        @case('leave')
            <path d="M4 5v2m16-2v2M3 10h18M7 4v4m10-4v4"/><rect x="3" y="6" width="18" height="15" rx="2"/><path d="m8 15 2 2 5-4"/>
            @break
        @case('policies')
            <path d="M12 3 4 6v6c0 4.5 3 7.5 8 9 5-1.5 8-4.5 8-9V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/>
            @break
        @case('documents')
            <path d="M8 3h8l4 4v12H8zM16 3v5h4M5 7H4v15h12M11 12h6m-6 3h6"/>
            @break
        @case('admin')
            <path d="M4 6h16M4 12h16M4 18h16"/><circle cx="8" cy="6" r="2" fill="var(--rail-icon-bg)"/><circle cx="16" cy="12" r="2" fill="var(--rail-icon-bg)"/><circle cx="11" cy="18" r="2" fill="var(--rail-icon-bg)"/>
            @break
        @case('tasks')
            <rect x="5" y="5" width="14" height="16" rx="2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m8.5 12 1 1 1.5-2m2 2h3m-7.5 3 1 1 1.5-2m2 2h3"/>
            @break
        @case('tickets')
            <path d="M3 9V6h18v3a3 3 0 0 0 0 6v3H3v-3a3 3 0 0 0 0-6zm12-3v2m0 3v2m0 3v2"/>
            @break
        @case('user-profile')
            <circle cx="12" cy="12" r="9"/><circle cx="12" cy="10" r="2.7"/><path d="M6.5 18a5.5 5.5 0 0 1 11 0"/>
            @break
        @case('profile')
            <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/>
            @break
        @case('team')
            <rect x="10" y="3" width="4" height="4" rx="1"/><rect x="3" y="17" width="4" height="4" rx="1"/><rect x="17" y="17" width="4" height="4" rx="1"/><path d="M12 7v5m-7 5v-5h14v5"/>
            @break
        @default
            <circle cx="12" cy="12" r="9" />
            <path d="m15 9-2 4-4 2 2-4z" />
    @endswitch
</svg>