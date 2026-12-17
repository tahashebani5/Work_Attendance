/* Small helpers for the dashboard pages (no build step needed). */
(function () {
    'use strict';

    // Mobile: open / close the sidebar.
    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-nav-toggle]')) {
            document.body.classList.toggle('nav-open');
        } else if (document.body.classList.contains('nav-open') && !e.target.closest('.sidebar')) {
            document.body.classList.remove('nav-open');
        }
    });

    // <form data-confirm="..."> asks before sending.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var submitter = e.submitter;
        var message = (submitter && submitter.dataset.confirm) || form.dataset.confirm;
        if (message && !window.confirm(message)) {
            e.preventDefault();
            return;
        }
        // Avoid double sending.
        if (submitter && !form.hasAttribute('data-no-lock')) {
            setTimeout(function () { submitter.setAttribute('disabled', 'disabled'); }, 0);
        }
    });

    // Rows that open a page: <tr data-href="...">
    document.addEventListener('click', function (e) {
        var row = e.target.closest('tr[data-href]');
        if (row && !e.target.closest('a, button, input, select, label, form')) {
            window.location = row.dataset.href;
        }
    });

    // Dialogs: <button data-open="id"> / <button data-close>
    document.addEventListener('click', function (e) {
        var opener = e.target.closest('[data-open]');
        if (opener) {
            var dlg = document.getElementById(opener.dataset.open);
            if (dlg && dlg.showModal) { dlg.showModal(); }
        }
        var closer = e.target.closest('[data-close]');
        if (closer) {
            var d = closer.closest('dialog');
            if (d) { d.close(); }
        }
    });

    // "Select all" checkbox: <input type=checkbox data-check-all="name">
    document.addEventListener('change', function (e) {
        var all = e.target.closest('[data-check-all]');
        if (all) {
            document.querySelectorAll('input[type=checkbox][name="' + all.dataset.checkAll + '"]').forEach(function (c) {
                c.checked = all.checked;
            });
        }
        // Selected count for bulk actions.
        var counter = document.querySelector('[data-selected-count]');
        if (counter) {
            var n = document.querySelectorAll('input[type=checkbox][name="employee_ids[]"]:checked').length;
            counter.textContent = n;
            document.querySelectorAll('[data-needs-selection]').forEach(function (b) { b.disabled = n === 0; });
        }
    });

    // Auto refresh (dashboard): <input type=checkbox data-auto-refresh="60">
    var auto = document.querySelector('[data-auto-refresh]');
    if (auto) {
        var key = 'dash-auto-refresh';
        try { auto.checked = localStorage.getItem(key) !== '0'; } catch (err) { /* private mode */ }
        var timer = null;
        var arm = function () {
            clearTimeout(timer);
            if (auto.checked) {
                timer = setTimeout(function () { window.location.reload(); }, parseInt(auto.dataset.autoRefresh, 10) * 1000);
            }
        };
        auto.addEventListener('change', function () {
            try { localStorage.setItem(key, auto.checked ? '1' : '0'); } catch (err) { /* ignore */ }
            arm();
        });
        arm();
    }

    // Flash messages fade after a while.
    setTimeout(function () {
        document.querySelectorAll('.alert.ok[data-fade]').forEach(function (a) {
            a.style.transition = 'opacity .4s'; a.style.opacity = '0';
            setTimeout(function () { a.remove(); }, 450);
        });
    }, 6000);
})();
