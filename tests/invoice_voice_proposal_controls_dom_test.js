'use strict';
// Production renderer and scripts with simulated recognition, synthesis and Web Audio.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { JSDOM, VirtualConsole } = require('jsdom');
const voice = require('../assets/invoice_voice.js');
const php = `require "tests/php/invoice_assistance_render_regression.php";
$GLOBALS['TEST_VOICE_PERSONAL']=true;
$GLOBALS['TEST_CATALOG']=[['id'=>str_repeat('b',32),'name'=>'Arbete','unit'=>'tim','price'=>500,'fixed_price'=>false],['id'=>str_repeat('c',32),'name'=>'Glasbyte','unit'=>'st','price'=>750,'fixed_price'=>true]];
$out=[]; foreach([false,true] as $pwa) foreach(['sv','en'] as $lang) $out[]=render_invoice(false,$pwa,[],$lang);
echo 'PROPOSAL_HTML:'.base64_encode(json_encode($out));`;
const output = execFileSync('npx', ['--yes','@php-wasm/cli','-r',php], { encoding:'utf8', maxBuffer:16*1024*1024 });
const forms = JSON.parse(Buffer.from(output.split('PROPOSAL_HTML:')[1], 'base64').toString());
const flush = () => new Promise(resolve => setImmediate(resolve));
function setup(html, mode = {}) {
    const errors = [], vc = new VirtualConsole(); vc.on('jsdomError', e => errors.push(e));
    const dom = new JSDOM(html, { url:'https://example.test/pwa-underlag.php', runScripts:'outside-only', pretendToBeVisual:true, virtualConsole:vc });
    const w = dom.window, d = w.document, get = s => d.querySelector(s);
    const tones = [], utterances = [], requests = [], contexts = [], profile = { learning:true,auto:false,reviewed:50,corrections:[],numeric_learning:false,numeric_corrections:[],share_learning:false };
    let engine, pending, releaseAuto, blockAuto = false;
    class Context {
        constructor() { if (mode.brokenAudio) throw Error('audio unavailable'); this.state = 'suspended'; this.currentTime = 1; contexts.push(this); }
        resume() { if (mode.blockedAudio) return Promise.reject(Error('not allowed')); this.state = 'running'; return Promise.resolve(); }
        close() { this.state = 'closed'; return Promise.resolve(); }
        createGain() { return { gain:{ setValueAtTime(){},linearRampToValueAtTime(){} }, connect(){}, disconnect(){} }; }
        createOscillator() {
            const tone = { frequency:0, disconnected:false }; tones.push(tone);
            return { frequency:{ setValueAtTime(value){ tone.frequency=value; } },connect(){},disconnect(){tone.disconnected=true;},start(){},stop(){ if(this.onended)this.onended(); } };
        }
    }
    class Recognition {
        constructor(){ engine=this; }
        start(){ if (!mode.delayedStart) this.onstart(); }
        stop(){ this.onend(); }
        abort(){ this.onend(); }
    }
    w[mode.prefixed ? 'webkitAudioContext' : 'AudioContext'] = Context;
    w.SpeechRecognition=Recognition; w.InvoiceVoice=voice; w.confirm=()=>true;
    w.matchMedia=()=>({matches:false,addEventListener(){},addListener(){}});
    w.SpeechSynthesisUtterance=function(text){this.text=text;};
    w.speechSynthesis={cancel(){pending=null;},speak(utterance){if(mode.brokenSpeech)throw Error('speech unavailable');utterances.push(utterance);pending=utterance;}};
    w.fetch=async(_url, options)=>{
        const p=options.body; if(!p || p.get('action')!=='voice_learning')return {ok:true,json:async()=>({ok:true})};
        const op=p.get('operation'); requests.push(op);
        if(op==='track_auto' && blockAuto){blockAuto=false;await new Promise(resolve=>{releaseAuto=resolve;});}
        return {ok:true,json:async()=>({ok:true,profile:structuredClone(profile),token:'a'.repeat(32)+'.token'})};
    };
    for(const script of d.querySelectorAll('script:not([src])'))w.eval(script.textContent);
    const start=()=>{get('#voice-start').click();return engine;};
    const say=text=>{const current=start();const result=[{transcript:text}];result.isFinal=true;current.onresult({results:[result]});if(get('#voice-start').disabled)current.onend();};
    const values=()=>['name','qty','unit','price'].map(key=>get('#voice-'+key).value);
    const drain=()=>{while(pending){const next=pending;pending=null;next.onend();}};
    return {dom,w,d,get,start,say,values,drain,utterances,tones,contexts,requests,profile,errors,blockAuto(){blockAuto=true;},releaseAuto(){releaseAuto();}};
}
(async()=>{
 for(const [i, html] of forms.entries()){
    const c=setup(html,{prefixed:i%2===1}); const {get,say,values}=c; await flush();
    get('#invoice-customer').value='PRIVATE CUSTOMER';get('#invoice-customer').dispatchEvent(new c.w.Event('input',{bubbles:true}));
    get('#invoice-reference').value='PRIVATE REFERENCE';get('#invoice-description').value='PRIVATE ASSIGNMENT';
    say('Arbete två timmar 500 kronor färdigt'); await flush();
    assert.deepEqual(values(),['Arbete','2','tim','500']);
    assert.deepEqual(c.tones.map(t=>t.frequency),[880,440],'Start and stop have distinct cues');
    assert.equal(c.contexts.length,1,'One audio context is reused'); assert.ok(c.tones.every(t=>t.disconnected));
    const transcript=get('#voice-transcript').value;
    say('ändra antal till tre slut'); assert.deepEqual(values(),['Arbete','3','tim','500']);
    assert.equal(get('#voice-transcript').value,transcript,'Keep original heard text for review/learning');
    say('ändra pris till 750,25 kronor färdigt'); assert.deepEqual(values(),['Arbete','3','tim','750.25']);
    say('ändra antalet till en och en halv slut');assert.equal(get('#voice-qty').value,'1.5');
    const corrected=values();
    for(const bad of ['ändra antal till minus tre','ändra antal till 100001','ändra pris till 10000001','ändra pris till 1,234','ändra pris till totalt 900','ändra antal till tre och pris till 700','ändra beskrivning till något annat']){
        say(bad+' färdigt');assert.deepEqual(values(),corrected,'Reject unsafe command atomically: '+bad);
    }
    assert.equal(get('.invoice-item-name').value,'','Commands never apply an invoice row');
    get('#voice-read-proposal').click();assert.equal(get('#voice-read-stop').hidden,false);c.drain();
    let text=c.utterances.map(u=>u.text).join('');
    assert.match(text,/Arbete/);assert.match(text,i%2?/1\.5/:/1,5/);assert.match(text,i%2?/750\.25/:/750,25/);
    assert.ok(!text.includes('PRIVATE'),'Proposal reading excludes unrelated customer/reference/assignment');
    assert.match(text,i%2?/hours/:/timmar/,'Use spoken unit names, not abbreviations');
    assert.equal(c.utterances[0].lang,i%2?'en-GB':'sv-SE');
    get('#voice-read-proposal').click();const speechError=c.utterances.at(-1);speechError.onerror();
    const beforeLateError=c.utterances.length;speechError.onend();assert.equal(c.utterances.length,beforeLateError,'An errored readout cannot resume from a late callback');
    const before=c.utterances.length;say('läs förslaget slut');assert.ok(c.utterances.length>before,'Spoken command reads proposal');
    const lastEngine=c.start();assert.equal(get('#voice-start').disabled,false,'Microphone stays off during reading');assert.ok(lastEngine);
    get('#voice-read-stop').click();
    const mutedCount=c.tones.length;get('#voice-sound-toggle').click();say('ändra antal till två slut');assert.equal(c.tones.length,mutedCount,'Mute affects cues only');
    assert.equal(get('#voice-sound-toggle').getAttribute('aria-pressed'),'false');get('#voice-sound-toggle').click();
    say('ändra antal till noll slut');assert.equal(get('#voice-qty').value,'0','Zero is an explicit valid correction');
    say('Arbete slut');const beforeMissing=c.utterances.length;get('#voice-read-proposal').click();c.drain();
    assert.match(c.utterances.slice(beforeMissing).map(u=>u.text).join(''),i%2?/missing/:/saknas/,'Incomplete proposals announce missing values without inventing numbers');
    say('Glasbyte två stycken 750 kronor slut');const fixed=values();
    say('ändra pris till 900 slut');assert.deepEqual(values(),fixed,'Fixed-price catalog protection is retained');
    say('ändra antal till tre slut');assert.equal(get('#voice-qty').value,'3');assert.equal(get('#voice-price').value,'750.00');
    get('#voice-read-proposal').click();const late=c.utterances.at(-1);
    get('#invoice-customer').value='OTHER CUSTOMER';get('#invoice-customer').dispatchEvent(new c.w.Event('change',{bubbles:true}));
    assert.equal(get('#voice-read-stop').hidden,true,'Customer change cancels reading');
    const speechCount=c.utterances.length;late.onend();assert.equal(c.utterances.length,speechCount,'Late speech callbacks cannot resume reading');
    say('ändra antal till fyra slut');assert.equal(get('#voice-qty').value,'3','New command cannot revive prior-customer proposal');
    get('#voice-read-proposal').click();assert.equal(c.utterances.length,speechCount,'Stale proposal is not read');
    get('#voice-transcript').dispatchEvent(new c.w.Event('input',{bubbles:true}));say('ändra pris till 800 slut');assert.equal(get('#voice-price').value,'750.00','Unparsed text cannot be corrected');
    get('#voice-clear').click();say('ändra antal till fem slut');assert.equal(get('#voice-qty').value,'','No implicit creation from an empty command');
    get('#voice-target').value='customer';get('#voice-target').dispatchEvent(new c.w.Event('change'));say('ändra antal till fem slut');assert.equal(get('#invoice-customer').value,'OTHER CUSTOMER');
    assert.ok(!c.requests.includes('save_invoice'));assert.deepEqual(c.errors,[]);
    c.w.dispatchEvent(new c.w.Event('pagehide'));assert.ok(c.contexts.every(ctx=>ctx.state==='closed'));
    c.dom.window.close();
 }
 // No cue while permission is pending or rejected; duplicate/late events are ignored.
 const delayed=setup(forms[0],{delayedStart:true});const engine=delayed.start();assert.equal(delayed.tones.length,0);
 engine.onstart();engine.onstart();assert.equal(delayed.tones.length,1);
 engine.onend();engine.onend();engine.onstart();assert.equal(delayed.tones.length,2);
 const denied=delayed.start();denied.onerror({error:'not-allowed'});assert.equal(delayed.tones.length,2);delayed.dom.window.close();
 for(const mode of [{brokenAudio:true},{blockedAudio:true},{brokenSpeech:true}]){
    const c=setup(forms[0],mode);c.say('Arbete två timmar 500 kronor slut');await flush();
    assert.equal(c.get('#voice-name').value,'Arbete','Optional audio failures do not break dictation');
    c.get('#voice-read-proposal').click();if(mode.brokenSpeech)assert.equal(c.get('#voice-read-stop').hidden,true);
    assert.deepEqual(c.errors,[]);c.dom.window.close();
 }
 const background=setup(forms[0]);background.say('Arbete två timmar 500 kronor slut');background.get('#voice-read-proposal').click();
 const staleSpeech=background.utterances.at(-1), beforeBackground=background.utterances.length;
 Object.defineProperty(background.d,'hidden',{value:true,configurable:true});background.d.dispatchEvent(new background.w.Event('visibilitychange'));
 assert.equal(background.get('#voice-read-stop').hidden,true);staleSpeech.onend();assert.equal(background.utterances.length,beforeBackground,'Hiding the page cancels reading without a late restart');
 background.w.dispatchEvent(new background.w.Event('pagehide'));assert.equal(background.contexts[0].state,'closed');background.dom.window.close();
 const noSpeech=setup(forms[0]);delete noSpeech.w.speechSynthesis;noSpeech.say('Arbete två timmar 500 kronor slut');noSpeech.get('#voice-read-proposal').click();assert.match(noSpeech.get('#voice-status').textContent,/stöds inte/);noSpeech.dom.window.close();
 // A new read/correction session cancels any previous in-flight automatic insertion.
 const auto=setup(forms[0]);auto.profile.auto=true;await flush();auto.blockAuto();auto.say('Arbete två timmar 500 kronor slut');await flush();
 auto.say('läs förslaget slut');auto.releaseAuto();await flush();await flush();
 assert.equal(auto.get('.invoice-item-name').value,'','Late auto response must not apply during a later read command');
 auto.get('#voice-read-stop').click();
 auto.blockAuto();auto.say('Arbete tre timmar 600 kronor slut');await flush();
 auto.get('#voice-read-proposal').click();auto.releaseAuto();await flush();await flush();
 assert.equal(auto.get('.invoice-item-name').value,'','Read button also cancels an in-flight automatic insertion');
 auto.get('#voice-read-stop').click();
 auto.blockAuto();auto.say('Arbete fyra timmar 700 kronor slut');await flush();auto.say('ändra antal till fem slut');auto.releaseAuto();await flush();await flush();
 assert.equal(auto.get('#voice-qty').value,'5');assert.equal(auto.get('.invoice-item-name').value,'','Correction never triggers an old automatic response');
 auto.dom.window.close();
 console.log('PASS: proposal-only spoken numeric corrections/readout, fixed prices, stale/empty/unparsed guards, no save/apply, cue lifecycle/mute/failures, speech privacy/cancellation and late automatic-response guard (portal/PWA, sv/en).');
})().catch(error=>{console.error(error);process.exitCode=1;});
