/*
 * GnozioTickets UI helpers (vanilla JS, no build step).
 * - Toasts: bottom-left, dismissable, auto-hide after 10 s with a countdown bar.
 * - Off-canvas panels: buttons with data-canvas-open="<id>", close with data-canvas-close or Esc.
 * - data-email-preview="<url>" (admin): show a sent email in the #email-preview panel.
 * - data-toggle="<id>": show/hide an element (filter panels).
 * - form[data-confirm]: ask before submitting (deletes).
 * - data-copy="<id>": copy the value (or text) of element <id>; data-copied="<text>" shows briefly.
 * - form[data-busy="<text>"]: after submit, disable its buttons and show <text> (long actions).
 * - data-repeater: add/remove/move rows; new rows come from a <template> whose names hold __INDEX__.
 * - data-embed: replace a placeholder with an iframe on click (videos load only on demand).
 * - data-sortable="<text>": reorder its [data-sort-item] children by dragging a [data-sort-handle]
 *   (mouse or touch) or with [data-sort-move="prev|next"] buttons; <text> is a toast shown after
 *   the first change. Hidden inputs inside the items keep the new order for the form.
 * - data-lightbox: open gallery images in a <dialog id="lightbox">.
 * - data-poll-status="<url>": while a payment is being confirmed, ask <url> every few seconds and
 *   reload the page once the status changes (gives up after about two minutes).
 * Inline scripts and onclick attributes are blocked by the Content-Security-Policy; use data attributes.
 */
