/*
 * Multi-step booking form (system/Views/booking/form.php). Vanilla JS, no build step.
 * - Shows one step at a time; steps and fields with data-visible-if follow the answers
 *   (GTConditions, shared with PHP). Hidden fields are disabled, so they are neither
 *   validated nor sent; the server drops them anyway.
 * - The number of attendee cards follows the room (data-persons), the quantity field or the
 *   ticket quantities (data-ticket-select: one card per ticket, labelled with its type).
 * - A package's data-restrict limits other choices (e.g. Love Offer: double room, double bed).
 * - The price comes from the server (POST data-quote-url), which also autosaves the draft.
 */
(function () {
    'use strict';

    var NAME = /^answers((?:\[[^\]]*\])+)$/;

    function parsePath(name) {
        var m = NAME.exec(name);
        if (!m) return null;
        return m[1].slice(1, -1).split('][');
    }

    function isOff(el) {
        return !!el.closest('[data-off]');
    }

    /** The answers as a nested object, from inputs that are currently in play. */
    function collect(form) {
        var out = {};
        Array.prototype.forEach.call(form.elements, function (input) {
            if (!input.name || isOff(input) || input.hasAttribute('data-restricted')) return;
            var path = parsePath(input.name);
            if (!path) return;
            if ((input.type === 'radio' || input.type === 'checkbox') && !input.checked) return;
            var multi = path[path.length - 1] === '';
            if (multi) path.pop();
            var node = out;
            for (var i = 0; i < path.length - 1; i++) {
                node[path[i]] = node[path[i]] || {};
                node = node[path[i]];
            }
            var key = path[path.length - 1];
            var value = input.type === 'checkbox' && !multi ? '1' : input.value;
            if (multi) (node[key] = node[key] || []).push(value);
            else node[key] = value;
        });
        return out;
    }

    function setOff(el, off) {
        if (el.hasAttribute('data-off') === off) return; // touch the DOM only on change
        if (off) {
            el.setAttribute('data-off', '');
            el.classList.add('hidden');
        } else {
            el.removeAttribute('data-off');
            el.classList.remove('hidden');
        }
    }

    function Booking(form) {
        this.form = form;
        this.current = null;
        this.timer = null;
        this.seq = 0;
        this.attendeesEl = form.querySelector('[data-attendees]');
        var self = this;

        form.addEventListener('input', function (e) { self.changed(e); });
        form.addEventListener('change', function (e) { self.changed(e); });
        form.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'submit') {
                e.preventDefault();
                if (e.target.closest('[data-field]') && e.target.closest('[data-field]').querySelector('[data-apply-code]')) self.quoteSoon(0);
                else if (!self.isLast()) self.next();
            }
        });
        form.addEventListener('click', function (e) {
            if (e.target.closest('[data-step-next]')) { e.preventDefault(); self.next(); }
            if (e.target.closest('[data-step-back]')) { e.preventDefault(); self.go(self.index() - 1); }
            if (e.target.closest('[data-apply-code]')) { e.preventDefault(); self.quoteSoon(0); }
            if (e.target.closest('[data-apply-access]')) {
                // Hidden ticket types are rendered by the server only once the code is known.
                e.preventDefault();
                var code = e.target.closest('[data-field]').querySelector('input[name$="_code]"]').value.trim();
                var url = new URL(window.location.href);
                url.searchParams.set('access', code);
                window.location.href = url.toString();
            }
            var tab = e.target.closest('[data-step-tab]');
            if (tab && tab.hasAttribute('data-done')) self.go(self.steps().indexOf(form.querySelector('[data-step="' + tab.getAttribute('data-step-tab') + '"]')));
        });
        form.addEventListener('submit', function (e) {
            if (!self.isLast() || !self.validateStep()) {
                e.preventDefault();
                e.stopImmediatePropagation();
                if (!self.isLast()) self.next();
            }
        }, true);

        this.update();
        var firstError = form.querySelector('[data-error-for]');
        var start = firstError ? firstError.closest('[data-step]') : form.querySelector('[data-step="' + form.getAttribute('data-start-step') + '"]');
        var steps = this.steps();
        this.go(start && steps.indexOf(start) !== -1 ? steps.indexOf(start) : 0, true);
        if (firstError) {
            var input = firstError.closest('[data-field]').querySelector('input, select, textarea');
            if (input) input.focus();
        }
        this.quoteSoon(0);
    }

    Booking.prototype.changed = function (e) {
        var t = e.target;
        var textual = /^(text|email|tel|search|date)$/.test(t.type || '') || t.tagName === 'TEXTAREA';
        // A text box's "change" (on blur) adds nothing to its "input" events, and re-rendering
        // then would move the page under the finger that is tapping the next button.
        if (e.type === 'change' && textual) return;
        this.update();
        // Typing in a text box re-quotes after a pause; choices re-quote at once.
        var typing = e.type === 'input' && textual;
        if (typing && !t.closest('[data-apply-code]')) {
            this.quoteSoon(1200);
        } else if (e.type === 'change' || t.type === 'number') {
            this.quoteSoon(250);
        }
    };

    /** Re-evaluate every condition, the attendee count and package restrictions. */
    Booking.prototype.update = function () {
        var form = this.form;
        for (var pass = 0; pass < 3; pass++) {
            var answers = collect(form);
            this.restrict(answers);
            answers = collect(form);
            var count = this.attendeeCount(answers);
            form.querySelectorAll('[data-attendee]').forEach(function (card) {
                setOff(card, Number(card.getAttribute('data-attendee')) >= count);
            });
            var cards = answers.attendees || {};
            form.querySelectorAll('[data-visible-if]').forEach(function (el) {
                var cond;
                try { cond = JSON.parse(el.getAttribute('data-visible-if')); } catch (err) { return; }
                var card = el.closest('[data-attendee]');
                var self = card ? (cards[card.getAttribute('data-attendee')] || {}) : null;
                if (card && card === el) {
                    // per-person add-on row: shown only if the card is in range and the rule passes
                    if (Number(card.getAttribute('data-attendee')) >= count) return;
                }
                setOff(el, !window.GTConditions.evaluate(cond, answers, self));
            });
        }
        Array.prototype.forEach.call(form.elements, function (input) {
            if (input.name && input.name.indexOf('answers[') === 0) {
                input.disabled = isOff(input) || input.hasAttribute('data-restricted');
            }
        });
        this.labelAttendees();
        this.renderNav();
    };

    Booking.prototype.attendeeCount = function (answers) {
        if (!this.attendeesEl) return 1;
        var sources = JSON.parse(this.attendeesEl.getAttribute('data-count-from') || '[]');
        for (var i = 0; i < sources.length; i++) {
            var holder = this.form.querySelector('[data-field="' + sources[i] + '"]');
            if (!holder || isOff(holder)) continue;
            if (holder.hasAttribute('data-ticket-select')) {
                var total = this.ticketTypes(holder).length;
                if (total >= 1) return Math.min(total, 50);
                continue;
            }
            var checked = holder.querySelector('input[type="radio"]:checked[data-persons]');
            if (checked) return Math.max(1, Number(checked.getAttribute('data-persons')));
            var number = holder.querySelector('input[type="number"]');
            if (number && /^\d+$/.test(number.value) && Number(number.value) >= 1) {
                var max = Number(number.getAttribute('max') || 50);
                return Math.min(Number(number.value), max);
            }
        }
        return Math.max(1, Number(this.attendeesEl.getAttribute('data-min') || 1));
    };

    /** One entry per ticket chosen, in form order: the type's label. */
    Booking.prototype.ticketTypes = function (holder) {
        var out = [];
        holder.querySelectorAll('[data-ticket-type]').forEach(function (row) {
            var input = row.querySelector('input[type="number"]');
            var n = input && !input.disabled && /^\d+$/.test(input.value) ? Math.min(Number(input.value), 50) : 0;
            for (var i = 0; i < n; i++) out.push(row.getAttribute('data-ticket-label'));
        });
        return out;
    };

    Booking.prototype.restrict = function (answers) {
        var form = this.form;
        form.querySelectorAll('[data-restricted]').forEach(function (input) { input.removeAttribute('data-restricted'); });
        var pkg = form.querySelector('input[data-restrict]:checked');
        if (!pkg || isOff(pkg)) return;
        var rules = JSON.parse(pkg.getAttribute('data-restrict'));
        Object.keys(rules).forEach(function (field) {
            var allowed = [].concat(rules[field]).map(String);
            var inputs = form.querySelectorAll('input[name="answers[' + field + ']"]');
            var open = [];
            inputs.forEach(function (input) {
                if (allowed.indexOf(input.value) === -1) {
                    input.setAttribute('data-restricted', '');
                    input.checked = false;
                } else {
                    open.push(input);
                }
            });
            if (open.length === 1 && !open[0].checked) open[0].checked = true;
        });
    };

    /** Per-person add-on rows say whose answer they are; ticket cards say which ticket they are. */
    Booking.prototype.labelAttendees = function () {
        var form = this.form;
        var tickets = form.querySelector('[data-ticket-select]');
        if (tickets) {
            var types = this.ticketTypes(tickets);
            form.querySelectorAll('[data-attendees] [data-attendee]').forEach(function (card) {
                var of = card.querySelector('[data-ticket-of]');
                if (of) of.textContent = types[Number(card.getAttribute('data-attendee'))] ? '· ' + types[Number(card.getAttribute('data-attendee'))] : '';
            });
        }
        form.querySelectorAll('[data-field] [data-attendee]').forEach(function (row) {
            var legend = row.querySelector('legend > span, label');
            if (!legend) return;
            if (!legend.hasAttribute('data-base')) legend.setAttribute('data-base', legend.firstChild ? legend.firstChild.textContent : '');
            var i = row.getAttribute('data-attendee');
            var nameInput = form.querySelector('[data-attendees] [data-attendee="' + i + '"] input[autocomplete="name"]');
            var name = nameInput ? nameInput.value.trim() : '';
            if (legend.firstChild) legend.firstChild.textContent = legend.getAttribute('data-base') + (name ? ' · ' + name : '');
        });
    };

    Booking.prototype.steps = function () {
        return Array.prototype.slice.call(this.form.querySelectorAll('[data-step]')).filter(function (s) { return !s.hasAttribute('data-off'); });
    };

    Booking.prototype.index = function () {
        return Math.max(0, this.steps().indexOf(this.current));
    };

    Booking.prototype.isLast = function () {
        var steps = this.steps();
        return this.current === steps[steps.length - 1];
    };

    Booking.prototype.go = function (i, initial) {
        var steps = this.steps();
        i = Math.max(0, Math.min(i, steps.length - 1));
        this.current = steps[i];
        this.form.querySelectorAll('[data-step]').forEach(function (s, n) { s.hidden = s !== steps[i]; });
        var stepInput = this.form.querySelector('[data-step-input]');
        if (stepInput && this.current) stepInput.value = this.current.getAttribute('data-step');
        this.renderNav();
        if (!initial && this.form.getAttribute('data-preview') !== '1') {
            var top = this.form.getBoundingClientRect().top + window.scrollY - 16;
            if (window.scrollY > top) window.scrollTo({ top: top, behavior: 'smooth' });
            var heading = this.current && this.current.querySelector('h2');
            if (heading) { heading.setAttribute('tabindex', '-1'); heading.focus({ preventScroll: true }); }
        }
        if (!initial) this.quoteSoon(0);
    };

    Booking.prototype.validateStep = function () {
        if (!this.current) return true;
        var fields = this.current.querySelectorAll('input, select, textarea');
        for (var i = 0; i < fields.length; i++) {
            if (!fields[i].disabled && !fields[i].checkValidity()) {
                fields[i].reportValidity();
                return false;
            }
        }
        return true;
    };

    Booking.prototype.next = function () {
        if (this.validateStep()) this.go(this.index() + 1);
    };

    Booking.prototype.renderNav = function () {
        if (!this.current) return;
        var steps = this.steps();
        var current = this.index();
        var shown = 0;
        var self = this;
        this.form.querySelectorAll('[data-step-tab]').forEach(function (tab) {
            var step = self.form.querySelector('[data-step="' + tab.getAttribute('data-step-tab') + '"]');
            var n = steps.indexOf(step);
            if (n === -1) return;
            shown++;
            tab.querySelector('[data-step-number]').textContent = String(shown);
            tab.classList.toggle('text-gray-900', n === current);
            tab.classList.toggle('font-semibold', n === current);
            tab.classList.toggle('text-gray-500', n !== current);
            tab.classList.toggle('cursor-pointer', n < current);
            if (n < current) tab.setAttribute('data-done', ''); else tab.removeAttribute('data-done');
            if (n === current) tab.setAttribute('aria-current', 'step'); else tab.removeAttribute('aria-current');
        });
        var last = current === steps.length - 1;
        this.form.querySelector('[data-step-back]').classList.toggle('invisible', current === 0);
        this.form.querySelector('[data-step-next]').classList.toggle('hidden', last);
        this.form.querySelector('[data-step-submit]').classList.toggle('hidden', !last);
    };

    Booking.prototype.quoteSoon = function (delay) {
        var self = this;
        clearTimeout(this.timer);
        this.timer = setTimeout(function () { self.quote(); }, delay);
    };

    Booking.prototype.quote = function () {
        var form = this.form;
        var url = form.getAttribute('data-quote-url');
        if (!url) return;
        var seq = ++this.seq;
        var self = this;
        fetch(url, {
            method: 'POST',
            body: new FormData(form),
            headers: { Accept: 'application/json' },
            credentials: 'same-origin'
        }).then(function (r) {
            return r.headers.get('Content-Type') && r.headers.get('Content-Type').indexOf('json') !== -1 ? r.json() : null;
        }).then(function (data) {
            if (data && seq === self.seq && data.summary_html !== undefined) self.show(data);
        }).catch(function () { /* offline: keep the last price */ });
    };

    Booking.prototype.show = function (data) {
        var form = this.form;
        form.querySelectorAll('[data-summary], [data-summary-copy]').forEach(function (el) { el.innerHTML = data.summary_html; });
        var total = form.querySelector('[data-bar-total]');
        if (total) total.textContent = data.has_package ? data.total : '–';
        var due = form.querySelector('[data-bar-due]');
        if (due) due.textContent = data.has_package ? data.due_now : '–';
        var dueWrap = form.querySelector('[data-bar-due-wrap]');
        if (dueWrap) dueWrap.classList.toggle('invisible', data.payment.mode !== 'deposit');

        var p = data.payment;
        var full = form.querySelector('[data-pay="full"]');
        var deposit = form.querySelector('[data-pay="deposit"]');
        if (full && deposit) {
            full.classList.toggle('hidden', !p.full_allowed);
            deposit.classList.toggle('hidden', !p.deposit_allowed);
            full.querySelector('input').disabled = !p.full_allowed;
            deposit.querySelector('input').disabled = !p.deposit_allowed;
            var fullAmount = form.querySelector('[data-pay-amount="full"]');
            var depAmount = form.querySelector('[data-pay-amount="deposit"]');
            if (fullAmount) fullAmount.textContent = p.full;
            if (depAmount) depAmount.textContent = p.deposit || '';
            var want = p.mode;
            var radio = form.querySelector('[data-pay="' + want + '"] input');
            if (radio && !radio.checked) radio.checked = true;
            var info = form.querySelector('[data-deposit-info]');
            if (info) {
                info.classList.toggle('hidden', p.mode !== 'deposit');
                var bal = info.querySelector('[data-deposit-balance]');
                if (bal) bal.textContent = p.balance_text;
            }
        }

        var codeInput = form.querySelector('[data-apply-code]');
        if (codeInput) {
            var holder = codeInput.closest('[data-field]');
            var entered = holder.querySelector('input').value.trim() !== '';
            var err = holder.querySelector('[data-code-error]');
            var ok = holder.querySelector('[data-code-ok]');
            err.textContent = data.code_errors.join(' ');
            err.classList.toggle('hidden', !entered || data.code_errors.length === 0);
            ok.textContent = data.codes.length ? (ok.getAttribute('data-text') || '✓ ') + data.codes.join(', ') : '';
            ok.classList.toggle('hidden', !entered || data.codes.length === 0);
            var stale = holder.querySelector('[data-error-for]');
            if (stale && entered) stale.remove();
        }
    };

    function init(root) {
        (root || document).querySelectorAll('form[data-booking]').forEach(function (form) {
            if (!form.__booking) form.__booking = new Booking(form);
        });
    }

    window.GTBooking = { init: init };
    document.addEventListener('DOMContentLoaded', function () { init(document); });
})();
