(function () {
    'use strict';
    var menu = document.querySelector('.admin-menu');
    var desktop = window.matchMedia('(min-width: 1024px)');
    function adaptMenu() {
        if (menu) menu.open = desktop.matches;
    }
    adaptMenu();
    desktop.addEventListener('change', adaptMenu);
    var current = window.location.pathname.replace(/\/$/, '');
    document.querySelectorAll('[data-admin-nav]').forEach(function (link) {
        var target = new URL(link.href).pathname.replace(/\/$/, '');
        if (current === target || current.indexOf(target + '/') === 0) {
            link.setAttribute('aria-current', 'page');
        }
    });
    document.querySelectorAll('.admin-main .table-wrap').forEach(function (table) {
        if (table.scrollWidth > table.clientWidth) {
            table.tabIndex = 0;
            table.setAttribute('role', 'region');
            table.setAttribute('aria-label', 'Tableau défilant horizontalement');
        }
    });
}());
