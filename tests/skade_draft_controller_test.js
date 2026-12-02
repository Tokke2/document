'use strict';
// Exercise real controllers and sessions in an isolated copy, not production data.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..'), sandbox=fs.mkdtempSync(path.join(root,'tests/php/.skade-draft-'));
const q=JSON.stringify,b64=v=>Buffer.from(JSON.stringify(v)).toString('base64');
function php(code){const out=execFileSync('npx',['--yes','@php-wasm/cli','-r',code],{cwd:root,encoding:'utf8',timeout:30000,maxBuffer:16*1024*1024});assert(!/Fatal error|Warning:|Parse error/.test(out),out);return out;}
try {
 for(const dir of ['includes','tabs','assets']) fs.cpSync(path.join(root,dir),path.join(sandbox,dir),{recursive:true});
 for(const f of ['index.php','functions.php','skadeblankett-kund.php','pwa-underlag.php'])fs.copyFileSync(path.join(root,f),path.join(sandbox,f));
 for(const d of ['storage','storage/sessions','logs','pdf','svg','uploads'])fs.mkdirSync(path.join(sandbox,d),{recursive:true});
 fs.mkdirSync(path.join(sandbox,'png'));fs.copyFileSync(path.join(root,'png/blankett.png'),path.join(sandbox,'png/blankett.png'));fs.copyFileSync(path.join(root,'pdf/Bilrutan Skadeblankett.pdf'),path.join(sandbox,'pdf/Bilrutan Skadeblankett.pdf'));
 for(const d of ['storage','logs','pdf','svg','uploads'])fs.writeFileSync(path.join(sandbox,d,'.htaccess'),'Require all denied\n');
 const setup=(id,first)=>php(`chdir(${q(sandbox)});$_SERVER['SCRIPT_NAME']='/dokument/index.php';session_save_path(${q(sandbox+'/storage/sessions')});session_id(${q(id)});session_start();require 'functions.php';require 'includes/invoice_auth.php';require 'includes/central_admin_auth.php';${first?"$x=portal_invoice_auth_create_first_admin('admin','Testadmin','123456');if(!($x['ok']??false))throw new RuntimeException('setup');":''}$b=portal_invoice_auth_login('admin','123456');if(!($b['ok']??false))throw new RuntimeException('login');echo session_id();`);
 const device1=setup('DraftSessionOnDevice000000000001',true).trim(), device2=setup('DraftSessionOnDevice000000000002',false).trim();
 function run({session=device1,entry='index.php',query={tab:'skadeblankett'},post=null}={}) {
  const output=php(`chdir(${q(sandbox)});$_SERVER['SCRIPT_NAME']=${q('/dokument/'+entry)};$_SERVER['REQUEST_METHOD']=${q(post?'POST':'GET')};session_save_path(${q(sandbox+'/storage/sessions')});session_id(${q(session)});session_start();http_response_code(200);register_shutdown_function(static function(){echo '\nRESPONSE:'.base64_encode(json_encode(['status'=>http_response_code(),'headers'=>headers_list()]));});$_GET=json_decode(base64_decode('${b64(query)}'),true);$_POST=json_decode(base64_decode('${b64(post||{})}'),true);require ${q(entry)};`);
  const parts=output.split('RESPONSE:');assert.equal(parts.length,2);return {body:parts[0],...JSON.parse(Buffer.from(parts[1].trim(),'base64').toString())};
 }
 const page=run(), doc=new JSDOM(page.body).window.document;
 const form=doc.querySelector('#skade-form'), token=form.querySelector('[name=csrf_token]').value;
 assert(form.querySelector('[value=save_skade_draft]')); assert(!fs.existsSync(path.join(sandbox,'storage/skade_drafts.json')));
 const photo=fs.readFileSync(path.join(root,'tests/php/skade_photo_upload_regression.php'),'utf8').match(/\$p200Literal = '([^']+)'/)[1];
 const values={namn_adress:'Test Kund\nTestgatan',person_orgnr:'199001011234',telefon:'0701234567',regnr:'ZZQ739',modell:'Testbil',forsakringsbolag:'Testbolag',skadedatum:'2026-01-01',photo_damage:'data:image/png;base64,'+photo,photo_front:''};
 const browser=new JSDOM(page.body,{url:'https://example.test/?tab=skadeblankett',runScripts:'outside-only'});
 browser.window.matchMedia=()=>({matches:false,addEventListener(){},addListener(){}});
 browser.window.confirm=()=>true;
 browser.window.HTMLCanvasElement.prototype.getContext=()=>null;
 const script=[...browser.window.document.querySelectorAll('script:not([src])')].find(s=>s.textContent.includes("var form = document.getElementById('skade-form')"));assert(script);
 browser.window.eval(script.textContent);
 const clientForm=browser.window.document.querySelector('#skade-form'), saveButton=clientForm.querySelector('[value=save_skade_draft]');
 assert(saveButton.hasAttribute('formnovalidate'));const saveEvent=new browser.window.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:saveButton});
 assert(clientForm.dispatchEvent(saveEvent),'Save draft bypasses required-field validation');
 const sent=new browser.window.FormData(clientForm,saveButton);assert.equal(sent.getAll('action').at(-1),'save_skade_draft');browser.window.close();
 const post={action:'save_skade_draft',csrf_token:token,s:values};
 const saved=run({post});assert.equal(saved.status,303);
 const store=()=>JSON.parse(fs.readFileSync(path.join(sandbox,'storage/skade_drafts.json'),'utf8'));
 const all=store(), id=Object.keys(all)[0];assert.match(id,/^[a-f0-9]{32}$/);assert.equal(all[id].form_data.namn_adress,values.namn_adress);assert(!('signature_png' in all[id].form_data));assert.equal(all[id].form_data.photo_damage,values.photo_damage,'Validated photo persists');
 const finalized=()=>{const p=path.join(sandbox,'storage/saved_skadeblanketter.json');return fs.existsSync(p)?JSON.parse(fs.readFileSync(p,'utf8')):[]};
 assert.equal(finalized().length,0,'Saving a draft does not create a finalized record');
 const second=run({session:device2,query:{tab:'skadeblankett',draft_id:id}}), dom2=new JSDOM(second.body), d=dom2.window.document;
 assert(second.body.includes('ZZQ739'));assert.equal(d.querySelector('#sk-namn').value,values.namn_adress);assert.equal(d.querySelector('#skade-form').dataset.signatureRequired,'1');
 const revision=d.querySelector('[name=draft_revision]').value, token2=d.querySelector('#skade-form [name=csrf_token]').value;
 const unsigned=run({session:device2,post:{action:'generate_skadeblankett',csrf_token:token2,form_version:'skade-customer-v4-photos',skade_submission_token:d.querySelector('[name=skade_submission_token]').value,draft_id:id,draft_revision:revision,s:{...values,signature_png:''}}});
 assert.equal(unsigned.status,422);assert(unsigned.body.includes('Rita signaturen'));assert.equal(finalized().length,0);
 const signature=fs.readFileSync(path.join(root,'tests/php/skadeblankett_pdf_regression.php'),'utf8').match(/\$syntheticSignature = base64_decode\('([^']+)'/)[1];
 const signed=run({session:device2,post:{action:'generate_skadeblankett',csrf_token:token2,form_version:'skade-customer-v4-photos',skade_submission_token:d.querySelector('[name=skade_submission_token]').value,draft_id:id,draft_revision:revision,s:{...values,signature_png:'data:image/png;base64,'+signature,signature_confirmed:'1'}}});
 assert.equal(signed.status,303,'A completed signature should save the actual PDF; mail may fail without configured transport');
 assert.equal(finalized().length,1);assert.equal(finalized()[0].signature_drawn,true);assert.equal(finalized()[0].regnr,values.regnr);assert(fs.existsSync(path.join(sandbox,finalized()[0].file)));assert(store()[id], 'Draft remains until staff explicitly deletes it');
 const update=run({session:device2,post:{...post,csrf_token:token2,draft_id:id,draft_revision:revision,s:{...values,modell:'Ändrad bil'}}});assert.equal(update.status,303);
 const stale=run({post:{...post,draft_id:id,draft_revision:revision,s:{...values,modell:'Behåll mitt värde'}}});assert.equal(stale.status,409);assert(stale.body.includes('Behåll mitt värde'));assert.equal(store()[id].form_data.modell,'Ändrad bil');
 const malformed=run({post:{...post,draft_id:id,draft_revision:store()[id].revision,s:{...values,photo_damage:'data:image/png;base64,AAAA'}}});assert.equal(malformed.status,422);assert.equal(store()[id].form_data.modell,'Ändrad bil');
 const bad=run({post:{...post,csrf_token:'bad',draft_id:id,draft_revision:store()[id].revision,s:values}});assert.equal(bad.status,403);assert.equal(store()[id].form_data.modell,'Ändrad bil');
 const guest=run({session:'DraftGuestSession00000000000000001',query:{tab:'skadeblankett',draft_id:id}});assert(!guest.body.includes('Test Kund'));assert(!guest.body.includes('ZZQ739'));assert(!guest.body.includes('delete_skade_draft'));
 const guestPost=run({session:'DraftGuestSession00000000000000001',post});assert.equal(guestPost.status,403);
 const pwa=run({entry:'skadeblankett-kund.php',query:{draft_id:id}});assert(!pwa.body.includes('Test Kund'));assert(!pwa.body.includes('delete_skade_draft'));
 const deleted=run({session:device2,post:{action:'delete_skade_draft',csrf_token:token2,draft_id:id,draft_revision:store()[id].revision}});assert.equal(deleted.status,303);assert.equal(Object.keys(store()).length,0);
 console.log('PASS: staff-only cross-device drafts, no PDF/signature, CSRF, stale writes, guest/customer isolation and delete.');
} finally {fs.rmSync(sandbox,{recursive:true,force:true});}
