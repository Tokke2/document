/*
 * portal_voice_nav.js — voice quick-select for the portal tab menu and the
 * customer register. Voice commands are in Swedish; the panel is bilingual.
 *
 * Two modes, selected by the host container:
 *   data-voice-nav="tabs"       — say a tab name ("fakturaunderlag", "protokoll")
 *     to switch the main menu quickly.
 *   data-voice-nav="customers"  — say a customer name to fill the customer
 *     search field, filter the list and highlight the best match.
 *
 * Like the invoice voice module this never sends audio or transcripts anywhere:
 * recognition runs in the browser via the Web Speech API.
 */
(function (root) {
    'use strict';

    var MESSAGES = {
        sv: {
            start: 'Röstval',
            panel: 'Röst-snabbval',
            help: 'Säg en flikens namn för att öppna den, till exempel "fakturaunderlag", "protokoll" eller "inställningar". Avsluta med "slut" eller "färdigt". Röstgenkänning kräver mikrofontillstånd och webbläsarstöd. Webbläsarens leverantör kan behandla ljudet externt.',
            startVoice: 'Starta röstval',
            stop: 'Stoppa och granska',
            cancel: 'Avbryt',
            unsupported: 'Röstgenkänning stöds inte här. Du kan använda musen i stället.',
            listening: 'Lyssnar… säg flikens namn.',
            finish: 'Avslutar och väntar på resultat…',
            noResult: 'Inget matchar det du sa. Säg en flikens namn igen.',
            navigated: 'Öppnar fliken.',
            ambiguous: 'Flera flikar matchar. Säg namnet mer precist.',
            noTab: 'Kunde inte hitta en flik med det namnet.',
            customerListening: 'Lyssnar… säg namnet på kunden.',
            customerFilled: 'Kundnamnet fylldes i och listan filtrerades.',
            customerNoMatch: 'Ingen kund matchar det du sa.',
            customerOne: 'Kunden valdes och markerades.',
            customerMany: 'Flera kunder matchar. Välj i listan eller säg namnet mer precist.',
            customerEmpty: 'Kundregisteret är tomt.'
        },
        en: {
            start: 'Voice',
            panel: 'Voice quick-select',
            help: 'Say a tab name to open it, for example "invoice basis", "service report" or "settings". Finish with "slut" or "färdigt". Voice recognition needs microphone permission and browser support. The browser provider may process audio externally.',
            startVoice: 'Start voice',
            stop: 'Stop and review',
            cancel: 'Cancel',
            unsupported: 'Voice recognition is not supported here. Use the mouse instead.',
            listening: 'Listening… say the tab name.',
            finish: 'Stopping and waiting for the result…',
            noResult: 'Nothing matched what you said. Say a tab name again.',
            navigated: 'Opening the tab.',
            ambiguous: 'Several tabs match. Say the name more precisely.',
            noTab: 'Could not find a tab with that name.',
            customerListening: 'Listening… say the customer name.',
            customerFilled: 'The customer name was filled in and the list filtered.',
            customerNoMatch: 'No customer matches what you said.',
            customerOne: 'The customer was selected and highlighted.',
            customerMany: 'Several customers match. Choose in the list or say the name more precisely.',
            customerEmpty: 'The customer register is empty.'
        }
    };

    function normalize(value) {
        var text = String(value || '').toLocaleLowerCase('sv-SE');
        if (typeof text.normalize === 'function') {
            text = text.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }
        return text.replace(/\s+/g, ' ').trim();
    }

    // Common Swedish short forms mapped to the tab keys used by the portal.
    var TAB_ALIASES = {
        kalender: 'calendar',
        dagsoversikt: 'calendar',
        protokoll: 'protocol',
        serviceprotokoll: 'protocol',
        verkstadsprotokoll: 'protocol',
        soek: 'search',
        sök: 'search',
        fakturaunderlag: 'invoice',
        faktura: 'invoice',
        underlag: 'invoice',
        skadeblankett: 'skadeblankett',
        skador: 'skadeblankett',
        överlåtelseavtal: 'overlatelseavtal',
        overlatelseavtal: 'overlatelseavtal',
        pdfarkiv: 'files',
        pdf: 'files',
        arkiv: 'files',
        historik: 'archive',
        inställningar: 'settings',
        inställning: 'settings'
    };

    function PortalVoiceNav(host, lang) {
        this.host = host;
        this.lang = lang === 'en' ? 'en' : 'sv';
        this.t = MESSAGES[this.lang];
        this.recognition = null;
        this.fragments = [];
        this.finished = false;
        this.recording = false;
        this.mode = host.getAttribute('data-voice-nav') || 'tabs';
        this.build();
    }

    PortalVoiceNav.prototype.build = function () {
        var self = this;
        var t = this.t;
        this.host.className = (this.host.className ? this.host.className + ' ' : '') + 'pvn-host';
        this.host.innerHTML =
            '<button type="button" class="btn btn-outline pvn-start" aria-expanded="false" aria-controls="pvn-panel-' + this.mode + '">' +
            '<svg class="pvn-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21M9 21h6"/></svg>' +
            t.start +
            '</button>' +
            '<details class="pvn-panel" id="pvn-panel-' + this.mode + '">' +
            '<summary class="pvn-summary"><svg class="pvn-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21M9 21h6"/></svg>' + t.panel + '</summary>' +
            '<p class="pvn-help">' + t.help + '</p>' +
            '<p class="pvn-status" role="status" aria-live="polite"></p>' +
            '<p class="pvn-heard" aria-live="off" hidden></p>' +
            '<button type="button" class="btn btn-outline pvn-start-btn">' + t.startVoice + '</button>' +
            '<button type="button" class="btn btn-outline pvn-stop" hidden>' + t.stop + '</button>' +
            '<button type="button" class="btn btn-outline pvn-cancel" hidden>' + t.cancel + '</button>' +
            '</details>';

        this.startBtn = this.host.querySelector('.pvn-start');
        this.panel = this.host.querySelector('.pvn-panel');
        this.startBtnInner = this.host.querySelector('.pvn-start-btn');
        this.stopBtn = this.host.querySelector('.pvn-stop');
        this.cancelBtn = this.host.querySelector('.pvn-cancel');
        this.status = this.host.querySelector('.pvn-status');
        this.heard = this.host.querySelector('.pvn-heard');

        var Engine = root.SpeechRecognition || root.webkitSpeechRecognition;
        this.engineAvailable = !!Engine;

        this.startBtn.addEventListener('click', function () {
            var open = self.panel.hasAttribute('open');
            self.panel.open = !open;
            self.startBtn.setAttribute('aria-expanded', String(!open));
        });

        this.startBtnInner.addEventListener('click', function () { self.start(); });
        this.stopBtn.addEventListener('click', function () { self.stop(false); });
        this.cancelBtn.addEventListener('click', function () { self.stop(true); });

        if (!this.engineAvailable) {
            this.startBtnInner.disabled = true;
            this.setStatus(t.unsupported);
        }

        root.addEventListener('pagehide', function () { if (self.recognition) self.abort(); });
        root.addEventListener('visibilitychange', function () {
            if (document.hidden && self.recognition) {
                self.abort();
                self.setStatus(self.lang === 'sv' ? 'Mikrofonen pausades när sidan doldes. Starta igen när du är redo.' : 'The microphone was paused when the page was hidden. Start again when ready.');
            }
        });
    };

    PortalVoiceNav.prototype.setStatus = function (text) {
        if (this.status) this.status.textContent = text;
    };

    PortalVoiceNav.prototype.setHeard = function (text) {
        if (!this.heard) return;
        if (!text) { this.heard.hidden = true; this.heard.textContent = ''; return; }
        this.heard.hidden = false;
        this.heard.textContent = text;
    };

    PortalVoiceNav.prototype.setRecording = function (recording) {
        this.recording = recording;
        if (this.startBtnInner) this.startBtnInner.disabled = recording || !this.engineAvailable;
        if (this.stopBtn) this.stopBtn.hidden = !recording;
        if (this.cancelBtn) this.cancelBtn.hidden = !recording;
        if (this.startBtn) this.startBtn.setAttribute('aria-pressed', String(recording));
    };

    PortalVoiceNav.prototype.collected = function () {
        return this.fragments.filter(function (part) { return typeof part === 'string' && part.trim(); }).join(' ').trim();
    };

    PortalVoiceNav.prototype.start = function () {
        if (this.recognition || !this.engineAvailable) return;
        var self = this;
        var Engine = root.SpeechRecognition || root.webkitSpeechRecognition;
        this.fragments = [];
        this.finished = false;
        this.finishedText = '';
        this.setStatus(this.mode === 'customers' ? this.t.customerListening : this.t.listening);
        try {
            var engine = new Engine();
            engine.lang = 'sv-SE';
            engine.continuous = true;
            engine.interimResults = true;
            engine.maxAlternatives = 1;
            this.recognition = engine;

            engine.onstart = function () { self.setRecording(true); };

            engine.onresult = function (event) {
                if (self.finished || self.recognition !== engine || !event.results) return;
                var last = '';
                var first = typeof event.resultIndex === 'number' ? event.resultIndex : 0;
                for (var i = first; i < event.results.length; i++) {
                    var item = event.results[i];
                    if (item && item.isFinal !== false && item[0] && typeof item[0].transcript === 'string') {
                        self.fragments[i] = item[0].transcript;
                    }
                    if (item && item[0] && typeof item[0].transcript === 'string') last += item[0].transcript + ' ';
                }
                self.setHeard(last.trim());
                var completed = self.collected();
                var finish = completed.match(/(?:^|[\s.,!?;:]+)(?:slut|färdigt)[\s.!?,;:]*$/i);
                if (finish) {
                    self.finished = true;
                    // Drop the trailing finish word from the text that will be applied.
                    self.finishedText = completed.slice(0, finish.index).replace(/[\s.,!?;:]+$/, '').trim();
                    self.setHeard('');
                    self.setStatus(self.t.finish);
                }
            };

            engine.onerror = function (event) {
                self.recognition = null;
                self.setRecording(false);
                if (event && (event.error === 'not-allowed' || event.error === 'service-not-allowed')) {
                    self.setStatus(self.lang === 'sv' ? 'Mikrofontillstånd nekat. Allowa mikrofonen i webbläsaren och försök igen.' : 'Microphone permission denied. Allow the microphone in the browser and try again.');
                } else if (event && event.error === 'no-speech') {
                    self.setStatus(self.mode === 'customers' ? self.t.customerListening : self.t.listening);
                } else {
                    self.setStatus(self.lang === 'sv' ? 'Rösttjänsten felade. Försök igen.' : 'The voice service failed. Try again.');
                }
            };

            engine.onend = function () {
                self.recognition = null;
                self.setRecording(false);
                self.setHeard('');
                if (self.finished) {
                    self.apply(self.finishedText || '');
                } else if (self.collected()) {
                    // Engine ended without a finish command; apply what we have.
                    self.apply(self.collected());
                }
            };

            engine.start();
        } catch (error) {
            this.recognition = null;
            this.setRecording(false);
            this.setStatus(this.lang === 'sv' ? 'Röstgenkänningen kunde inte startas.' : 'Speech recognition could not start.');
        }
    };

    PortalVoiceNav.prototype.stop = function (cancel) {
        if (!this.recognition) return;
        var engine = this.recognition;
        this.recognition = null;
        this.setRecording(false);
        this.setHeard('');
        if (cancel) {
            this.fragments = [];
            this.finished = true;
            this.setStatus(this.lang === 'sv' ? 'Inspelningen avbruten.' : 'Recording cancelled.');
            try { engine.abort(); } catch (ignored) { try { engine.stop(); } catch (ignored2) {} }
            return;
        }
        this.finished = true;
        if (!this.finishedText) this.finishedText = this.collected();
        this.setStatus(this.t.finish);
        try { engine.stop(); } catch (ignored) {}
    };

    PortalVoiceNav.prototype.abort = function () {
        if (!this.recognition) return;
        var engine = this.recognition;
        this.recognition = null;
        this.setRecording(false);
        this.setHeard('');
        try { engine.abort(); } catch (ignored) { try { engine.stop(); } catch (ignored2) {} }
    };

    // Apply one finished transcript to the target area.
    PortalVoiceNav.prototype.apply = function (text) {
        // Strip a leading command word so "öppna protokoll" matches like "protokoll"
        // and "sök Laxå kommun" matches like "Laxå kommun". Do this before
        // normalizing, which removes accents.
        var raw = String(text || '').trim().replace(/^(?:öppna|till|gå\s+till|välj)\s+/i, '');
        if (this.mode === 'customers') raw = raw.replace(/^(?:sök|sök\s+efter|välj|finn)\s+/i, '');
        var query = normalize(raw);
        if (!query) {
            this.setStatus(this.mode === 'customers' ? this.t.customerListening : this.t.listening);
            return;
        }
        if (this.mode === 'tabs') this.applyTab(query);
        else this.applyCustomer(raw.trim(), query);
    };

    PortalVoiceNav.prototype.applyTab = function (query) {
        var self = this;
        var tabs = Array.prototype.slice.call(document.querySelectorAll('.tabs .tab-btn'));
        var candidates = tabs.filter(function (tab) {
            var label = normalize(tab.textContent || '');
            if (!label) return false;
            if (label.indexOf(query) !== -1) return true;
            var key = (tab.getAttribute('href') || '').match(/[?&]tab=([^&]+)/);
            var tabKey = key ? decodeURIComponent(key[1]) : '';
            return TAB_ALIASES[query] === tabKey || TAB_ALIASES[query] === normalize(tabKey);
        });

        if (!candidates.length) {
            this.setStatus(this.t.noTab);
            return;
        }
        if (candidates.length > 1) {
            this.setStatus(this.t.ambiguous);
            return;
        }
        var target = candidates[0];
        var href = target.getAttribute('href');
        if (!href) {
            this.setStatus(this.t.noTab);
            return;
        }
        this.setStatus(this.t.navigated);
        root.location.href = href;
    };

    PortalVoiceNav.prototype.applyCustomer = function (rawQuery, query) {
        var cards = Array.prototype.slice.call(document.querySelectorAll('[data-customer-card]'));
        var search = document.getElementById('tc-customer-search');
        if (!cards.length) {
            this.setStatus(this.t.customerEmpty);
            return;
        }
        // Fill the existing search field so the native filter re-runs.
        if (search) {
            search.value = rawQuery;
            search.dispatchEvent(new Event('input', { bubbles: true }));
        }
        var matches = cards.filter(function (card) {
            if (card.hidden) return false;
            return normalize(card.getAttribute('data-search') || '').indexOf(query) !== -1;
        });
        if (!matches.length) {
            this.setStatus(this.t.customerNoMatch);
            return;
        }
        if (matches.length > 1) {
            this.setStatus(this.t.customerMany);
            return;
        }
        var card = matches[0];
        var name = (card.querySelector('.tc-customer-name') || {}).textContent || '';
        card.classList.add('pvn-highlight');
        root.setTimeout(function () { card.classList.remove('pvn-highlight'); }, 2600);
        if (typeof card.scrollIntoView === 'function') {
            try { card.scrollIntoView({ block: 'center' }); } catch (ignored) {}
        }
        this.setStatus(this.t.customerOne + (name ? ' ' + name : ''));
    };

    function init() {
        var hosts = document.querySelectorAll('[data-voice-nav]');
        Array.prototype.forEach.call(hosts, function (host) {
            if (host.getAttribute('data-voice-nav-ready') === '1') return;
            host.setAttribute('data-voice-nav-ready', '1');
            var lang = (document.documentElement.getAttribute('lang') || 'sv').indexOf('en') === 0 ? 'en' : 'sv';
            new PortalVoiceNav(host, lang);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    root.PortalVoiceNav = { init: init, normalize: normalize };
})(window);
