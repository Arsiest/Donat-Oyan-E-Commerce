/**
 * Donat Oyan - Gemini AI Style Collapsible Sidebar Controller
 * Features:
 * - Desktop collapse/expand toggle with smooth transition
 * - Mobile off-canvas drawer toggle
 * - LocalStorage persistence across page navigation
 * - Ctrl + B keyboard shortcut
 * - Window resize dispatch for charts & tables
 */

function toggleAdminSidebar() {
    if (window.innerWidth <= 768) {
        document.body.classList.toggle('sidebar-mobile-open');
    } else {
        document.body.classList.toggle('sidebar-collapsed');
        var isCollapsed = document.body.classList.contains('sidebar-collapsed');
        try {
            localStorage.setItem('donat_sidebar_collapsed', isCollapsed ? 'true' : 'false');
        } catch(e) {}

        // Dispatch window resize event so Chart.js canvases or dynamic tables adapt their width smoothly
        setTimeout(function() {
            window.dispatchEvent(new Event('resize'));
        }, 300);
    }
}

// Close mobile sidebar on pressing Escape or clicking outside
document.addEventListener('keydown', function(e) {
    // Ctrl + B / Cmd + B shortcut (Gemini / modern IDE style)
    if ((e.ctrlKey || e.metaKey) && (e.key === 'b' || e.key === 'B')) {
        e.preventDefault();
        toggleAdminSidebar();
    }
    // Escape closes mobile drawer
    if (e.key === 'Escape' && document.body.classList.contains('sidebar-mobile-open')) {
        document.body.classList.remove('sidebar-mobile-open');
    }
});

// Sync initial DOM state on load
document.addEventListener('DOMContentLoaded', function() {
    try {
        if (localStorage.getItem('donat_sidebar_collapsed') === 'true' && window.innerWidth > 768) {
            document.body.classList.add('sidebar-collapsed');
        }
    } catch(e) {}
    document.documentElement.classList.remove('sidebar-preload-collapsed');
});

/**
 * Toggle Accordion / Sub-menu in Admin Sidebar
 */
function toggleSidebarGroup(groupId) {
    if (document.body.classList.contains('sidebar-collapsed')) {
        toggleAdminSidebar(); // Otomatis expand sidebar saat sub-menu di-klik
        setTimeout(function() {
            var grp = document.getElementById(groupId);
            if (grp) grp.classList.add('open');
        }, 150);
        return;
    }
    var grp = document.getElementById(groupId);
    if (grp) {
        grp.classList.toggle('open');
    }
}

