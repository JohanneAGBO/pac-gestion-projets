document.addEventListener('DOMContentLoaded', function () {

    // ===== Sidebar Search =====
    const sidebarSearch = document.getElementById('sidebarSearch');
    if (sidebarSearch) {
        sidebarSearch.addEventListener('input', function () {
            const q = this.value.toLowerCase().trim();
            document.querySelectorAll('.sidebar-nav .sidebar-link').forEach(function (link) {
                const label = link.querySelector('.s-label')?.textContent.toLowerCase() || '';
                link.style.display = (q === '' || label.includes(q)) ? '' : 'none';
            });
        });
    }

    // ===== Mobile Sidebar Toggle =====
    const toggler = document.getElementById('sidebarToggler');
    const sidebar = document.querySelector('.sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    function openSidebar() {
        sidebar?.classList.add('open');
        overlay?.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeSidebar() {
        sidebar?.classList.remove('open');
        overlay?.classList.remove('active');
        document.body.style.overflow = '';
    }

    toggler?.addEventListener('click', openSidebar);
    overlay?.addEventListener('click', closeSidebar);

});
