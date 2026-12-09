/*
 * protocol_voice.js — röststyrning för serviceprotokollet (tabs/protocol.php).
 *
 * Använder samma röstarkitektur som fakturaunderlaget (invoice_voice.js):
 * SpeechRecognition (sv-SE, kontinuerlig, temporära resultat), ljudsignaler,
 * avbrottshantering (recovery), avslutningskommandon "slut"/"färdigt" och
 * radkommando "nästa". Skillnaden: ett protokoll har headerfält (reg, datum,
 * km, kund, tekniker, beskrivning) och materialrader med art/antal/spec,
 * och inga fakturaspecifika price-tokens eller personligt lärande.
 *
 * Tolkningen återanvänder window.InvoiceVoice.parseProtocolRow och
 * window.InvoiceVoice.parseDictation när modulen är uppelad.
 */
(function (root) {
    'use strict';

    function msg(sv, en) {
        return (root.__protocolVoiceLang === 'en') ? en : sv;
    }

    // Fallback-tolkare om InvoiceVoice inte är uppelad (t.ex. vid direkt test).
    var parseProtocolRow = function (text) {
        if (root.InvoiceVoice && typeof root.InvoiceVoice.parseProtocolRow === 'function') {
            return root.InvoiceVoice.parseProtocolRow(text);
        }
        var raw = String(text || '').trim();
        return { art: raw.slice(0, 200), qty: '', spec: '' };
    };
    var parseDictation = function (text) {
        if (root.InvoiceVoice && typeof root.InvoiceVoice.parseDictation === 'function') {
            return root.InvoiceVoice.parseDictation(text);
        }
        var raw = String(text || '').trim();
        return { customer: raw, reference: '', hasCustomer: true, hasReference: false, rowText: raw };
    };
    var number = function (text) {
        if (root.InvoiceVoice && typeof root.InvoiceVoice.number === 'function') {
            return root.InvoiceVoice.number(text);
        }
        return null;
    };

    function el(id) { return root.document ? root.document.getElementById(id) : null; }

    var destinationSelect = null;
    var activeVoiceRow = null;

    // Uppdatera destination-selecten med tillgängliga rader. Behåller vald rad.
    function refreshVoiceDestination() {
        var dest = destinationSelect;
        var table = el('p-table');
        if (!dest || !table || !table.tBodies.length) return;
        var body = table.tBodies[0];
        var previous = dest.value;
        var automatic = dest.querySelector('option[value="auto"]');
        // Behåll "auto"-alternativet först, låt oss bygga om resten.
        while (dest.options.length > 1) dest.remove(1);
        if (!automatic) {
            automatic = root.document.createElement('option');
            automatic.value = 'auto';
            automatic.textContent = msg('Nästa tomma rad', 'Next empty row');
            dest.appendChild(automatic);
        }
        for (var i = 0; i < body.rows.length; i++) {
            var option = root.document.createElement('option');
            option.value = String(i);
            option.textContent = msg('Rad ', 'Row ') + (i + 1);
            dest.appendChild(option);
        }
        // Behåll vald rad om den fortfarande finns.
        var matched = false;
        for (var j = 0; j < dest.options.length; j++) {
            if (dest.options[j].value === previous) { matched = true; break; }
        }
        dest.value = matched ? previous : 'auto';
    }

    // Hämta destination-raden för förslaget.
    function destinationRow() {
        var dest = destinationSelect;
        if (!dest || dest.value === 'auto' || dest.value === '') return activeVoiceRow;
        var index = parseInt(dest.value, 10);
        if (!isNaN(index)) {
            var table = el('p-table');
            if (table && table.tBodies.length) {
                var rows = table.tBodies[0].rows;
                if (index >= 0 && index < rows.length) {
                    activeVoiceRow = rows[index];
                    return rows[index];
                }
            }
        }
        return activeVoiceRow;
    }

    // Hitta nästa tomma rad (eller den första raden).
    function firstEmptyOrNewRow() {
        var table = el('p-table');
        if (table && table.tBodies.length) {
            var rows = table.tBodies[0].rows;
            for (var i = 0; i < rows.length; i++) {
                var name = rows[i].querySelector('.p-name');
                var qty = rows[i].querySelector('.p-qty');
                var spec = rows[i].cells[2] ? rows[i].cells[2].querySelector('input') : null;
                if (!(name && name.value.trim()) && !(qty && qty.value.trim()) && !(spec && spec.value.trim())) {
                    return rows[i];
                }
            }
        }
        // Ingen tom rad: skapa en ny via den befintliga addRow-funktionen.
        if (root.addRow && typeof root.addRow === 'function') return root.addRow();
        return null;
    }

    // Förbättra rad-relaterade fält från en tolkad protokollrad. Returnerar en
    // undo-funktion för att ångra denna röstinföring.
    function applyRowParse(parsed) {
        var target = destinationRow() || firstEmptyOrNewRow();
        if (!target) return null;
        var nameField = target.querySelector('.p-name');
        var qtyField = target.querySelector('.p-qty');
        var specField = target.cells[2] ? target.cells[2].querySelector('input') : null;
        var fields = [];
        if (nameField) fields.push(nameField);
        if (qtyField) fields.push(qtyField);
        if (specField) fields.push(specField);
        var before = fields.map(function (field) { return field.value; });
        if (nameField) {
            if (parsed.art) nameField.value = parsed.art.slice(0, 200);
        }
        if (qtyField && parsed.qty !== '') qtyField.value = parsed.qty;
        if (specField && parsed.spec) specField.value = parsed.spec.slice(0, 300);
        var after = fields.map(function (field) { return field.value; });
        // Markera att innehållet ändrats så autosparning/signatur patienter.
        if (root.markProtocolContentChanged && typeof root.markProtocolContentChanged === 'function') {
            root.markProtocolContentChanged();
        }
        if (root.updateReview && typeof root.updateReview === 'function') root.updateReview();
        var rowStatus = el('p-row-status');
        if (rowStatus) rowStatus.textContent = '';
        var row = target;
        return function () {
            // Återger bara om innehållet inte ändrats efter appliceringen.
            for (var i = 0; i < fields.length; i++) { if (fields[i].value !== after[i]) return false; }
            fields.forEach(function (field, index) { field.value = before[index]; });
            if (root.updateReview && typeof root.updateReview === 'function') root.updateReview();
            if (root.markProtocolContentChanged && typeof root.markProtocolContentChanged === 'function') root.markProtocolContentChanged();
            return true;
        };
    }

    // Förbättra header-fält baserat på target. Returnerar en undo-funktion.
    function applyHeaderParse(target, text, parsed) {
        var value = String(text || '').trim();
        var field = null;
        var previous = '';
        var appended = false;
        if (target === 'reg') {
            field = el('p-reg'); if (field) { previous = field.value; field.value = value.slice(0, 20); }
        } else if (target === 'date') {
            // Normalisera svenskt datum "14 mars 2025" / "2025-03-14" till YYYY-MM-DD.
            field = el('p-date');
            if (field) { previous = field.value; field.value = toIsoDate(value); }
        } else if (target === 'km') {
            field = el('p-km');
            if (field) {
                var digits = value.replace(/[^\d]/g, '');
                if (digits) { previous = field.value; field.value = digits.slice(0, 20); }
            }
        } else if (target === 'customer') {
            field = el('p-customer');
            if (field) { previous = field.value; field.value = (parsed && parsed.customer ? parsed.customer : value).slice(0, 180); }
        } else if (target === 'tech') {
            field = el('p-tech'); if (field) { previous = field.value; field.value = value.slice(0, 120); }
        } else if (target === 'description') {
            field = el('p-description');
            if (field) {
                previous = field.value;
                var combined = (previous ? previous + '\n' : '') + value.slice(0, 5000);
                field.value = Array.from(combined).slice(0, 5000).join('');
                appended = true;
            }
        }
        if (field) {
            if (root.markProtocolContentChanged && typeof root.markProtocolContentChanged === 'function') {
                root.markProtocolContentChanged();
            }
            var fieldEl = field;
            var applied = field.value;
            return function () {
                // Återger bara om innehållet inte ändrats efter appliceringen.
                if (fieldEl.value !== applied) return false;
                fieldEl.value = previous;
                fieldEl.dispatchEvent(new Event('input', { bubbles: true }));
                if (root.updateReview && typeof root.updateReview === 'function') root.updateReview();
                return true;
            };
        }
        return null;
    }

    // Normalisera svenskt datum till ISO YYYY-MM-DD (återger tydliga format).
    function toIsoDate(text) {
        var raw = String(text || '').trim();
        var iso = raw.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
        if (iso) return iso[1] + '-' + String(iso[2]).padStart(2, '0') + '-' + String(iso[3]).padStart(2, '0');
        var months = { januari: '01', februari: '02', mars: '03', april: '04', maj: '05', juni: '06', juli: '07', augusti: '08', september: '09', oktober: '10', november: '11', december: '12' };
        var sw = raw.match(/^(\d{1,4})\s+(januari|februari|mars|april|maj|juni|juli|augusti|september|oktober|november|december)[a-zé]*\s+(\d{4})$/i);
        if (sw) {
            var day = sw[1];
            var mon = months[sw[2].toLowerCase().replace(/e$/, '')];
            if (mon) return sw[3] + '-' + mon + '-' + String(day).padStart(2, '0');
        }
        var dot = raw.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/);
        if (dot) return dot[3] + '-' + String(dot[2]).padStart(2, '0') + '-' + String(dot[1]).padStart(2, '0');
        return raw.slice(0, 10);
    }

    function init() {
        var start = el('voice-start');
        var stop = el('voice-stop');
        var cancel = el('voice-cancel');
        var transcript = el('voice-transcript');
        var status = el('voice-status');
        var heard = el('voice-heard');
        var target = el('voice-target');
        var dest = el('voice-destination');
        destinationSelect = dest;
        var interpret = el('voice-interpret');
        var apply = el('protocol-voice-apply');
        var undoButton = el('voice-undo');
        var readProposal = el('voice-read-proposal');
        var readRecord = el('voice-read');
        var readStop = el('voice-read-stop');
        var recoveryPanel = el('voice-recovery');
        var recoveryText = el('voice-recovery-text');
        var recoveryUse = el('voice-recovery-use');
        var recoveryDiscard = el('voice-recovery-discard');

        if (!start || !transcript || !status) return;

        refreshVoiceDestination();

        // Exponera refresh-hook så protocol.php kan uppdatera destination-selecten
        // efter att rader läggs till eller tas bort.
        root.refreshVoiceDestination = refreshVoiceDestination;

        // Markera en rad i tabellen som destination när den klickas.
        var table = el('p-table');
        if (table && table.tBodies.length) {
            table.tBodies[0].addEventListener('mousedown', function (event) {
                var tr = event.target.closest ? event.target.closest('tr') : null;
                if (!tr || !table.tBodies[0].contains(tr)) return;
                activeVoiceRow = tr;
                var index = Array.prototype.indexOf.call(table.tBodies[0].rows, tr);
                if (destinationSelect) {
                    destinationSelect.value = String(index);
                    refreshVoiceDestination();
                }
            }, true);
        }

        var recognition = null;
        var recordingTimer = null;
        var voiceSessionGeneration = 0;
        var recoveryContext = null;
        var soundEnabled = true;
        var cueContext = null;
        var microphoneStarted = false;

        function setRecording(active) {
            start.disabled = active || (!root.SpeechRecognition && !root.webkitSpeechRecognition);
            if (stop) stop.hidden = !active;
            if (cancel) cancel.hidden = !active;
        }

        function clearRecovery() {
            recoveryContext = null;
            if (recoveryText) recoveryText.value = '';
            if (recoveryPanel) recoveryPanel.hidden = true;
        }
        if (recoveryDiscard) recoveryDiscard.addEventListener('click', clearRecovery);
        if (recoveryUse) recoveryUse.addEventListener('click', function () {
            if (recognition || !recoveryText || !recoveryText.value.trim()) return;
            if (currentTarget() !== recoveryContext) { clearRecovery(); return; }
            transcript.value = Array.from(recoveryText.value.trim()).slice(0, 1000).join('');
            transcript.dispatchEvent(new Event('input', { bubbles: true }));
            clearRecovery();
            status.textContent = msg('Ofärdigt utkast flyttat till rösttext. Kontrollera texten och välj Tolka text.', 'Unfinished draft moved to voice text. Check the text and choose Interpret.');
            transcript.focus();
        });
        root.addEventListener('pagehide', clearRecovery);

        function prepareSound() {
            if (!soundEnabled) return;
            try {
                var Audio = root.AudioContext || root.webkitAudioContext;
                if (!Audio) return;
                if (!cueContext || cueContext.state === 'closed') cueContext = new Audio();
                if (cueContext.state === 'suspended') {
                    var resumed = cueContext.resume(); if (resumed && resumed.catch) resumed.catch(function () {});
                }
            } catch (ignored) { /* Audio is optional. */ }
        }
        function playCue(started) {
            if (!soundEnabled || !cueContext || cueContext.state !== 'running' || root.document.hidden) return;
            try {
                var osc = cueContext.createOscillator(), gain = cueContext.createGain(), now = cueContext.currentTime;
                osc.type = 'sine'; osc.frequency.setValueAtTime(started ? 880 : 440, now);
                gain.gain.setValueAtTime(0, now); gain.gain.linearRampToValueAtTime(0.035, now + 0.01);
                gain.gain.linearRampToValueAtTime(0, now + 0.07);
                osc.connect(gain); gain.connect(cueContext.destination);
                osc.onended = function () { osc.disconnect(); gain.disconnect(); };
                osc.start(now); osc.stop(now + 0.08);
            } catch (ignored) { /* Muted/unsupported audio must not affect the form. */ }
        }
        var soundToggle = el('voice-sound-toggle');
        if (soundToggle) soundToggle.addEventListener('click', function () {
            soundEnabled = !soundEnabled;
            soundToggle.setAttribute('aria-pressed', String(soundEnabled));
            soundToggle.textContent = soundEnabled ? msg('Ljudsignaler på', 'Sound cues on') : msg('Ljudsignaler av', 'Sound cues off');
            if (soundEnabled) prepareSound();
        });
        root.addEventListener('pagehide', function () {
            if (cueContext) { try { var c = cueContext.close(); if (c && c.catch) c.catch(function () {}); } catch (ignored) {} cueContext = null; }
        });

        root.addEventListener('visibilitychange', function () {
            if (root.document.hidden && recognition) {
                status.textContent = msg('Mikrofonen pausades när sidan doldes. Starta igen när du är redo.', 'The microphone was paused when the page was hidden. Start again when ready.');
                var engine = recognition; recognition = null; setRecording(false);
                try { engine.abort(); } catch (e) { try { engine.stop(); } catch (ignored) {} }
            }
        });

        function currentTarget() {
            return target ? target.value : 'row';
        }

        var lastApplied = null;

        function undoApplied() {
            if (!lastApplied) return false;
            if (typeof lastApplied === 'function' && !lastApplied()) {
                status.textContent = msg('Ändringen kan inte ångras eftersom innehållet har ändrats efteråt.', 'The change cannot be undone because the content has since changed.');
                return true;
            }
            lastApplied = null;
            status.textContent = msg('Senaste användningen ångrades.', 'The last application was undone.');
            return true;
        }

        // Nästa rad för röstnavigering (ny rad / nästa). Gör inget om ett
        // oanvänt förslag finns — användaren måste först applicera eller rensa.
        function nextVoiceRow() {
            var pending = transcript.value.trim();
            if (pending) {
                status.textContent = msg('Ett förslag är oanvänt. Applicera eller rensa det innan du byter rad.', 'A proposal is unused. Apply or clear it before switching rows.');
                return false;
            }
            var table = el('p-table');
            if (!table || !table.tBodies.length) return false;
            var body = table.tBodies[0];
            var current = activeVoiceRow && body.contains(activeVoiceRow) ? Array.prototype.indexOf.call(body.rows, activeVoiceRow) : 0;
            var next = body.rows[current + 1];
            if (!next && root.addRow && typeof root.addRow === 'function') next = root.addRow();
            if (!next) { status.textContent = msg('Högst 50 rader kan läggas till.', 'At most 50 rows can be added.'); return false; }
            activeVoiceRow = next;
            if (destinationSelect) { destinationSelect.value = String(Array.prototype.indexOf.call(body.rows, next)); refreshVoiceDestination(); }
            var nameField = next.querySelector('.p-name');
            if (nameField) nameField.focus();
            status.textContent = msg('Klar på rad ', 'Ready on row ') + (Array.prototype.indexOf.call(body.rows, next) + 1) + '.';
            return true;
        }

        // Aktiva förslaget: tolka texten och tillämpa den. Gör först en röstkommando
        // (samma set som fakturarösten), annars tillämpar den dikterad text.
        function acceptSpeech(text) {
            var raw = String(text || '').trim();
            var normalized = raw.toLocaleLowerCase('sv-SE').replace(/[.!?,;:]+$/, '').trim();
            if (!raw) return false;
            if (Array.from(raw).length > 1000) {
                status.textContent = msg('Dikteringen blev för lång. Dela upp den i kortare förslag; inget har använts.', 'The dictation was too long. Split it into shorter suggestions; nothing was used.');
                return false;
            }
            // ---- Spoken commands (samma set som fakturarösten) ----
            if (normalized === 'läs förslaget' || normalized === 'läs upp förslaget') { if (readProposal) readProposal.click(); return true; }
            if (normalized === 'läs upp protokollet' || normalized === 'läs upp underlaget') { if (readRecord) readRecord.click(); return true; }
            if (normalized === 'ångra senaste') { undoApplied(); return true; }
            if (normalized === 'ny rad' || normalized === 'lägg till rad' || normalized === 'nästa') {
                if (currentTarget() !== 'row') { status.textContent = msg('Välj protokollrad först.', 'Select protocol row first.'); return true; }
                nextVoiceRow(); return true;
            }
            if (normalized === 'rensa' || normalized === 'rensa text' || normalized === 'rensa förslag' || normalized === 'avbryt') {
                transcript.value = '';
                transcript.dispatchEvent(new Event('input', { bubbles: true }));
                status.textContent = normalized === 'avbryt' ? msg('Förslaget avbröts och rensades.', 'The proposal was cancelled and cleared.') : msg('Förslaget rensades.', 'The proposal was cleared.');
                return true;
            }
            var fieldFocus = { 'till beskrivning': 'description', 'till artikel': 'row' };
            if (Object.prototype.hasOwnProperty.call(fieldFocus, normalized)) {
                target.value = fieldFocus[normalized];
                target.dispatchEvent(new Event('change', { bubbles: true }));
                status.textContent = msg('Fokus på ', 'Focus on ') + normalized.slice(5) + '.';
                return true;
            }
            if (normalized === 'nästa fält') {
                var order = ['row', 'reg', 'date', 'km', 'customer', 'tech', 'description'];
                var idx = order.indexOf(currentTarget());
                target.value = order[(idx + 1) % order.length];
                target.dispatchEvent(new Event('change', { bubbles: true }));
                status.textContent = msg('Växlat till ', 'Switched to ') + target.options[target.selectedIndex].textContent + '.';
                return true;
            }
            if (normalized === 'till kund' || normalized === 'till referens') {
                target.value = normalized === 'till kund' ? 'customer' : 'reference';
                target.dispatchEvent(new Event('change', { bubbles: true }));
                status.textContent = msg('Valt fält: ', 'Selected field: ') + target.options[target.selectedIndex].textContent + '.';
                return true;
            }
            var rowFocus = normalized.match(/^rad\s+(\d+|en|ett|två|tre|fyra|fem|six|sju|åtta|nio|tio)$/);
            if (rowFocus && currentTarget() === 'row') {
                var rowNum = number(rowFocus[1]);
                var tableEl = el('p-table');
                if (tableEl && tableEl.tBodies.length && rowNum && tableEl.tBodies[0].rows[rowNum - 1]) {
                    var row = tableEl.tBodies[0].rows[rowNum - 1];
                    activeVoiceRow = row;
                    if (destinationSelect) { destinationSelect.value = String(rowNum - 1); refreshVoiceDestination(); }
                    var nf = row.querySelector('.p-name');
                    if (nf) nf.focus();
                    status.textContent = msg('Fokus på rad ', 'Focus on row ') + rowNum + '.';
                } else status.textContent = msg('Raden finns inte.', 'The row does not exist.');
                return true;
            }

            var spoken = raw;
            var t = currentTarget();
            if (t === 'row') {
                var parsed = parseProtocolRow(spoken);
                var undo = applyRowParse(parsed);
                if (undo) {
                    lastApplied = undo;
                    status.textContent = msg('Raden är införd. Granska antal och spec innan du sparar.', 'The row has been entered. Review quantity and spec before saving.');
                    return true;
                }
                status.textContent = msg('Kunde inte lägga till raden. Säkerställ att det finns en rad att använda.', 'The row could not be added. Make sure a row is available.');
                return false;
            }
            var dict = parseDictation(spoken);
            var headerUndo = applyHeaderParse(t, spoken, dict);
            if (headerUndo) lastApplied = headerUndo;
            status.textContent = msg('Förslaget är infört. Granska texten innan du sparar.', 'The suggestion has been entered. Review the text before saving.');
            return true;
        }

        if (interpret) interpret.addEventListener('click', function () {
            if (recognition) return;
            var text = transcript.value;
            if (!text.trim()) return;
            acceptSpeech(text);
            transcript.value = '';
            transcript.dispatchEvent(new Event('input', { bubbles: true }));
        });
        if (apply) apply.addEventListener('click', function () {
            if (recognition) return;
            var text = transcript.value;
            if (!text.trim()) return;
            acceptSpeech(text);
            transcript.value = '';
            transcript.dispatchEvent(new Event('input', { bubbles: true }));
        });

        // Ctrl+Enter tillämpar förslaget direkt.
        if (transcript) transcript.addEventListener('keydown', function (event) {
            if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
                event.preventDefault();
                if (recognition) return;
                if (transcript.value.trim()) { acceptSpeech(transcript.value); transcript.value = ''; }
            }
        });

        // ---- Undo knapp ----
        if (undoButton) undoButton.addEventListener('click', function () {
            if (recognition) { status.textContent = msg('Avsluta eller avbryt inspelningen först.', 'Stop or cancel the recording first.'); return; }
            if (!undoApplied()) status.textContent = msg('Det finns ingen användning att ångra.', 'There is nothing to undo.');
        });

        // ---- Läs-upp (read-aloud), samma arkitektur som fakturarösten ----
        var speechGeneration = 0;
        function stopReading(showMessage) {
            speechGeneration++;
            if (root.speechSynthesis) { try { root.speechSynthesis.cancel(); } catch (ignored) {} }
            if (readStop) readStop.hidden = true;
            if (showMessage) status.textContent = msg('Uppläsningen stoppades.', 'The read-out was stopped.');
        }
        if (readStop) readStop.addEventListener('click', function () { stopReading(true); });
        root.addEventListener('pagehide', function () { stopReading(false); });
        function speakPieces(pieces, message, language) {
            stopReading(false);
            var generation = speechGeneration, chunks = [];
            pieces.forEach(function (piece) { var chars = Array.from(piece); while (chars.length) chunks.push(chars.splice(0, 220).join('')); });
            if (readStop) readStop.hidden = false;
            status.textContent = message;
            var index = 0;
            function speakNext() {
                if (generation !== speechGeneration) return;
                if (index >= chunks.length) { if (readStop) readStop.hidden = true; status.textContent = msg('Uppläsningen är klar.', 'Reading complete.'); return; }
                var utterance;
                try {
                    utterance = new root.SpeechSynthesisUtterance(chunks[index++]); utterance.lang = language;
                    utterance.onend = speakNext;
                    utterance.onerror = function () { if (generation === speechGeneration) { stopReading(false); status.textContent = msg('Uppläsningen avbröts. Kontrollera uppgifterna på skärmen.', 'Reading was interrupted. Check the entries on screen.'); } };
                    root.speechSynthesis.speak(utterance);
                } catch (error) { if (generation === speechGeneration) { stopReading(false); status.textContent = msg('Uppläsningen kunde inte startas. Kontrollera uppgifterna på skärmen.', 'Reading could not start. Check the entries on screen.'); } }
            }
            speakNext();
        }
        function fieldValue(id) { var field = el(id); return field ? (typeof field.value === 'string' ? field.value.trim() : String(field.textContent || '').trim()) : ''; }

        if (readProposal) readProposal.addEventListener('click', function () {
            if (recognition) { status.textContent = msg('Avsluta eller avbryt mikrofonen innan uppläsning.', 'Stop or cancel the microphone before reading.'); return; }
            voiceSessionGeneration++;
            if (!root.speechSynthesis || !root.SpeechSynthesisUtterance) { status.textContent = msg('Uppläsning stöds inte i den här webbläsaren.', 'Reading aloud is not supported in this browser.'); return; }
            if (!transcript.value.trim()) { status.textContent = msg('Diktera eller skriv text först.', 'Dictate or type text first.'); return; }
            var parsed = parseProtocolRow(transcript.value);
            var qty = parsed.qty ? parsed.qty.replace('.', msg(',', '.')) : msg('saknas', 'missing');
            var pieces = [
                msg('Röstförslag, inte infört på protokollrad.', 'Voice proposal, not applied to a protocol row.'),
                msg('Artikel: ', 'Article: ') + (parsed.art || msg('saknas', 'missing')) + '.',
                msg('Antal: ', 'Quantity: ') + qty + '.',
                msg('Specifikation: ', 'Specification: ') + (parsed.spec || msg('saknas', 'missing')) + '.',
                msg('Granska även uppgifterna på skärmen innan du använder förslaget.', 'Also review the entries on screen before applying the proposal.')
            ];
            speakPieces(pieces, msg('Läser bara förslaget, inte hela protokollet.', 'Reading only the proposal, not the whole report.'), 'sv-SE');
        });

        if (readRecord) readRecord.addEventListener('click', function () {
            if (recognition) { status.textContent = msg('Avsluta eller avbryt mikrofonen innan uppläsning.', 'Stop or cancel the microphone before reading.'); return; }
            voiceSessionGeneration++;
            if (!root.speechSynthesis || !root.SpeechSynthesisUtterance) { status.textContent = msg('Uppläsning stöds inte i den här webbläsaren.', 'Reading aloud is not supported in this browser.'); return; }
            var pieces = [
                msg('Serviceprotokoll. Registreringsnummer: ', 'Service report. Registration number: ') + (fieldValue('p-reg') || msg('saknas', 'missing')) + '.',
                msg('Datum: ', 'Date: ') + (fieldValue('p-date') || msg('saknas', 'missing')) + '.',
                msg('Mätarställning: ', 'Odometer: ') + (fieldValue('p-km') || msg('saknas', 'missing')) + '.',
                msg('Kund: ', 'Customer: ') + (fieldValue('p-customer') || msg('saknas', 'missing')) + '.',
                msg('Tekniker: ', 'Technician: ') + (fieldValue('p-tech') || msg('saknas', 'missing')) + '.',
                msg('Beskrivning: ', 'Description: ') + (fieldValue('p-description') || msg('saknas', 'missing')) + '.'
            ];
            var table = el('p-table');
            if (table && table.tBodies.length) {
                Array.prototype.forEach.call(table.tBodies[0].rows, function (row, index) {
                    var nameField = row.querySelector('.p-name');
                    var qtyField = row.querySelector('.p-qty');
                    var specField = row.cells[2] ? row.cells[2].querySelector('input') : null;
                    if (!nameField || (!nameField.value && !(qtyField && qtyField.value) && !(specField && specField.value))) return;
                    pieces.push(msg('Rad ', 'Row ') + (index + 1) + ': ' + (nameField.value || msg('artikel saknas', 'article missing')) + msg(', antal ', ', quantity ') + (qtyField ? qtyField.value : msg('saknas', 'missing')) + msg(', spec ', ', spec ') + (specField ? specField.value : msg('saknas', 'missing')) + '.');
                });
            }
            speakPieces(pieces, msg('Läser upp protokollet.', 'Reading the report aloud.'), 'sv-SE');
        });

        if (!root.SpeechRecognition && !root.webkitSpeechRecognition) {
            start.disabled = true;
            status.textContent = msg('Röstigenkänning stöds inte här. Du kan skriva och tolka texten i stället.', 'Speech recognition is not supported here. You can type and interpret the text instead.');
        } else {
            start.addEventListener('click', function () {
                if (recognition) return;
                voiceSessionGeneration++;
                prepareSound();
                var Engine = root.SpeechRecognition || root.webkitSpeechRecognition;
                var engine;
                try { engine = new Engine(); } catch (error) {
                    status.textContent = msg('Röstigenkänningen kunde inte startas.', 'Speech recognition could not start.'); return;
                }
                recognition = engine;
                var initialText = transcript.value, initialTarget = currentTarget();
                var fragments = [], cancelled = false, failed = false, voiceFinished = false, finishedText = '', lastHeard = '';

                function collectedSpeech() {
                    return fragments.filter(function (part) { return typeof part === 'string' && part.trim(); }).join(' ').trim();
                }
                function recoverDraft() {
                    var text = lastHeard || collectedSpeech();
                    if (!text.trim() || root.document.hidden || !recoveryPanel || !recoveryText) return false;
                    recoveryText.value = Array.from(text.trim()).slice(0, 1000).join('');
                    recoveryContext = initialTarget; recoveryPanel.hidden = false;
                    return true;
                }

                engine.lang = 'sv-SE'; engine.continuous = true; engine.interimResults = true; engine.maxAlternatives = 1;
                engine.onstart = function () {
                    if (recognition !== engine || cancelled || failed || microphoneStarted) return;
                    microphoneStarted = true; playCue(true);
                };
                engine.onresult = function (event) {
                    if (cancelled || failed || voiceFinished || recognition !== engine || !event.results) return;
                    lastHeard = Array.prototype.map.call(event.results, function (item) { return item && item[0] ? String(item[0].transcript || '') : ''; }).join(' ').trim();
                    var first = typeof event.resultIndex === 'number' ? event.resultIndex : 0;
                    for (var i = first; i < event.results.length; i++) {
                        var item = event.results[i];
                        if (item && item.isFinal !== false && item[0] && typeof item[0].transcript === 'string') fragments[i] = item[0].transcript;
                    }
                    var completed = collectedSpeech();
                    var finish = completed.match(/(?:^|[\s.,!?;:]+)(?:slut|färdigt)[\s.!?,;:]*$/i);
                    var nextLine = currentTarget() === 'row' && /(?:^|[\s.,!?;:]+)nästa(?:\s+rad)?[\s.!?,;:]*$/i.test(completed);
                    if (finish || nextLine) {
                        voiceFinished = true;
                        finishedText = finish ? completed.slice(0, finish.index).trim() : completed;
                        if (heard) { heard.hidden = true; heard.textContent = ''; }
                        status.textContent = msg('Avslutar och väntar på resultat…', 'Stopping and waiting for the result…');
                        try { engine.stop(); } catch (error) {
                            try { engine.abort(); } catch (ignored) { recognition = null; setRecording(false); }
                        }
                        return;
                    }
                    if (heard) {
                        var live = Array.prototype.map.call(event.results, function (item) { return item && item[0] ? String(item[0].transcript || '') : ''; }).join(' ').slice(0, 1000);
                        heard.textContent = msg('Mikrofonen hör: ', 'Microphone hears: ') + live;
                        heard.hidden = !live;
                    }
                };
                engine.onerror = function (event) {
                    if (recognition !== engine || cancelled) return;
                    failed = true;
                    var code = event && event.error;
                    status.textContent = code === 'not-allowed' || code === 'service-not-allowed'
                        ? msg('Mikrofonen eller rösttjänsten är blockerad. Kontrollera behörigheter i webbläsaren.', 'The microphone or speech service is blocked. Check browser permissions.')
                        : code === 'no-speech' ? msg('Inget tal uppfattades. Försök igen eller skriv manuellt.', 'No speech was detected. Try again or type manually.')
                        : code === 'network' ? msg('Rösttjänsten kunde inte nås. Kontrollera anslutningen eller skriv texten manuellt. Befintliga uppgifter är kvar.', 'The speech service could not be reached. Check your connection or type manually. Existing entries are kept.')
                        : code === 'audio-capture' ? msg('Ingen mikrofon kunde användas. Kontrollera att den är ansluten och inte upptagen av en annan app.', 'No microphone was available. Check that it is connected and not in use by another app.')
                        : msg('Röstinmatningen misslyckades. Försök igen eller skriv manuellt.', 'Voice input failed. Try again or type manually.');
                    var recovered = recoverDraft();
                    if (recovered) status.textContent += msg(' Text som hann uppfattas finns nedan som ett ofärdigt röstutkast. Inget har använts.', ' Text captured before the interruption is below as an unfinished voice draft. Nothing was applied.');
                    recognition = null; setRecording(false);
                    try { engine.abort(); } catch (ignored) {}
                };
                engine.onend = function () {
                    if (recognition !== engine) return;
                    recognition = null; setRecording(false);
                    if (cancelled || failed) return;
                    if (!voiceFinished && lastHeard && lastHeard !== collectedSpeech()) {
                        if (recoverDraft()) status.textContent = msg('Rösttjänsten avslutades innan all text blev slutlig. Texten finns som ett ofärdigt röstutkast. Inget har använts.', 'The speech service ended before all text was final. The text is available as an unfinished voice draft. Nothing was applied.');
                        return;
                    }
                    var spoken = voiceFinished ? finishedText : collectedSpeech();
                    if (voiceFinished && !spoken) { status.textContent = msg('Inspelningen avslutades. Ingen ny text att tolka; tidigare uppgifter är kvar.', 'Recording finished. No new text to interpret; existing entries are kept.'); return; }
                    if (!spoken) { status.textContent = msg('Inget tal uppfattades. Försök igen eller skriv manuellt.', 'No speech was detected. Try again or type manually.'); return; }
                    var outcome = acceptSpeech(spoken);
                    if (currentTarget() !== 'row' && outcome !== true) status.textContent = msg('Granska texten innan du använder den.', 'Review the text before applying it.');
                };
                if (stop) stop.onclick = function () {
                    if (recognition !== engine) return;
                    try { status.textContent = msg('Avslutar och väntar på resultat…', 'Stopping and waiting for the result…'); engine.stop(); }
                    catch (error) { status.textContent = msg('Kunde inte stoppa. Avbryt inspelningen i stället.', 'Could not stop. Cancel the recording instead.'); }
                };
                if (cancel) cancel.onclick = function () {
                    if (recognition !== engine) return;
                    cancelled = true; recognition = null; setRecording(false);
                    var stopped = false;
                    try { engine.abort(); stopped = true; } catch (error) { try { engine.stop(); stopped = true; } catch (stopError) {} }
                    status.textContent = stopped
                        ? msg('Inspelningen avbröts. Inget förslag användes.', 'The recording was cancelled. No suggestion was used.')
                        : msg('Kunde inte stoppa mikrofonen. Stäng sidan eller återkalla mikrofontillståndet. Inget förslag användes.', 'Could not stop the microphone. Close the page or revoke the microphone permission. No suggestion was used.');
                };
                try {
                    setRecording(true);
                    status.textContent = msg('Lyssnar… Diktera och säg ”slut” eller ”färdigt” när du är klar.', 'Listening… Dictate in Swedish and say “slut” or “färdigt” when done.');
                    engine.start();
                } catch (error) {
                    recognition = null; setRecording(false);
                    status.textContent = msg('Röstigenkänningen kunde inte startas. Försök igen.', 'Speech recognition could not start. Try again.');
                }
            });
        }

        // Mobil shortcut öppnar panelen och startar röstinmatning.
        var openVoice = el('protocol-open-voice');
        var voicePanel = el('protocol-voice-panel');
        if (openVoice && voicePanel) {
            openVoice.addEventListener('click', function () {
                voicePanel.open = true;
                openVoice.setAttribute('aria-expanded', 'true');
                if (voicePanel.scrollIntoView) voicePanel.scrollIntoView({ block: 'start' });
                if (!start.disabled) start.click();
            });
        }
    }

    var api = { init: init, parseProtocolRow: parseProtocolRow, parseDictation: parseDictation, number: number };
    if (root) root.ProtocolVoice = api;
    // Initialisera när DOM är klar. Scriptet ligger längst ner i body, så i en
    // verklig webbläsare är elementen redan parserade; DOMContentLoaded triggar
    // init. Om readyState redan är klar (test eller defer) körs init direkt.
    if (root && typeof root.document !== 'undefined') {
        if (root.document.readyState === 'loading') {
            root.document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    }
})(typeof window !== 'undefined' ? window : this);
