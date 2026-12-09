/*
 * protocol_voice_test.js — regression för röststyrning i serviceprotokollet.
 *
 * Tester:
 *   1. InvoiceVoice.parseProtocolRow för svenska protokoll-dikteringar
 *      (fritext, mängd-framst, kommaseparerade, labelade former).
 *   2. ProtocolVoice-modulen i en jsdom-simulering: tolkar och inför rad,
 *      headerfält (reg/datum/km/kund/tekniker/beskrivning), destination-select,
 *      Ctrl+Enter och addRow-uppdatering av destination.
 */
'use strict';
const { JSDOM } = require('jsdom');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
const invoiceVoice = fs.readFileSync(path.join(ROOT, 'assets/invoice_voice.js'), 'utf8');
const protocolVoice = fs.readFileSync(path.join(ROOT, 'assets/protocol_voice.js'), 'utf8');

let pass = 0, fail = 0;
function check(name, cond) {
    if (cond) { pass++; console.log('PASS', name); }
    else { fail++; console.log('FAIL', name); }
}

// ---- Del 1: parseProtocolRow via InvoiceVoice (Node, ingen DOM) ----
const voice = require(path.join(ROOT, 'assets/invoice_voice.js'));

const parseCases = [
    ['Vindusviskare två', { art: 'Vindusviskare', qty: '2', spec: '' }],
    ['två Vindusviskare Fram', { art: 'Vindusviskare', qty: '2', spec: 'Fram' }],
    ['2 st Vindusviskare Fram', { art: 'Vindusviskare', qty: '2', spec: 'Fram' }],
    ['Vindusviskare, 2, Fram', { art: 'Vindusviskare', qty: '2', spec: 'Fram' }],
    ['artikel Vindusviskare antal 2 spec Fram', { art: 'Vindusviskare', qty: '2', spec: 'Fram' }],
    ['Glasrengöring', { art: 'Glasrengöring', qty: '', spec: '' }],
    ['Bromsklossar fyra fram', { art: 'Bromsklossar', qty: '4', spec: 'fram' }],
    ['2 Vindusviskare', { art: 'Vindusviskare', qty: '2', spec: '' }],
    ['Service av bromsar', { art: 'Service av bromsar', qty: '', spec: '' }],
    ['Oljebyte 2 liter', { art: 'Oljebyte', qty: '2', spec: 'liter' }],
    ['Däck utbytta 4 st', { art: 'Däck utbytta', qty: '4', spec: '' }],
    ['Felgbänkläggning 4 st', { art: 'Felgbänkläggning', qty: '4', spec: '' }],
];
for (const [input, exp] of parseCases) {
    const got = voice.parseProtocolRow(input);
    check('parseProtocolRow: ' + JSON.stringify(input),
        got.art === exp.art && got.qty === exp.qty && got.spec === exp.spec);
}

// ---- Del 2: DOM-simulering av ProtocolVoice ----
const html = `<!DOCTYPE html><html><body>
<input id="p-reg"><input id="p-date" type="date"><input id="p-km"><input id="p-customer"><input id="p-tech">
<textarea id="p-description"></textarea>
<table id="p-table"><tbody>
<tr><td><input class="p-name"></td><td><input class="p-qty"></td><td><input></td></tr>
</tbody></table>
<button id="voice-start"></button><button id="voice-stop" hidden></button><button id="voice-cancel" hidden></button>
<textarea id="voice-transcript"></textarea>
<p id="voice-status"></p><p id="voice-heard" hidden></p>
<select id="voice-target">
<option value="row">row</option><option value="reg">reg</option><option value="date">date</option>
<option value="km">km</option><option value="customer">customer</option><option value="tech">tech</option>
<option value="description">description</option></select>
<select id="voice-destination"><option value="auto">auto</option></select>
<button id="voice-interpret"></button><button id="protocol-voice-apply"></button>
<button id="voice-undo"></button>
<button id="voice-read-proposal"></button><button id="voice-read"></button><button id="voice-read-stop" hidden></button>
<button id="voice-sound-toggle"></button>
<section id="voice-recovery" hidden><textarea id="voice-recovery-text"></textarea><button id="voice-recovery-use"></button><button id="voice-recovery-discard"></button></section>
<button id="protocol-open-voice"></button>
<details id="protocol-voice-panel"></details>
</body></html>`;

