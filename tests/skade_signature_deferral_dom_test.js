'use strict';
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { JSDOM, VirtualConsole } = require('jsdom');
const php = 'require "tests/php/skade_customer_render_fixture.php"; $out=[]; foreach([false,true] as $internal) foreach([\"sv\",\"en\"] as $lang) $out[]=render_customer_skade(false,$internal,[],false,false,[],$lang); echo base64_encode(json_encode($out));';
const forms = JSON.parse(Buffer.from(execFileSync('npx', ['--yes', '@php-wasm/cli', '-r', php], { encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 }).trim(), 'base64').toString());
let index = 0;
for (let internal = false; internal; ) {
  for (let language of ['sv', 'en']) {
    const html = forms[index++];
    const customer = !internal;
    const errors = [];
    const vc = new VirtualConsole(); vc.on('jsdomError', e => errors.push(e));
    const dom = new JSDOM(html, { url: 'https://example.test/index.php?tab=skadeblankett', runScripts: 'dangerously', virtualConsole: vc, pretendToBeVisual: true,
        beforeParse(w) {
            w.HTMLCanvasElement.prototype.toDataURL = () => 'data:image/png;base64,TEST';
            w.HTMLCanvasElement.prototype.getContext = () => ({ getImageData: () => ({ data: new Uint8ClampedArray(4) }), drawImage() {} });
            w.TadegaSignaturePad = { attach(canvas) { return { context: canvas.getContext(), resize() {}, clear() {}, setBaseImage() {} }; } };
        }
    });
    const d = dom.window.document;
    const later = d.getElementById('skade-save-sign-later');
    if (!customer) {
        assert.ok(later, 'Staff form has Save – sign later');
        assert.equal(later.getAttribute('name'), 'signature_intent');
        assert.equal(later.getAttribute('value'), 'later');
        assert.ok(d.getElementById('skade-sign-later-help'), 'Staff form explains cross-device signing');
    } else {
        assert.equal(later, null, 'Customer form has no staff save-for-later control');
        assert.equal(d.getElementById('skade-sign-later-help'), null, 'Customer form has no staff signing route');
    }
    assert.deepEqual(errors, []);
    dom.window.close();
  }
  internal = !internal;
}
console.log('PASS: staff save-for-later controls are explicit and absent for customers (sv/en).');
