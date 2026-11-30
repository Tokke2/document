'use strict';
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {JSDOM,VirtualConsole}=require('jsdom');
const voice=require('../assets/invoice_voice.js');
const screenshot='Kund lax och kommun referenscentralskolan Artikel glas reparation Antal två stycken kostnad 750 kr styck';
assert.deepEqual(voice.parseRow(screenshot),{name:'glas reparation',qty:'2',unit:'st',price:'750'});
assert.deepEqual(voice.parseDictation(screenshot),{customer:'lax och kommun',reference:'centralskolan',hasCustomer:true,hasReference:true,rowText:'glas reparation Antal två stycken kostnad 750 kr styck'});
for(const text of [
 'Artikel glasreparation, antal två stycken, kostnad 750 kr styck',
 'Beskrivning: glasreparation; antalet: 2 st; pris: 750 kronor per styck',
 'glasreparation två stycken kostnad 750 kr styck',
 'glasreparation två stycken 750 kronor styck',
 'Kund Laxå kommun, referens Centralskolan, artikel glasreparation antal två stycken pris 750 kronor per styck'
]) assert.deepEqual(voice.parseRow(text),{name:'glasreparation',qty:'2',unit:'st',price:'750'},text);
assert.deepEqual(voice.parseRow('Artikel Arbete antal en och en halv timme pris 1 500 kronor per timme'),{name:'Arbete',qty:'1.5',unit:'tim',price:'1500'});
for(const text of [
 'Artikel Del antal två stycken kostnad 1500 kr totalt',
 'Artikel Del antal två stycken kostnad 1500 kr',
 'Del två stycken kostnad 1500 kr',
 'Artikel Del antal två stycken pris 750 kr per timme',
 'Artikel Del antal två stycken pris 750 kronor och 25 öre',
 'Artikel Del antal två stycken pris 750 kronor styck 900 kronor styck'
]) assert.equal(voice.parseRow(text).price,'',text);
assert.equal(voice.parseRow('Artikel Del antal 2,555 stycken pris 750 kr styck').qty,'');
assert.equal(voice.parseRow('Artikel Del antal många paket pris 750 kr styck').unit,'');
assert.equal(voice.parseDictation('Reparation åt kund två timmar 500 kronor').hasCustomer,false,'Ordinary description is not a party header');
const php=`require "tests/php/invoice_assistance_render_regression.php";
$GLOBALS['TEST_VOICE_PERSONAL']=true;
$GLOBALS['TEST_CATALOG']=[['id'=>str_repeat('b',32),'name'=>'Glasreparation','aliases'=>['glas reparation'],'unit'=>'st','price'=>750,'fixed_price'=>true]];
$out=[];foreach([false,true] as $pwa)foreach(['sv','en'] as $lang)$out[]=render_invoice(false,$pwa,[],$lang);
echo 'LABELED_HTML:'.base64_encode(json_encode($out));`;
const output=execFileSync('npx',['--yes','@php-wasm/cli','-r',php],{encoding:'utf8',maxBuffer:16*1024*1024});
const forms=JSON.parse(Buffer.from(output.split('LABELED_HTML:')[1],'base64').toString());
const flush=()=>new Promise(resolve=>setImmediate(resolve));
function setup(html){
 const errors=[],vc=new VirtualConsole();vc.on('jsdomError',e=>errors.push(e));
 const dom=new JSDOM(html,{url:'https://example.test/pwa-underlag.php',runScripts:'outside-only',pretendToBeVisual:true,virtualConsole:vc});
 const w=dom.window,d=w.document,get=id=>d.getElementById(id),requests=[];
 const profile={learning:true,auto:true,reviewed:50,corrections:[],numeric_learning:false,numeric_corrections:[],share_learning:false};
 let engine,confirm=true;
 class Recognition{constructor(){engine=this;}start(){}stop(){this.onend();}abort(){this.onend();}}
 w.SpeechRecognition=Recognition;w.InvoiceVoice=voice;w.confirm=()=>confirm;
 w.matchMedia=()=>({matches:false,addListener(){},addEventListener(){}});
 w.fetch=async(_url,options)=>{const p=options.body;if(p&&p.get('action')==='voice_learning')requests.push(Object.fromEntries(p));return {ok:true,json:async()=>({ok:true,profile:structuredClone(profile),token:'a'.repeat(32)+'.token'})};};
 // Synthetic register fixtures use the same data attributes as server-rendered customers.
 for(const [id,name,refs] of [['laxa','Laxå kommun',['Centralskolan – 12345','Förskolan – 98765']],['other','Annan kommun',['Centralskolan – 99999']]]){
  const option=d.createElement('option');option.value=id;option.dataset.name=name;option.dataset.references=JSON.stringify(refs);option.textContent=name;get('invoice-customer-select').append(option);
  const nameOption=d.createElement('option');nameOption.value=name;get('invoice-customer-options').append(nameOption);
 }
 for(const script of d.querySelectorAll('script:not([src])'))w.eval(script.textContent);
 const edit=(id,text)=>{get(id).value=text;get(id).dispatchEvent(new w.Event('input',{bubbles:true}));};
 const parse=text=>{edit('voice-transcript',text);get('voice-parse').click();};
 const say=text=>{get('voice-start').click();const result=[{transcript:text}];result.isFinal=true;engine.onresult({results:[result],resultIndex:0});};
 return {dom,w,d,get,parse,edit,say,requests,errors,confirm(value){confirm=value;},row:()=>d.querySelector('#invoice-table tbody tr')};
}
(async()=>{
 for(const html of forms){
  const c=setup(html),{get,parse,edit,row}=c;await flush();
  c.say(screenshot+' slut');await flush();
  assert.equal(get('voice-name').value,'Glasreparation');assert.equal(get('voice-qty').value,'2');assert.equal(get('voice-unit').value,'st');assert.equal(get('voice-price').value,'750.00');
  assert.equal(get('voice-party-preview').hidden,false);assert.equal(get('voice-party-customer').value,'lax och kommun');assert.equal(get('voice-party-reference').value,'centralskolan');
  assert.equal(get('invoice-customer').value,'');assert.equal(row().querySelector('.invoice-item-name').value,'','Mixed dictation requires explicit approval even with auto enabled');
  assert(!c.requests.some(r=>r.operation==='track_auto'));
  get('voice-party-customer-choice').value='laxa';get('voice-party-customer-choice').dispatchEvent(new c.w.Event('change'));assert.equal(get('voice-party-customer').value,'Laxå kommun');assert(get('voice-party-match').textContent.includes('12345'));
  assert(!get('voice-party-match').textContent.includes('99999'),'Reference is scoped to the matched customer');
  get('voice-apply').click();assert.equal(get('invoice-customer').value,'Laxå kommun');assert.equal(get('invoice-customer-select').value,'laxa');assert.equal(get('invoice-reference').value,'Centralskolan – 12345');
  assert.equal(get('invoice-customer-reference-select').value,'Centralskolan – 12345');
  assert.equal(row().querySelector('.invoice-item-name').value,'Glasreparation');assert.equal(row().querySelector('.invoice-item-qty').value,'2');assert.equal(get('voice-party-preview').hidden,true);
  get('voice-undo').click();assert.equal(get('invoice-customer').value,'');assert.equal(get('invoice-reference').value,'');assert.equal(row().querySelector('.invoice-item-name').value,'','Undo restores customer, reference and row together');
  // Invalid row never changes customer/ref; a rejected overwrite never changes the row.
  parse('Kund Laxå kommun referens Centralskolan artikel glasreparation antal två stycken pris 700 kr styck');
  get('voice-apply').click();assert.equal(get('invoice-customer').value,'');assert.equal(row().querySelector('.invoice-item-name').value,'','Fixed-price conflict remains guarded');
  parse('Kund Ny privatkund referens Egen märkning artikel Glasreparation antal två stycken pris 750 kr styck');
  edit('invoice-customer','Befintlig kund');get('voice-parse').click();c.confirm(false);get('voice-apply').click();assert.equal(get('invoice-customer').value,'Befintlig kund');assert.equal(row().querySelector('.invoice-item-name').value,'');
  c.confirm(true);get('voice-apply').click();assert.equal(get('invoice-customer').value,'Ny privatkund');assert.equal(get('invoice-customer-select').value,'');assert.equal(get('invoice-reference').value,'Egen märkning');
  assert.equal(row().querySelector('.invoice-item-name').value,'Glasreparation','Unknown customer stays supported');
  edit('invoice-reference','Edited after apply');get('voice-undo').click();assert.equal(row().querySelector('.invoice-item-name').value,'Glasreparation','Undo must be atomic if reference changed');assert.equal(get('invoice-reference').value,'Edited after apply');
  // Multiple reference matches cannot silently choose a code.
  const option=get('invoice-customer-select').querySelector('[value="laxa"]');option.dataset.references=JSON.stringify(['Centralskolan – 12345','Centralskolan – 67890']);
  parse('Kund Laxå kommun referens Centralskolan artikel Glasreparation antal två stycken pris 750 kr styck');get('voice-apply').click();assert.equal(get('invoice-customer').value,'Ny privatkund');
  assert(!get('voice-party-match').textContent.includes('99999'));
  edit('voice-party-reference','Centralskolan – 67890');get('voice-apply').click();assert.equal(get('invoice-reference').value,'Centralskolan – 67890','Exact reference selection resolves ambiguity');
  get('voice-clear').click();assert.equal(get('voice-party-preview').hidden,true);assert.equal(get('voice-party-customer').value,'');
  parse(screenshot);get('voice-target').value='customer';get('voice-target').dispatchEvent(new c.w.Event('change'));assert.equal(get('voice-party-preview').hidden,true);
  await flush();for(const request of c.requests.filter(r=>['review','correction','track_auto'].includes(r.operation))){assert(!JSON.stringify(request).includes('kommun'));assert(!JSON.stringify(request).includes('centralskolan'));}
  assert.equal(get('voice-party-customer').hasAttribute('name'),false);assert.equal(get('voice-party-reference').hasAttribute('name'),false);
  assert.deepEqual(c.errors,[]);c.dom.window.close();
 }
 const next=setup(forms[0]);await flush();next.say('Kund Laxå kommun referens Centralskolan artikel Glasreparation antal två stycken kostnad 750 kr styck nästa');
 assert.equal(next.d.querySelectorAll('#invoice-table tbody tr').length,1);next.get('voice-apply').click();assert.equal(next.d.querySelectorAll('#invoice-table tbody tr').length,2,'Mixed next advances only after explicit approval');assert.equal(next.get('invoice-customer').value,'Laxå kommun');next.dom.window.close();
 console.log('PASS: labeled/mixed dictation from screenshot, cost/unit qualifiers, customer/reference register proposals, free-text customer, fixed-price and total guards, explicit review, atomic undo, privacy and no autoapply (portal/PWA, sv/en).');
})().catch(e=>{console.error(e);process.exitCode=1;});
