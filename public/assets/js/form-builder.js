/*
 * Visual booking form builder (ADR 0013, docs/BOOKING_FORM.md §9).
 *
 * The form is kept as the same object the YAML describes. The outline (steps and their blocks)
 * is drawn from it; the off-canvas panel edits one step, block or the settings in place. Keys
 * the builder has no control for stay in the object untouched. Saving posts the object as JSON
 * and the server writes the YAML. The preview is the real booking form rendered by the server.
 */
(function () {
    'use strict';

    var S = {};          // translated strings (fb.* without the prefix)
    var state = null;    // { form, templates, errors, dirty }
    var ui = {};         // DOM references
    var panelTarget = null; // function that redraws the panel body
    var previewTimer = null;
    var previewSeq = 0;
    var drag = null;
    var justAdded = null;    // the item added last: its editor opens

    var FIELD_TYPES = ['text', 'textarea', 'email', 'phone', 'date', 'number', 'select', 'radio', 'checkbox',
        'yes_no', 'country', 'id_document', 'info', 'terms'];
    var BLOCK_TYPES = ['occupancy_select', 'option_select', 'addon', 'attendees', 'discount_code', 'payment_option',
        'summary'].concat(FIELD_TYPES);
    var CHOICE_TYPES = ['package_select', 'occupancy_select', 'option_select', 'select', 'radio'];

    // ------------------------------------------------------------------ small helpers

    function t(key, params) {
        var s = S[key] || key;
        Object.keys(params || {}).forEach(function (k) { s = s.split(':' + k).join(params[k]); });
        return s;
    }

    function h(tag, attrs, children) {
        var el = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            var v = attrs[k];
            if (v === null || v === undefined || v === false) return;
            if (k === 'class') el.className = v;
            else if (k === 'text') el.textContent = v;
            else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
            else if (k === 'value') el.value = v;
            else if (k === 'checked') el.checked = !!v;
            else el.setAttribute(k, v === true ? '' : v);
        });
        (children || []).forEach(function (c) {
            if (c === null || c === undefined || c === false) return;
            el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
        });
        return el;
    }

    function isMap(v) { return v !== null && typeof v === 'object' && !Array.isArray(v); }

    function trText(v) {
        if (isMap(v)) return v[state.locale] || v.en || v.el || '';
        return v === null || v === undefined ? '' : String(v);
    }

    function money(cents) {
        if (typeof cents !== 'number') return '';
        var v = cents / 100;
        var s = cents % 100 === 0 ? String(v) : v.toFixed(2);
        return (state.locale === 'el' ? s.replace('.', ',') : s) + ' ' + (state.form.currency === 'EUR' || !state.form.currency ? '€' : state.form.currency);
    }

    function uniqueId(base, taken) {
        var id = base, n = 2;
        while (taken.indexOf(id) !== -1) id = base + '_' + n++;
        return id;
    }

    function move(list, from, to) {
        if (to < 0 || to >= list.length || from === to) return;
        var item = list.splice(from, 1)[0];
        list.splice(to, 0, item);
    }

    function clone(v) { return JSON.parse(JSON.stringify(v)); }

    /** Every id used by a top-level or option-level field (ids must be unique across the form). */
    function allIds() {
        var ids = [];
        (state.form.steps || []).forEach(function (step) {
            ids.push(step.id);
            (step.blocks || []).forEach(function (b) {
                ids.push(b.id);
                (b.options || []).forEach(function (o) {
                    (isMap(o) && Array.isArray(o.fields) ? o.fields : []).forEach(function (f) { ids.push(f.id); });
                });
            });
        });
        return ids;
    }

    /** Fields a condition, a restriction or count_from can refer to: [{ id, type, options: [ids] }]. */
    function choiceFields() {
        var out = [];
        function add(f) {
            if (!isMap(f) || !f.id) return;
            var opts = null;
            if (Array.isArray(f.options)) opts = f.options.map(function (o) { return isMap(o) ? String(o.id) : String(o); });
            if (f.type === 'yes_no' || (f.type === 'addon' && (f.input || 'yes_no') === 'yes_no')) opts = ['yes', 'no'];
            if (f.type === 'payment_option') opts = ['full', 'deposit'];
            out.push({ id: f.id, type: f.type, options: opts, label: trText(f.label) || f.id });
        }
        (state.form.steps || []).forEach(function (step) {
            (step.blocks || []).forEach(function (b) {
                if (b.type === 'ticket_select') { out.push({ id: b.id, type: b.type, options: null, label: trText(b.label) || b.id }); return; }
                add(b);
                (b.options || []).forEach(function (o) {
                    (isMap(o) && Array.isArray(o.fields) ? o.fields : []).forEach(add);
                });
            });
        });
        return out;
    }

    function packages() {
        var pk = null;
        (state.form.steps || []).forEach(function (s) {
            (s.blocks || []).forEach(function (b) { if (b.type === 'package_select') pk = b; });
        });
        return pk && Array.isArray(pk.options) ? pk.options : [];
    }

    /** The form's main product block: packages, or ticket types for a ticket sale. */
    function hasProductBlock() {
        return (state.form.steps || []).some(function (s) {
            return (s.blocks || []).some(function (b) { return b.type === 'package_select' || b.type === 'ticket_select'; });
        });
    }

    function isProduct(b) { return b.type === 'package_select' || b.type === 'ticket_select'; }

    // ------------------------------------------------------------------ change tracking

    function changed(redrawPanel) {
        state.dirty = true;
        ui.dirty.classList.remove('hidden');
        drawOutline();
        if (redrawPanel && panelTarget) redrawPanelKeepScroll();
        clearTimeout(previewTimer);
        previewTimer = setTimeout(refreshPreview, 700);
    }

    /** Redraw the panel after a structural change, keeping which sections were open. */
    function redrawPanelKeepScroll() {
        var scroller = ui.panelBody.parentNode;
        var top = scroller.scrollTop;
        var open = Array.prototype.map.call(ui.panelBody.querySelectorAll('details'), function (d) { return d.open; });
        ui.panelBody.innerHTML = '';
        panelTarget();
        ui.panelBody.querySelectorAll('details').forEach(function (d, i) {
            if (i < open.length && !d.hasAttribute('data-new')) d.open = open[i];
        });
        scroller.scrollTop = top;
    }

    // ------------------------------------------------------------------ inputs

    var INPUT = 'block w-full rounded-md border border-gray-300 px-2.5 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-400';
    var LABEL = 'block text-xs font-medium text-gray-700';
    var HELP = 'mt-1 text-xs text-gray-500';

    function wrap(label, control, help) {
        return h('label', { class: 'block space-y-1' }, [
            h('span', { class: LABEL, text: label }), control, help ? h('span', { class: HELP + ' block', text: help }) : null
        ]);
    }

    function text(obj, key, label, opts) {
        opts = opts || {};
        var input = h('input', { type: 'text', class: INPUT + (opts.mono ? ' font-mono' : ''), value: obj[key] === undefined || obj[key] === null ? '' : String(obj[key]),
            placeholder: opts.placeholder || null, oninput: function () {
                var v = input.value.trim();
                if (opts.id) v = v.toLowerCase().replace(/[^a-z0-9_]/g, '_');
                if (v === '' && !opts.keepEmpty) delete obj[key]; else obj[key] = v;
                changed(false);
            }, onchange: opts.redraw ? function () { changed(true); } : null });
        return wrap(label, input, opts.help);
    }

    function idInput(obj, label) {
        return text(obj, 'id', label || t('id'), { id: true, mono: true, keepEmpty: true, help: t('id_help'), redraw: true });
    }

    /** A { el, en } text: two inputs. Equal values are stored as one plain string. */
    function tr(obj, key, label, opts) {
        opts = opts || {};
        var cur = obj[key];
        var vals = isMap(cur) ? { el: cur.el || '', en: cur.en || '' } : { el: cur ? String(cur) : '', en: cur ? String(cur) : '' };
        function store() {
            if (vals.el === '' && vals.en === '') delete obj[key];
            else if (vals.el === vals.en && !isMap(cur)) obj[key] = vals.el;
            else obj[key] = { el: vals.el, en: vals.en };
            changed(false);
        }
        function one(lang) {
            var attrs = { class: INPUT, value: vals[lang], 'aria-label': label + ' (' + lang.toUpperCase() + ')', oninput: function (e) { vals[lang] = e.target.value; store(); } };
            var input = opts.multiline ? h('textarea', Object.assign({ rows: 3 }, attrs)) : h('input', Object.assign({ type: 'text' }, attrs));
            return h('div', { class: 'flex items-start gap-1.5' }, [h('span', { class: 'mt-2 w-6 shrink-0 text-xs font-semibold text-gray-400', text: lang.toUpperCase() }), input]);
        }
        return h('div', { class: 'space-y-1' }, [h('span', { class: LABEL, text: label }), one('el'), one('en'), opts.help ? h('p', { class: HELP, text: opts.help }) : null]);
    }

    function moneyInput(obj, key, label, opts) {
        opts = opts || {};
        var cur = obj[key];
        var input = h('input', { type: 'text', inputmode: 'decimal', class: INPUT + ' text-right', placeholder: opts.placeholder || '0,00',
            value: typeof cur === 'number' ? (cur / 100).toFixed(2).replace('.', state.locale === 'el' ? ',' : '.').replace(/[.,]00$/, '') : '',
            oninput: function () {
                var raw = input.value.trim().replace(/\s/g, '');
                if (raw === '') { if (opts.required) obj[key] = 0; else delete obj[key]; changed(false); return; }
                raw = raw.replace(/\.(?=\d{3}(\D|$))/g, '').replace(',', '.');
                var n = Number(raw);
                if (!isFinite(n) || n < 0) { input.classList.add('border-red-500'); return; }
                input.classList.remove('border-red-500');
                obj[key] = Math.round(n * 100);
                changed(false);
            } });
        return wrap(label, h('div', { class: 'flex items-center gap-1' }, [input, h('span', { class: 'text-sm text-gray-500', text: state.form.currency === 'EUR' ? '€' : (state.form.currency || '') })]), opts.help);
    }

    function intInput(obj, key, label, opts) {
        opts = opts || {};
        var input = h('input', { type: 'number', min: opts.min === undefined ? null : String(opts.min), step: '1', class: INPUT,
            value: typeof obj[key] === 'number' ? String(obj[key]) : '', placeholder: opts.placeholder || null,
            oninput: function () {
                if (input.value === '') { if (opts.nullable) obj[key] = null; else delete obj[key]; }
                else obj[key] = parseInt(input.value, 10);
                changed(false);
            } });
        return wrap(label, input, opts.help);
    }

    function check(obj, key, label, opts) {
        opts = opts || {};
        var dflt = opts.dflt === true;
        var cur = obj[key] === undefined ? dflt : obj[key] === true;
        var input = h('input', { type: 'checkbox', class: 'h-4 w-4 rounded border-gray-300', checked: cur, onchange: function () {
            if (input.checked === dflt && !opts.keep) delete obj[key]; else obj[key] = input.checked;
            changed(!!opts.redraw);
        } });
        return h('label', { class: 'flex items-start gap-2 text-sm text-gray-800' }, [input, h('span', {}, [label, opts.help ? h('span', { class: HELP + ' block', text: opts.help }) : null])]);
    }

    function choose(obj, key, label, options, opts) {
        opts = opts || {};
        var cur = obj[key] === undefined ? (opts.dflt || '') : String(obj[key]);
        var select = h('select', { class: INPUT, onchange: function () {
            if (select.value === '' || (opts.dflt !== undefined && select.value === opts.dflt && !opts.keep)) delete obj[key];
            else obj[key] = select.value;
            changed(!!opts.redraw);
        } }, options.map(function (o) {
            return h('option', { value: o[0], text: o[1], selected: o[0] === cur ? 'selected' : null });
        }));
        return wrap(label, select, opts.help);
    }

    /** Date (YYYY-MM-DD) or date and time (YYYY-MM-DDTHH:MM:SS) in the form's timezone. */
    function dateInput(obj, key, label, opts) {
        opts = opts || {};
        var cur = typeof obj[key] === 'string' ? obj[key] : '';
        var input = h('input', { type: opts.time ? 'datetime-local' : 'date', class: INPUT, value: opts.time ? cur.slice(0, 16) : cur.slice(0, 10),
            onchange: function () {
                var v = input.value;
                if (v === '') { if (opts.nullable) obj[key] = null; else delete obj[key]; }
                else obj[key] = opts.time ? v.slice(0, 16) + (v.slice(11, 16) === '23:59' ? ':59' : ':00') : v;
                changed(false);
            } });
        return wrap(label, input, opts.help);
    }

    function quotaSelect(obj, key) {
        var names = Object.keys(state.form.quotas || {});
        if (!names.length && !obj[key || 'quota']) return h('p', { class: HELP, text: t('quota_none_defined') });
        return choose(obj, key || 'quota', t('quota'), [['', t('quota_unlimited')]].concat(names.map(function (n) {
            return [n, n + ' (' + state.form.quotas[n] + ')'];
        })), { help: t('quota_help') });
    }

    function grid(children, cols) {
        return h('div', { class: 'grid gap-3 ' + (cols === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2') }, children);
    }

    function section(title, children, open) {
        return h('details', { class: 'group rounded-lg border border-gray-200', open: open === false ? null : true }, [
            h('summary', { class: 'cursor-pointer select-none px-3 py-2 text-sm font-semibold text-gray-900' }, [title]),
            h('div', { class: 'space-y-3 border-t border-gray-100 px-3 py-3' }, children)
        ]);
    }

    function smallBtn(label, onclick, title, danger) {
        return h('button', { type: 'button', class: 'rounded px-1.5 py-0.5 text-sm ' + (danger ? 'text-red-600 hover:bg-red-50' : 'text-gray-500 hover:bg-gray-100 hover:text-gray-900'),
            title: title || null, 'aria-label': title || label, onclick: function (e) { e.preventDefault(); onclick(); } }, [label]);
    }

    function addBtn(label, onclick) {
        return h('button', { type: 'button', class: 'rounded-md border border-dashed border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:border-gray-400 hover:bg-gray-50',
            onclick: function (e) { e.preventDefault(); onclick(); } }, ['+ ' + label]);
    }

    /**
     * A list of items, each collapsible with up/down/delete. render(item, i) returns the body;
     * title(item) the one-line summary; make() a new item.
     */
    function listEditor(list, opts) {
        var box = h('div', { class: 'space-y-2' });
        list.forEach(function (item, i) {
            var head = h('summary', { class: 'flex cursor-pointer select-none items-center gap-2 px-3 py-2 text-sm' }, [
                h('span', { class: 'min-w-0 flex-1 truncate font-medium text-gray-900', text: opts.title(item, i) }),
                smallBtn('↑', function () { move(list, i, i - 1); changed(true); }, t('move_up')),
                smallBtn('↓', function () { move(list, i, i + 1); changed(true); }, t('move_down')),
                opts.copy ? smallBtn('⧉', function () { list.splice(i + 1, 0, opts.copy(item)); changed(true); }, t('duplicate')) : null,
                smallBtn('✕', function () { list.splice(i, 1); changed(true); }, t('remove'), true)
            ]);
            var isNew = item === justAdded;
            box.appendChild(h('details', { class: 'rounded-lg border border-gray-200 bg-white', open: isNew ? true : null, 'data-new': isNew ? true : null }, [
                head, h('div', { class: 'space-y-3 border-t border-gray-100 px-3 py-3' }, opts.render(item, i))
            ]));
        });
        box.appendChild(addBtn(opts.addLabel, function () {
            var item = opts.make();
            list.push(item);
            if (opts.onAdd) opts.onAdd(list);
            justAdded = item;
            changed(true);
        }));
        return box;
    }

    // ------------------------------------------------------------------ conditions

    /** "Show this only when…": always / one of / not one of / filled / advanced (JSON). */
    function conditionEditor(obj, key, label) {
        key = key || 'visible_if';
        var cond = obj[key];
        var mode = 'always', field = '', values = [];
        if (cond !== undefined && cond !== null) {
            mode = 'advanced';
            if (isMap(cond) && typeof cond.field === 'string') {
                var ops = Object.keys(cond).filter(function (k) { return k !== 'field'; });
                if (ops.length === 1) {
                    var op = ops[0], v = cond[op];
                    field = cond.field;
                    if (op === 'eq' || op === 'in') { mode = 'in'; values = op === 'eq' ? [String(v)] : (Array.isArray(v) ? v.map(String) : []); }
                    if (op === 'ne' || op === 'not_in') { mode = 'not_in'; values = op === 'ne' ? [String(v)] : (Array.isArray(v) ? v.map(String) : []); }
                    if (op === 'filled' && cond.filled === true) mode = 'filled';
                    if (['eq', 'in', 'ne', 'not_in', 'filled'].indexOf(op) === -1) mode = 'advanced';
                }
            }
        }
        var fields = choiceFields().filter(function (f) { return f.id !== obj.id; });
        var box = h('div', { class: 'space-y-2 rounded-lg bg-gray-50 p-3' });

        function store() {
            if (mode === 'always') delete obj[key];
            else if (mode === 'filled') obj[key] = { field: field, filled: true };
            else if (mode === 'in' || mode === 'not_in') {
                if (values.length === 1) obj[key] = mode === 'in' ? { field: field, eq: values[0] } : { field: field, ne: values[0] };
                else obj[key] = mode === 'in' ? { field: field, in: values.slice() } : { field: field, not_in: values.slice() };
            }
            changed(false);
        }

        function draw() {
            box.innerHTML = '';
            box.appendChild(h('span', { class: LABEL, text: label || t('cond.label') }));
            var modeSel = h('select', { class: INPUT, onchange: function () {
                mode = modeSel.value;
                if (mode !== 'always' && mode !== 'advanced' && !field && fields.length) field = fields[0].id;
                if (mode === 'advanced') obj[key] = obj[key] || (field ? { field: field, filled: true } : { all: [] });
                else store();
                draw();
            } }, [['always', t('cond.always')], ['in', t('cond.in')], ['not_in', t('cond.not_in')], ['filled', t('cond.filled')], ['advanced', t('cond.advanced')]].map(function (o) {
                return h('option', { value: o[0], text: o[1], selected: o[0] === mode ? 'selected' : null });
            }));
            box.appendChild(modeSel);
            if (mode === 'advanced') {
                var area = h('textarea', { rows: 4, class: INPUT + ' font-mono text-xs', value: JSON.stringify(obj[key]) });
                area.addEventListener('input', function () {
                    try { obj[key] = JSON.parse(area.value); area.classList.remove('border-red-500'); changed(false); }
                    catch (e) { area.classList.add('border-red-500'); }
                });
                box.appendChild(area);
                box.appendChild(h('p', { class: HELP, text: t('cond.advanced_help') }));
                return;
            }
            if (mode === 'always') return;
            var fieldSel = h('select', { class: INPUT, onchange: function () { field = fieldSel.value; values = []; store(); draw(); } },
                [h('option', { value: '', text: '—' })].concat(fields.map(function (f) {
                    return h('option', { value: f.id, text: f.label + ' (' + f.id + ')', selected: f.id === field ? 'selected' : null });
                })));
            box.appendChild(fieldSel);
            if (mode === 'filled') return;
            var info = fields.filter(function (f) { return f.id === field; })[0];
            if (info && info.options) {
                box.appendChild(h('div', { class: 'flex flex-wrap gap-x-4 gap-y-1' }, info.options.map(function (o) {
                    var c = h('input', { type: 'checkbox', class: 'h-4 w-4 rounded border-gray-300', checked: values.indexOf(o) !== -1, onchange: function () {
                        if (c.checked) values.push(o); else values = values.filter(function (x) { return x !== o; });
                        store();
                    } });
                    return h('label', { class: 'flex items-center gap-1.5 text-sm' }, [c, o]);
                })));
            } else {
                var vi = h('input', { type: 'text', class: INPUT, value: values.join(', '), placeholder: t('cond.values'), oninput: function () {
                    values = vi.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
                    store();
                } });
                box.appendChild(vi);
            }
        }
        draw();
        return box;
    }

    // ------------------------------------------------------------------ block editors

    function typeName(type) { return t('type.' + type); }

    function priceSummary(b) {
        var price = b.price || 0;
        if (b.type === 'addon') return price === 0 ? t('free') : '+' + money(price) + (b.per === 'person' ? ' / ' + t('per.person') : '');
        if (b.type === 'package_select') return t('n_packages', { n: (b.options || []).length });
        if (b.type === 'ticket_select') return t('n_ticket_types', { n: (b.options || []).length });
        if (Array.isArray(b.options)) return t('n_options', { n: b.options.length });
        if (b.type === 'attendees') return t('n_fields', { n: (b.fields || []).length });
        return '';
    }

    function commonTop(b, opts) {
        opts = opts || {};
        var out = [grid([idInput(b), h('div', { class: 'pt-5 text-xs text-gray-500', text: typeName(b.type) })])];
        if (b.type === 'info') {
            out.push(tr(b, 'text', t('info_text'), { multiline: true }));
            out.push(choose(b, 'style', t('info_style'), [['', t('info_style.normal')], ['notice', t('info_style.notice')]]));
        } else if (b.type !== 'summary' && b.type !== 'payment_option') {
            out.push(tr(b, 'label', t('label')));
        }
        if (!opts.noHelp && ['summary', 'payment_option', 'info', 'attendees'].indexOf(b.type) === -1) out.push(tr(b, 'help', t('help')));
        return out;
    }

    function fieldBasics(f, opts) {
        opts = opts || {};
        var out = commonTop(f, opts);
        var flags = [];
        if (['info', 'summary', 'payment_option', 'discount_code'].indexOf(f.type) === -1) flags.push(check(f, 'required', t('required')));
        if (FIELD_TYPES.indexOf(f.type) !== -1 && ['info', 'terms'].indexOf(f.type) === -1) {
            flags.push(check(f, 'sensitive', t('sensitive'), { help: t('sensitive_help') }));
        }
        if (flags.length) out.push(h('div', { class: 'space-y-2' }, flags));
        if (f.type === 'select' || f.type === 'radio') out.push(section(t('choices'), [plainOptions(f)]));
        if (f.type === 'number' || f.type === 'text' || f.type === 'textarea') {
            f.validation = isMap(f.validation) ? f.validation : {};
            var v = f.validation;
            // (empty validation maps are dropped by tidy() before sending)
            out.push(grid([intInput(v, 'min', f.type === 'number' ? t('min_value') : t('min_length')), intInput(v, 'max', f.type === 'number' ? t('max_value') : t('max_length'))]));
            if (f.type === 'number') out.push(intInput(f, 'default', t('default_value')));
        }
        if (f.type === 'date') {
            f.validation = isMap(f.validation) ? f.validation : {};
            out.push(intInput(f.validation, 'min_age', t('min_age'), { min: 0 }));
        }
        if (FIELD_TYPES.indexOf(f.type) !== -1 && f.type !== 'info') out.push(text(f, 'export_label', t('export_label'), { help: t('export_label_help') }));
        return out;
    }

    /** Options of a select/radio: plain ids or { id, label }. */
    function plainOptions(f) {
        f.options = Array.isArray(f.options) ? f.options : [];
        var list = f.options;
        var box = h('div', { class: 'space-y-2' });
        list.forEach(function (o, i) {
            if (!isMap(o)) { o = { id: String(o), label: String(o) }; list[i] = o; }
            box.appendChild(h('div', { class: 'flex flex-wrap items-end gap-2 rounded-md border border-gray-200 p-2' }, [
                h('div', { class: 'w-28' }, [idInput(o)]),
                h('div', { class: 'min-w-0 flex-1' }, [tr(o, 'label', t('label'))]),
                h('div', { class: 'flex' }, [
                    smallBtn('↑', function () { move(list, i, i - 1); changed(true); }, t('move_up')),
                    smallBtn('↓', function () { move(list, i, i + 1); changed(true); }, t('move_down')),
                    smallBtn('✕', function () { list.splice(i, 1); changed(true); }, t('remove'), true)
                ])
            ]));
        });
        box.appendChild(addBtn(t('add_choice'), function () {
            list.push({ id: uniqueId('choice', list.map(function (o) { return isMap(o) ? o.id : String(o); })), label: { el: '', en: '' } });
            changed(true);
        }));
        return box;
    }

    /** Fields list (attendee card fields, or fields under a room/option). */
    function fieldList(list, scopeIds, onAdd) {
        return listEditor(list, {
            onAdd: onAdd,
            title: function (f) { return (trText(f.label) || f.id) + ' · ' + typeName(f.type) + (f.required ? ' *' : ''); },
            render: function (f) {
                var typeSel = choose(f, 'type', t('field_type'), FIELD_TYPES.map(function (x) { return [x, typeName(x)]; }), { redraw: true, keep: true });
                return [typeSel].concat(fieldBasics(f, {})).concat([section(t('visibility'), [conditionEditor(f, 'visible_if')], !!f.visible_if)]);
            },
            make: function () {
                var taken = list.map(function (f) { return f.id; }).concat(scopeIds || []);
                return { type: 'text', id: uniqueId('field', taken), label: { el: '', en: '' } };
            },
            copy: function (f) { var c = clone(f); c.id = uniqueId(f.id + '_copy', list.map(function (x) { return x.id; })); return c; },
            addLabel: t('add_field')
        });
    }

    function packageEditor(b) {
        b.options = Array.isArray(b.options) ? b.options : [];
        var list = b.options;
        var body = commonTop(b, { noHelp: true });
        body.push(h('p', { class: 'text-sm text-gray-600', text: t('packages_help') }));
        body.push(listEditor(list, {
            title: function (p) {
                var tiers = Array.isArray(p.tiers) ? p.tiers : [];
                var price = tiers.length ? money(tiers[0].price) + (tiers.length > 1 ? ' → ' + money(tiers[tiers.length - 1].price) : '') : (p.tiers_from ? '= ' + p.tiers_from : '');
                return (trText(p.label) || p.id) + (price ? ' · ' + price : '');
            },
            render: function (p) { return packageBody(p, list); },
            make: function () {
                return { id: uniqueId('package', list.map(function (p) { return p.id; })), label: { el: '', en: '' }, price_per: 'person',
                    tiers: [{ price: 0 }], payment: { full: true } };
            },
            copy: function (p) { var c = clone(p); c.id = uniqueId(p.id + '_copy', list.map(function (x) { return x.id; })); return c; },
            addLabel: t('add_package')
        }));
        return body;
    }

    function packageBody(p, all) {
        var out = [grid([idInput(p), choose(p, 'price_per', t('price_per'), [['person', t('per.person')], ['booking', t('per.booking')]], { dflt: 'person' })])];
        out.push(tr(p, 'label', t('label')));
        out.push(tr(p, 'badge', t('badge'), { help: t('badge_help') }));

        // Price tiers
        var others = all.filter(function (x) { return x !== p && !x.tiers_from; });
        var tierBox = [];
        if (others.length) {
            var sel = h('select', { class: INPUT, onchange: function () {
                if (sel.value === '') { delete p.tiers_from; p.tiers = p.tiers || [{ price: 0 }]; }
                else { p.tiers_from = sel.value; delete p.tiers; }
                changed(true);
            } }, [h('option', { value: '', text: t('tiers_own') })].concat(others.map(function (o) {
                return h('option', { value: o.id, text: t('tiers_same_as', { name: trText(o.label) || o.id }), selected: p.tiers_from === o.id ? 'selected' : null });
            })));
            tierBox.push(wrap(t('tiers_source'), sel));
        }
        if (!p.tiers_from) tierBox = tierBox.concat(tierRows(p));
        out.push(section(t('tiers'), tierBox));

        // What's included
        ['includes', 'excludes'].forEach(function (key) {
            var lines = Array.isArray(p[key]) ? p[key] : [];
            var rows = lines.map(function (line, i) {
                var holder = { v: line };
                return h('div', { class: 'flex items-start gap-1' }, [
                    h('div', { class: 'min-w-0 flex-1' }, [trProxy(holder, lines, i)]),
                    smallBtn('✕', function () { lines.splice(i, 1); changed(true); }, t('remove'), true)
                ]);
            });
            rows.push(addBtn(t('add_line'), function () { lines.push({ el: '', en: '' }); p[key] = lines; changed(true); }));
            out.push(section(t(key), rows, lines.length > 0));
        });

        // The pass's own dates, shown on the confirmation instead of the event's
        out.push(section(t('pass_dates'), [
            grid([dateInput(p, 'starts_on', t('starts_on')), dateInput(p, 'ends_on', t('ends_on'))]),
            h('p', { class: HELP, text: t('pass_dates_help') })
        ], !!(p.starts_on || p.ends_on)));

        // Payment
        p.payment = isMap(p.payment) ? p.payment : { full: true };
        var pay = p.payment;
        var hasDeposit = isMap(pay.deposit);
        var depositToggle = h('input', { type: 'checkbox', class: 'h-4 w-4 rounded border-gray-300', checked: hasDeposit, onchange: function () {
            if (depositToggle.checked) pay.deposit = { amount: 0, per: 'person' }; else delete pay.deposit;
            changed(true);
        } });
        var payRows = [check(pay, 'full', t('pay_full'), { dflt: true, keep: true }),
            h('label', { class: 'flex items-center gap-2 text-sm text-gray-800' }, [depositToggle, t('pay_deposit')])];
        if (hasDeposit) {
            payRows.push(grid([moneyInput(pay.deposit, 'amount', t('deposit_amount'), { required: true }),
                choose(pay.deposit, 'per', t('per'), [['person', t('per.person')], ['booking', t('per.booking')]], { dflt: 'person', keep: true })]));
            payRows.push(h('p', { class: HELP, text: t('deposit_help') }));
        }
        out.push(section(t('payment'), payRows));

        // Availability
        out.push(section(t('availability'), [
            grid([dateInput(p, 'available_from', t('available_from'), { time: true }), dateInput(p, 'available_until', t('available_until'), { time: true })]),
            pinTop(p),
            quotaSelect(p),
            intInput(p, 'nights', t('nights'), { min: 0, help: t('nights_help') })
        ], !!(p.available_from || p.available_until || p.quota || p.sort)));

        // Offer discount
        var hasDiscount = isMap(p.discount);
        var discToggle = h('input', { type: 'checkbox', class: 'h-4 w-4 rounded border-gray-300', checked: hasDiscount, onchange: function () {
            if (discToggle.checked) p.discount = { label: '', amount: 0, per: 'booking' }; else delete p.discount;
            changed(true);
        } });
        var discRows = [h('label', { class: 'flex items-center gap-2 text-sm text-gray-800' }, [discToggle, t('discount_on')])];
        if (hasDiscount) {
            discRows.push(grid([text(p.discount, 'label', t('label'), { keepEmpty: true }), moneyInput(p.discount, 'amount', t('discount_amount'), { required: true }),
                choose(p.discount, 'per', t('per'), [['booking', t('per.booking')], ['person', t('per.person')]], { dflt: 'booking', keep: true })], 3));
        }
        out.push(section(t('discount'), discRows, hasDiscount));

        // Restrictions
        var restrictables = choiceFields().filter(function (f) { return f.options && f.type !== 'package_select' && f.type !== 'payment_option' && f.type !== 'addon' && f.type !== 'yes_no'; });
        if (restrictables.length) {
            var rows = [h('p', { class: HELP, text: t('restrict_help') })];
            restrictables.forEach(function (f) {
                var allowed = isMap(p.restrict) && Array.isArray(p.restrict[f.id]) ? p.restrict[f.id].map(String) : [];
                rows.push(h('div', {}, [h('p', { class: LABEL, text: f.label }), h('div', { class: 'mt-1 flex flex-wrap gap-x-4 gap-y-1' }, f.options.map(function (o) {
                    var c = h('input', { type: 'checkbox', class: 'h-4 w-4 rounded border-gray-300', checked: allowed.indexOf(o) !== -1, onchange: function () {
                        if (c.checked) allowed.push(o); else allowed = allowed.filter(function (x) { return x !== o; });
                        p.restrict = isMap(p.restrict) ? p.restrict : {};
                        if (allowed.length) p.restrict[f.id] = allowed.slice(); else delete p.restrict[f.id];
                        if (!Object.keys(p.restrict).length) delete p.restrict;
                        changed(false);
                    } });
                    return h('label', { class: 'flex items-center gap-1.5 text-sm' }, [c, o]);
                }))]));
            });
            out.push(section(t('restrict'), rows, isMap(p.restrict)));
        }
        return out;
    }

    /** "sort: top" pins a package above the others (flash offers). */
    function pinTop(p) {
        var c = h('input', { type: 'checkbox', class: 'h-4 w-4 rounded border-gray-300', checked: p.sort === 'top', onchange: function () {
            if (c.checked) p.sort = 'top'; else delete p.sort;
            changed(false);
        } });
        return h('label', { class: 'flex items-start gap-2 text-sm text-gray-800' }, [c, h('span', {}, [t('pin_top'), h('span', { class: HELP + ' block', text: t('pin_top_help') })])]);
    }

    /** A { el, en } line inside a list (includes/excludes): writes back into list[i]. */
    function trProxy(holder, list, i) {
        var node = tr(holder, 'v', t('line'));
        node.addEventListener('input', function () { list[i] = holder.v === undefined ? '' : holder.v; });
        return node;
    }

    /** Price tiers of a priced item (package or ticket type): rows for the tiers section. */
    function tierRows(p) {
        p.tiers = Array.isArray(p.tiers) ? p.tiers : [];
        var tiers = p.tiers;
        var rows = [h('p', { class: HELP, text: t('tiers_help') })];
        tiers.forEach(function (tier, i) {
            var last = i === tiers.length - 1;
            rows.push(h('div', { class: 'grid grid-cols-2 items-end gap-2 rounded-md border border-gray-200 p-2 sm:grid-cols-4' }, [
                text(tier, 'label', t('tier_label'), { placeholder: 'Early Bird' }),
                moneyInput(tier, 'price', t('price'), { required: true }),
                dateInput(tier, 'until', last ? t('tier_until_last') : t('tier_until'), {}),
                h('div', { class: 'flex justify-end' }, [
                    smallBtn('↑', function () { move(tiers, i, i - 1); changed(true); }, t('move_up')),
                    smallBtn('↓', function () { move(tiers, i, i + 1); changed(true); }, t('move_down')),
                    smallBtn('✕', function () { tiers.splice(i, 1); changed(true); }, t('remove'), true)
                ])
            ]));
        });
        rows.push(addBtn(t('add_tier'), function () {
            var prev = tiers[tiers.length - 1];
            tiers.push({ price: prev ? prev.price : 0 });
            changed(true);
        }));
        return rows;
    }

    /** Ticket types of a ticket sale (docs/TICKETS_QR.md §1). */
    function ticketEditor(b) {
        b.options = Array.isArray(b.options) ? b.options : [];
        var list = b.options;
        var body = commonTop(b, {});
        body.push(h('p', { class: 'text-sm text-gray-600', text: t('tickets_help') }));
        body.push(listEditor(list, {
            title: function (o) {
                var price = Array.isArray(o.tiers) && o.tiers.length ? o.tiers[0].price : o.price;
                return (trText(o.label) || o.id) + ' · ' + (price ? money(price) : t('free')) + (o.quantity !== undefined ? ' · ' + t('n_available', { n: o.quantity }) : '')
                    + (o.access_code ? ' · 🔒' : '');
            },
            render: function (o) {
                // The builder always edits tiers; a single "price" becomes one open-ended tier.
                if (!Array.isArray(o.tiers)) { o.tiers = [{ price: o.price || 0 }]; delete o.price; }
                return [
                    grid([idInput(o), intInput(o, 'quantity', t('ticket_quantity'), { min: 0, help: t('ticket_quantity_help') })]),
                    tr(o, 'label', t('label')),
                    tr(o, 'description', t('description'), { multiline: true }),
                    section(t('tiers'), tierRows(o)),
                    grid([intInput(o, 'min', t('ticket_min'), { min: 1 }), intInput(o, 'max', t('ticket_max'), { min: 1, help: t('ticket_max_help') })]),
                    section(t('availability'), [
                        grid([dateInput(o, 'available_from', t('available_from'), { time: true }), dateInput(o, 'available_until', t('available_until'), { time: true })]),
                        quotaSelect(o)
                    ], !!(o.available_from || o.available_until || o.quota)),
                    text(o, 'access_code', t('access_code'), { help: t('access_code_help') })
                ];
            },
            make: function () { return { id: uniqueId('ticket', list.map(function (o) { return o.id; })), label: { el: '', en: '' }, tiers: [{ price: 0 }] }; },
            copy: function (o) { var c = clone(o); c.id = uniqueId(o.id + '_copy', list.map(function (x) { return x.id; })); return c; },
            addLabel: t('add_ticket_type')
        }));
        return body;
    }

    function occupancyEditor(b) {
        b.options = Array.isArray(b.options) ? b.options : [];
        var list = b.options;
        var body = fieldBasics(b, { noHelp: false });
        body.push(h('p', { class: 'text-sm text-gray-600', text: t('rooms_help') }));
        body.push(listEditor(list, {
            title: function (o) {
                var extra = isMap(o.surcharge) && o.surcharge.amount ? ' · +' + money(o.surcharge.amount) + ' ' + t('per.' + (o.surcharge.per || 'booking')) : '';
                return (trText(o.label) || o.id) + ' · ' + t('n_persons', { n: o.persons || '?' }) + extra;
            },
            render: function (o) {
                var hasSurcharge = isMap(o.surcharge);
                var toggle = h('input', { type: 'checkbox', class: 'h-4 w-4 rounded border-gray-300', checked: hasSurcharge, onchange: function () {
                    if (toggle.checked) o.surcharge = { amount: 0, per: 'person_night' }; else delete o.surcharge;
                    changed(true);
                } });
                var rows = [grid([idInput(o), intInput(o, 'persons', t('persons'), { min: 1, help: t('persons_help') })]), tr(o, 'label', t('label')),
                    h('label', { class: 'flex items-center gap-2 text-sm text-gray-800' }, [toggle, t('surcharge_on')])];
                if (hasSurcharge) {
                    rows.push(grid([moneyInput(o.surcharge, 'amount', t('surcharge'), { required: true }),
                        choose(o.surcharge, 'per', t('per'), [['booking', t('per.booking')], ['person', t('per.person')], ['night', t('per.night')], ['person_night', t('per.person_night')]], { keep: true })]));
                }
                rows.push(grid([quotaSelect(o), o.quota ? choose(o, 'quota_per', t('quota_per'), [['booking', t('quota_per.booking')], ['person', t('quota_per.person')]], { dflt: 'booking' }) : h('span')]));
                var fields = Array.isArray(o.fields) ? o.fields : [];
                rows.push(section(t('option_fields'), [h('p', { class: HELP, text: t('option_fields_help') }),
                    fieldList(fields, allIds(), function (l) { o.fields = l; })], fields.length > 0));
                return rows;
            },
            make: function () { return { id: uniqueId('room', list.map(function (o) { return o.id; })), label: { el: '', en: '' }, persons: 1 }; },
            copy: function (o) { var c = clone(o); c.id = uniqueId(o.id + '_copy', list.map(function (x) { return x.id; })); delete c.fields; return c; },
            addLabel: t('add_room')
        }));
        return body;
    }

    function optionSelectEditor(b) {
        b.options = Array.isArray(b.options) ? b.options : [];
        var list = b.options;
        var body = fieldBasics(b, {});
        body.push(listEditor(list, {
            title: function (o) { return (trText(o.label) || o.id) + ' · ' + (o.price ? '+' + money(o.price) : t('free')); },
            render: function (o) {
                return [grid([idInput(o), moneyInput(o, 'price', t('price'), { help: t('free_help') })]), tr(o, 'label', t('label')),
                    grid([choose(o, 'per', t('per'), [['booking', t('per.booking')], ['person', t('per.person')], ['night', t('per.night')], ['person_night', t('per.person_night')]], { dflt: 'booking' }), quotaSelect(o)])];
            },
            make: function () { return { id: uniqueId('option', list.map(function (o) { return o.id; })), label: { el: '', en: '' }, price: 0 }; },
            addLabel: t('add_choice')
        }));
        return body;
    }

    function addonEditor(b) {
        var body = commonTop(b, {});
        body.push(grid([moneyInput(b, 'price', t('price'), { required: true, help: t('free_help') }),
            choose(b, 'per', t('per'), [['booking', t('per.booking')], ['person', t('per.person')]], { dflt: 'booking', help: t('addon_per_help') })]));
        body.push(grid([choose(b, 'input', t('addon_input'), [['yes_no', t('input.yes_no')], ['checkbox', t('input.checkbox')], ['quantity', t('input.quantity')]], { dflt: 'yes_no' }),
            quotaSelect(b)]));
        body.push(check(b, 'required', t('addon_required'), { help: t('addon_required_help') }));
        return body;
    }

    function attendeesEditor(b) {
        var body = commonTop(b, {});
        var sources = choiceFields().filter(function (f) { return f.type === 'occupancy_select' || f.type === 'number' || f.type === 'ticket_select'; });
        var from = Array.isArray(b.count_from) ? b.count_from.slice() : (b.count_from ? [b.count_from] : []);
        var rows = [h('p', { class: HELP, text: t('count_from_help') })];
        sources.forEach(function (f) {
            var c = h('input', { type: 'checkbox', class: 'h-4 w-4 rounded border-gray-300', checked: from.indexOf(f.id) !== -1, onchange: function () {
                if (c.checked) from.push(f.id); else from = from.filter(function (x) { return x !== f.id; });
                // keep the form's own order of sources
                from = sources.map(function (s) { return s.id; }).filter(function (id) { return from.indexOf(id) !== -1; });
                if (from.length) b.count_from = from.slice(); else delete b.count_from;
                changed(false);
            } });
            rows.push(h('label', { class: 'flex items-center gap-2 text-sm' }, [c, f.label + ' (' + f.id + ')']));
        });
        rows.push(grid([intInput(b, 'min', t('min_cards'), { min: 1 }), intInput(b, 'max', t('max_cards'), { min: 1 })]));
        body.push(section(t('count_from'), rows));
        body.push(check(b, 'prefill_first_from_account', t('prefill')));
        b.fields = Array.isArray(b.fields) ? b.fields : [];
        body.push(section(t('attendee_fields'), [fieldList(b.fields, [])]));
        return body;
    }

    function blockBody(b) {
        var body;
        switch (b.type) {
            case 'package_select': body = packageEditor(b); break;
            case 'ticket_select': body = ticketEditor(b); break;
            case 'occupancy_select': body = occupancyEditor(b); break;
            case 'option_select': body = optionSelectEditor(b); break;
            case 'addon': body = addonEditor(b); break;
            case 'attendees': body = attendeesEditor(b); break;
            default: body = fieldBasics(b, {});
        }
        if (!isProduct(b)) body.push(section(t('visibility'), [conditionEditor(b, 'visible_if')], !!b.visible_if));
        return body;
    }

    function stepBody(step) {
        return [idInput(step), tr(step, 'title', t('step_title')), conditionEditor(step, 'visible_if', t('cond.step_label'))];
    }

    function settingsBody() {
        var f = state.form;
        f.settings = isMap(f.settings) ? f.settings : {};
        if (!isMap(f.quotas)) f.quotas = {};
        var out = [grid([text(f, 'currency', t('currency'), { keepEmpty: true, placeholder: 'EUR' }), text(f, 'timezone', t('timezone'), { keepEmpty: true, placeholder: 'Europe/Athens' })]),
            grid([intInput(f.settings, 'max_persons', t('max_persons'), { min: 1, help: t('max_persons_help') }),
                intInput(f.settings, 'hold_minutes', t('hold_minutes'), { min: 1, help: t('hold_minutes_help') })]),
            check(f.settings, 'require_login', t('require_login'), { help: t('require_login_help') }),
            check(f.settings, 'autosave_draft', t('autosave'), { dflt: true, keep: true }),
            check(f.settings, 'issue_tickets', t('issue_tickets'), { help: t('issue_tickets_help') })];
        var names = Object.keys(f.quotas);
        var rows = [h('p', { class: HELP, text: t('quotas_help') })];
        names.forEach(function (name) {
            var nameInput = h('input', { type: 'text', class: INPUT + ' font-mono', value: name, 'aria-label': t('quota_name'), onchange: function () {
                var nn = nameInput.value.toLowerCase().replace(/[^a-z0-9_]/g, '_');
                if (!nn || nn === name || f.quotas[nn] !== undefined) { nameInput.value = name; return; }
                var rebuilt = {};
                Object.keys(f.quotas).forEach(function (k) { rebuilt[k === name ? nn : k] = f.quotas[k]; });
                f.quotas = rebuilt;
                renameQuota(name, nn);
                changed(true);
            } });
            var limit = h('input', { type: 'number', min: '0', class: INPUT, value: String(f.quotas[name]), 'aria-label': t('quota_limit'), oninput: function () {
                f.quotas[name] = limit.value === '' ? 0 : parseInt(limit.value, 10);
                changed(false);
            } });
            rows.push(h('div', { class: 'flex items-center gap-2' }, [h('div', { class: 'flex-1' }, [nameInput]), h('div', { class: 'w-28' }, [limit]),
                smallBtn('✕', function () { delete f.quotas[name]; renameQuota(name, null); changed(true); }, t('remove'), true)]));
        });
        rows.push(addBtn(t('add_quota'), function () {
            f.quotas[uniqueId('limit', Object.keys(f.quotas))] = 10;
            changed(true);
        }));
        out.push(section(t('quotas'), rows));
        return out;
    }

    /** Keep references to a renamed (or deleted, to === null) quota in step with it. */
    function renameQuota(from, to) {
        function fix(o) {
            if (!isMap(o)) return;
            if (o.quota === from) { if (to) o.quota = to; else { delete o.quota; delete o.quota_per; } }
        }
        (state.form.steps || []).forEach(function (s) {
            (s.blocks || []).forEach(function (b) { fix(b); (b.options || []).forEach(fix); });
        });
    }

    // ------------------------------------------------------------------ panel

    function openPanel(title, draw) {
        ui.panelTitle.textContent = title;
        panelTarget = function () {
            draw().forEach(function (node) { ui.panelBody.appendChild(node); });
        };
        ui.panelBody.innerHTML = '';
        ui.panelBody.className = 'space-y-4';
        panelTarget();
        ui.openPanel.click();
    }

    function editStep(s) {
        var step = state.form.steps[s];
        openPanel(t('edit_step') + ': ' + (trText(step.title) || step.id), function () { return stepBody(step); });
    }

    function editBlock(s, b) {
        var block = state.form.steps[s].blocks[b];
        openPanel(typeName(block.type) + ': ' + (trText(block.label) || block.id), function () { return blockBody(block); });
    }

    // ------------------------------------------------------------------ outline

    function errorPaths() {
        var marks = {};
        (state.errors || []).forEach(function (msg) {
            var m = /^steps\[(\d+)\](?:\.blocks\[(\d+)\])?/.exec(msg);
            if (m) marks[m[2] === undefined ? m[1] : m[1] + '.' + m[2]] = true;
        });
        return marks;
    }

    function newBlock(type, step) {
        var taken = allIds();
        var base = { package_select: 'package', ticket_select: 'tickets', occupancy_select: 'room', option_select: 'option', attendees: 'attendees', discount_code: 'code',
            payment_option: 'payment_option', summary: 'summary', terms: 'terms', info: 'notice' }[type] || type;
        var b = { type: type, id: uniqueId(base, taken) };
        if (type !== 'summary' && type !== 'payment_option' && type !== 'info') b.label = { el: '', en: '' };
        if (type === 'info') b.text = { el: '', en: '' };
        if (type === 'addon') { b.price = 0; b.per = 'person'; b.input = 'yes_no'; b.required = true; }
        if (type === 'occupancy_select') { b.required = true; b.options = [{ id: 'single', label: { el: 'Μονόκλινο', en: 'Single room' }, persons: 1 }]; }
        if (type === 'option_select') b.options = [{ id: 'option', label: { el: '', en: '' }, price: 0 }];
        if (type === 'ticket_select') b.options = [{ id: 'general', label: { el: 'Γενική είσοδος', en: 'General admission' }, tiers: [{ price: 0 }] }];
        if (type === 'select' || type === 'radio') b.options = [{ id: 'choice', label: { el: '', en: '' } }];
        if (type === 'attendees') {
            b.prefill_first_from_account = true;
            b.fields = [{ type: 'text', id: 'full_name', label: { el: 'Ονοματεπώνυμο', en: 'Full name' }, required: true },
                { type: 'email', id: 'email', label: 'Email', required: true }];
        }
        if (type === 'terms') b.required = true;
        step.blocks.push(b);
        return b;
    }

    function dragHandle() {
        return h('span', { class: 'cursor-grab select-none px-1 text-gray-400', 'aria-hidden': 'true', text: '⋮⋮' });
    }

    function drawOutline() {
        var form = state.form;
        form.steps = Array.isArray(form.steps) ? form.steps : [];
        var marks = errorPaths();
        var out = ui.outline;
        out.innerHTML = '';
        var hasProduct = hasProductBlock();

        form.steps.forEach(function (step, s) {
            step.blocks = Array.isArray(step.blocks) ? step.blocks : [];
            var blockList = h('ul', { class: 'divide-y divide-gray-100' });
            step.blocks.forEach(function (b, i) {
                var cond = b.visible_if ? h('span', { class: 'rounded bg-sky-50 px-1.5 py-0.5 text-xs text-sky-700', title: JSON.stringify(b.visible_if), text: t('conditional') }) : null;
                var row = h('li', { class: 'flex items-center gap-2 px-2 py-2 text-sm ' + (marks[s + '.' + i] ? 'bg-red-50' : 'hover:bg-gray-50'), draggable: 'true' }, [
                    dragHandle(),
                    h('button', { type: 'button', class: 'flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-0.5 text-left', onclick: function () { editBlock(s, i); } }, [
                        h('span', { class: 'rounded bg-gray-100 px-1.5 py-0.5 text-xs font-medium text-gray-700', text: typeName(b.type) }),
                        h('span', { class: 'truncate font-medium text-gray-900', text: trText(b.label) || trText(b.text).slice(0, 60) || b.id }),
                        h('span', { class: 'text-xs text-gray-500', text: priceSummary(b) }),
                        cond,
                        b.required ? h('span', { class: 'text-xs text-gray-400', text: '*' }) : null
                    ]),
                    smallBtn('↑', function () { moveBlock(s, i, s, i - 1); }, t('move_up')),
                    smallBtn('↓', function () { moveBlock(s, i, s, i + 1); }, t('move_down')),
                    smallBtn('✎', function () { editBlock(s, i); }, t('edit')),
                    isProduct(b) ? null : smallBtn('✕', function () {
                        if (window.confirm(t('confirm_remove_block'))) { step.blocks.splice(i, 1); changed(true); }
                    }, t('remove'), true)
                ]);
                row.addEventListener('dragstart', function (e) { drag = { kind: 'block', s: s, i: i }; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', 'block'); e.stopPropagation(); });
                row.addEventListener('dragover', function (e) { if (drag && drag.kind === 'block') { e.preventDefault(); row.classList.add('border-t-2', 'border-gray-900'); } });
                row.addEventListener('dragleave', function () { row.classList.remove('border-t-2', 'border-gray-900'); });
                row.addEventListener('drop', function (e) {
                    e.preventDefault(); e.stopPropagation();
                    if (drag && drag.kind === 'block') moveBlock(drag.s, drag.i, s, i);
                    drag = null;
                });
                blockList.appendChild(row);
            });

            var typeSel = h('select', { class: 'rounded-md border border-gray-300 px-2 py-1 text-sm', 'aria-label': t('add_block') },
                [h('option', { value: '', text: '+ ' + t('add_block') + '…' })]
                    .concat((hasProduct ? [] : ['package_select', 'ticket_select']).concat(BLOCK_TYPES).map(function (x) { return h('option', { value: x, text: typeName(x) }); })));
            typeSel.addEventListener('change', function () {
                if (!typeSel.value) return;
                newBlock(typeSel.value, step);
                changed(false);
                editBlock(s, step.blocks.length - 1);
            });

            var card = h('section', { class: 'rounded-xl border bg-white shadow-sm ' + (marks[String(s)] ? 'border-red-300' : 'border-gray-200') }, [
                h('header', { class: 'flex items-center gap-2 border-b border-gray-100 px-3 py-2', draggable: 'true' }, [
                    dragHandle(),
                    h('span', { class: 'text-xs font-semibold uppercase tracking-wide text-gray-400', text: t('step_n', { n: s + 1 }) }),
                    h('button', { type: 'button', class: 'min-w-0 flex-1 truncate text-left font-semibold text-gray-900', onclick: function () { editStep(s); } }, [trText(step.title) || step.id]),
                    step.visible_if ? h('span', { class: 'rounded bg-sky-50 px-1.5 py-0.5 text-xs text-sky-700', title: JSON.stringify(step.visible_if), text: t('conditional') }) : null,
                    smallBtn('↑', function () { move(form.steps, s, s - 1); changed(true); }, t('move_up')),
                    smallBtn('↓', function () { move(form.steps, s, s + 1); changed(true); }, t('move_down')),
                    smallBtn('✎', function () { editStep(s); }, t('edit')),
                    smallBtn('✕', function () {
                        if (step.blocks.some(isProduct)) { window.alert(t('step_has_packages')); return; }
                        if (window.confirm(t('confirm_remove_step'))) { form.steps.splice(s, 1); changed(true); }
                    }, t('remove'), true)
                ]),
                blockList,
                h('div', { class: 'px-3 py-2' }, [typeSel])
            ]);
            var header = card.firstChild;
            header.addEventListener('dragstart', function (e) { drag = { kind: 'step', s: s }; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', 'step'); });
            card.addEventListener('dragover', function (e) {
                if (!drag) return;
                if (drag.kind === 'step' || (drag.kind === 'block' && step.blocks.length === 0)) { e.preventDefault(); card.classList.add('ring-2', 'ring-gray-900'); }
                else if (drag.kind === 'block') e.preventDefault();
            });
            card.addEventListener('dragleave', function () { card.classList.remove('ring-2', 'ring-gray-900'); });
            card.addEventListener('drop', function (e) {
                e.preventDefault();
                card.classList.remove('ring-2', 'ring-gray-900');
                if (drag && drag.kind === 'step') { move(form.steps, drag.s, s); changed(true); }
                else if (drag && drag.kind === 'block') moveBlock(drag.s, drag.i, s, step.blocks.length);
                drag = null;
            });
            out.appendChild(card);
        });

        out.appendChild(addBtn(t('add_step'), function () {
            var id = uniqueId('step', form.steps.map(function (x) { return x.id; }));
            form.steps.push({ id: id, title: { el: '', en: '' }, blocks: [] });
            changed(false);
            editStep(form.steps.length - 1);
        }));
    }

    function moveBlock(fromS, fromI, toS, toI) {
        var steps = state.form.steps;
        if (toI < 0) return;
        if (fromS === toS) {
            if (toI >= steps[fromS].blocks.length) toI = steps[fromS].blocks.length - 1;
            move(steps[fromS].blocks, fromI, toI);
        } else {
            var b = steps[fromS].blocks.splice(fromI, 1)[0];
            steps[toS].blocks.splice(Math.min(toI, steps[toS].blocks.length), 0, b);
        }
        changed(true);
    }

    // ------------------------------------------------------------------ preview and save

    function showErrors(list) {
        state.errors = list || [];
        ui.errorList.innerHTML = '';
        state.errors.forEach(function (msg) { ui.errorList.appendChild(h('li', { text: msg })); });
        ui.errors.classList.toggle('hidden', state.errors.length === 0);
    }

    function refreshPreview() {
        var mine = ++previewSeq;
        var body = new FormData();
        body.append('_csrf', ui.form.querySelector('input[name="_csrf"]').value);
        body.append('json', payloadJson());
        body.append('at', ui.at.value);
        fetch(ui.root.getAttribute('data-preview-url'), { method: 'POST', body: body, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (mine !== previewSeq) return;
                showErrors(data.errors);
                drawOutline();
                if (data.ok) {
                    ui.preview.innerHTML = data.html;
                    window.GTBooking.init(ui.preview);
                }
            })
            .catch(function () { /* keep the last preview */ });
    }

    /** A copy of the form without the empty lists and maps the editors may leave behind. */
    function tidy(v, key) {
        if (Array.isArray(v)) return v.map(function (x) { return tidy(x); });
        if (!isMap(v)) return v;
        var out = {};
        Object.keys(v).forEach(function (k) {
            var x = tidy(v[k], k);
            var empty = (Array.isArray(x) && !x.length) || (isMap(x) && !Object.keys(x).length);
            if (empty && ['includes', 'excludes', 'validation', 'restrict', 'help', 'badge'].indexOf(k) !== -1) return;
            if (empty && k === 'fields' && v.type !== 'attendees') return;
            out[k] = x;
        });
        return out;
    }

    function payloadJson() { return JSON.stringify(tidy(state.form)); }

    function normalise(form) {
        if (!isMap(form)) form = {};
        if (Array.isArray(form.quotas)) form.quotas = {};
        if (Array.isArray(form.settings)) form.settings = {};
        (form.steps || []).forEach(function (s) {
            (s.blocks || []).forEach(function (b) {
                (b.options || []).forEach(function (o) { if (isMap(o) && Array.isArray(o.restrict)) o.restrict = {}; });
            });
        });
        return form;
    }

    function init(root) {
        var payload = JSON.parse(document.getElementById('fb-data').textContent);
        S = payload.strings || {};
        state = { form: normalise(payload.form), templates: payload.templates || {}, locale: payload.locale || 'el', errors: [], dirty: false };
        var canvas = document.getElementById('fb-panel');
        var panel = canvas.querySelector('[data-canvas-panel]');
        panel.classList.replace('max-w-lg', 'max-w-2xl');
        ui = {
            root: root,
            form: root.querySelector('[data-fb-form]'),
            json: root.querySelector('[data-fb-json]'),
            outline: root.querySelector('[data-fb-outline]'),
            preview: root.querySelector('[data-form-preview]'),
            at: root.querySelector('[data-preview-at]'),
            errors: root.querySelector('[data-form-errors]'),
            errorList: root.querySelector('[data-form-error-list]'),
            dirty: root.querySelector('[data-fb-dirty]'),
            panelTitle: document.getElementById('fb-panel-title'),
            panelBody: canvas.querySelector('[data-fb-panel-body]'),
            openPanel: document.querySelector('[data-fb-open-panel]')
        };
        state.errors = Array.prototype.map.call(ui.errorList.querySelectorAll('li'), function (li) { return li.textContent; });

        root.querySelector('[data-fb-settings]').addEventListener('click', function () {
            openPanel(t('settings'), settingsBody);
        });
        root.querySelector('[data-fb-apply-template]').addEventListener('click', function () {
            var name = root.querySelector('[data-fb-template]').value;
            if (!name || !state.templates[name]) return;
            if (!window.confirm(t('confirm_template'))) return;
            state.form = normalise(clone(state.templates[name]));
            changed(false);
        });
        ui.at.addEventListener('change', refreshPreview);
        ui.form.addEventListener('submit', function () {
            ui.json.value = payloadJson();
            state.dirty = false;
        });
        window.addEventListener('beforeunload', function (e) {
            if (state.dirty) { e.preventDefault(); e.returnValue = ''; }
        });
        // The panel edits in place; when it closes, redraw the outline once more.
        canvas.addEventListener('click', function (e) {
            if (e.target.closest('[data-canvas-close]')) { panelTarget = null; drawOutline(); }
        });
        drawOutline();
        refreshPreview();
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-form-builder]').forEach(init);
    });
})();
