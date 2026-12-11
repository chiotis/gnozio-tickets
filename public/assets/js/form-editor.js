/*
 * Admin booking form editor: re-renders the preview as the YAML changes (debounced),
 * and shows schema errors with their paths. The preview is a live booking form (booking.js)
 * priced by the server, but it saves nothing.
 */
(function () {
    'use strict';

    function init(root) {
        var source = root.querySelector('[data-form-source]');
        var textarea = source.querySelector('textarea');
        var preview = root.querySelector('[data-form-preview]');
        var errors = root.querySelector('[data-form-errors]');
        var list = root.querySelector('[data-form-error-list]');
        var at = root.querySelector('[data-preview-at]');
        var timer = null;
        var seq = 0;

        function refresh() {
            var mine = ++seq;
            var body = new FormData();
            body.append('_csrf', source.querySelector('input[name="_csrf"]').value);
            body.append('yaml', textarea.value);
            body.append('at', at.value);
            fetch(root.getAttribute('data-preview-url'), { method: 'POST', body: body, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (mine !== seq) return;
                    list.innerHTML = '';
                    (data.errors || []).forEach(function (msg) {
                        var li = document.createElement('li');
                        li.textContent = msg;
                        list.appendChild(li);
                    });
                    errors.classList.toggle('hidden', !data.errors || data.errors.length === 0);
                    if (data.ok) {
                        preview.innerHTML = data.html;
                        window.GTBooking.init(preview);
                    }
                })
                .catch(function () { /* keep the last preview */ });
        }

        function soon() {
            clearTimeout(timer);
            timer = setTimeout(refresh, 600);
        }

        textarea.addEventListener('input', soon);
        at.addEventListener('change', soon);
        textarea.addEventListener('keydown', function (e) {
            if (e.key === 'Tab' && !e.shiftKey) {
                e.preventDefault();
                var s = textarea.selectionStart;
                textarea.setRangeText('  ', s, textarea.selectionEnd, 'end');
                soon();
            }
        });
        refresh();
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-form-editor]').forEach(init);
    });
})();
