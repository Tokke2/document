'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const {JSDOM,VirtualConsole}=require('jsdom');
const source=fs.readFileSync('index.php','utf8');
const fragment=source.slice(source.indexOf('<!-- App installation picker:'),source.indexOf('<!-- End app installation picker. -->'));
const scriptStart=source.lastIndexOf('(function () {',source.indexOf("var installButton = document.getElementById('pwa-install-button')"));
const scriptEnd=source.indexOf('})();',scriptStart)+5;
const scriptTemplate=source.slice(scriptStart,scriptEnd);
const php=`function h($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}$out=[];foreach([false,true] as $portalIsScopedPwa)foreach(['sv','en'] as $portalLanguage){$portalPwaName=$portalIsScopedPwa?'Fakturaunderlag':'Dokumentportalen';ob_start();eval('?>'.base64_decode('${Buffer.from(fragment).toString('base64')}'));$out[]=ob_get_clean();}echo 'PICKER:'.base64_encode(json_encode($out));`;
const output=execFileSync('npx',['--yes','@php-wasm/cli','-r',php],{encoding:'utf8',maxBuffer:8*1024*1024});
const forms=JSON.parse(Buffer.from(output.split('PICKER:')[1],'base64').toString());
function setup(i,{ios=false,standalone=false,ipad=false}={}){
 const errors=[],vc=new VirtualConsole();vc.on('jsdomError',e=>errors.push(e.message));
 const dom=new JSDOM(`<html lang="${i%2?'en':'sv'}"><body>${forms[i]}<button id="outside">Outside</button></body></html>`,{url:'https://example.test/sub/index.php',runScripts:'outside-only',virtualConsole:vc});
 const w=dom.window,d=w.document;
 w.matchMedia=()=>({matches:standalone});
 Object.defineProperty(w.navigator,'userAgent',{value:ios?'iPhone':'Chrome'});
 Object.defineProperty(w.navigator,'platform',{value:ipad?'MacIntel':'Linux'});
 Object.defineProperty(w.navigator,'maxTouchPoints',{value:ipad?5:0});
 const app=i>=2?'invoice':'';
 const script=scriptTemplate.replace(/<\?= json_encode\(\$portalPwaApp,[\s\S]*?\?>/,JSON.stringify(app)).replace(/<\?= json_encode\(\$portalPwaEntry,[\s\S]*?\?>/,JSON.stringify(app?'pwa-underlag.php':''));
 assert(!script.includes('<?'));
 const registrations=[];
 Object.defineProperty(w.navigator,'serviceWorker',{value:{register:async(...args)=>{registrations.push(args);return {};},ready:Promise.resolve({active:{postMessage(){}}})}});
 w.eval(script);
 return {dom,w,d,errors,registrations,get:id=>d.getElementById(id)};
}
const flush=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
 for(let i=0;i<4;i++){
  const c=setup(i),{get,w}=c;
  assert.equal(get('pwa-install-button').hidden,false,'Fallback available without native install prompt');
  assert.equal(get('pwa-install-button').textContent,(i%2?'Install ':'Installera ')+(i>=2?'Fakturaunderlag':'Dokumentportalen'));
  const picker=get('pwa-app-picker');
  if(i<2){
   assert(picker);const links=[...picker.querySelectorAll('a')];
   assert.deepEqual(links.map(a=>a.getAttribute('href')),['./pwa-underlag.php','./pwa-protokoll.php','./pwa-kalender.php','./skadeblankett-kund.php']);
   for(const a of links){assert.equal(a.target,'_blank');assert.equal(a.rel,'noopener');assert(a.href.startsWith('https://example.test/sub/'));}
   assert(links[3].textContent.includes(i%2?'customer mode':'kundläge'));
   picker.open=true;picker.dispatchEvent(new w.KeyboardEvent('keydown',{key:'Escape',bubbles:true}));assert(!picker.open);assert.equal(c.d.activeElement,picker.querySelector('summary'));
   picker.open=true;get('outside').click();assert(!picker.open);
  }else {assert.equal(picker,null,'Scoped apps must not link out to other apps');assert.equal(c.d.querySelectorAll('a').length,0);}
  get('pwa-install-button').click();assert.equal(get('pwa-install-help').hidden,false);assert(get('pwa-install-help').textContent.includes('HTTPS'));
  let prompts=0;
  function offer(outcome,throws=false){const e=new w.Event('beforeinstallprompt',{cancelable:true});e.prompt=()=>{prompts++;if(throws)throw Error('blocked');return Promise.resolve();};e.userChoice=Promise.resolve({outcome});w.dispatchEvent(e);assert(e.defaultPrevented);}
  offer('dismissed');get('pwa-install-button').click();await flush();assert.equal(prompts,1);assert.equal(get('pwa-install-button').disabled,false);assert.equal(get('pwa-install-button').hidden,false);
  offer('accepted',true);get('pwa-install-button').click();await flush();assert.equal(get('pwa-install-button').disabled,false);assert.equal(get('pwa-install-help').hidden,false);
  offer('accepted');get('pwa-install-button').click();get('pwa-install-button').click();await flush();assert.equal(prompts,3,'One-shot prompt, no duplicate click');assert.equal(get('pwa-install-button').hidden,true);assert.equal(get('pwa-install-help').hidden,true);
  assert.equal(c.registrations[0][1].scope,i>=2?'./pwa-underlag.php':'./');
  w.dispatchEvent(new w.Event('appinstalled'));assert.equal(get('pwa-install-button').hidden,true);if(picker)assert(picker.isConnected);
  assert.deepEqual(c.errors,[]);c.dom.window.close();
 }
 for(const options of [{ios:true},{ipad:true}]){
  const c=setup(3,options);c.get('pwa-install-button').click();assert(c.get('pwa-install-help').textContent.includes('Safari'));assert(c.get('pwa-install-help').textContent.includes('Add to Home Screen'));c.dom.window.close();
 }
 for(const i of [0,2]){const c=setup(i,{standalone:true});assert.equal(c.get('pwa-install-button').hidden,true);assert.equal(!!c.get('pwa-app-picker'),i===0);c.dom.window.close();}
 const css=fs.readFileSync('assets/portal.css','utf8');assert(css.includes('max-height:70vh'));assert(css.includes('.pwa-app-picker-panel > a'));assert(css.includes('min-height:48px'));
 console.log('PASS: app installation picker routes, new-tab data preservation, scoped isolation, sv/en, iOS/iPad guidance, native prompt accept/dismiss/error, standalone and worker scopes.');
})().catch(e=>{console.error(e);process.exitCode=1;});
