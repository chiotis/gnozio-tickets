/*
 * Admin bookings table (docs/ADMIN_BOOKINGS.md). Vanilla JS; the page works without it, except
 * the side panel, which is loaded as an HTML fragment.
 * - data-autosubmit (select): submit its form on change; data-autosubmit-delay (input): after typing stops.
 * - Row selection with a bulk bar; "select all N matching" sends all=1 with the filter.
 * - Clicking a row (or data-open-booking) loads its side panel; j/k move between rows, Esc closes.
 * - data-tab-button / data-tab-panel: tabs inside the panel.
 * - data-reveal: ask the server for a masked ID number (admins; every look is logged).
 * - data-width / data-height: bar sizes in % (inline styles are blocked by the CSP).
 * - Bulk email: show the custom fields and a live preview with the first booking's merge fields.
 */
(function () {
    'use strict';

    function sizeBars(root) {
        root.querySelectorAll('[data-width]').forEach(function (el) { el.style.width = el.getAttribute('data-width') + '%'; });
        root.querySelectorAll('[data-height]').forEach(function (el) { el.style.height = el.getAttribute('data-height') + '%'; });
    }
    sizeBars(document);

    // ---- auto-submitting filters and search
    document.addEventListener('change', function (event) {
        if (event.target.matches('select[data-autosubmit]')) event.target.form.submit();
    });
    var typingTimer = null;
    document.addEventListener('input', function (event) {
        var el = event.target;
        if (!el.matches('[data-autosubmit-delay]')) return;
        clearTimeout(typingTimer);
        typingTimer = setTimeout(function () { el.form.submit(); }, parseInt(el.getAttribute('data-autosubmit-delay'), 10) || 400);
    });
    var search = document.querySelector('[data-autosubmit-delay]');
    if (search && search.value) {
        search.focus();
        search.setSelectionRange(search.value.length, search.value.length);
    }

    // ---- selection and bulk bar
    var root = document.querySelector('[data-bookings]');
    var bar = document.querySelector('[data-bulk-bar]');
    function rowChecks() { return Array.prototype.slice.call(document.querySelectorAll('[data-row-check]')); }
    function updateBar() {
        if (!bar) return;
        var n = rowChecks().filter(function (c) { return c.checked; }).length;
        var all = bar.querySelector('[data-bulk-all]');
        if (n === 0) all.value = '';
        bar.classList.toggle('hidden', n === 0);
        bar.classList.toggle('flex', n > 0);
        var count = bar.querySelector('[data-bulk-count]');
        if (all.value === '1') return;
        count.textContent = (n === 1 ? count.getAttribute('data-template-one') : count.getAttribute('data-template')).replace(':count', n);
        var selectAll = bar.querySelector('[data-bulk-select-all]');
        if (selectAll) selectAll.classList.toggle('hidden', n !== rowChecks().length);
    }
    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-select-all]')) {
            rowChecks().forEach(function (c) { c.checked = event.target.checked; });
            updateBar();
        } else if (event.target.matches('[data-row-check]')) {
            updateBar();
        }
    });
    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-bulk-select-all]');
        if (!btn) return;
        bar.querySelector('[data-bulk-all]').value = '1';
        bar.querySelector('[data-bulk-count]').textContent = btn.getAttribute('data-label-all');
        btn.classList.add('hidden');
    });

    // ---- side panel
    var panel = document.getElementById('booking-panel');
    var currentId = null;

    function tabTo(container, name) {
        container.querySelectorAll('[data-tab-button]').forEach(function (b) {
            var on = b.getAttribute('data-tab-button') === name;
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            b.classList.toggle('border-gray-900', on);
            b.classList.toggle('text-gray-900', on);
            b.classList.toggle('border-transparent', !on);
            b.classList.toggle('text-gray-500', !on);
        });
        container.querySelectorAll('[data-tab-panel]').forEach(function (p) {
            p.classList.toggle('hidden', p.getAttribute('data-tab-panel') !== name);
        });
    }

    function openBooking(id, tab) {
        if (!panel || !root) return;
        currentId = String(id);
        var body = panel.querySelector('[data-panel-body]');
        var title = panel.querySelector('[data-panel-title]');
        var url = root.getAttribute('data-panel-url').replace('__ID__', encodeURIComponent(id))
            + '?return=' + encodeURIComponent(root.getAttribute('data-return')) + (tab ? '&tab=' + encodeURIComponent(tab) : '');
        body.setAttribute('aria-busy', 'true');
        if (panel.classList.contains('hidden') && window.GT) window.GT.openCanvas('booking-panel');
        document.querySelectorAll('[data-booking-row]').forEach(function (r) {
            r.classList.toggle('bg-amber-50', r.getAttribute('data-booking-row') === currentId);
        });
        fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
            .then(function (html) {
                if (currentId !== String(id)) return;
                body.innerHTML = html;
                body.removeAttribute('aria-busy');
                var info = body.querySelector('[data-panel-root]');
                title.textContent = info ? info.getAttribute('data-ref') : '';
                sizeBars(body);
                body.scrollTop = 0;
            })
            .catch(function () {
                body.innerHTML = '';
                var p = document.createElement('p');
                p.className = 'p-6 text-sm text-red-700';
                p.textContent = body.getAttribute('data-error');
                body.appendChild(p);
            });
    }

    function step(delta) {
        var rows = Array.prototype.slice.call(document.querySelectorAll('[data-booking-row]'));
        var i = rows.findIndex(function (r) { return r.getAttribute('data-booking-row') === currentId; });
        var next = rows[i + delta];
        if (next) {
            var active = panel.querySelector('[data-tab-button][aria-selected="true"]');
            openBooking(next.getAttribute('data-booking-row'), active ? active.getAttribute('data-tab-button') : null);
            next.scrollIntoView({ block: 'nearest' });
        }
    }

    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-open-booking]');
        if (opener) {
            event.preventDefault();
            openBooking(opener.getAttribute('data-open-booking'), opener.getAttribute('data-open-tab'));
            return;
        }
        var row = event.target.closest('[data-booking-row]');
        if (row && !event.target.closest('a, button, input, select, label, textarea')) {
            openBooking(row.getAttribute('data-booking-row'));
            return;
        }
        var tab = event.target.closest('[data-tab-button]');
        if (tab) {
            tabTo(tab.closest('[data-panel-root]') || document, tab.getAttribute('data-tab-button'));
            return;
        }
        if (event.target.closest('[data-panel-next]')) step(1);
        if (event.target.closest('[data-panel-prev]')) step(-1);

        var reveal = event.target.closest('[data-reveal]');
        if (reveal) {
            var holder = reveal.closest('[data-panel-root]');
            fetch(reveal.getAttribute('data-reveal'), {
                method: 'POST', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-Token': holder.getAttribute('data-csrf') }
            }).then(function (r) { return r.json(); }).then(function (data) {
                var box = reveal.parentElement;
                var id = box.querySelector('[data-reveal-id]');
                var birth = box.querySelector('[data-reveal-birth]');
                if (id) id.textContent = data.value || '–';
                if (birth) birth.textContent = data.birth_date || '–';
                var card = reveal.closest('form') || box;
                Object.keys(data.answers || {}).forEach(function (fid) {
                    card.querySelectorAll('[data-reveal-answer]').forEach(function (el) {
                        if (el.getAttribute('data-reveal-answer') === fid) el.textContent = data.answers[fid] || '–';
                    });
                });
                var edit = box.querySelector('[data-reveal-edit]');
                if (edit) { edit.classList.remove('hidden'); edit.classList.add('grid'); }
                reveal.remove();
            });
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!panel || panel.classList.contains('hidden')) return;
        if (event.target.closest('input, textarea, select, [contenteditable]')) return;
        if (event.key === 'j') step(1);
        if (event.key === 'k') step(-1);
    });

    if (root && root.getAttribute('data-open')) {
        openBooking(root.getAttribute('data-open'), root.getAttribute('data-tab'));
        // Keep the URL clean, so a reload does not reopen the panel.
        if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.delete('open');
            url.searchParams.delete('tab');
            window.history.replaceState(null, '', url.toString());
        }
    }

    // ---- bulk email: custom fields and live preview
    var template = document.querySelector('[data-email-template]');
    if (template) {
        var custom = document.querySelector('[data-custom-email]');
        var bodyField = document.querySelector('[data-merge-body]');
        var preview = document.querySelector('[data-merge-preview]');
        var fields = preview ? JSON.parse(preview.getAttribute('data-fields') || '{}') : {};
        var render = function () {
            if (!preview) return;
            var text = bodyField.value;
            Object.keys(fields).forEach(function (k) { text = text.split(k).join(fields[k]); });
            preview.textContent = text;
        };
        var toggle = function () {
            var on = template.value === 'custom';
            custom.classList.toggle('hidden', !on);
            custom.querySelectorAll('input, textarea').forEach(function (el) { el.required = on; });
            render();
        };
        template.addEventListener('change', toggle);
        if (bodyField) bodyField.addEventListener('input', render);
        toggle();
    }
})();
