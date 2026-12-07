'use strict';
// Verifies the smart-and-safe layout work: strict nonce-based CSP, confirmation
// dialogs moved from inline handlers to data-confirm attributes, and the smart
// layout affordances (sticky table headers, back-to-top, active-tab alignment).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { JSDOM, VirtualConsole } = require('jsdom');

const source = fs.readFileSync('index.php', 'utf8');
const css = fs.readFileSync('assets/portal.css', 'utf8');

// 1. Strict CSP: script-src is nonce-based and must not permit unsafe-inline.
{
    const csp = source.match(/Content-Security-Policy: ([\s\S]+?)'nonce-" \. \$cspNonce \. "([\s\S]+?)"\);/);
    assert.ok(csp, 'CSP header is present');
    const value = csp[1] + "'nonce-<hex>" + csp[2];
    assert.match(value, /script-src 'self' 'nonce-<hex>'/, 'script-src uses a per-request nonce');
    assert.ok(!value.includes("script-src 'self' 'unsafe-inline'"), 'script-src no longer allows unsafe-inline');
    assert.match(source, /\$cspNonce = bin2hex\(random_bytes\(32\)\)/, 'A fresh nonce is generated per request');
}

// 2. Every inline script block carries the nonce.
{
    const inlineScripts = source.match(/<script(?![^>]*src=)[^>]*>/g) || [];
    const tagged = inlineScripts.filter(tag => tag.includes('nonce'));
    assert.equal(inlineScripts.length, tagged.length, `All ${inlineScripts.length} inline script tags carry a nonce`);
    const untagged = inlineScripts.filter(tag => !tag.includes('nonce'));
    assert.equal(untagged.length, 0, 'No untagged inline script blocks');
}

// 3. No inline event handlers remain in production markup.
{
    const files = ['index.php', 'tabs/archive.php', 'tabs/calendar.php', 'tabs/customers.php',
        'tabs/files.php', 'tabs/invoice.php', 'tabs/protocol.php', 'tabs/protocol_articles.php',
        'tabs/skadeblankett.php', 'tabs/overlatelseavtal.php', 'includes/inventory_view.php'];
    for (const file of files) {
        const content = fs.readFileSync(file, 'utf8');
        for (const match of content.matchAll(/on(click|submit|change|input|keyup|keydown|load|error)="[^"]*"/g)) {
            assert.fail(`${file} still has an inline ${match[1]} handler: ${match[0].slice(0, 60)}`);
        }
    }
}

// 4. data-confirm attributes replace the old confirm dialogs.
{
    assert.match(source, /data-confirm="<\?= h\(json_encode\(\$languageChangeWarning[^?]*\)/, 'Language links carry data-confirm');
    assert.match(source, /id="portal-back-to-top"/, 'Back-to-top button exists');
    assert.match(source, /document\.addEventListener\('click', function \(event\)[\s\S]*?data-confirm[\s\S]*?preventDefault/, 'Delegated confirm listener intercepts links');
    assert.match(source, /document\.addEventListener\('submit', function \(event\)[\s\S]*?data-confirm[\s\S]*?preventDefault/, 'Delegated confirm listener intercepts form submits');
}

// 5. Smart layout CSS: sticky headers, bounded scroll wraps, back-to-top.
{
    assert.match(css, /\.page-content :is\(\.arc-table-wrap[^)]*\)[^{]*:is\([^)]*\) th \{[^}]*position:sticky; top:0; z-index:1/, 'Table headers are sticky');
    assert.match(css, /\.page-content :is\(\.arc-table-wrap[^}]*max-height:min\(72vh,760px\)/, 'Table wraps have a bounded scroll height');
    assert.match(css, /#portal-back-to-top\b[^{]*\{[^}]*position:fixed/, 'Back-to-top is fixed-positioned');
    assert.match(css, /#portal-back-to-top\.is-visible \{ display:flex; \}/, 'Back-to-top reveals on scroll');
}

// 6. The delegated confirm listener actually works in a DOM simulation.
{
    const listenerStart = source.indexOf('// Central confirmation handler');
    assert.ok(listenerStart !== -1, 'Confirm listener script block is extractable');
    const scriptStart = source.lastIndexOf('<script', listenerStart);
    const scriptEnd = source.indexOf('</script>', listenerStart) + '</script>'.length;
    const listener = [source.slice(scriptStart, scriptEnd)];
    const errors = [];
    const vc = new VirtualConsole();
    vc.on('jsdomError', e => errors.push(e.message));
    const dom = new JSDOM('<!doctype html><html><body>' +
        '<a id="link" href="/x" data-confirm="Ja skubba?">go</a>' +
        '<form id="form" method="post" data-confirm="Radera?"><button type="submit">ok</button></form>' +
        '</body></html>', { url: 'https://example.test/pwa-underlag.php', runScripts: 'outside-only', virtualConsole: vc });
    const w = dom.window, d = w.document;
    let confirmMessages = [];
    w.confirm = text => { confirmMessages.push(text); return true; };
    w.eval(listener[0].replace(/<\?=[^>]*\?>/g, '').replace(/<\/?script\b[^>]*>/g, ''));

    // A confirmed link navigates normally (no preventDefault).
    d.getElementById('link').click();
    assert.equal(confirmMessages[0], 'Ja skubba?', 'The link confirm message is decoded from the attribute');

    // A declined link is blocked.
    confirmMessages = [];
    w.confirm = () => false;
    const link = d.getElementById('link');
    const clickEvent = new w.MouseEvent('click', { bubbles: true, cancelable: true });
    link.dispatchEvent(clickEvent);
    assert.equal(clickEvent.defaultPrevented, true, 'A declined confirm blocks the link');

    // A declined submit is blocked.
    const form = d.getElementById('form');
    const submitEvent = new w.Event('submit', { bubbles: true, cancelable: true });
    form.dispatchEvent(submitEvent);
    assert.equal(submitEvent.defaultPrevented, true, 'A declined confirm blocks the submit');

    // An accepted submit is not blocked.
    confirmMessages = [];
    w.confirm = text => { confirmMessages.push(text); return true; };
    const submitEvent2 = new w.Event('submit', { bubbles: true, cancelable: true });
    form.dispatchEvent(submitEvent2);
    assert.equal(submitEvent2.defaultPrevented, false, 'An accepted confirm lets the submit proceed');
    assert.equal(confirmMessages[0], 'Radera?', 'The submit confirm message is read');

    assert.equal(errors.length, 0, 'No script errors in the confirm listener');
    dom.window.close();
}

console.log('PASS: strict nonce CSP, data-confirm dialogs, sticky headers and smart scroll affordances.');