(function () {
    'use strict';

    var TOAST_MS = 10000;
    var TOAST_COLOURS = {
        success: 'bg-green-600',
        error: 'bg-red-600',
        warning: 'bg-amber-600',
        info: 'bg-gray-800'
    };

    function showToast(message, type) {
        var container = document.getElementById('toast-container');
        var template = document.getElementById('toast-template');
        if (!container || !template) return;

        var toast = template.content.firstElementChild.cloneNode(true);
        toast.classList.add(TOAST_COLOURS[type] || TOAST_COLOURS.info);
        toast.querySelector('[data-toast-message]').textContent = message;
        container.appendChild(toast);

        var bar = toast.querySelector('[data-toast-bar]');
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                bar.style.transition = 'width ' + TOAST_MS + 'ms linear';
                bar.style.width = '0%';
            });
        });
        var timer = setTimeout(function () { toast.remove(); }, TOAST_MS);
        toast.querySelector('[data-toast-close]').addEventListener('click', function () {
            clearTimeout(timer);
            toast.remove();
        });
    }

    var lastOpener = null;

    function openCanvas(id, opener) {
        var canvas = document.getElementById(id);
        if (!canvas) return;
        lastOpener = opener || null;
        canvas.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                canvas.querySelector('[data-canvas-overlay]').classList.replace('opacity-0', 'opacity-100');
                canvas.querySelector('[data-canvas-panel]').classList.replace('translate-x-full', 'translate-x-0');
            });
        });
        var focusTarget = canvas.querySelector('[data-canvas-panel] button, [data-canvas-panel] a, [data-canvas-panel] input');
        if (focusTarget) focusTarget.focus();
    }

    function closeCanvas(canvas) {
        if (!canvas || canvas.classList.contains('hidden')) return;
        canvas.querySelector('[data-canvas-overlay]').classList.replace('opacity-100', 'opacity-0');
        canvas.querySelector('[data-canvas-panel]').classList.replace('translate-x-0', 'translate-x-full');
        setTimeout(function () {
            canvas.classList.add('hidden');
            if (!document.querySelector('[data-canvas]:not(.hidden)')) document.body.classList.remove('overflow-hidden');
            if (lastOpener) lastOpener.focus();
        }, 300);
    }

    // Email preview (admin): load the stored copy into the panel's sandboxed iframe.
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-email-preview]');
        if (!button) return;
        event.preventDefault();
        event.stopPropagation();
        var canvas = document.getElementById('email-preview');
        if (!canvas) return;
        canvas.querySelector('[data-email-preview-frame]').src = button.getAttribute('data-email-preview');
        var subject = button.getAttribute('data-email-subject');
        if (subject) canvas.querySelector('#email-preview-title').textContent = subject;
        openCanvas('email-preview', button);
    });

    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-canvas-open]');
        if (opener) {
            event.preventDefault();
            openCanvas(opener.getAttribute('data-canvas-open'), opener);
            return;
        }
        var closer = event.target.closest('[data-canvas-close]');
        if (closer) {
            closeCanvas(closer.closest('[data-canvas]'));
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            // Only the top panel (the email preview opens over a booking's panel).
            var open = document.querySelectorAll('[data-canvas]:not(.hidden)');
            if (open.length) closeCanvas(open[open.length - 1]);
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        var container = document.getElementById('toast-container');
        if (!container) return;
        try {
            JSON.parse(container.getAttribute('data-flash') || '[]').forEach(function (f) {
                showToast(f.message, f.type);
            });
        } catch (e) { /* ignore malformed flash data */ }
    });

    // ---- filter panels and other show/hide toggles
    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('[data-toggle]');
        if (!toggle) return;
        var target = document.getElementById(toggle.getAttribute('data-toggle'));
        if (!target) return;
        var hidden = target.classList.toggle('hidden');
        toggle.setAttribute('aria-expanded', hidden ? 'false' : 'true');
        if (!hidden) {
            var first = target.querySelector('input, select');
            if (first) first.focus();
        }
    });

    // ---- confirm before submit
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form.hasAttribute('data-confirm') && !window.confirm(form.getAttribute('data-confirm'))) {
            event.preventDefault();
            return;
        }
        if (form.hasAttribute('data-busy')) {
            form.querySelectorAll('button[type="submit"], button:not([type])').forEach(function (button) {
                button.disabled = true;
                button.textContent = form.getAttribute('data-busy');
            });
        }
    });

    document.addEventListener('focusin', function (event) {
        if (event.target.matches('[data-select-on-focus]')) event.target.select();
    });

    // ---- copy to clipboard
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-copy]');
        if (!button) return;
        var target = document.getElementById(button.getAttribute('data-copy'));
        if (!target) return;
        var text = 'value' in target ? target.value : target.textContent;
        var done = function () {
            var label = button.textContent;
            button.textContent = button.getAttribute('data-copied') || '✓';
            setTimeout(function () { button.textContent = label; }, 2000);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else if (target.select) {
            target.select();
            document.execCommand('copy');
            done();
        }
    });

    // ---- repeaters
    var repeaterCounter = 0;
    document.addEventListener('click', function (event) {
        var add = event.target.closest('[data-repeater-add]');
        if (add) {
            var repeater = add.closest('[data-repeater]');
            var template = repeater.querySelector('template[data-repeater-template]');
            var html = template.innerHTML.replace(/__INDEX__/g, 'n' + Date.now() + (repeaterCounter++));
            var wrapper = document.createElement('div');
            wrapper.innerHTML = html.trim();
            var row = wrapper.firstElementChild;
            repeater.querySelector('[data-repeater-list]').appendChild(row);
            var input = row.querySelector('input, textarea');
            if (input) input.focus();
            return;
        }
        var remove = event.target.closest('[data-repeater-remove]');
        if (remove) {
            remove.closest('[data-repeater-row]').remove();
            return;
        }
        // Moving rows is enough: PHP keeps the posted order and the server re-indexes the rows.
        var move = event.target.closest('[data-repeater-move]');
        if (move) {
            var current = move.closest('[data-repeater-row]');
            var up = move.getAttribute('data-repeater-move') === 'up';
            var other = up ? current.previousElementSibling : current.nextElementSibling;
            if (!other) return;
            current.parentNode.insertBefore(current, up ? other : other.nextElementSibling);
            move.focus();
        }
    });

    // ---- click-to-load embeds (video)
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-embed]');
        if (!button) return;
        var iframe = document.createElement('iframe');
        iframe.src = button.getAttribute('data-embed');
        iframe.title = button.getAttribute('data-embed-title') || '';
        iframe.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
        iframe.allowFullscreen = true;
        iframe.className = 'h-full w-full';
        button.replaceWith(iframe);
    });

    // ---- gallery lightbox
    var lightboxItems = [];
    var lightboxIndex = 0;
    function showLightbox(index) {
        var dialog = document.getElementById('lightbox');
        if (!dialog || !lightboxItems.length) return;
        lightboxIndex = (index + lightboxItems.length) % lightboxItems.length;
        var item = lightboxItems[lightboxIndex];
        var img = dialog.querySelector('[data-lightbox-img]');
        img.src = item.getAttribute('data-lightbox');
        img.alt = item.getAttribute('data-lightbox-alt') || '';
        if (!dialog.open) dialog.showModal();
    }
    document.addEventListener('click', function (event) {
        var item = event.target.closest('[data-lightbox]');
        if (item) {
            lightboxItems = Array.prototype.slice.call(document.querySelectorAll('[data-lightbox]'));
            showLightbox(lightboxItems.indexOf(item));
            return;
        }
        if (event.target.closest('[data-lightbox-prev]')) showLightbox(lightboxIndex - 1);
        if (event.target.closest('[data-lightbox-next]')) showLightbox(lightboxIndex + 1);
        if (event.target.id === 'lightbox') event.target.close(); // click on the backdrop
    });
    document.addEventListener('keydown', function (event) {
        var dialog = document.getElementById('lightbox');
        if (!dialog || !dialog.open) return;
        if (event.key === 'ArrowLeft') showLightbox(lightboxIndex - 1);
        if (event.key === 'ArrowRight') showLightbox(lightboxIndex + 1);
    });

    var poller = document.querySelector('[data-poll-status]');
    if (poller && window.fetch) {
        var pollUrl = poller.getAttribute('data-poll-status');
        var startStatus = poller.getAttribute('data-status');
        var tries = 0;
        var poll = function () {
            tries++;
            fetch(pollUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (data && data.status && data.status !== startStatus) {
                        window.location.replace(window.location.pathname);
                    } else if (tries < 40) {
                        setTimeout(poll, 3000);
                    } else {
                        poller.setAttribute('data-timed-out', '');
                        var late = document.querySelector('[data-poll-late]');
                        if (late) late.classList.remove('hidden');
                    }
                })
                .catch(function () { if (tries < 40) setTimeout(poll, 5000); });
        };
        setTimeout(poll, 2000);
    }

    // ---- sortable lists (drag and drop with pointer events, so it also works on touch screens)
    function sortChanged(list) {
        if (list.hasAttribute('data-sort-dirty')) return;
        list.setAttribute('data-sort-dirty', '');
        if (list.getAttribute('data-sortable')) showToast(list.getAttribute('data-sortable'), 'info');
    }

    document.addEventListener('click', function (event) {
        var move = event.target.closest('[data-sort-move]');
        if (!move) return;
        var item = move.closest('[data-sort-item]');
        var list = item.closest('[data-sortable]');
        if (move.getAttribute('data-sort-move') === 'prev') {
            if (!item.previousElementSibling) return;
            list.insertBefore(item, item.previousElementSibling);
        } else {
            if (!item.nextElementSibling) return;
            list.insertBefore(item.nextElementSibling, item);
        }
        move.focus();
        sortChanged(list);
    });

    document.addEventListener('pointerdown', function (event) {
        var handle = event.target.closest('[data-sort-handle]');
        if (!handle || event.button !== 0) return;
        var item = handle.closest('[data-sort-item]');
        var list = item.closest('[data-sortable]');
        event.preventDefault();
        var startOrder = Array.prototype.indexOf.call(list.children, item);
        item.classList.add('opacity-50', 'ring-2', 'ring-gray-400');
        document.body.classList.add('select-none');

        function onMove(e) {
            var under = document.elementFromPoint(e.clientX, e.clientY);
            var target = under && under.closest('[data-sort-item]');
            if (!target || target === item || target.parentNode !== list) return;
            var items = Array.prototype.slice.call(list.children);
            list.insertBefore(item, items.indexOf(target) > items.indexOf(item) ? target.nextElementSibling : target);
        }
        function onUp() {
            document.removeEventListener('pointermove', onMove);
            document.removeEventListener('pointerup', onUp);
            document.removeEventListener('pointercancel', onUp);
            item.classList.remove('opacity-50', 'ring-2', 'ring-gray-400');
            document.body.classList.remove('select-none');
            if (Array.prototype.indexOf.call(list.children, item) !== startOrder) sortChanged(list);
        }
        document.addEventListener('pointermove', onMove);
        document.addEventListener('pointerup', onUp);
        document.addEventListener('pointercancel', onUp);
    });

    window.GT = { toast: showToast, openCanvas: openCanvas, closeCanvas: closeCanvas };
})();
