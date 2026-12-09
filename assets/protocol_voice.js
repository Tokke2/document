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

    // Förbättra rad-relaterade fält från en tolkad protokollrad.
    function applyRowParse(parsed) {
        var target = destinationRow() || firstEmptyOrNewRow();
        if (!target) return false;
        var nameField = target.querySelector('.p-name');
        var qtyField = target.querySelector('.p-qty');
        var specField = target.cells[2] ? target.cells[2].querySelector('input') : null;
        if (nameField) {
            if (parsed.art) nameField.value = parsed.art.slice(0, 200);
        }
        if (qtyField && parsed.qty !== '') qtyField.value = parsed.qty;
        if (specField && parsed.spec) specField.value = parsed.spec.slice(0, 300);
        // Markera att innehållet ändrats så autosparning/signatur patienter.
        if (root.markProtocolContentChanged && typeof root.markProtocolContentChanged === 'function') {
            root.markProtocolContentChanged();
        }
        if (root.updateReview && typeof root.updateReview === 'function') root.updateReview();
        var rowStatus = el('p-row-status');
        if (rowStatus) rowStatus.textContent = '';
        return true;
    }

    // Förbättra header-fält baserat på target.
    function applyHeaderParse(target, text, parsed) {
        var value = String(text || '').trim();
        if (target === 'reg') {
            var reg = el('p-reg'); if (reg) reg.value = value.slice(0, 20);
        } else if (target === 'date') {
            // Normalisera svenskt datum "14 mars 2025" / "2025-03-14" till YYYY-MM-DD.
            var dateInput = el('p-date');
            if (dateInput) dateInput.value = toIsoDate(value);
        } else if (target === 'km') {
            var km = el('p-km');
            if (km) {
                var digits = value.replace(/[^\d]/g, '');
                if (digits) km.value = digits.slice(0, 20);
            }
        } else if (target === 'customer') {
            var customer = el('p-customer');
            if (customer) customer.value = (parsed && parsed.customer ? parsed.customer : value).slice(0, 180);
        } else if (target === 'tech') {
            var tech = el('p-tech'); if (tech) tech.value = value.slice(0, 120);
        } else if (target === 'description') {
            var desc = el('p-description');
            if (desc) desc.value = ((desc.value || '') + (desc.value ? '\n' : '') + value.slice(0, 5000)).slice(0, 5000);
        }
        if (root.markProtocolContentChanged && typeof root.markProtocolContentChanged === 'function') {
            root.markProtocolContentChanged();
        }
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

        // Aktiva förslaget: tolka texten och tillämpa den.
        function acceptSpeech(text) {
            var spoken = String(text || '').trim();
            if (!spoken) return false;
            if (Array.from(spoken).length > 1000) {
                status.textContent = msg('Dikteringen blev för lång. Dela upp den i kortare förslag; inget har använts.', 'The dictation was too long. Split it into shorter suggestions; nothing was used.');
                return false;
            }
            var t = currentTarget();
            if (t === 'row') {
                var parsed = parseProtocolRow(spoken);
                if (applyRowParse(parsed)) {
                    status.textContent = msg('Raden är införd. Granska antal och spec innan du sparar.', 'The row has been entered. Review quantity and spec before saving.');
                    return true;
                }
                status.textContent = msg('Kunde inte lägga till raden. Säkerställ att det finns en rad att använda.', 'The row could not be added. Make sure a row is available.');
                return false;
            }
            var dict = parseDictation(spoken);
            applyHeaderParse(t, spoken, dict);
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
