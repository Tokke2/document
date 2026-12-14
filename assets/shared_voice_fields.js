/*
 * shared_voice_fields.js — lättviktig röstinmatning för formulärfält.
 *
 * Används av skadeblankett och överlåtelseavtal för att diktera text i
 * vanliga input/textarea-fält. Använder samma SpeechRecognition-arkitektur
 * som fakturaunderlaget: sv-SE, kontinuerligt, temporära resultat,
 * avslutning med "slut" eller "färdigt", ljudsignaler och avbrottshantering.
 *
 * Modulen är konstruerad som en factory:Varje form skapar en röstinstans för sina specifika fält.
 */
(function (root) {
    'use strict';

    function msg(sv, en) {
        return (root.__sharedVoiceLang === 'en') ? en : sv;
    }

    function el(id) { return root.document ? root.document.getElementById(id) : null; }

    /**
     * Skapa en röstinstans för ett formulär.
     * @param {object} options — { panelId, startBtnId, stopBtnId, cancelBtnId, transcriptId, statusId, heardId, soundToggleId, fields: [{id, label, target}] }
     */
    function createVoiceFields(options) {
        var startBtn = el(options.startBtnId);
        var stopBtn = el(options.stopBtnId);
        var cancelBtn = el(options.cancelBtnId);
        var transcript = el(options.transcriptId);
        var status = el(options.statusId);
        var heard = el(options.heardId);
        var soundToggle = el(options.soundToggleId);
        var fields = options.fields || [];

        if (!startBtn || !transcript || !status || !window.SpeechRecognition && !window.webkitSpeechRecognition) return null;

        var recognition = null;
        var cancelled = false;
        var failed = false;
        var finished = false;
        var lastHeard = '';
        var soundOn = true;
        var currentFieldId = null;
        var priorText = '';

        function setStatus(text) { if (status) status.textContent = text; }

        function playCue(ok) {
            if (!soundOn || !root.AudioContext || !root.AudioContext.prototype.createOscillator) return;
            try {
                var ctx = new (root.AudioContext || root.webkitAudioContext)();
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.connect(gain); gain.connect(ctx.destination);
                osc.frequency.value = ok ? 880 : 320;
                gain.gain.setValueAtTime(0.0001, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.08, ctx.currentTime + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.15);
                osc.start(); osc.stop(ctx.currentTime + 0.15);
                osc.onended = function () { ctx.close(); };
            } catch (e) { /* Sound is optional */ }
        }

        function setRecording(active) {
            if (startBtn) { startBtn.hidden = active; startBtn.disabled = active; }
            if (stopBtn) stopBtn.hidden = !active;
            if (cancelBtn) cancelBtn.hidden = !active;
        }

        function getTargetField() {
            // If a target select is present and a value is chosen, use that field.
            if (options.targetSelectId) {
                var dest = el(options.targetSelectId);
                if (dest && dest.value) {
                    var chosen = el(dest.value);
                    if (chosen && !chosen.disabled && !chosen.readOnly && !chosen.hidden) return { field: chosen, fieldId: dest.value };
                }
            }
            for (var i = 0; i < fields.length; i++) {
                var f = el(fields[i].id);
                if (f && !f.disabled && !f.readOnly && !f.hidden) return { field: f, fieldId: fields[i].id };
            }
            return null;
        }

        function setCurrentField(fieldId) {
            currentFieldId = fieldId;
            setStatus(msg('Rösten riktas till ' + fieldLabel(fieldId) + '.', 'Voice is directed to ' + fieldLabel(fieldId) + '.'));
        }

        function fieldLabel(fieldId) {
            for (var i = 0; i < fields.length; i++) {
                if (fields[i].id === fieldId) return fields[i].label || fieldId;
            }
            return fieldId;
        }

        function applyTranscript(field) {
            var text = transcript.value.trim();
            if (!text || !field) return false;
            // "slut"/"färdigt" tas bort
            var cleaned = text.replace(/(?:^|[\s.,!?;:]+)(?:slut|färdigt)[\s.!?,;:]*$/i, '').trim();
            if (!cleaned) return false;
            field.value = Array.from(cleaned).slice(0, (field.maxLength || 250)).join('');
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
            return true;
        }

        function start() {
            if (recognition) return;
            var Engine = root.SpeechRecognition || root.webkitSpeechRecognition;
            if (!Engine) {
                setStatus(msg('Röstigenkänning stöds inte i denna webbläsare.', 'Speech recognition is not supported in this browser.'));
                return;
            }
            cancelled = false; failed = false; finished = false;
            recognition = new Engine();
            recognition.lang = 'sv-SE';
            recognition.continuous = true;
            recognition.interimResults = true;
            recognition.maxAlternatives = 1;

            var target = getTargetField();
            if (target) {
                currentFieldId = target.fieldId;
                target.field.focus();
            } else {
                currentFieldId = fields[0] ? fields[0].id : null;
            }

            recognition.onstart = function () {
                setRecording(true);
                playCue(true);
                setStatus(msg('Lyssnar… Diktera och avsluta med "slut" eller "färdigt".', 'Listening… Dictate and finish with "slut" or "färdigt".'));
            };

            recognition.onresult = function (event) {
                if (cancelled || failed || finished || recognition !== this || !event.results) return;
                lastHeard = Array.prototype.map.call(event.results, function (item) { return item && item[0] ? String(item[0].transcript || '') : ''; }).join(' ').trim();
                if (heard) {
                    var live = Array.prototype.map.call(event.results, function (item) { return item && item[0] ? String(item[0].transcript || '') : ''; }).join(' ').slice(0, 1000);
                    heard.textContent = msg('Mikrofonen hör: ', 'Microphone hears: ') + live;
                    heard.hidden = !live;
                }
                // Avsluta vid "slut" eller "färdigt"
                var completed = lastHeard;
                var finish = completed.match(/(?:^|[\s.,!?;:]+)(?:slut|färdigt)[\s.!?,;:]*$/i);
                if (finish) {
                    finished = true;
                    transcript.value = completed.slice(0, finish.index).trim();
                    if (heard) { heard.hidden = true; heard.textContent = ''; }
                    setStatus(msg('Avslutar och väntar på resultat…', 'Stopping and waiting for the result…'));
                    try { recognition.stop(); } catch (e) { try { recognition.abort(); } catch (ignored) {} }
                    return;
                }
            };

            recognition.onerror = function (event) {
                if (recognition !== this || cancelled) return;
                failed = true;
                var code = event && event.error;
                setStatus(code === 'not-allowed' || code === 'service-not-allowed'
                    ? msg('Mikrofonen eller rösttjänsten är blockerad.', 'The microphone or speech service is blocked.')
                    : code === 'no-speech' ? msg('Inget tal uppfattades.', 'No speech was detected.')
                    : code === 'network' ? msg('Rösttjänsten kunde inte nås.', 'The speech service could not be reached.')
                    : code === 'audio-capture' ? msg('Ingen mikrofon kunde användas.', 'No microphone was available.')
                    : msg('Röstinmatningen misslyckades.', 'Voice input failed.'));
                recognition = null;
                setRecording(false);
                try { recognition && recognition.abort(); } catch (ignored) {}
            };

            recognition.onend = function () {
                if (recognition !== this) return;
                recognition = null;
                setRecording(false);
                if (cancelled || failed) return;
                if (!finished && lastHeard) {
                    transcript.value = lastHeard;
                    setStatus(msg('Rösttjänsten avslutades. Texten finns i rösttextfältet. Granska och klicka för att använda.', 'The speech service ended. The text is in the voice text field. Review and click to apply.'));
                    return;
                }
                var spoken = finished ? transcript.value : lastHeard;
                if (!spoken) {
                    setStatus(msg('Inget tal uppfattades.', 'No speech was detected.'));
                    return;
                }
                var target2 = el(currentFieldId);
                if (target2 && applyTranscript(target2)) {
                    setStatus(msg('Texten är inmatad i ' + fieldLabel(currentFieldId) + '. Granska innan du sparar.', 'The text was entered in ' + fieldLabel(currentFieldId) + '. Review before saving.'));
                } else {
                    setStatus(msg('Texten finns i rösttextfältet. Granska och klicka för att använda.', 'The text is in the voice text field. Review and click to apply.'));
                }
            };

            try { recognition.start(); } catch (e) {
                setStatus(msg('Kunde inte starta röstinmatningen.', 'Could not start voice input.'));
                recognition = null;
                setRecording(false);
            }
        }

        function stop() {
            if (recognition !== this && recognition) {
                setStatus(msg('Avslutar och väntar på resultat…', 'Stopping and waiting for the result…'));
                try { recognition.stop(); } catch (e) { setStatus(msg('Kunde inte stoppa. Avbryt i stället.', 'Could not stop. Cancel instead.')); }
            }
        }

        function cancel() {
            if (!recognition) return;
            cancelled = true;
            recognition = null;
            setRecording(false);
            try { recognition && recognition.abort(); } catch (ignored) {}
            priorText = transcript.value;
            transcript.value = '';
            setStatus(msg('Inspelningen avbröts.', 'The recording was cancelled.'));
        }

        function applyManual() {
            var target = el(currentFieldId) || (getTargetField() && getTargetField().field);
            if (!target) { setStatus(msg('Välj ett fält först.', 'Select a field first.')); return; }
            if (applyTranscript(target)) {
                setStatus(msg('Texten är inmatad i ' + fieldLabel(currentFieldId || target.id) + '. Granska innan du sparar.', 'The text was entered. Review before saving.'));
            } else {
                setStatus(msg('Rösttexten är tom.', 'The voice text is empty.'));
            }
        }

        function clearText() {
            priorText = transcript.value;
            transcript.value = '';
            if (heard) { heard.hidden = true; heard.textContent = ''; }
            setStatus(msg('Rösttexten rensades.', 'The voice text was cleared.'));
        }

        // Event listeners
        if (startBtn) startBtn.addEventListener('click', start);
        if (stopBtn) stopBtn.addEventListener('click', stop);
        if (cancelBtn) cancelBtn.addEventListener('click', cancel);

        var applyBtn = el(options.applyBtnId);
        if (applyBtn) applyBtn.addEventListener('click', applyManual);

        var clearBtn = el(options.clearBtnId);
        if (clearBtn) clearBtn.addEventListener('click', clearText);

        if (soundToggle) {
            soundToggle.addEventListener('click', function () {
                soundOn = !soundOn;
                soundToggle.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
                soundToggle.textContent = soundOn ? msg('Ljudsignaler på', 'Sound cues on') : msg('Ljudsignaler av', 'Sound cues off');
            });
        }

        // Ctrl+Enter applies
        if (transcript) {
            transcript.addEventListener('keydown', function (event) {
                if (event.ctrlKey || event.metaKey) {
                    if (event.key === 'Enter') { event.preventDefault(); applyManual(); }
                }
            });
        }

        // Page hide: stop recognition
        root.addEventListener('pagehide', function () { if (recognition) cancel(); });

        // Update destination select if present
        if (options.destinationSelectId) {
            var dest = el(options.destinationSelectId);
            if (dest) {
                var refresh = function () {
                    dest.innerHTML = '';
                    fields.forEach(function (f, i) {
                        var opt = document.createElement('option');
                        opt.value = f.id;
                        opt.textContent = f.label;
                        dest.appendChild(opt);
                    });
                    if (dest.options.length) dest.selectedIndex = 0;
                };
                refresh();
                dest.addEventListener('change', function () { setCurrentField(dest.value); });
            }
        }

        return { start: start, stop: stop, cancel: cancel, apply: applyManual, clear: clearText };
    }

    root.SharedVoiceFields = { create: createVoiceFields };
})(typeof window !== 'undefined' ? window : null);
