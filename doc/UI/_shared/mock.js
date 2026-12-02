/* =============================================================================
   MaliManager UI mock kit — shared script (vanilla, no dependencies)
   =============================================================================
   Provides:
   - Icon sprite injection (lucide-style, 24x24, stroke=currentColor).
     Pages use: <svg class="ic"><use href="#i-home"></use></svg>
   - Mode toggle (body[data-mode="simple"|"pro"])  — density lens
   - Theme toggle (body.dark)                     — Warm Earth dark tokens
   - Notes panel (reads <template id="mock-notes-tpl">)
   - Sheets / dialogs (data-sheet-open, data-sheet-close, data-dialog-open…)
   - Tabs (data-tabs > [data-tab], panels via [data-tab-panel])
   - Collapsibles ([data-collapse] + [data-collapse-content])
   - Toasts (mock.toast('…', 'success|danger|info'))
   - Sidebar drawer for <1024px (data-burger)

   Everything is optional: a page with none of these attributes still works.
   ========================================================================== */

(function () {
    'use strict';

    /* ----------------------------------------------------------------------
       1. Icon sprite (lucide-style paths, 24x24 viewBox)
       ---------------------------------------------------------------------- */
    var ICONS = {
        'alert-circle': '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
        'alert-triangle': '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'arrow-down': '<path d="M12 5v14"/><path d="m19 12-7 7-7-7"/>',
        'arrow-left': '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'arrow-right': '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'arrow-left-right': '<path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/>',
        'arrow-up': '<path d="m5 12 7-7 7 7"/><path d="M12 19V5"/>',
        'arrow-up-right': '<path d="M7 7h10v10"/><path d="M7 17 17 7"/>',
        'banknote': '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
        'bar-chart-3': '<path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
        'bell': '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'bookmark': '<path d="m19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16z"/>',
        'building': '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M16 6h.01M12 6h.01M12 10h.01M12 14h.01M16 10h.01M16 14h.01M8 10h.01M8 14h.01"/>',
        'building-2': '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/>',
        'calendar-clock': '<path d="M21 7.5V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h3.5"/><path d="M18 2v4"/><path d="M7 2v4"/><path d="M3 10h5"/><path d="M17.5 17.5 16 16.3V14"/><circle cx="17" cy="18" r="5"/>',
        'camera': '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/>',
        'check': '<path d="M20 6 9 17l-5-5"/>',
        'check-check': '<path d="M18 6 7 17l-5-5"/><path d="m22 10-7.5 7.5L13 16"/>',
        'check-circle': '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/>',
        'chevron-down': '<path d="m6 9 6 6 6-6"/>',
        'chevron-right': '<path d="m9 18 6-6-6-6"/>',
        'chevrons-up-down': '<path d="m7 15 5 5 5-5"/><path d="m7 9 5-5 5 5"/>',
        'circle': '<circle cx="12" cy="12" r="10"/>',
        'circle-dot': '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="1"/>',
        'circle-half': '<path d="M12 2a10 10 0 0 1 0 20"/><circle cx="12" cy="12" r="10"/>',
        'clipboard-check': '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
        'clock': '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'command': '<path d="M15 6v12a3 3 0 1 0 3-3H6a3 3 0 1 0 3 3V6a3 3 0 1 0-3 3h12a3 3 0 1 0-3-3"/>',
        'copy': '<rect x="8" y="8" width="14" height="14" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
        'credit-card': '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        'door-open': '<path d="M13 4h3a2 2 0 0 1 2 2v14"/><path d="M2 20h3"/><path d="M13 20h9"/><path d="M10 12v.01"/><path d="M13 4.562v16.157a1 1 0 0 1-1.242.97L5 20V5.562a2 2 0 0 1 1.515-1.94l4-1A2 2 0 0 1 13 4.561Z"/>',
        'download': '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        'edit-2': '<path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/>',
        'external-link': '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'eye': '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
        'eye-off': '<path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/>',
        'file-check': '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="m9 15 2 2 4-4"/>',
        'file-pen': '<path d="M12.5 22H18a2 2 0 0 0 2-2V7l-5-5H6a2 2 0 0 0-2 2v9.5"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M13.4 12.6 11.1 14.9l-1.7 1.7-1.7 1.7a1.6 1.6 0 0 0 .6 2.6l.3.2 1.4-1.4 1.7-1.7 2.3-2.3a1.4 1.4 0 0 0 .3-.7l.3-2.3a1.6 1.6 0 0 0-2-1.7l-2.4.5a1.4 1.4 0 0 0-.7.3Z"/>',
        'file-text': '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'file-x': '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="m14.5 12.5-5 5"/><path d="m9.5 12.5 5 5"/>',
        'filter': '<path d="M22 3H2l8 9.46V19l4 2v-8.54Z"/>',
        'folder-git-2': '<path d="M9 20H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.9a2 2 0 0 1 1.69.9l.81 1.2a2 2 0 0 0 1.67.9H20a2 2 0 0 1 2 2v5"/><circle cx="13" cy="12" r="2"/><path d="M18 19c-2.8 0-5-2.2-5-5v8"/><circle cx="20" cy="19" r="2"/>',
        'gauge': '<path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/>',
        'help-circle': '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
        'history': '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        'home': '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
        'hourglass': '<path d="M5 22h14"/><path d="M5 2h14"/><path d="M17 22v-4.172a2 2 0 0 0-.586-1.414L12 12l-4.414 4.414A2 2 0 0 0 7 17.828V22"/><path d="M7 2v4.172a2 2 0 0 0 .586 1.414L12 12l4.414-4.414A2 2 0 0 0 17 6.172V2"/>',
        'image': '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>',
        'image-off': '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/><path d="m2 2 20 20"/>',
        'info': '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'key': '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 2.3 2.3a1 1 0 0 0 1.4 0l2.1-2.1a1 1 0 0 0 0-1.4L19 4"/>',
        'layout-dashboard': '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'layout-grid': '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
        'link-2-off': '<path d="M9 17H7A5 5 0 0 1 7 7"/><path d="M15 7h2a5 5 0 0 1 4 8"/><path d="M8 12h4"/><path d="m2 2 20 20"/>',
        'list': '<path d="M3 12h.01"/><path d="M3 18h.01"/><path d="M3 6h.01"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M8 6h13"/>',
        'lock': '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'log-out': '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'mail': '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'message-square': '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'map': '<path d="M14.106 5.553a2 2 0 0 0 1.788 0l3.659-1.83A1 1 0 0 1 21 4.619v12.764a1 1 0 0 1-.553.894l-4.553 2.277a2 2 0 0 1-1.788 0l-4.212-2.106a2 2 0 0 0-1.788 0l-3.659 1.83A1 1 0 0 1 3 19.381V6.618a1 1 0 0 1 .553-.894l4.553-2.277a2 2 0 0 1 1.788 0z"/><path d="M15 5.764v15"/><path d="M9 3.236v15"/>',
        'map-pin': '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
        'menu': '<path d="M4 12h16"/><path d="M4 6h16"/><path d="M4 18h16"/>',
        'mic': '<path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><path d="M12 19v3"/>',
        'monitor': '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/>',
        'moon': '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'more-horizontal': '<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>',
        'pencil': '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/>',
        'phone': '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'plus': '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'printer': '<path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"/><rect x="6" y="14" width="12" height="8" rx="1"/>',
        'qr-code': '<rect x="3" y="3" width="5" height="5" rx="1"/><rect x="16" y="3" width="5" height="5" rx="1"/><rect x="3" y="16" width="5" height="5" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/>',
        'receipt': '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/>',
        'refresh': '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'scroll-text': '<path d="M15 12h-5"/><path d="M15 8h-5"/><path d="M19 17V5a2 2 0 0 0-2-2H4"/><path d="M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3"/>',
        'search': '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'send': '<path d="M14.536 21.686a.5.5 0 0 0 .937-.024l6.5-19a.496.496 0 0 0-.635-.635l-19 6.5a.5.5 0 0 0-.024.937l7.93 3.18a2 2 0 0 1 1.112 1.11z"/><path d="m21.854 2.147-10.94 10.939"/>',
        'settings': '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'shield': '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>',
        'sliders-horizontal': '<path d="M21 4h-7"/><path d="M10 4H3"/><path d="M21 12h-9"/><path d="M8 12H3"/><path d="M21 20h-5"/><path d="M12 20H3"/><path d="M14 2v4"/><path d="M8 10v4"/><path d="M16 18v4"/>',
        'sparkles': '<path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/><path d="M4 17v2"/><path d="M5 18H3"/>',
        'square-pen': '<path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.375 2.625a2.121 2.121 0 1 1 3 3L12 15l-4 1 1-4Z"/>',
        'star': '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/>',
        'sun': '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'tags': '<path d="M9 5H2v7l6.29 6.29c.94.94 2.48.94 3.42 0l7.58-7.58c.94-.94.94-2.48 0-3.42L12 2.29A2 2 0 0 0 10.59 2H5a3 3 0 0 0-3 3"/><path d="M7 7h.01"/>',
        'trash-2': '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/>',
        'undo-2': '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5 5.5 5.5 0 0 1-5.5 5.5H11"/>',
        'upload': '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>',
        'user': '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'user-round': '<circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/>',
        'users': '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'wand-2': '<path d="m21.64 3.64-1.28-1.28a1.21 1.21 0 0 0-1.72 0L2.36 18.64a1.21 1.21 0 0 0 0 1.72l1.28 1.28a1.21 1.21 0 0 0 1.72 0L21.64 5.36a1.21 1.21 0 0 0 0-1.72"/><path d="m14 7 3 3"/><path d="M5 6v4"/><path d="M19 14v4"/><path d="M10 2v2"/><path d="M7 8H3"/><path d="M21 16h-4"/><path d="M11 3H9"/>',
        'wrench': '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'x': '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'x-circle': '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
    };

    function injectSprite() {
        if (document.getElementById('mock-icon-sprite')) {
return;
}

        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('id', 'mock-icon-sprite');
        svg.setAttribute('aria-hidden', 'true');
        svg.style.display = 'none';
        var defs = '';
        Object.keys(ICONS).forEach(function (key) {
            defs +=
                '<symbol id="i-' + key + '" viewBox="0 0 24 24" fill="none" ' +
                'stroke="currentColor" stroke-width="2" stroke-linecap="round" ' +
                'stroke-linejoin="round">' + ICONS[key] + '</symbol>';
        });
        svg.innerHTML = '<defs>' + defs + '</defs>';
        document.body.insertBefore(svg, document.body.firstChild);
    }

    /* ----------------------------------------------------------------------
       2. Mode / theme
       ---------------------------------------------------------------------- */
    function applyState() {
        var mode = document.body.getAttribute('data-mode') || 'simple';
        var dark = document.body.classList.contains('dark');
        document.querySelectorAll('[data-set-mode]').forEach(function (btn) {
            btn.classList.toggle(
                'active',
                btn.getAttribute('data-set-mode') === mode
            );
        });
        document.querySelectorAll('[data-set-theme]').forEach(function (btn) {
            btn.classList.toggle(
                'active',
                btn.getAttribute('data-set-theme') === (dark ? 'dark' : 'light')
            );
        });
    }

    function bindToggles() {
        document.addEventListener('click', function (e) {
            var modeBtn = e.target.closest('[data-set-mode]');

            if (modeBtn) {
                document.body.setAttribute(
                    'data-mode',
                    modeBtn.getAttribute('data-set-mode')
                );
                applyState();

                return;
            }

            var themeBtn = e.target.closest('[data-set-theme]');

            if (themeBtn) {
                var theme = themeBtn.getAttribute('data-set-theme');
                document.body.classList.toggle('dark', theme === 'dark');
                applyState();

                return;
            }
        });
    }

    /* ----------------------------------------------------------------------
       3. Notes panel (content from <template id="mock-notes-tpl">)
       ---------------------------------------------------------------------- */
    function buildNotesPanel() {
        var tpl = document.getElementById('mock-notes-tpl');

        if (!tpl) {
return;
}

        var panel = document.createElement('aside');
        panel.className = 'mock-notes-panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', 'Mock notes');
        panel.innerHTML =
            '<div class="mock-notes-head">' +
            '<span>Implementation notes — this mock</span>' +
            '<button class="icon-btn" type="button" data-notes-close aria-label="Close notes">' +
            '<svg class="ic"><use href="#i-x"></use></svg></button></div>' +
            '<div class="mock-notes-body">' + tpl.innerHTML + '</div>';
        document.body.appendChild(panel);
    }

    function openNotes() {
        var panel = document.querySelector('.mock-notes-panel');

        if (panel) {
panel.classList.add('open');
}

        var backdrop = document.getElementById('mock-notes-backdrop');

        if (backdrop) {
backdrop.classList.add('open');
}
    }

    function closeNotes() {
        var panel = document.querySelector('.mock-notes-panel');

        if (panel) {
panel.classList.remove('open');
}

        var backdrop = document.getElementById('mock-notes-backdrop');

        if (backdrop) {
backdrop.classList.remove('open');
}
    }

    function ensureBackdrop() {
        if (document.getElementById('mock-notes-backdrop')) {
return;
}

        var backdrop = document.createElement('div');
        backdrop.id = 'mock-notes-backdrop';
        backdrop.className = 'backdrop';
        backdrop.style.zIndex = '100';
        backdrop.addEventListener('click', closeNotes);
        document.body.appendChild(backdrop);
    }

    /* Mobile: collapse the mock toolbar behind a small pill so it never
       covers the page you are reviewing. */
    function buildToolbarToggle() {
        if (!document.querySelector('.mock-toolbar')) {
return;
}

        if (document.querySelector('.mock-toolbar-toggle')) {
return;
}

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'mock-toolbar-toggle';
        btn.setAttribute('aria-label', 'Mock controls');
        btn.textContent = 'MOCK';
        btn.addEventListener('click', function () {
            var toolbar = document.querySelector('.mock-toolbar');

            if (toolbar) {
toolbar.classList.toggle('open');
}
        });
        document.body.appendChild(btn);
    }

    /* ----------------------------------------------------------------------
       3b. App-shell injection (page mocks)
       Pages opt in with <body data-shell-context="property|organization">
       plus data-active-nav, data-crumbs="A | B | Current", data-user="WK",
       data-username, data-property, data-bell. The full sidebar (with
       simple-mode trim tags), topbar, mobile scrim and bottom bar are
       injected; everything the page authored moves into the content region.
       Mirrors resources/js/components/app-sidebar.tsx (SIMPLE_TITLES).
       ---------------------------------------------------------------------- */
    var SHELL_NAV = {
        property: [
            {
                label: 'Property',
                items: [
                    { key: 'dashboard', title: 'Dashboard', icon: 'layout-grid', simple: 1 },
                    { key: 'switch', title: 'Switch property or land', icon: 'arrow-left-right', simple: 1 },
                ],
            },
            {
                label: 'Operations',
                items: [
                    { key: 'utilities', title: 'Utilities', icon: 'gauge', simple: 0 },
                    { key: 'units', title: 'Units', icon: 'building-2', simple: 1 },
                    { key: 'occupants', title: 'Occupants', icon: 'user-round', simple: 1 },
                    { key: 'leases', title: 'Leases', icon: 'scroll-text', simple: 1 },
                    { key: 'deposit-refunds', title: 'Deposit refunds', icon: 'undo-2', simple: 1 },
                    { key: 'inspections', title: 'Inspections', icon: 'clipboard-check', simple: 0 },
                    { key: 'maintenance', title: 'Maintenance', icon: 'wrench', simple: 1 },
                ],
            },
            {
                label: 'Money',
                items: [
                    { key: 'expenses', title: 'Expenses', icon: 'receipt', simple: 1 },
                    { key: 'record-expense', title: 'Record expense', icon: 'receipt', simple: 0 },
                    { key: 'payments', title: 'Payments', icon: 'banknote', simple: 1 },
                    { key: 'record-payment', title: 'Record payment', icon: 'banknote', simple: 0 },
                ],
            },
            {
                label: 'Manage',
                items: [
                    { key: 'team', title: 'Team', icon: 'users', simple: 1 },
                    { key: 'ai-settings', title: 'AI settings', icon: 'sparkles', simple: 0 },
                    { key: 'agreement-templates', title: 'Agreement templates', icon: 'file-text', simple: 0 },
                    { key: 'audit', title: 'Audit log', icon: 'history', simple: 0 },
                    { key: 'trash', title: 'Trash', icon: 'trash-2', simple: 0 },
                    { key: 'reports', title: 'Reports', icon: 'bar-chart-3', simple: 0 },
                    { key: 'drafting', title: 'AI drafting', icon: 'wand-2', simple: 0 },
                ],
            },
        ],
        organization: [
            {
                label: 'Assets',
                items: [
                    { key: 'overview', title: 'Overview', icon: 'layout-grid', simple: 1 },
                    { key: 'switch', title: 'Switch property or land', icon: 'arrow-left-right', simple: 1 },
                    { key: 'properties', title: 'Manage properties', icon: 'building-2', simple: 1 },
                    { key: 'utilities', title: 'Utilities', icon: 'gauge', simple: 0 },
                    { key: 'units', title: 'Units', icon: 'door-open', simple: 1 },
                    { key: 'land-parcels', title: 'Land parcels', icon: 'map', simple: 1 },
                ],
            },
            {
                label: 'Money',
                items: [
                    { key: 'expenses', title: 'Expenses', icon: 'receipt', simple: 1 },
                    { key: 'record-expense', title: 'Record expense', icon: 'receipt', simple: 0 },
                    { key: 'payments', title: 'Payments', icon: 'banknote', simple: 1 },
                    { key: 'record-payment', title: 'Record payment', icon: 'banknote', simple: 0 },
                    { key: 'deposit-refunds', title: 'Deposit refunds', icon: 'undo-2', simple: 1 },
                ],
            },
            {
                label: 'Upkeep',
                items: [
                    { key: 'maintenance', title: 'Maintenance', icon: 'wrench', simple: 1 },
                ],
            },
            {
                label: 'Administration',
                items: [
                    { key: 'roles', title: 'Roles', icon: 'shield', simple: 1 },
                    { key: 'staff', title: 'Staff', icon: 'users', simple: 1 },
                    { key: 'billing', title: 'Billing', icon: 'credit-card', simple: 1 },
                    { key: 'agreement-templates', title: 'Agreement templates', icon: 'file-text', simple: 0 },
                    { key: 'reports', title: 'Reports', icon: 'bar-chart-3', simple: 0 },
                    { key: 'drafting', title: 'AI drafting', icon: 'wand-2', simple: 0 },
                    { key: 'audit', title: 'Audit log', icon: 'history', simple: 0 },
                    { key: 'trash', title: 'Trash', icon: 'trash-2', simple: 0 },
                ],
            },
        ],
        central: [
            {
                label: 'My account',
                items: [
                    { key: 'central-dashboard', title: 'Dashboard', icon: 'layout-grid', simple: 1 },
                    { key: 'my-rentals', title: 'My rentals', icon: 'building-2', simple: 1 },
                    { key: 'request-maintenance', title: 'Request maintenance', icon: 'wrench', simple: 1 },
                    { key: 'become-landlord', title: 'Become a landlord', icon: 'plus', simple: 1 },
                ],
            },
            {
                label: 'Platform',
                platform: true,
                items: [
                    { key: 'platform-users', title: 'Users', icon: 'users', simple: 1 },
                    { key: 'platform-organizations', title: 'Organizations', icon: 'building-2', simple: 1 },
                    { key: 'platform-plans', title: 'Plans', icon: 'credit-card', simple: 1 },
                    { key: 'platform-subscriptions', title: 'Subscription payments', icon: 'receipt', simple: 1 },
                    { key: 'platform-expenses', title: 'Platform expenses', icon: 'wrench', simple: 1 },
                    { key: 'platform-roles', title: 'Roles', icon: 'user-round', simple: 1 },
                    { key: 'platform-property-types', title: 'Property types', icon: 'tags', simple: 1 },
                    { key: 'platform-audit', title: 'Platform audit', icon: 'history', simple: 1 },
                    { key: 'platform-trash', title: 'Trash', icon: 'trash-2', simple: 1 },
                ],
            },
        ],
    };

    function navHtml(ctx, active) {
        return (SHELL_NAV[ctx] || []).map(function (group) {
            var items = group.items
                .map(function (it) {
                    var isActive = it.key === active;

                    return (
                        '<a class="sb-item' +
                        (isActive ? ' active' : '') +
                        '" data-simple="' +
                        (it.simple ? 1 : 0) +
                        '" href="' +
                        (it.href || '#') +
                        '"' +
                        (isActive ? ' aria-current="page"' : '') +
                        '><svg class="ic"><use href="#i-' +
                        it.icon +
                        '"></use></svg>' +
                        it.title +
                        '</a>'
                    );
                })
                .join('');

            return (
                '<div class="sb-group"' +
                (group.platform ? ' data-platform="1"' : '') +
                '><div class="sb-group-label">' +
                group.label +
                '</div>' +
                items +
                '</div>'
            );
        }).join('');
    }

    function buildPageCrumbs(crumbs) {
        if (crumbs.length < 1) {
return '';
}

        var html = '<nav class="page-crumbs" aria-label="Breadcrumb">';

        if (crumbs.length <= 3) {
            crumbs.forEach(function (c, i) {
                if (i > 0) {
html += '<span class="sep">/</span>';
}

                html +=
                    i === crumbs.length - 1
                        ? '<span class="current">' + c + '</span>'
                        : '<a href="#">' + c + '</a>';
            });
        } else {
            html += '<a href="#">' + crumbs[0] + '</a>';
            html += '<span class="sep">/</span>';
            html +=
                '<span class="crumb-wrap">' +
                '<button class="crumb-more" type="button" aria-expanded="false" aria-label="Show hidden breadcrumb levels">…</button>' +
                '<span class="crumb-menu" hidden>' +
                crumbs
                    .slice(1, -1)
                    .map(function (c) {
                        return '<a href="#">' + c + '</a>';
                    })
                    .join('') +
                '</span></span>';
            html += '<span class="sep">/</span>';
            html += '<span class="current">' + crumbs[crumbs.length - 1] + '</span>';
        }

        return html + '</nav>';
    }

    /* ----------------------------------------------------------------------
       3c. Global search palette (⌘K) — injected into every shell page.
       ---------------------------------------------------------------------- */
    var SEARCH_DATA = [
        { type: 'action', title: 'Record payment', meta: 'Money · create', icon: 'banknote' },
        { type: 'action', title: 'Add unit', meta: 'Properties · create', icon: 'building-2' },
        { type: 'action', title: 'Log maintenance issue', meta: 'Upkeep · create', icon: 'wrench' },
        { type: 'action', title: 'Create property', meta: 'Properties · create', icon: 'home' },
        { type: 'page', title: 'Overview', meta: 'Dashboard', icon: 'layout-grid' },
        { type: 'page', title: 'Units', meta: 'All rentable units', icon: 'building-2' },
        { type: 'page', title: 'Occupants', meta: 'People and agreements', icon: 'user-round' },
        { type: 'page', title: 'Payments', meta: 'Rent received and matched', icon: 'banknote' },
        { type: 'page', title: 'Expenses', meta: 'Costs across assets', icon: 'receipt' },
        { type: 'page', title: 'Maintenance', meta: 'Requests and notes', icon: 'wrench' },
        { type: 'page', title: 'Reports', meta: 'Collection, occupancy, arrears', icon: 'bar-chart-3' },
        { type: 'page', title: 'Audit log', meta: 'Every recorded action', icon: 'shield' },
        { type: 'unit', title: 'A-12 · Sunrise Apartments', meta: '2 Bedroom · KES 45,000 / mo · Occupied', icon: 'door-open' },
        { type: 'unit', title: 'B-03 · Sunrise Apartments', meta: '1 Bedroom · KES 28,000 / mo · Occupied', icon: 'door-open' },
        { type: 'unit', title: 'C-07 · Sunrise Apartments', meta: '1 Bedroom · KES 18,000 / mo · Occupied', icon: 'door-open' },
        { type: 'unit', title: 'F-02 · Kilimani Heights', meta: 'Studio · KES 30,000 / mo · Vacant', icon: 'door-open' },
        { type: 'person', title: 'Wanjiku Kamau', meta: 'A-12 · wanjiku@sunrise.co.ke', icon: 'user-round' },
        { type: 'person', title: 'Daniel Otieno', meta: 'B-03 · +254 722 000 002', icon: 'user-round' },
        { type: 'person', title: 'Amina Hassan', meta: 'C-07 · +254 733 000 003', icon: 'user-round' },
        { type: 'person', title: 'Grace Muthoni', meta: 'Staff · Agent', icon: 'users' },
        { type: 'payment', title: 'M-Pesa QFJ8X2K9 · KES 14,000', meta: 'Daniel Otieno · 28 Nov 2026 · Partial', icon: 'banknote' },
        { type: 'payment', title: 'Bank FT263391 · KES 9,000', meta: 'Amina Hassan · 25 Nov 2026 · Refunded', icon: 'banknote' }
    ];
    var SEARCH_GROUPS = {
        action: 'Actions', page: 'Pages', unit: 'Units', person: 'People', payment: 'Payments'
    };
    var searchType = 'all';

    function renderSearch(query) {
        var results = document.querySelector('.search-results');

        if (!results) {
return;
}

        var q = (query || '').trim().toLowerCase();
        var items = SEARCH_DATA.filter(function (item) {
            var typeOk = searchType === 'all' || item.type === searchType;
            var textOk = !q || (item.title + ' ' + item.meta).toLowerCase().indexOf(q) !== -1;

            return typeOk && textOk;
        });

        if (!items.length) {
            results.innerHTML = '<div class="search-empty">No matches for “' + (query || '') + '”. Try a unit number, a person or an action.</div>';

            return;
        }

        var html = '';
        var lastType = '';
        items.forEach(function (item, index) {
            if (item.type !== lastType) {
                html += '<div class="search-group">' + SEARCH_GROUPS[item.type] + '</div>';
                lastType = item.type;
            }

            html +=
                '<button class="search-item' + (index === 0 ? ' active' : '') + '" type="button" data-search-key="' +
                index + '" data-search-title="' + item.title.replace(/"/g, '&quot;') + '">' +
                '<span class="si-icon"><svg class="ic ic-sm"><use href="#i-' + item.icon + '"></use></svg></span>' +
                '<span class="si-main"><span class="si-title">' + item.title + '</span>' +
                '<span class="si-meta">' + item.meta + '</span></span>' +
                '<span class="si-type">' + SEARCH_GROUPS[item.type] + '</span></button>';
        });
        results.innerHTML = html;
    }

    function openSearch() {
        var overlay = document.getElementById('search-overlay');

        if (!overlay) {
return;
}

        overlay.classList.add('open');
        document.body.classList.add('sheet-open');
        var input = overlay.querySelector('input');
        searchType = 'all';
        overlay.querySelectorAll('.search-chip').forEach(function (chip, i) {
            chip.classList.toggle('active', i === 0);
        });
        renderSearch('');

        if (input) {
            input.value = '';
            input.focus();
        }
    }

    function closeSearch() {
        var overlay = document.getElementById('search-overlay');

        if (!overlay) {
return;
}

        overlay.classList.remove('open');

        if (!document.querySelector('.sheet.open')) {
            document.body.classList.remove('sheet-open');
        }
    }

    function moveSearch(step) {
        var items = Array.prototype.slice.call(document.querySelectorAll('.search-item'));

        if (!items.length) {
return;
}

        var current = items.findIndex(function (el) {
 return el.classList.contains('active'); 
});
        var next = current + step;

        if (next < 0) {
next = items.length - 1;
}

        if (next >= items.length) {
next = 0;
}

        items.forEach(function (el) {
 el.classList.remove('active'); 
});
        items[next].classList.add('active');
        items[next].scrollIntoView({ block: 'nearest' });
    }

    function buildSearch() {
        var overlay = document.createElement('div');
        overlay.className = 'search-overlay';
        overlay.id = 'search-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', 'Search');
        overlay.innerHTML =
            '<div class="search-panel">' +
            '<div class="search-box"><svg class="ic"><use href="#i-search"></use></svg>' +
            '<input type="search" placeholder="Search units, people, payments or actions…" autocomplete="off" aria-label="Search" />' +
            '<kbd>Esc</kbd></div>' +
            '<div class="search-chips">' +
            '<button class="search-chip active" type="button" data-search-type="all">All</button>' +
            '<button class="search-chip" type="button" data-search-type="unit">Units</button>' +
            '<button class="search-chip" type="button" data-search-type="person">People</button>' +
            '<button class="search-chip" type="button" data-search-type="payment">Payments</button>' +
            '<button class="search-chip" type="button" data-search-type="page">Pages</button>' +
            '</div>' +
            '<div class="search-results"></div>' +
            '<div class="search-foot"><span><kbd>↑</kbd><kbd>↓</kbd> navigate</span><span><kbd>↵</kbd> open</span><span><kbd>esc</kbd> close</span></div>' +
            '</div>';
        document.body.appendChild(overlay);
        renderSearch('');
    }

    function bindSearch() {
        var overlay = document.getElementById('search-overlay');

        if (!overlay) {
return;
}

        overlay.addEventListener('input', function (e) {
            if (e.target.matches('input')) {
renderSearch(e.target.value);
}
        });

        overlay.addEventListener('click', function (e) {
            var chip = e.target.closest('.search-chip');

            if (chip) {
                searchType = chip.getAttribute('data-search-type');
                overlay.querySelectorAll('.search-chip').forEach(function (c) {
                    c.classList.toggle('active', c === chip);
                });
                renderSearch(overlay.querySelector('input').value);

                return;
            }

            var item = e.target.closest('.search-item');

            if (item) {
                var title = item.getAttribute('data-search-title') || 'result';
                closeSearch();
                window.mock.toast('Opening ' + title, 'info');

                return;
            }

            if (e.target === overlay) {
closeSearch();
}
        });

        document.addEventListener('keydown', function (e) {
            var isOpen = overlay.classList.contains('open');

            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                isOpen ? closeSearch() : openSearch();

                return;
            }

            if (!isOpen) {
return;
}

            if (e.key === 'Escape') {
                e.preventDefault();
                closeSearch();
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                moveSearch(1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                moveSearch(-1);
            } else if (e.key === 'Enter') {
                var active = overlay.querySelector('.search-item.active');

                if (active) {
                    e.preventDefault();
                    var title = active.getAttribute('data-search-title') || 'result';
                    closeSearch();
                    window.mock.toast('Opening ' + title, 'info');
                }
            }
        });

        document.querySelectorAll('.search-trigger').forEach(function (trigger) {
            trigger.addEventListener('click', openSearch);
        });
    }

    function buildShell() {
        var ctx = document.body.getAttribute('data-shell-context');

        if (!ctx || !SHELL_NAV[ctx]) {
return;
}

        var active = document.body.getAttribute('data-active-nav') || '';
        var crumbs = (document.body.getAttribute('data-crumbs') || '')
            .split('|')
            .map(function (s) {
                return s.trim();
            })
            .filter(Boolean);
        var userInitials = document.body.getAttribute('data-user') || 'WK';
        var userName =
            document.body.getAttribute('data-username') || 'Wanjiku Kamau';
        var property = document.body.getAttribute('data-property') || '';
        var bell = document.body.getAttribute('data-bell') || '';

        // Every shell page carries a breadcrumb. Single-level pages get a
        // contextual root so the trail never repeats the H1 verbatim.
        if (!crumbs.length) {
            var docTitle = (document.title || '').split('—')[0].trim();

            if (docTitle) {
crumbs = [docTitle];
}
        }

        if (crumbs.length === 1) {
            var root = ctx === 'central' ? 'Dashboard' : 'Overview';

            if (/^\/settings\//.test(location.pathname)) {
root = 'Settings';
}

            if (/^\/searcher\//.test(location.pathname)) {
root = 'Renter portal';
}

            var leaf = crumbs[0].replace(/\s+settings$/i, '');

            if (leaf.toLowerCase() !== root.toLowerCase()) {
                crumbs = [root, leaf];
            }
        }

        var crumbHtml = buildPageCrumbs(crumbs);

        var aside = document.createElement('aside');
        aside.className = 'mock-sidebar';
        aside.setAttribute('data-slot', 'sidebar');

        var chip = property
            ? '<button class="sb-prop-chip" type="button"><svg class="ic ic-sm"><use href="#i-building-2"></use></svg>' +
              property +
              '<svg class="ic ic-sm chev"><use href="#i-chevrons-up-down"></use></svg></button>'
            : '';

        var showAll =
            ctx === 'property' || ctx === 'organization'
                ? '<div class="sb-group sb-simple-only sb-show-all"><div class="sb-group-label">View</div>' +
                  '<button class="sb-item" type="button" data-toast="Switched to Pro view (PUT security-policy, mode=pro)"><svg class="ic"><use href="#i-sparkles"></use></svg>Show all features</button></div>' +
                  '<div class="sb-pro-suggest"><strong>Outgrowing the simple view?</strong> Your organization now has the shape for the full view — teams, reports and advanced tools.' +
                  '<div class="flex gap-2 mt-2"><button class="btn btn-sm btn-primary" type="button" data-toast="Switched to Pro view">Switch to Pro</button>' +
                  '<button class="btn btn-sm btn-ghost-inv" type="button" data-toast="Suggestion dismissed">Not now</button></div></div>'
                : '';

        aside.innerHTML =
            '<div class="sb-header"><span class="sb-logo-mark"><svg class="ic"><use href="#i-home"></use></svg></span>' +
            '<span class="sb-wordmark"><span class="mali">Mali</span><span class="manager">Manager</span></span></div>' +
            '<nav class="sb-scroll">' +
            chip +
            navHtml(ctx, active) +
            showAll +
            '</nav>' +
            '<div class="sb-footer"><div class="sb-user"><span class="avatar">' +
            userInitials +
            '</span><span>' +
            userName +
            '</span></div></div>';

        var main = document.createElement('main');
        main.className = 'mock-main';

        var topbar = document.createElement('header');
        topbar.className = 'mock-topbar';
        topbar.innerHTML =
            '<button class="icon-btn burger" type="button" data-burger aria-label="Open navigation"><svg class="ic"><use href="#i-menu"></use></svg></button>' +
            '<span class="topbar-spacer"></span>' +
            '<button class="search-trigger" type="button"><svg class="ic ic-sm"><use href="#i-search"></use></svg>Search pages, units, people…<kbd>⌘K</kbd></button>' +
            '<button class="icon-btn" type="button" data-tooltip="Notifications" aria-label="Notifications" data-toast="' +
            (bell ? bell + ' unread notifications' : 'No new notifications') +
            '" data-toast-kind="info"><svg class="ic"><use href="#i-bell"></use></svg>' +
            (bell ? '<span class="count">' + bell + '</span>' : '') +
            '</button>' +
            '<button class="icon-btn" type="button" data-tooltip="Account" aria-label="Account"><span class="avatar">' +
            userInitials +
            '</span></button>';

        var content = document.createElement('div');
        content.className = 'mock-content';
        main.appendChild(topbar);
        main.appendChild(content);

        var wrapper = document.createElement('div');
        wrapper.className = 'mock-body';
        wrapper.appendChild(aside);
        wrapper.appendChild(main);
        document.body.insertBefore(wrapper, document.body.firstChild);

        // Move everything the page authored (content, sheets, toolbar,
        // notes template) into the content region.
        Array.prototype.slice.call(document.body.children).forEach(function (el) {
            if (el !== wrapper) {
content.appendChild(el);
}
        });

        // Breadcrumbs live in the page, above the page title.
        if (crumbHtml) {
            content.insertAdjacentHTML('afterbegin', crumbHtml);
        }

        var scrim = document.createElement('div');
        scrim.className = 'backdrop';
        scrim.setAttribute('data-sidebar-scrim', '');
        document.body.appendChild(scrim);

        if (ctx === 'property' || ctx === 'organization') {
            var bar = document.createElement('nav');
            bar.className = 'bottom-bar';
            bar.setAttribute('aria-label', 'Primary');
            bar.innerHTML =
                '<button class="bb-item active" type="button"><svg class="ic"><use href="#i-home"></use></svg>Home</button>' +
                '<button class="bb-item" type="button"><svg class="ic"><use href="#i-building-2"></use></svg>Units</button>' +
                '<button class="bb-item" type="button"><svg class="ic"><use href="#i-banknote"></use></svg>Payments</button>' +
                '<button class="bb-item" type="button"><svg class="ic"><use href="#i-user-round"></use></svg>Occupants</button>' +
                '<button class="bb-item" type="button"><svg class="ic"><use href="#i-menu"></use></svg>More</button>';
            document.body.appendChild(bar);
        }

        // Deep link: ?sheet=sheet-add opens that sheet on load. Create, edit
        // and view live in sheets, so a link must be able to point at one
        // (the old /create and /{id} pages now redirect here).
        var wanted = new URLSearchParams(location.search).get('sheet');

        if (wanted) {
            var deepSheet = document.getElementById(wanted);

            if (deepSheet && deepSheet.classList.contains('sheet')) {
                deepSheet.classList.add('open');
                document.body.classList.add('sheet-open');
                var deepScrim = document.querySelector(
                    '.backdrop[data-sheet-scrim]'
                );

                if (deepScrim) {
deepScrim.classList.add('open');
}
            }
        }
    }

    /* ----------------------------------------------------------------------
       4. Sheets, dialogs, tabs, collapsibles, sidebar drawer
       ---------------------------------------------------------------------- */
    /* Close a sheet without the popover snapping to full-height on its way
       out. Popovers keep their anchored geometry while they fade, then clean
       up; a plain sheet just slides back. */
    function dismissSheet(sheetEl) {
        if (!sheetEl) {
return;
}

        var wasPop = sheetEl.classList.contains('sheet--pop');
        sheetEl.classList.remove('open');

        if (wasPop) {
            sheetEl.classList.add('sheet--closing');
            window.setTimeout(function () {
                if (sheetEl.classList.contains('open')) {
return;
}

                sheetEl.classList.remove('sheet--pop');
                sheetEl.removeAttribute('style');
                // Keep `sheet--closing` (opacity 0) until the next open so the
                // base sheet cannot flash while it slides back off-screen.
            }, 180);
        } else {
            sheetEl.classList.remove('sheet--pop');
            sheetEl.classList.remove('sheet--closing');
            sheetEl.removeAttribute('style');
        }

        if (!document.querySelector('.sheet.open')) {
            document.body.classList.remove('sheet-open');
        }

        var scrim = document.querySelector('.backdrop[data-sheet-scrim].open');

        if (scrim) {
            scrim.classList.remove('open');
            scrim.classList.remove('pop-scrim');
        }
    }

    function bindInteractions() {
        document.addEventListener('click', function (e) {
            var target;

            // Breadcrumb overflow: "first / … / last" with a dropdown.
            if ((target = e.target.closest('.crumb-more'))) {
                var menu = target.parentElement.querySelector('.crumb-menu');
                var wasOpen = !menu.hidden;
                document.querySelectorAll('.crumb-menu').forEach(function (m) {
                    m.hidden = true;
                });
                document.querySelectorAll('.crumb-more').forEach(function (b) {
                    b.setAttribute('aria-expanded', 'false');
                });

                if (!wasOpen) {
                    menu.hidden = false;
                    target.setAttribute('aria-expanded', 'true');
                }

                return;
            }

            if (!e.target.closest('.crumb-wrap')) {
                document.querySelectorAll('.crumb-menu').forEach(function (m) {
                    m.hidden = true;
                });
                document.querySelectorAll('.crumb-more').forEach(function (b) {
                    b.setAttribute('aria-expanded', 'false');
                });
            }

            if ((target = e.target.closest('[data-notes-open]'))) {
                openNotes();

                return;
            }

            if (e.target.closest('[data-notes-close]')) {
                closeNotes();

                return;
            }

            if ((target = e.target.closest('[data-sheet-open]'))) {
                var sheet = document.querySelector(
                    target.getAttribute('data-sheet-open')
                );

                if (sheet) {
                    // One overlay at a time: a view sheet's Edit action swaps
                    // itself for the form sheet instead of stacking.
                    document
                        .querySelectorAll('.sheet.open')
                        .forEach(function (other) {
                            if (other !== sheet) {
dismissSheet(other);
}
                        });
                    // Desktop filters open as a popover anchored to the
                    // filter button; phones/tablets keep the bottom sheet.
                    var isPop =
                        sheet.id === 'sheet-filters' &&
                        window.innerWidth >= 1024;
                    sheet.removeAttribute('style');
                    sheet.classList.remove('sheet--closing');
                    sheet.classList.toggle('sheet--pop', isPop);

                    if (isPop) {
                        var rect = target.getBoundingClientRect();
                        var popTop = Math.max(
                            12,
                            Math.min(rect.bottom + 8, window.innerHeight - 260)
                        );
                        sheet.style.setProperty('--pop-top', popTop + 'px');
                        sheet.style.setProperty(
                            '--pop-right',
                            Math.max(12, window.innerWidth - rect.right) + 'px'
                        );
                    }

                    sheet.classList.add('open');
                    document.body.classList.add('sheet-open');
                    var bd = document.querySelector('.backdrop[data-sheet-scrim]');

                    if (bd) {
                        bd.classList.add('open');
                        bd.classList.toggle('pop-scrim', isPop);
                    }
                }

                return;
            }

            if ((target = e.target.closest('[data-sheet-close]'))) {
                dismissSheet(target.closest('.sheet'));

                return;
            }

            if ((target = e.target.closest('[data-dialog-open]'))) {
                var dialog = document.querySelector(
                    target.getAttribute('data-dialog-open')
                );

                if (dialog) {
                    dialog.classList.add('open');
                    var bd3 = document.querySelector('.backdrop[data-dialog-scrim]');

                    if (bd3) {
bd3.classList.add('open');
}
                }

                return;
            }

            if ((target = e.target.closest('[data-dialog-close]'))) {
                var dlg = target.closest('.dialog');

                if (dlg) {
                    dlg.classList.remove('open');
                    var bd4 = document.querySelector('.backdrop[data-dialog-scrim].open');

                    if (bd4) {
bd4.classList.remove('open');
}
                }

                return;
            }

            if (e.target.closest('[data-dialog-scrim]')) {
                var dlgAll = document.querySelectorAll('.dialog.open');
                dlgAll.forEach(function (d) {
                    d.classList.remove('open');
                });
                var bd5 = e.target.closest('[data-dialog-scrim]');
                bd5.classList.remove('open');

                return;
            }

            // Clicking the dimmed backdrop closes any open sheet.
            if (e.target.matches('[data-sheet-scrim]')) {
                document.querySelectorAll('.sheet.open').forEach(function (s) {
                    dismissSheet(s);
                });
                e.target.classList.remove('open');
                e.target.classList.remove('pop-scrim');

                return;
            }

            if ((target = e.target.closest('[data-tab]'))) {
                var tabs = target.closest('[data-tabs]');
                var name = target.getAttribute('data-tab');
                tabs.querySelectorAll('[data-tab]').forEach(function (t) {
                    t.classList.toggle('active', t === target);
                });
                document
                    .querySelectorAll(
                        '[data-tab-panel][data-tabs-panel]' +
                        (tabs.getAttribute('data-tabs')
                            ? '="' + tabs.getAttribute('data-tabs') + '"'
                            : '')
                    )
                    .forEach(function (p) {
                        p.classList.toggle(
                            'hidden',
                            p.getAttribute('data-tab-panel') !== name
                        );
                    });

                return;
            }

            if ((target = e.target.closest('[data-collapse]'))) {
                var content = document.querySelector(
                    target.getAttribute('data-collapse')
                );

                if (content) {
content.classList.toggle('hidden');
}

                target.classList.toggle('open');

                return;
            }

            if ((target = e.target.closest('[data-burger]'))) {
                var sidebar = document.querySelector('.mock-sidebar');
                var scrim = document.querySelector('[data-sidebar-scrim]');
                var willOpen = !sidebar.classList.contains('open');
                sidebar.classList.toggle('open', willOpen);

                if (scrim) {
scrim.classList.toggle('open', willOpen);
}

                return;
            }

            if (e.target.closest('[data-sidebar-scrim]')) {
                document
                    .querySelector('.mock-sidebar')
                    .classList.remove('open');

                return;
            }

            if ((target = e.target.closest('[data-toast]'))) {
                var msg = target.getAttribute('data-toast');
                var kind = target.getAttribute('data-toast-kind') || 'success';
                toast(msg, kind);

                return;
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeNotes();
                document.querySelectorAll('.crumb-menu').forEach(function (m) {
                    m.hidden = true;
                });
                document.querySelectorAll('.crumb-more').forEach(function (b) {
                    b.setAttribute('aria-expanded', 'false');
                });
                document.querySelectorAll('.sheet.open').forEach(function (s) {
                    dismissSheet(s);
                });
                document
                    .querySelectorAll('.dialog.open')
                    .forEach(function (d) {
                        d.classList.remove('open');
                    });
                document.querySelectorAll('.backdrop.open').forEach(function (b) {
                    b.classList.remove('open');
                    b.classList.remove('pop-scrim');
                });
                var sb = document.querySelector('.mock-sidebar');

                if (sb) {
sb.classList.remove('open');
}
            }
        });

        // A popover is anchored to its button — close it rather than let it
        // drift when the viewport changes or the page scrolls.
        function closeOpenPopover() {
            var pop = document.querySelector('.sheet--pop.open');

            if (!pop) {
return;
}

            dismissSheet(pop);
        }
        window.addEventListener('resize', closeOpenPopover);
        window.addEventListener(
            'scroll',
            function (e) {
                var node = e.target;

                if (
                    node &&
                    node.closest &&
                    node.closest('.sheet--pop')
                ) {
                    return;
                }

                closeOpenPopover();
            },
            true
        );
    }

    /* ----------------------------------------------------------------------
       5. Toasts (role="status" for success/info, role="alert" for errors)
       ---------------------------------------------------------------------- */
    function toast(message, kind) {
        kind = kind || 'success';
        var stack = document.getElementById('mock-toast-stack');

        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'mock-toast-stack';
            stack.className = 'toast-stack';
            document.body.appendChild(stack);
        }

        var icons = {
            success: 'check-circle',
            danger: 'alert-triangle',
            info: 'info',
        };
        var el = document.createElement('div');
        el.className = 'toast toast-' + kind;
        el.setAttribute(
            'role',
            kind === 'danger' ? 'alert' : 'status'
        );
        el.innerHTML =
            '<svg class="ic"><use href="#i-' +
            (icons[kind] || 'info') +
            '"></use></svg><span>' +
            message +
            '</span>';
        stack.appendChild(el);
        var remove = function () {
            el.style.opacity = '0';
            el.style.transition = 'opacity 150ms ease-out';
            setTimeout(function () {
                el.remove();
            }, 180);
        };

        // 8s auto-dismiss for success/info; errors persist until dismissed
        if (kind !== 'danger') {
            setTimeout(remove, 8000);
        }

        el.addEventListener('click', remove);
    }

    window.mock = { toast: toast };

    /* ----------------------------------------------------------------------
       6. Init
       ---------------------------------------------------------------------- */
    function init() {
        injectSprite();
        buildShell();
        buildSearch();
        applyState();
        bindToggles();
        bindInteractions();
        bindSearch();
        buildNotesPanel();
        ensureBackdrop();
        buildToolbarToggle();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
