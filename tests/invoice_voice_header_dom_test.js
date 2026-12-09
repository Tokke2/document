/*
 * invoice_voice_header_dom_test.js — regression för de nya röst-targetarna
 * "datum" och "beskrivning" i fakturaunderlagets röststyrning.
 *
 * Renderar formuläret via PHP (samma modell som övriga invoice-röst-tester),
 * simulerar diktering + applicering och verifierar att datum normaliseras till
 * ISO och att beskrivningen appendas med korrekt atomic undo.
 */
'use strict';
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { JSDOM } = require('jsdom');
const voice = require('../assets/invoice_voice.js');
const php = 'require "tests/php/invoice_assistance_render_regression.php"; $GLOBALS["TEST_VOICE_PERSONAL"]=true; $GLOBALS["TEST_CATALOG"]=[]; echo "VOICE_HTML:".base64_encode(render_invoice(false,true,[],"sv"));';
const result = execFileSync('npx', ['--yes', '@php-wasm/cli', '-r', php], { encoding: 'utf8' });
assert(result.includes('VOICE_HTML:'), result);
const html = Buffer.from(result.split('VOICE_HTML:')[1], 'base64').toString('utf8');
const flush = () => new Promise(resolve => setImmediate(resolve));

(async () => {
    const dom = new JSDOM(html, { url: 'https://example.test/pwa-underlag.php', runScripts: 'outside-only', pretendToBeVisual: true });
    const w = dom.window, doc = w.document, get = s => doc.querySelector(s);
    let engine, pendingSpeech = null;
    class Recognition { constructor() { engine = this; } start() {} stop() { this.onend(); } abort() {} }
    w.SpeechRecognition = Recognition; w.InvoiceVoice = voice; w.confirm = () => true;
    w.matchMedia = () => ({ matches: true, addListener() {}, removeListener() {}, addEventListener() {} });
    w.SpeechSynthesisUtterance = function (text) { this.text = text; };
    w.speechSynthesis = { cancel() { pendingSpeech = null; }, speak(u) { pendingSpeech = u; } };
    w.fetch = async () => ({ ok: true, json: async () => ({ ok: true }) });
    for (const script of doc.querySelectorAll('script:not([src])')) w.eval(script.textContent);
    await flush();

    function say(text) {
        get('#voice-start').click();
        const item = [{ transcript: text }];
        item.isFinal = true;
        engine.onresult({ results: [item] });
        engine.onend();
    }
    // Diktera + applicera för icke-rad-targets (applikation sker vid apply).
    function sayApply(text) { say(text); get('#voice-apply').click(); }

    // Datum-target: svenskt namn, ISO och punktformat normaliseras.
    get('#voice-target').value = 'date';
    get('#voice-target').dispatchEvent(new w.Event('change', { bubbles: true }));
    sayApply('14 mars 2025');
    assert.equal(get('#invoice-date').value, '2025-03-14', 'Svenska datum normaliseras till ISO');
    sayApply('2025-06-30');
    assert.equal(get('#invoice-date').value, '2025-06-30', 'ISO-datum behålls');
    sayApply('1.12.2025');
    assert.equal(get('#invoice-date').value, '2025-12-01', 'Punktformat normaliseras');

    // Ogiltigt datum ändrar inget.
    get('#invoice-date').value = '2025-01-01';
    say('inte ett datum');
    get('#voice-apply').click();
    assert.equal(get('#invoice-date').value, '2025-01-01', 'Ogiltigt datum ändrar inget');

    // Beskrivning-target: appendar och har atomic undo.
    get('#voice-target').value = 'description';
    get('#voice-target').dispatchEvent(new w.Event('change', { bubbles: true }));
    get('#invoice-description').value = 'Tidigare text';
    sayApply('Ny rad i beskrivning');
    assert.match(get('#invoice-description').value, /Tidigare text/, 'Beskrivning behåller tidigare text');
    assert.match(get('#invoice-description').value, /Ny rad i beskrivning/, 'Ny text läggs till');

    // Undo återgår till tidigare värde.
    get('#voice-undo').click();
    assert.equal(get('#invoice-description').value, 'Tidigare text', 'Undo återgår till tidigare beskrivning');

    // Customer/reference-targets fungerar fortfarande (regression).
    get('#voice-target').value = 'customer';
    get('#voice-target').dispatchEvent(new w.Event('change', { bubbles: true }));
    sayApply('Acme AB');
    assert.equal(get('#invoice-customer').value, 'Acme AB', 'Kund-target fungerar');

    get('#voice-target').value = 'reference';
    get('#voice-target').dispatchEvent(new w.Event('change', { bubbles: true }));
    sayApply('Order 42');
    assert.equal(get('#invoice-reference').value, 'Order 42', 'Referens-target fungerar');

    dom.window.close();
    console.log('PASS: invoice voice header targets (date/description) DOM checks.');
})().catch(error => { console.error(error); process.exitCode = 1; });
