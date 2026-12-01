/* Local, conservative parsing of Swedish invoice suggestions. No audio is sent by this file. */
(function (root) {
    'use strict';
    var ones = { noll: 0, en: 1, ett: 1, två: 2, tre: 3, fyra: 4, fem: 5, sex: 6, sju: 7, åtta: 8, nio: 9, tio: 10, elva: 11, tolv: 12, tretton: 13, fjorton: 14, femton: 15, sexton: 16, sjutton: 17, arton: 18, nitton: 19 };
    var tens = { tjugo: 20, trettio: 30, fyrtio: 40, femtio: 50, sextio: 60, sjuttio: 70, åttio: 80, nittio: 90 };
    function integerWords(text) {
        if (Object.prototype.hasOwnProperty.call(ones, text)) return ones[text];
        if (Object.prototype.hasOwnProperty.call(tens, text)) return tens[text];
        // In written Swedish "ettusen" shares a t with "tusen".
        if (text.indexOf('ettusen') === 0) text = 'etttusen' + text.slice(7);
        var n = 0, pos = text.indexOf('tusen');
        if (pos >= 0) {
            var thousands = integerWords(text.slice(0, pos) || 'ett');
            if (thousands === null || thousands < 1 || thousands > 999) return null;
            n += thousands * 1000; text = text.slice(pos + 5);
            if (text.indexOf('tusen') >= 0) return null;
        }
        pos = text.indexOf('hundra');
        if (pos >= 0) {
            var hundreds = integerWords(text.slice(0, pos) || 'ett');
            if (hundreds === null || hundreds < 1 || hundreds > 9) return null;
            n += hundreds * 100; text = text.slice(pos + 6);
            if (text.indexOf('hundra') >= 0) return null;
        }
        if (!text) return n || null;
        if (Object.prototype.hasOwnProperty.call(ones, text)) return n + ones[text];
        for (var key in tens) {
            if (Object.prototype.hasOwnProperty.call(tens, key) && text.indexOf(key) === 0) {
                var end = text.slice(key.length);
                if (!end || (Object.prototype.hasOwnProperty.call(ones, end) && ones[end] < 10)) return n + tens[key] + (end ? ones[end] : 0);
            }
        }
        return null;
    }
    function number(value) {
        var text = String(value == null ? '' : value).toLocaleLowerCase('sv-SE').trim().replace(/\u00a0/g, ' ');
        if (!text) return null;
        if (/^\d{1,3}(?: \d{3})+(?:[.,]\d{1,2})?$/.test(text)) return Number(text.replace(/ /g, '').replace(',', '.'));
        if (/^\d+(?:[.,]\d{1,2})?$/.test(text)) return Number(text.replace(',', '.'));
        if (/^(?:en|ett) halv(?:a)?$/.test(text)) return 0.5;
        var half = text.match(/^(.+?)\s+och\s+(?:en|ett)\s+halv(?:a)?$/);
        if (half) { var wholeHalf = number(half[1]); return wholeHalf === null || !Number.isInteger(wholeHalf) ? null : wholeHalf + 0.5; }
        var decimal = text.match(/^(.+?)\s+komma\s+(.+)$/);
        if (decimal) {
            var whole = number(decimal[1]), fraction = decimal[2].trim();
            if (whole === null || !Number.isInteger(whole)) return null;
            if (/^[a-zåäö]+$/.test(fraction) && !Object.prototype.hasOwnProperty.call(ones, fraction)) {
                var spokenFraction = integerWords(fraction);
                if (spokenFraction !== null && spokenFraction >= 10 && spokenFraction <= 99) return Number(whole + '.' + spokenFraction);
            }
            var digitParts = fraction.split(/\s+/).map(function (part) {
                if (/^\d{1,2}$/.test(part)) return part;
                return Object.prototype.hasOwnProperty.call(ones, part) && ones[part] < 10 ? String(ones[part]) : '';
            });
            if (digitParts.some(function (part) { return part === ''; })) return null;
            var digits = digitParts.join('');
            if (!/^\d{1,2}$/.test(digits)) return null;
            return Number(whole + '.' + digits);
        }
        // Only Swedish number words, not arbitrary text joined into a number.
        if (!/^[a-zåäö\s]+$/.test(text)) return null;
        text = text.replace(/(hundra|tusen)\s+och\s+/g, '$1 ');
        return integerWords(text.replace(/\s+/g, ''));
    }
    var units = { timme: 'tim', timmar: 'tim', tim: 'tim', styck: 'st', stycken: 'st', st: 'st', kilometer: 'km', km: 'km', dag: 'dag', dagar: 'dag', meter: 'm', m: 'm', kilo: 'kg', kilogram: 'kg', kg: 'kg' };
    // Take the longest valid number suffix, but do not drop unrecognized words or
    // interpret an unsupported amount as a shorter, different number.
    function numberSuffix(prefix) {
        var trimmed = prefix.replace(/\s+$/g, '');
        var tokens = Array.from(trimmed.matchAll(/\S+/g));
        for (var i = 0; i < tokens.length; i++) {
            var start = tokens[i].index;
            var parsed = number(trimmed.slice(start));
            if (parsed !== null) {
                var previous = i > 0 ? tokens[i - 1][0] : '';
                if (previous && !/[,;]$/.test(previous) && (number(previous) !== null || /^(?:och|komma)$/i.test(previous))) return null;
                return { value: parsed, start: start };
            }
        }
        return null;
    }
    // Also accept quantity first, including the common compact form "2st".
    // Never turn a total or a conflicting /st suffix into a unit price.
    function parseQuantityFirst(raw) {
        var prefix = raw.match(/^(.+?)\s*(timmar|timme|tim|stycken|styck|st|kilometer|km|dagar|dag|meter|m|kilogram|kilo|kg)(?=[\s,;]|$)/i);
        if (!prefix) return null;
        var quantity = number(prefix[1]);
        if (quantity === null) return null;
        var result = { name: '', qty: String(quantity), unit: units[prefix[2].toLocaleLowerCase('sv-SE')], price: '' };
        var rest = raw.slice(prefix[0].length).replace(/^[\s,;]+/, '').trim();
        var moneyPattern = /(?:^|[\s,;])(kronor|krona|kr)(?=[\s,;\/]|$)/gi;
        var currencies = [], match;
        while ((match = moneyPattern.exec(rest))) currencies.push({ index: match.index + match[0].length - match[1].length, end: moneyPattern.lastIndex });
        if (currencies.length !== 1) { result.name = rest; return result; }
        var amount = currencies[0];
        var before = rest.slice(0, amount.index).replace(/\s+$/, '');
        var price = numberSuffix(before);
        if (!price) { result.name = rest; return result; }
        result.name = before.slice(0, price.start).replace(/[\s,;]+$/, '').trim();
        var tail = rest.slice(amount.end).trim();
        var qualifier = tail.match(/^(?:(?:per|i)\s+|\/\s*)?(timme|timmen|tim|styck|stycken|st|kilometer|km|dag|meter|kg|kilo)$/i);
        var suffixUnit = qualifier ? qualifier[1].toLocaleLowerCase('sv-SE').replace(/^timmen$/, 'timme') : '';
        if (!/\b(?:total|totalt|totalpris|summa)\b/i.test(rest) && (!tail || (suffixUnit && units[suffixUnit] === result.unit))) result.price = String(price.value);
        return result;
    }
    // Explicit labels delimit fields; never let customer metadata become an item name.
    function parseDictation(text) {
        var raw = String(text || '').trim();
        var party = { customer: '', reference: '', hasCustomer: false, hasReference: false, rowText: raw };
        var customerStart = raw.match(/^kund(?:en)?\s*:?\s+/i);
        var article = /(?:^|[\s,;])(?:artikel|beskrivning)\s*:?\s+/i.exec(raw);
        if (customerStart && article && article.index >= customerStart[0].length) {
            var header = raw.slice(customerStart[0].length, article.index).trim();
            // Mobile recognition sometimes joins the label to the school name.
            var reference = /(?:^|[\s,;])referens(?:nummer)?\s*:?\s*/i.exec(header);
            party.hasCustomer = true;
            party.customer = (reference ? header.slice(0, reference.index) : header).replace(/[\s,;:.]+$/, '').trim();
            if (reference) {
                party.hasReference = true;
                party.reference = header.slice(reference.index + reference[0].length).replace(/[\s,;:.]+$/, '').trim();
            }
            party.rowText = raw.slice(article.index + article[0].length);
        } else if (article && article.index === 0) party.rowText = raw.slice(article[0].length);
        return party;
    }
    function parseLabeledRow(raw) {
        var quantityLabel = /[\s,;]+antal(?:et)?\s*:?\s+/i.exec(raw);
        if (!quantityLabel) return null;
        var rest = raw.slice(quantityLabel.index + quantityLabel[0].length);
        var priceLabel = /[\s,;]+(kostnad|pris(?:et)?(?:\s+per\s+enhet)?|styckpris)\s*:?\s+/i.exec(rest);
        var quantityText = (priceLabel ? rest.slice(0, priceLabel.index) : rest).replace(/[\s,;:.]+$/, '').trim();
        var quantity = quantityText.match(/^(.+?)\s*(timmar|timme|tim|stycken|styck|st|kilometer|km|dagar|dag|meter|m|kilogram|kilo|kg)$/i);
        var result = { name: raw.slice(0, quantityLabel.index).replace(/[\s,;:.]+$/, '').trim(), qty: '', unit: '', price: '' };
        if (quantity) {
            var n = number(quantity[1]);
            result.unit = units[quantity[2].toLocaleLowerCase('sv-SE')];
            if (n !== null) result.qty = String(n);
        }
        if (!priceLabel) return result;
        var priceText = rest.slice(priceLabel.index + priceLabel[0].length).trim();
        var amount = priceText.match(/^(.+?)\s+(?:kronor|krona|kr)(?:\s*(?:(?:per|i)\s+|\/\s*)?(timme|timmen|tim|styck|stycken|st|kilometer|km|dag|meter|kg|kilo))?$/i);
        if (amount && !/\b(?:total|totalt|totalpris|summa)\b/i.test(raw)) {
            var p = number(amount[1]);
            var suffix = amount[2] ? units[amount[2].toLocaleLowerCase('sv-SE').replace(/^timmen$/, 'timme')] : '';
            if (p !== null && (!amount[2] || suffix === result.unit) && (priceLabel[1].toLocaleLowerCase('sv-SE') !== 'kostnad' || suffix)) result.price = String(p);
        }
        return result;
    }
    function parseRow(text) {
        var result = { name: '', qty: '', unit: '', price: '' };
        var raw = parseDictation(text).rowText.trim().replace(/[.!?]+\s*$/, '');
        if (!raw) return result;
        var labeled = parseLabeledRow(raw);
        if (labeled) return labeled;
        var quantityFirst = parseQuantityFirst(raw);
        if (quantityFirst) return quantityFirst;
        // Protect decimal commas, but keep separators between dictated fields.
        var normalized = raw.replace(/(\d),(?=\d)/g, '$1.');
        var pieces = normalized.split(/\s*[,;]\s*/);
        var unitPattern = /(?:^|[\s,;])(timmar|timme|tim|stycken|styck|st|kilometer|km|dagar|dag|meter|m|kilogram|kilo|kg)(?=[\s,;]|$)/gi;
        var matches = [], match;
        while ((match = unitPattern.exec(normalized))) matches.push({ index: match.index + (match[0].length - match[1].length), end: unitPattern.lastIndex, word: match[1].toLocaleLowerCase('sv-SE') });
        // Do not count the unit in a price suffix, such as "per timme".
        matches = matches.filter(function (entry) { return !/(?:\bper|\bi|\bkronor|\bkrona|\bkr|\/)\s*$/i.test(normalized.slice(0, entry.index)); });
        var moneyPattern = /(?:^|[\s,;])(kronor|krona|kr)(?=[\s,;]|$)/gi, money = [];
        while ((match = moneyPattern.exec(normalized))) money.push({ index: match.index + (match[0].length - match[1].length), end: moneyPattern.lastIndex });
        var quantity = matches.length === 1 ? matches[0] : null;
        var quantityParsed = false;
        var amount = money.length === 1 ? money[0] : null;
        if (quantity && (!amount || quantity.end < amount.index)) {
            var qtyPrefix = normalized.slice(0, quantity.index).replace(/[,;]\s*$/, '');
            var q = numberSuffix(qtyPrefix);
            if (q) {
                quantityParsed = true;
                result.qty = String(q.value); result.unit = units[quantity.word];
                result.name = raw.slice(0, q.start).replace(/[\s,;]+$/, '').trim();
            }
        }
        // A total amount is not a unit price. Do not convert or guess it.
        if (amount && !/\b(?:total|totalt|totalpris|summa)\b/i.test(normalized)) {
            var priceStart = quantity ? quantity.end : 0;
            var pricePrefix = normalized.slice(priceStart, amount.index).replace(/^[\s,;]+/, '').replace(/^(?:à|á|a|kostnad|pris(?:et)?|styckpris|per\s+enhet)\s+/i, '');
            var p = number(pricePrefix.trim());
            var tail = normalized.slice(amount.end).trim();
            var perUnit = tail.match(/^(?:(?:per|i)\s+|\/\s*)?(timme|tim|styck|stycken|st|kilometer|km|dag|meter|kg|kilo)(?:n)?$/i);
            if (p !== null && (!tail || (perUnit && result.unit === units[perUnit[1].toLocaleLowerCase('sv-SE')]))) {
                if (!/\bkostnad\b/i.test(normalized) || perUnit) result.price = String(p);
            }
        }
        if (!result.name && !quantityParsed) result.name = raw.slice(0, (pieces[0] || '').length).trim();
        return result;
    }
    var api = { parseRow: parseRow, parseDictation: parseDictation, number: number };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    if (root) root.InvoiceVoice = api;
})(typeof window !== 'undefined' ? window : null);

