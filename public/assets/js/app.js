/*
 * GnozioTickets UI helpers (vanilla JS, no build step).
 * - Toasts: bottom-left, dismissable, auto-hide after 10 s with a countdown bar.
 * - Off-canvas panels: buttons with data-canvas-open="<id>", close with data-canvas-close or Esc.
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
            document.body.classList.remove('overflow-hidden');
            if (lastOpener) lastOpener.focus();
        }, 300);
    }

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
            document.querySelectorAll('[data-canvas]:not(.hidden)').forEach(closeCanvas);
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

    window.GT = { toast: showToast, openCanvas: openCanvas, closeCanvas: closeCanvas };
})();
