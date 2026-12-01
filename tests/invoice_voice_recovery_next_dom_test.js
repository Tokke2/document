'use strict';
// Simulated recognition against real rendered invoice portal/PWA scripts.
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {JSDOM,VirtualConsole}=require('jsdom');
const voice=require('../assets/invoice_voice.js');
const php=`require "tests/php/invoice_assistance_render_regression.php";
$GLOBALS['TEST_VOICE_PERSONAL']=true;
$GLOBALS['TEST_CATALOG']=[['id'=>str_repeat('b',32),'name'=>'Arbete','unit'=>'tim','price'=>500,'fixed_price'=>false]];
$out=[];foreach([false,true] as $pwa)foreach(['sv','en'] as $lang)$out[]=render_invoice(false,$pwa,[],$lang);
echo 'RECOVERY_HTML:'.base64_encode(json_encode($out));`;
const output=execFileSync('npx',['--yes','@php-wasm/cli','-r',php],{encoding:'utf8',maxBuffer:16*1024*1024});
const forms=JSON.parse(Buffer.from(output.split('RECOVERY_HTML:')[1],'base64').toString());
const result=(text,isFinal=true)=>{const r=[{transcript:text}];r.isFinal=isFinal;return r;};
const flush=()=>new Promise(resolve=>setImmediate(resolve));
function setup(html){
 const errors=[],vc=new VirtualConsole();vc.on('jsdomError',e=>errors.push(e));
 const dom=new JSDOM(html,{url:'https://example.test/pwa-underlag.php',runScripts:'outside-only',pretendToBeVisual:true,virtualConsole:vc});
 const w=dom.window,d=w.document,get=s=>d.querySelector(s),requests=[];
 let engine,confirm=true;
 const profile={learning:true,auto:false,reviewed:50,corrections:[],numeric_learning:false,numeric_corrections:[],share_learning:false};
 class Recognition{constructor(){engine=this;this.stops=0;}start(){}stop(){this.stops++;this.onend();}abort(){this.onend();}}
 w.SpeechRecognition=Recognition;w.InvoiceVoice=voice;w.confirm=()=>confirm;
 w.matchMedia=()=>({matches:false,addListener(){},addEventListener(){}});
 w.fetch=async(_url,options)=>{const p=options.body;if(p&&p.get('action')==='voice_learning')requests.push(p.get('operation'));return {ok:true,json:async()=>({ok:true,profile:structuredClone(profile),token:'a'.repeat(32)+'.token'})};};
 for(const script of d.querySelectorAll('script:not([src])'))w.eval(script.textContent);
 const start=()=>{get('#voice-start').click();return engine;};
 const send=(e,results,resultIndex=0)=>e.onresult({results,resultIndex});
 const say=text=>{const e=start();send(e,[result(text)]);if(get('#voice-start').disabled)e.onend();return e;};
 const values=()=>['name','qty','unit','price'].map(key=>get('#voice-'+key).value);
 const rows=()=>Array.from(d.querySelectorAll('#invoice-table tbody tr'));
 return {dom,w,d,get,start,send,say,values,rows,errors,requests,profile,confirm(value){confirm=value;}};
}
(async()=>{
 for(const [i,html] of forms.entries()){
  const c=setup(html),{get,start,send,say,rows}=c;await flush();
  say('Arbete två timmar 500 kronor slut');
  const oldText=get('#voice-transcript').value,oldValues=c.values();
  const broken=start();send(broken,[result('Arbete tre timmar'),result('750 kronor',false)]);
  broken.onerror({error:'network'});broken.onend();
  assert.equal(get('#voice-recovery').hidden,false);
  assert.equal(get('#voice-recovery-text').value,'Arbete tre timmar 750 kronor','Recover finals plus latest interim text');
  assert.equal(get('#voice-transcript').value,oldText);assert.deepEqual(c.values(),oldValues,'Error never overwrites current proposal');
  assert.equal(rows()[0].querySelector('.invoice-item-name').value,'');
  assert.equal(get('#voice-start').disabled,false,'Recovery does not lock microphone');
  send(broken,[result('LATE WRONG TEXT')]);assert.equal(get('#voice-recovery-text').value,'Arbete tre timmar 750 kronor','Late results cannot rewrite recovered text');
  c.confirm(false);get('#voice-recovery-use').click();assert.equal(get('#voice-transcript').value,oldText,'Replacement can be declined');
  c.confirm(true);get('#voice-recovery-text').value='Arbete tre timmar 750 kronor';get('#voice-recovery-use').click();
  assert.equal(get('#voice-recovery').hidden,true);assert.equal(get('#voice-transcript').value,'Arbete tre timmar 750 kronor');
  get('#voice-apply').click();assert.equal(rows()[0].querySelector('.invoice-item-name').value,'','Recovered text requires explicit interpretation');
  get('#voice-parse').click();get('#voice-apply').click();assert.equal(rows()[0].querySelector('.invoice-item-qty').value,'3');
  assert.equal(rows()[0].querySelector('.invoice-item-price').value,'750');
  // A finalized standalone next works immediately, without saying slut or clicking Stop.
  const next=start();send(next,[result('nästa',false)]);assert.equal(next.stops,0,'Interim next is not a command');
  send(next,[result('NÄSTA,')]);assert.equal(next.stops,1);assert.equal(rows().length,2);assert.equal(c.d.activeElement,rows()[1].querySelector('.invoice-item-name'));
  const count=rows().length;next.onend();assert.equal(rows().length,count,'No duplicate navigation from late onend');
  // Text plus nästa leaves a reviewable proposal and advances only on explicit approval.
  const trailing=start();send(trailing,[result('Arbete fyra timmar 600 kronor,nästa rad;')]);
  assert.equal(trailing.stops,1);assert.equal(rows().length,2);assert.equal(get('#voice-name').value,'Arbete');
  assert.ok(!get('#voice-transcript').value.includes('nästa'));
  assert.equal(rows()[1].querySelector('.invoice-item-name').value,'','Next never silently approves the dictated row');
  get('#voice-apply').click();assert.equal(rows()[1].querySelector('.invoice-item-name').value,'Arbete');assert.equal(rows().length,3,'Advance after review and approval');
  const incomplete=start();send(incomplete,[result('Arbete nästa')]);assert.equal(get('#voice-transcript').value,'Arbete','Do not put next into an incomplete proposal');
  const beforeIncomplete=rows().length;get('#voice-apply').click();assert.equal(rows().length,beforeIncomplete,'Incomplete row cannot advance before validation');
  get('#voice-clear').click();
  // Customer text containing nästa, including the bare word, never navigates/stops.
  get('#voice-target').value='customer';get('#voice-target').dispatchEvent(new c.w.Event('change'));
  const customer=start();send(customer,[result('Nästa')]);assert.equal(customer.stops,0);assert.equal(rows().length,3);
  send(customer,[result('Nästa Bil AB')]);customer.onend();assert.equal(get('#voice-transcript').value,'Nästa Bil AB');assert.equal(rows().length,3);
  const customerDraft=start();send(customerDraft,[result('Ny kund',false)]);customerDraft.onerror({error:'network'});
  get('#voice-recovery-use').click();get('#voice-apply').click();assert.equal(get('#invoice-customer').value,'','Customer draft also requires an explicit interpretation');
  get('#voice-parse').click();get('#voice-apply').click();assert.equal(get('#invoice-customer').value,'Ny kund');
  get('#voice-target').value='row';get('#voice-target').dispatchEvent(new c.w.Event('change'));
  // A natural service end with unfinalized text is also recoverable, never auto-parsed.
  const natural=start();send(natural,[result('Arbete två timmar'),result('700 kronor',false)]);natural.onend();
  assert.equal(get('#voice-recovery-text').value,'Arbete två timmar 700 kronor');
  get('#voice-recovery-discard').click();assert.equal(get('#voice-recovery').hidden,true);assert.equal(get('#voice-recovery-text').value,'');
  const beforeContext=start();send(beforeContext,[result('PRIVATE OLD CUSTOMER',false)]);
  get('#invoice-customer').value='Other';get('#invoice-customer').dispatchEvent(new c.w.Event('input',{bubbles:true}));beforeContext.onerror({error:'network'});
  assert.equal(get('#voice-recovery').hidden,true,'No recovery across customer switch');
  const changed=start();send(changed,[result('PRIVATE CHANGED TARGET',false)]);get('#voice-target').value='reference';get('#voice-target').dispatchEvent(new c.w.Event('change'));changed.onerror({error:'network'});
  assert.equal(get('#voice-recovery').hidden,true,'No recovery after changing target');
  const edited=start();send(edited,[result('PRIVATE OBSOLETE PROPOSAL',false)]);get('#voice-transcript').value='Changed manually';get('#voice-transcript').dispatchEvent(new c.w.Event('input'));edited.onerror({error:'network'});
  assert.equal(get('#voice-recovery').hidden,true,'Do not recover a stale session after proposal edits');
  const cancelled=start();send(cancelled,[result('CANCELLED',false)]);get('#voice-cancel').click();cancelled.onerror({error:'network'});assert.equal(get('#voice-recovery').hidden,true,'Explicit cancellation is not an error draft');
  const oversized=start();send(oversized,[result('x'.repeat(1200),false)]);oversized.onerror({error:'network'});assert.equal(Array.from(get('#voice-recovery-text').value).length,1000);
  get('#voice-target').value='row';get('#voice-target').dispatchEvent(new c.w.Event('change'));assert.equal(get('#voice-recovery').hidden,true,'Field change clears an old draft');
  const hidden=start();send(hidden,[result('PRIVATE BACKGROUND',false)]);Object.defineProperty(c.d,'hidden',{value:true,configurable:true});c.d.dispatchEvent(new c.w.Event('visibilitychange'));hidden.onerror({error:'network'});assert.equal(get('#voice-recovery').hidden,true);
  Object.defineProperty(c.d,'hidden',{value:false,configurable:true});const last=start();send(last,[result('Temporary',false)]);last.onerror({error:'network'});c.w.dispatchEvent(new c.w.Event('pagehide'));assert.equal(get('#voice-recovery').hidden,true,'No retained draft through pagehide/bfcache');
  assert.deepEqual(c.errors,[]);c.dom.window.close();
 }
 // An already enabled automatic mode must never ingest an error draft or approve a next-row request.
 const auto=setup(forms[0]);auto.profile.auto=true;await flush();
 const e=auto.start();auto.send(e,[result('Arbete två timmar 500 kronor')]);e.onerror({error:'network'});await flush();
 assert.equal(auto.rows()[0].querySelector('.invoice-item-name').value,'');assert.ok(!auto.requests.includes('track_auto'));
 auto.get('#voice-recovery-discard').click();auto.say('Arbete två timmar 500 kronor nästa');await flush();await flush();
 assert.equal(auto.rows()[0].querySelector('.invoice-item-name').value,'','Next requests review even when automatic insertion is opted in');assert.ok(!auto.requests.includes('track_auto'));
 auto.dom.window.close();
 console.log('PASS: recover partial/interim speech without overwrite or auto-entry; explicit review, context/cancel/privacy guards, live final nästa and customer exemption, deferred approval, bounded draft and automatic-mode safety (portal/PWA, sv/en).');
})().catch(error=>{console.error(error);process.exitCode=1;});
