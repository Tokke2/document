/* Local, conservative parsing of Swedish invoice suggestions. No audio is sent by this file. */
(function (root) {
    'use strict';
    var ones = { noll: 0, en: 1, ett: 1, två: 2, tre: 3, fyra: 4, fem: 5, sex: 6, sju: 7, åtta: 8, nio: 9, tio: 10, elva: 11, tolv: 12, tretton: 13, fjorton: 14, femton: 15, sexton: 16, sjutton: 17, arton: 18, nitton: 19 };
    var tens = { tjugo: 20, trettio: 30, fyrtio: 40, femtio: 50, sextio: 60, sjuttio: 70, åttio: 80, nittio: 90 };
    // Host pages can register a callback to report voice-parse failures to the
    // advanced troubleshooting fellogg. Never sends audio or user data.
    var reportParseError = null;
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
        // "tjugo och fem" style joins between a tens word and a ones word.
        // Spaces are already removed before this point, so match the bare join.
        var joined = text.indexOf('och');
        if (joined > 0) {
            var head = integerWords(text.slice(0, joined));
            if (head !== null && head >= 10 && head % 10 === 0 && head <= 90) {
                var tailValue = integerWords(text.slice(joined + 3));
                if (tailValue !== null && tailValue >= 0 && tailValue < 10) return n + head + tailValue;
            }
        }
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
        // "en halv" / "ett halvt" / "halva" as standalone
        if (/^(?:en|ett)\s+halv(?:a|t)?$/.test(text)) return 0.5;
        // Quarters: "en kvart" is a quarter, "två kvartar" half, "tre kvartar" three quarters.
        var quarter = text.match(/^(?:en|ett)\s+kvart$/) ? 'en'
            : text.match(/^två\s+kvartar$/) ? 'två'
            : text.match(/^tre\s+kvartar$/) ? 'tre' : null;
        if (quarter === 'en') return 0.25;
        if (quarter === 'två') return 0.5;
        if (quarter === 'tre') return 0.75;
        var half = text.match(/^(.+?)\s+och\s+(?:en|ett)\s+halv(?:a)?$/);
        if (half) { var wholeHalf = number(half[1]); return wholeHalf === null || !Number.isInteger(wholeHalf) ? null : wholeHalf + 0.5; }
        // "en och en halv", "två och en halv" etc.
        var compoundHalf = text.match(/^(.+?)\s+och\s+en\s+halv(?:a)?$/i);
        if (compoundHalf) { var ch = number(compoundHalf[1]); return ch === null ? null : ch + 0.5; }
        var decimal = text.match(/^(.+?)\s+komma\s+(.+)$/);
        if (decimal) {
            var whole = number(decimal[1]), fraction = decimal[2].trim().replace(/^(?:och|en|ett)\s+/i, '');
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
        // "punkt" as a decimal separator alternative to "komma"
        var dotDecimal = text.match(/^(.+?)\s+punkt\s+(.+)$/);
        if (dotDecimal) { return number(dotDecimal[1] + '.' + dotDecimal[2]); }
        // Only Swedish number words, not arbitrary text joined into a number.
        if (!/^[a-zåäö\s]+$/.test(text)) return null;
        text = text.replace(/(hundra|tusen)\s+och\s+/g, '$1 ');
        // Accept "åtta hundra" (800), "ett hundra" (100), "tjugo hundra" (2000) etc.
        var hundredPattern = text.match(/^(.+?)\s+hundra\s*(?:och\s+(.+))?$/);
        if (hundredPattern && !hundredPattern[2]) {
            var hVal = integerWords(hundredPattern[1].replace(/\s+/g, ''));
            if (hVal !== null && hVal >= 1 && hVal <= 999) return hVal * 100;
        }
        return integerWords(text.replace(/\s+/g, ''));
    }
    var units = { timme: 'tim', timmar: 'tim', tim: 'tim', styck: 'st', stycken: 'st', st: 'st', kilometer: 'km', km: 'km', dag: 'dag', dagar: 'dag', meter: 'm', m: 'm', kilo: 'kg', kilogram: 'kg', kg: 'kg', kvm: 'kvm', kvadratmeter: 'kvm', arbetstimme: 'tim', arbetstimmar: 'tim', timmar: 'tim' };
    // Additional Swedish number words and spoken decimals for robust parsing.
    var onesExt = { noll: 0, en: 1, ett: 1, två: 2, tre: 3, fyra: 4, fem: 5, sex: 6, sju: 7, åtta: 8, nio: 9, tio: 10, elva: 11, tolv: 12, tretton: 13, fjorton: 14, femton: 15, sexton: 16, sjutton: 17, arton: 18, nitton: 19, halv: 0.5, kvart: 0.25, tre kvartar: 0.75 };
    // Spoken Swedish decimal separators: "komma" (comma), "punkt" (dot), "och" (and)
    // Handle "en och en halv" (one and a half), "två och femtio" (twenty-five).
    // Also accept "åtta hundra" (eight hundred) and "ett hundra" (one hundred).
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
        // Voice-parse failures are reported to the advanced troubleshooting
        // fellogg when the host page wires up the callback (client_diagnostic).
        if (typeof reportParseError === 'function') {
            try { reportParseError('voice_parse_error', raw); } catch (ignore) {}
        }
        var quantityFirst = parseQuantityFirst(raw);
        if (quantityFirst) return quantityFirst;
        // Protect decimal commas, but keep separators between dictated fields.
        var normalized = raw.replace(/(\d),(?=\d)/g, '$1.');
        var pieces = normalized.split(/\s*[,;]\s*/);
        var unitPattern = /(?:^|[\s,;])(timmar|timme|tim|stycken|styck|st|kilometer|km|dagar|dag|meter|m|kilogram|kilo|kg|kvm|kvadratmeter)(?=[\s,;]|$)/gi;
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
    // Parse one service-protocol row: article/work, quantity, specification.
    // Protocol rows have no unit price, so the parser extracts art, qty and spec
    // from labelled, comma-separated or free dictation such as:
    //   "Vindusviskare två", "två Vindusviskare Fram", "2 st Vindusviskare Fram"
    //   "artikel Vindusviskare, antal 2, spec Fram"
    function parseProtocolRow(text) {
        var raw = String(text || '').trim().replace(/[.!?]+$/, '');
        if (!raw) return { art: '', qty: '', spec: '' };
        // Strip an explicit leading "artikel"/"beskrivning" label.
        var leadingLabel = raw.match(/^(?:artikel|beskrivning)\s*:?\s*/i);
        if (leadingLabel) raw = raw.slice(leadingLabel[0].length).trim();

        var result = { art: '', qty: '', spec: '' };
        var unitWords = /^(?:timmar|timme|tim|stycken|styck|st|kilometer|km|dagar|dag|meter|m|kilogram|kilo|kg|kvm|kvadratmeter)$/i;

        // 1) Explicit "spec" label: text after it is the specification.
        var specLabel = /(?:^|[\s,;])(?:spec(?:ifikation)?|teknisk\s+spec(?:ifikation)?|spec)\s*:?\s+/i.exec(raw);
        var specText = '';
        if (specLabel) {
            specText = raw.slice(specLabel.index + specLabel[0].length).replace(/[\s,;:]+$/, '').trim();
            raw = raw.slice(0, specLabel.index).replace(/[\s,;:]+$/, '').trim();
        }
        // 2) "antal" label: the number after it is the quantity.
        var qtyLabel = /(?:^|[\s,;])antal(?:et)?\s*:?\s+/i.exec(raw);
        if (qtyLabel) {
            var qtyRest = raw.slice(qtyLabel.index + qtyLabel[0].length);
            var qn = number(qtyRest.replace(/^(?:och|en|ett)\s+/i, '').split(/[\s,;]/)[0]);
            if (qn !== null) result.qty = String(qn);
            raw = raw.slice(0, qtyLabel.index).replace(/[\s,;:]+$/, '').trim();
        }

        // 3) Remaining text: split into tokens and locate the quantity number.
        var tokens = raw.split(/[\s,;]+/).filter(function (part) { return part !== ''; });
        var qtyIndex = -1;
        for (var i = 0; i < tokens.length; i++) {
            var bare = tokens[i].replace(/^(?:och|en|ett)\s+/i, '');
            if (number(bare) !== null && !/^(?:kronor|krona|kr|total|summa)$/i.test(tokens[i])) {
                qtyIndex = i;
                if (!result.qty) result.qty = String(number(bare));
                break;
            }
        }
        // 4) Build the article and specification. For quantity-first form
        //    ("två Vindusviskare Fram"), everything after the quantity is the
        //    article and the last token is guessed as the specification. For
        //    quantity-last or quantity-middle form, text before the quantity is
        //    the article and text after it is the specification.
        var artTokens = [], afterTokens = [];
        for (var j = 0; j < tokens.length; j++) {
            if (j === qtyIndex) continue;
            var isUnitNext = unitWords.test(tokens[j]) && (j === qtyIndex - 1 || j === qtyIndex + 1);
            if (isUnitNext) continue;
            if (qtyIndex === 0) artTokens.push(tokens[j]);
            else if (qtyIndex > 0 && j > qtyIndex) afterTokens.push(tokens[j]);
            else artTokens.push(tokens[j]);
        }
        if (qtyIndex === 0 && artTokens.length >= 2 && !specText) {
            // Quantity-first form: last token is the specification.
            specText = artTokens.pop().slice(0, 300);
        }
        if (!specText && afterTokens.length) specText = afterTokens.join(' ').slice(0, 300);
        result.art = artTokens.join(' ').replace(/^(?:och|en|ett)\s+/i, '').slice(0, 200).trim();
        result.spec = specText.slice(0, 300);
        // If nothing was found, keep the whole text as art.
        if (result.art === '' && result.qty === '' && result.spec === '') result.art = raw.slice(0, 200);
        return result;
    }
    /*
     * Multi-row dictation: split a comma/semicolon separated list of priced
     * items into separate rows, for example
     *   "glasreparation 750,01 kr, miljöavgift 750,01 kr, körbilavgift 750 kr"
     * A decimal comma (750,01) never splits. An optional leading
     * "kund <name> referens <ref>" header is extracted as the customer party.
     */
    function splitRows(raw) {
        // Split longer dictation sequences into one segment per row: comma and
        // semicolon boundaries that do not cut through numbers, newline
        // boundaries, and "och" when it introduces a new priced row.
        var out = [], current = '';
        var priceAfter = function (index) {
            return /(?:kr|kronor)\b|\d+\s*\d/.test(raw.slice(index, index + 160));
        };
        for (var i = 0; i < raw.length; i++) {
            var ch = raw[i];
            var boundary = false;
            // A comma/semicolon splits unless it is a decimal separator (the
            // next character is a digit, e.g. "250,50"). A following space,
            // letter or end always starts a new segment.
            if ((ch === ',' || ch === ';') && !/\d/.test(raw[i + 1] || '')) {
                boundary = true;
            } else if (ch === '\n') {
                boundary = true;
            } else if (ch === ' ' && /och\b/i.test(raw.slice(i, i + 4))) {
                // "och" introducing another priced row starts a new line.
                if (priceAfter(i + 3)) boundary = true;
            }
            if (boundary) {
                out.push(current);
                current = '';
            } else {
                current += ch;
            }
        }
        out.push(current);
        return out.map(function (part) {
            return part.replace(/^och\s+/i, '').trim();
        }).filter(function (part) { return part !== ''; });
    }

    // Parse one multi-row segment: "name price kr", "name kostnad X kr",
    // "name X kronor", optionally with an explicit "antal N" or a trailing
    // "per <unit>" qualifier. Missing quantity defaults to 1, unit to st.
    function parseMultiRow(segment) {
        var result = { name: '', qty: '', unit: '', price: '' };
        var raw = String(segment || '').trim().replace(/^(?:artikel|beskrivning)\s*:?\s*/i, '');
        var money = raw.match(/(?:^|[\s,;])(kronor|krona|kr)(?=[\s,;]|$)/i);
        if (!money) return result;
        var tail = raw.slice(money.index + money[0].length).trim();
        var perUnit = tail.match(/^(?:per|i)\s+(timmar|timme|tim|stycken|styck|st|kilometer|km|dagar|dag|meter|m|kilogram|kilo|kg)(?:n)?$/i);
        var priceText = raw.slice(0, money.index).replace(/[\s,;:.]+$/, '').trim();
        var label = priceText.match(/^(?:kostnad|pris(?:et)?|styckpris|kostnad\s+per\s+enhet)\s+(.+)$/i);
        var before = label ? label[1].trim() : priceText;
        var num = before.match(/([\d.,]+)\s*$/);
        if (!num) return result;
        var price = number(num[1]);
        if (price === null) return result;
        result.price = String(price);
        result.name = before.slice(0, num.index).replace(/[\s,;:.]+$/, '').trim();
        var qtyLabel = raw.match(/(?:^|[\s,;])antal(?:et)?\s*:?\s+([a-zåäö\d.,]+)/i);
        if (qtyLabel) {
            var q = number(qtyLabel[1]);
            if (q !== null) result.qty = String(q);
        } else {
            // Quantity words or a digit + unit directly after the name:
            // "glasreparation två stycken", "glasreparation 2 st".
            var qtyTail = result.name.match(/\s+((?:en|ett|två|tre|fyra|fem|sex|sju|åtta|nio|tio|tjugo|trettio|fyrtio|femtio|sextio|sjuttio|åttio|nittio|\d+(?:[.,]\d+)?)(?:\s+och\s+(?:en|ett))?)\s+(timmar|timme|tim|stycken|styck|st|kilometer|km|dagar|dag|meter|m|kilogram|kilo|kg)$/i);
            if (qtyTail) {
                var qn = number(qtyTail[1]);
                if (qn !== null) { result.qty = String(qn); result.unit = units[qtyTail[2].toLocaleLowerCase('sv-SE')]; result.name = result.name.slice(0, qtyTail.index).trim(); }
            }
        }
        result.qty = result.qty || '1';
        result.unit = perUnit ? units[perUnit[1].toLocaleLowerCase('sv-SE').replace(/^timmen$/, 'timme')] : 'st';
        return result;
    }

    function parseRows(text) {
        var party = { customer: '', reference: '', hasCustomer: false, hasReference: false, rows: [] };
        var raw = String(text || '').trim().replace(/[.!?]+$/, '');
        if (!raw) return party;
        var article = /(?:^|[\s,;])(?:artikel|beskrivning)\s*:?\s+/i.exec(raw);
        var segments = splitRows(article ? parseDictation(text).rowText : raw);
        var rows = segments.map(parseMultiRow).filter(function (row) {
            return row.name && row.price !== '' && row.price !== null;
        });
        if (rows.length >= 2) {
            party.rows = rows;
            if (article) {
                var parsed = parseDictation(text);
                party.customer = parsed.customer;
                party.reference = parsed.reference;
                party.hasCustomer = parsed.hasCustomer;
                party.hasReference = parsed.hasReference;
            } else {
                var firstPriced = -1;
                for (var s = 0; s < segments.length; s++) {
                    if (parseMultiRow(segments[s]).price !== '') { firstPriced = s; break; }
                }
                if (firstPriced > 0) {
                    var header = segments.slice(0, firstPriced).join(', ').replace(/^kund(?:en)?\s*:?\s+/i, '');
                    var reference = /(?:^|[\s,;])referens(?:nummer)?\s*:?\s*/i.exec(header);
                    party.hasCustomer = true;
                    party.customer = (reference ? header.slice(0, reference.index) : header).replace(/[\s,;:.\u2013\u2014-]+$/, '').trim();
                    if (reference) {
                        party.hasReference = true;
                        party.reference = header.slice(reference.index + reference[0].length).replace(/[\s,;:.\u2013\u2014-]+$/, '').trim();
                    }
                }
            }
        }
        return party;
    }

    var api = { parseRow: parseRow, parseDictation: parseDictation, parseProtocolRow: parseProtocolRow, parseRows: parseRows, number: number, setParseErrorReporter: function (fn) { reportParseError = typeof fn === 'function' ? fn : null; } };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    if (root) root.InvoiceVoice = api;
    // Register a reporter for parse failures when the host page provides one,
    // so voice-parse errors reach the complete troubleshooting fellogg without
    // this file needing to know about the reporting endpoint.
    if (root && typeof root.__invoiceVoiceParseError === 'function') {
        reportParseError = root.__invoiceVoiceParseError;
    }
})(typeof window !== 'undefined' ? window : null);