const dom = new JSDOM(html, { runScripts: 'dangerously', pretendToBeVisual: true });
const w = dom.getInternalVMContext();
w.__protocolVoiceLang = 'sv';
w.markProtocolContentChanged = function () {};
w.updateReview = function () {};
// Mocka läs-upp (speechSynthesis)
var spokenPieces = [];
w.SpeechSynthesisUtterance = function (text) { this.text = text; };
w.speechSynthesis = { cancel() {}, speak(u) { spokenPieces.push(u.text); } };
w.addRow = function () {
    var table = w.document.getElementById('p-table');
    var row = table.tBodies[0].insertRow();
    row.innerHTML = '<td><input class="p-name"></td><td><input class="p-qty"></td><td><input></td>';
    if (w.refreshVoiceDestination) w.refreshVoiceDestination();
    return row;
};
w.eval(invoiceVoice);
w.eval(protocolVoice);
w.document.dispatchEvent(new w.Event('DOMContentLoaded', { bubbles: true }));

check('ProtocolVoice definierad', typeof w.ProtocolVoice === 'object');
check('refreshVoiceDestination exponerad', typeof w.refreshVoiceDestination === 'function');

function apply(target, text) {
    w.document.getElementById('voice-target').value = target;
    w.document.getElementById('voice-transcript').value = text;
    w.document.getElementById('voice-interpret').click();
}

// Rad-införande
apply('row', 'Vindusviskare två');
check('rad: artikel', w.document.querySelector('#p-table .p-name').value === 'Vindusviskare');
check('rad: antal', w.document.querySelector('#p-table .p-qty').value === '2');

// Headerfält
apply('reg', 'ABC 123');
check('reg fylld', w.document.getElementById('p-reg').value === 'ABC 123');

apply('date', '14 mars 2025');
check('datum svenskt', w.document.getElementById('p-date').value === '2025-03-14');
apply('date', '2025-03-14');
check('datum ISO', w.document.getElementById('p-date').value === '2025-03-14');
apply('date', '14.03.2025');
check('datum punkt', w.document.getElementById('p-date').value === '2025-03-14');

apply('km', '124 500');
check('km fylld', w.document.getElementById('p-km').value === '124500');

apply('customer', 'Acme AB');
check('kund fylld', w.document.getElementById('p-customer').value === 'Acme AB');

apply('tech', 'Erik Lund');
check('tekniker fylld', w.document.getElementById('p-tech').value === 'Erik Lund');

apply('description', 'Utfört oljebyte');
check('beskrivning fylld', w.document.getElementById('p-description').value.indexOf('Utfört oljebyte') !== -1);

// Apply-knappen skapar ny rad och uppdaterar destination
w.document.getElementById('voice-target').value = 'row';
w.document.getElementById('voice-transcript').value = 'Bromsklossar fyra fram';
w.document.getElementById('protocol-voice-apply').click();
const rows = w.document.querySelectorAll('#p-table tbody tr');
check('apply: ny rad skapad', rows.length === 2);
check('apply: rad2 artikel', rows[1].querySelector('.p-name').value === 'Bromsklossar');
check('apply: rad2 antal', rows[1].querySelector('.p-qty').value === '4');
check('apply: rad2 spec', rows[1].cells[2].querySelector('input').value === 'fram');
check('destination uppdaterad', w.document.getElementById('voice-destination').options.length === 3);

