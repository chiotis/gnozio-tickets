/*
 * Booking form conditions: a port of system/Services/Forms/Conditions.php.
 * Both run tests/fixtures/conditions.json (PHP: tests/unit/PricingTest.php, JS: tests/js/conditions.test.js).
 * Works in the browser (window.GTConditions) and in Node (module.exports).
 */
(function (root) {
    'use strict';

    var OPERATORS = ['eq', 'ne', 'in', 'not_in', 'gt', 'lt', 'filled', 'empty'];

    function norm(v) {
        if (v === null || v === undefined || v === false) return '';
        if (v === true) return '1';
        if (typeof v === 'number') return String(v);
        if (typeof v === 'string') return v.trim();
        return '';
    }

    function has(obj, key) {
        return obj !== null && typeof obj === 'object' && Object.prototype.hasOwnProperty.call(obj, key);
    }

    function evaluate(condition, answers, self) {
        if (condition === null || condition === undefined) return true;
        if (typeof condition !== 'object') return false;
        if (Array.isArray(condition)) return condition.length === 0;
        if (has(condition, 'all')) {
            return [].concat(condition.all).every(function (c) { return evaluate(c, answers, self); });
        }
        if (has(condition, 'any')) {
            return [].concat(condition.any).some(function (c) { return evaluate(c, answers, self); });
        }
        if (has(condition, 'not')) return !evaluate(condition.not, answers, self);

        var field = String(condition.field || '');
        var value = field.indexOf('self.') === 0 ? (self || {})[field.slice(5)] : (answers || {})[field];
        var values = (Array.isArray(value) ? value : [value]).map(norm).filter(function (v) { return v !== ''; });

        for (var i = 0; i < OPERATORS.length; i++) {
            var op = OPERATORS[i];
            if (!has(condition, op)) continue;
            var target = condition[op];
            var targets = [].concat(target).map(norm);
            switch (op) {
                case 'eq': return values.indexOf(norm(target)) !== -1;
                case 'ne': return values.indexOf(norm(target)) === -1;
                case 'in': return values.some(function (v) { return targets.indexOf(v) !== -1; });
                case 'not_in': return !values.some(function (v) { return targets.indexOf(v) !== -1; });
                case 'gt': return values.length > 0 && isNumeric(values[0]) && parseFloat(values[0]) > Number(target);
                case 'lt': return values.length > 0 && isNumeric(values[0]) && parseFloat(values[0]) < Number(target);
                case 'filled': return (values.length > 0) === (target !== false);
                case 'empty': return (values.length === 0) === (target !== false);
            }
        }
        return false;
    }

    function isNumeric(s) {
        return /^[-+]?(\d+\.?\d*|\.\d+)([eE][-+]?\d+)?$/.test(s);
    }

    var api = { evaluate: evaluate, norm: norm };
    if (typeof module === 'object' && module.exports) module.exports = api;
    else root.GTConditions = api;
})(this);
