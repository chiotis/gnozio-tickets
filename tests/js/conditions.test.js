// Runs the shared condition cases against public/assets/js/conditions.js.  node tests/js/conditions.test.js
'use strict';
const path = require('path');
const fs = require('fs');
const { evaluate } = require(path.join(__dirname, '../../public/assets/js/conditions.js'));
const cases = JSON.parse(fs.readFileSync(path.join(__dirname, '../fixtures/conditions.json'), 'utf8'));
let failed = 0;
for (const c of cases) {
    const got = evaluate(c.if, c.answers, c.self || null);
    if (got !== c.expect) {
        failed++;
        console.error(`FAIL ${c.name}: expected ${c.expect}, got ${got}`);
    }
}
console.log(`${cases.length - failed} passed, ${failed} failed (conditions.js)`);
process.exit(failed ? 1 : 0);