// Ctrl+Enter
w.document.getElementById('voice-target').value = 'reg';
w.document.getElementById('voice-transcript').value = 'XYZ 999';
w.document.getElementById('voice-transcript').dispatchEvent(new w.KeyboardEvent('keydown', { key: 'Enter', ctrlKey: true, bubbles: true }));
check('Ctrl+Enter tillämpar', w.document.getElementById('p-reg').value === 'XYZ 999');

// Destination-select: explicit radval
w.document.getElementById('voice-destination').value = '0';
w.document.getElementById('voice-target').value = 'row';
w.document.getElementById('voice-transcript').value = 'Testartikel tre';
w.document.getElementById('voice-interpret').click();
check('explicit destination rad 0', w.document.querySelector('#p-table .p-name').value === 'Testartikel');

// ---- Undo ----
// Ändra rad 0 manually sedan röst-undo inte kan ångra (innehåll ändrades).
w.document.querySelector('#p-table .p-name').value = 'Manuell ändring';
w.document.getElementById('voice-undo').click();
check('undo avbryter när innehåll ändrats', w.document.querySelector('#p-table .p-name').value === 'Manuell ändring');

// Rad-införande + immediate undo
w.document.getElementById('voice-target').value = 'row';
w.document.getElementById('voice-transcript').value = 'Glasbyte två';
w.document.getElementById('voice-interpret').click();
check('rad införd för undo', w.document.querySelector('#p-table .p-name').value === 'Glasbyte');
w.document.getElementById('voice-undo').click();
check('undo återgår rad', w.document.querySelector('#p-table .p-name').value === 'Manuell ändring');

// Header undo
w.document.getElementById('voice-target').value = 'reg';
w.document.getElementById('voice-transcript').value = 'NEWREG';
w.document.getElementById('voice-interpret').click();
check('reg införd för undo', w.document.getElementById('p-reg').value === 'NEWREG');
w.document.getElementById('voice-undo').click();
check('undo återgår reg', w.document.getElementById('p-reg').value === 'XYZ 999');

// ---- Läs-upp (read-aloud) ----
w.document.getElementById('voice-read').click();
check('read-stop visible', w.document.getElementById('voice-read-stop').hidden === false);
check('read-aloud pratar', spokenPieces.length > 0);
check('read-aloud innehåller protokolltext', spokenPieces.join('').indexOf('Serviceprotokoll') !== -1);
w.document.getElementById('voice-read-stop').click();
check('read-stop hidden', w.document.getElementById('voice-read-stop').hidden === true);

// ---- Spoken commands ----
// rensa
w.document.getElementById('voice-transcript').value = 'garbage';
acceptSpeechCmd('rensa');
check('rensa rensar transcript', w.document.getElementById('voice-transcript').value === '');

// till kund
acceptSpeechCmd('till kund');
check('till kund växlar target', w.document.getElementById('voice-target').value === 'customer');

// nästa fält
acceptSpeechCmd('nästa fält');
check('nästa fält växlar', w.document.getElementById('voice-target').value !== 'customer');

// ångra senaste via röstkommando
w.document.getElementById('voice-target').value = 'reg';
w.document.getElementById('voice-transcript').value = 'CMDREG';
apply('reg', 'CMDREG');
check('cmd reg införd', w.document.getElementById('p-reg').value === 'CMDREG');
acceptSpeechCmd('ångra senaste');
check('cmd ångra senaste', w.document.getElementById('p-reg').value === 'XYZ 999');

// rad N fokus
w.document.getElementById('voice-target').value = 'row';
acceptSpeechCmd('rad 1');
check('cmd rad 1 fokus', w.document.querySelector('#p-table .p-name') && w.document.activeElement === w.document.querySelector('#p-table .p-name'));

function acceptSpeechCmd(text) {
    w.document.getElementById('voice-transcript').value = text;
    w.document.getElementById('voice-interpret').click();
}

console.log('\n' + pass + ' passed, ' + fail + ' failed');
process.exit(fail ? 1 : 0);
