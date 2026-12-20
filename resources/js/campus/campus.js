document.addEventListener('DOMContentLoaded', () => {
    const shell = document.getElementById('campusShell');
    const sidebar = document.getElementById('campusSidebar');
    const toggle = document.getElementById('campusSidebarToggle');
    const overlay = document.getElementById('campusSidebarOverlay');

    if (!shell || !sidebar || !toggle || !overlay) {
        return;
    }

    const mobileQuery = window.matchMedia('(max-width: 767.98px)');
    const storageKey = 'edmaCampusSidebarCollapsed';

    const closeMobile = () => {
        sidebar.classList.remove('show');
        overlay.classList.remove('show');
        overlay.setAttribute('aria-hidden', 'true');
        overlay.setAttribute('tabindex', '-1');
        toggle.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
    };

    const openMobile = () => {
        sidebar.classList.add('show');
        overlay.classList.add('show');
        overlay.setAttribute('aria-hidden', 'false');
        overlay.removeAttribute('tabindex');
        toggle.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
    };

    const restoreDesktop = () => {
        const collapsed = localStorage.getItem(storageKey) === 'true';
        shell.classList.toggle('sidebar-collapsed', collapsed);
        toggle.setAttribute('aria-expanded', String(!collapsed));
    };

    toggle.addEventListener('click', () => {
        if (mobileQuery.matches) {
            sidebar.classList.contains('show') ? closeMobile() : openMobile();
            return;
        }

        shell.classList.toggle('sidebar-collapsed');
        const collapsed = shell.classList.contains('sidebar-collapsed');
        localStorage.setItem(storageKey, String(collapsed));
        toggle.setAttribute('aria-expanded', String(!collapsed));
    });

    overlay.addEventListener('click', closeMobile);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar.classList.contains('show')) {
            closeMobile();
            toggle.focus();
        }
    });

    mobileQuery.addEventListener('change', () => {
        closeMobile();
        if (!mobileQuery.matches) {
            restoreDesktop();
        }
    });

    if (mobileQuery.matches) {
        closeMobile();
    } else {
        restoreDesktop();
    }
});