// Field dictation only proposes text. Saving and permission checks remain server-side.
(function () {
    'use strict';
    if (typeof window === 'undefined' || !window.document) return;
    function init() {
        document.querySelectorAll('[data-form-dictation]').forEach(function (panel) {
            var form = panel.closest('form');
            var target = panel.querySelector('[data-dictation-target]');
            var text = panel.querySelector('[data-dictation-text]');
            var start = panel.querySelector('[data-dictation-start]');
            var stop = panel.querySelector('[data-dictation-stop]');
            var cancel = panel.querySelector('[data-dictation-cancel]');
            var apply = panel.querySelector('[data-dictation-apply]');
            var status = panel.querySelector('[data-dictation-status]');
            var english = (document.documentElement.lang || '').toLowerCase().indexOf('en') === 0;
            function message(sv, en) { status.textContent = english ? en : sv; }
            function field() { var node = target.value === 'tc-reference-0' && form ? form.querySelector('[name="references[]"]') : document.getElementById(target.value); return node && form && form.contains(node) ? node : null; }
            var engine = null, timer = null;
            function recording(active) { start.disabled = active || !Engine; stop.hidden = !active; cancel.hidden = !active; apply.disabled = active; target.disabled = active; }
            function abort() {
                if (!engine) return;
                var old = engine; engine = null; clearTimeout(timer); recording(false);
                var stopped = false;
                try { old.abort(); stopped = true; } catch (ignore) { try { old.stop(); stopped = true; } catch (error) {} }
                if (stopped) message('Inspelningen avbröts. Inget fördes in.', 'Recording cancelled. Nothing was applied.');
                else message('Mikrofonen kunde inte stoppas. Stäng sidan eller återkalla behörigheten. Inget fördes in.', 'Could not stop the microphone. Close the page or revoke permission. Nothing was applied.');
            }
            var Engine = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!Engine) { start.disabled = true; message('Röstigenkänning stöds inte här. Du kan skriva texten i stället.', 'Speech recognition is unavailable. You can type instead.'); }
            start.addEventListener('click', function () {
                if (engine || !field()) return;
                var current; try { current = new Engine(); } catch (error) { message('Mikrofonen kunde inte startas.', 'Microphone could not start.'); return; }
                engine = current; var initialText = text.value, initialField = field(), initialValue = initialField.value, initialTarget = target.value;
                var fragments = [], failed = false;
                current.lang = 'sv-SE'; current.interimResults = false; current.maxAlternatives = 1;
                current.onresult = function (event) {
                    if (engine !== current || failed || !event.results) return;
                    for (var i = event.resultIndex || 0; i < event.results.length; i++) {
                        var result = event.results[i];
                        if (result && result.isFinal !== false && result[0] && typeof result[0].transcript === 'string') fragments[i] = result[0].transcript;
                    }
                };
                current.onerror = function (event) {
                    if (engine !== current) return; failed = true;
                    var code = event && event.error;
                    if (code === 'not-allowed' || code === 'service-not-allowed') message('Mikrofonen eller taltjänsten är blockerad. Kontrollera webbläsarens behörighet.', 'Microphone or speech service blocked. Check browser permissions.');
                    else if (code === 'no-speech') message('Inget tal uppfattades. Försök igen eller skriv.', 'No speech detected. Retry or type.');
                    else message('Röstinmatningen misslyckades. Försök igen eller skriv.', 'Dictation failed. Retry or type.');
                };
                current.onend = function () {
                    if (engine !== current) return;
                    engine = null; clearTimeout(timer); recording(false);
                    if (failed) return;
                    var spoken = fragments.filter(function (part) { return typeof part === 'string' && part.trim(); }).join(' ').trim();
                    if (!spoken) { message('Inget tal uppfattades. Försök igen eller skriv.', 'No speech detected. Retry or type.'); return; }
                    if (Array.from(spoken).length > 1000 || text.value !== initialText || field() !== initialField || initialField.value !== initialValue || target.value !== initialTarget) {
                        message('Texten är för lång eller ändrades under inspelningen. Inget fördes in.', 'Text was too long or changed during recording. Nothing was applied.'); return;
                    }
                    text.value = spoken;
                    message('Granska och korrigera texten, och för in den i fältet.', 'Review and correct the text, then apply it to the field.');
                };
                try { current.start(); recording(true); message('Lyssnar… Stoppa eller avbryt när du är klar.', 'Listening… Stop or cancel when finished.'); timer = setTimeout(abort, 30000); }
                catch (error) { engine = null; recording(false); message('Mikrofonen kunde inte startas. Kontrollera behörigheten.', 'Microphone could not start. Check permissions.'); }
            });
            stop.addEventListener('click', function () { if (engine) { try { engine.stop(); } catch (error) { abort(); } } });
            cancel.addEventListener('click', abort);
            window.addEventListener('pagehide', abort);
            document.addEventListener('visibilitychange', function () { if (document.hidden) abort(); });
            panel.addEventListener('toggle', function () { if (!panel.open) abort(); });
            apply.addEventListener('click', function () {
                if (engine) return;
                var node = field(), value = text.value.trim(), opt = target.options[target.selectedIndex], kind = opt && opt.dataset.kind;
                if (!node || node.disabled || node.readOnly || !value) { message('Välj ett tillgängligt fält och skriv eller diktera text.', 'Choose an available field and dictate or type text.'); return; }
                if (kind === 'price') {
                    var priceText = value.replace(/\s+(?:kr|kronor|krona)\.?$/i, '').trim();
                    var num = window.InvoiceVoice.number(priceText);
                    if (num === null || !Number.isFinite(num) || num < 0 || num > 10000000) { message('Priset kunde inte tolkas säkert. Skriv priset manuellt.', 'Price could not be interpreted safely. Enter it manually.'); return; }
                    value = String(num);
                } else if (kind === 'phone') {
                    var digits = {noll:'0', en:'1', ett:'1', två:'2', tre:'3', fyra:'4', fem:'5', sex:'6', sju:'7', åtta:'8', nio:'9'};
                    var parts = value.toLocaleLowerCase('sv-SE').trim().split(/\s+/), phone = '';
                    for (var i = 0; i < parts.length; i++) {
                        if (i === 0 && parts[i] === 'plus') phone += '+';
                        else if (/^\+?\d+$/.test(parts[i]) && (i === 0 || parts[i][0] !== '+')) phone += parts[i];
                        else if (Object.prototype.hasOwnProperty.call(digits, parts[i])) phone += digits[parts[i]];
                        else { message('Telefonnumret är otydligt. Skriv siffrorna manuellt.', 'Phone number is unclear. Enter the digits manually.'); return; }
                    }
                    value = phone;
                } else if (kind === 'unit') {
                    var unitWords = {styck:'st', stycken:'st', st:'st', timme:'tim', timmar:'tim', tim:'tim', kilometer:'km', km:'km', dagar:'dag', dag:'dag', meter:'m', m:'m', kilogram:'kg', kilo:'kg', kg:'kg'};
                    var normalized = value.toLocaleLowerCase('sv-SE').replace(/[.]$/, '').trim();
                    var wanted = unitWords[normalized] || normalized;
                    var options = Array.prototype.filter.call(node.options, function (o) { return o.value.toLocaleLowerCase('sv-SE') === wanted || o.textContent.trim().toLocaleLowerCase('sv-SE') === normalized; });
                    if (options.length !== 1) { message('Enheten är otydlig. Välj den manuellt.', 'Unit is unclear. Choose it manually.'); return; }
                    value = options[0].value;
                }
                if (node.maxLength > -1 && Array.from(value).length > node.maxLength) { message('Texten är för lång för fältet. Korta ned den.', 'Text is too long for this field. Shorten it.'); return; }
                node.value = value;
                node.dispatchEvent(new Event('input', {bubbles:true})); node.dispatchEvent(new Event('change', {bubbles:true}));
                var details = node.closest('details'); if (details) details.open = true;
                node.focus(); message('Texten är införd. Kontrollera uppgiften och spara själv.', 'Text applied. Check the field and save manually.');
            });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true}); else init();
})();
