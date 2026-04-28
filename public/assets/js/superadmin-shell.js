(function () {
    'use strict';

    function setupResponsiveSidebar() {
        var sidebar = document.getElementById('saSidebar');
        var toggle = document.getElementById('saSidebarToggle');
        var closeButton = document.getElementById('saSidebarClose');
        var overlay = document.getElementById('saSidebarOverlay');
        var lastFocusedNode = null;

        if (!sidebar || !toggle || !closeButton || !overlay) {
            return;
        }

        var mobileBreakpoint = 1080;

        function isMobileLayout() {
            return window.innerWidth <= mobileBreakpoint;
        }

        function syncExpandedState(expanded) {
            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            overlay.setAttribute('aria-hidden', expanded ? 'false' : 'true');
        }

        function openSidebar() {
            if (!isMobileLayout()) {
                return;
            }
            lastFocusedNode = document.activeElement;
            document.body.classList.add('sa-sidebar-open');
            syncExpandedState(true);
            closeButton.focus();
        }

        function closeSidebar() {
            document.body.classList.remove('sa-sidebar-open');
            syncExpandedState(false);
            if (lastFocusedNode && typeof lastFocusedNode.focus === 'function') {
                lastFocusedNode.focus();
            }
        }

        toggle.addEventListener('click', function () {
            if (document.body.classList.contains('sa-sidebar-open')) {
                closeSidebar();
                return;
            }
            openSidebar();
        });

        closeButton.addEventListener('click', closeSidebar);
        overlay.addEventListener('click', closeSidebar);

        Array.prototype.slice.call(sidebar.querySelectorAll('.sa-link')).forEach(function (link) {
            link.addEventListener('click', function () {
                if (isMobileLayout()) {
                    closeSidebar();
                }
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && document.body.classList.contains('sa-sidebar-open')) {
                closeSidebar();
                toggle.focus();
            }
        });

        window.addEventListener('resize', function () {
            if (!isMobileLayout()) {
                closeSidebar();
            }
        });

        syncExpandedState(false);
    }

    if (document.body) {
        setupResponsiveSidebar();
    }
})();
