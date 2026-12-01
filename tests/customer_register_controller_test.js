'use strict';
// Run the actual portal controller and nested customer tab in a disposable copy.
// Real auth, CSRF and atomic storage are used; production customer data is never read.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process');
const {JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..');
const sandbox=fs.mkdtempSync(path.join(root,'tests/php/.customers-controller-'));
const q=JSON.stringify,b64=value=>Buffer.from(JSON.stringify(value)).toString('base64');
function php(code){
 const out=execFileSync('npx',['--yes','@php-wasm/cli','-r',code],{cwd:root,encoding:'utf8',timeout:30000,maxBuffer:16*1024*1024});
 assert(!/Fatal error|Warning:|Parse error/.test(out),out);return out;
}
const customerFile=path.join(sandbox,'storage/customers.json');
const records=()=>fs.existsSync(customerFile)?JSON.parse(fs.readFileSync(customerFile,'utf8')):[];
try{
 for(const dir of ['includes','tabs','assets'])fs.cpSync(path.join(root,dir),path.join(sandbox,dir),{recursive:true});
 for(const file of ['index.php','functions.php','pwa-underlag.php','pwa-protokoll.php','pwa-kalender.php'])fs.copyFileSync(path.join(root,file),path.join(sandbox,file));
 for(const dir of ['storage','storage/sessions','logs','pdf','svg','uploads'])fs.mkdirSync(path.join(sandbox,dir),{recursive:true});
 for(const dir of ['storage','logs','pdf','svg','uploads'])fs.writeFileSync(path.join(sandbox,dir,'.htaccess'),'Require all denied\n');
 const setup=php(`chdir(${q(sandbox)});$_SERVER['SCRIPT_NAME']='/dokument/index.php';session_save_path(${q(sandbox+'/storage/sessions')});session_id('CustomerRegisterAdminSetup00000001');session_start();require 'functions.php';require 'includes/invoice_auth.php';require 'includes/central_admin_auth.php';$a=portal_invoice_auth_create_first_admin('admin','Testadmin','123456');$b=portal_invoice_auth_login('admin','123456');$c=portal_invoice_auth_create_user('staff','Testpersonal','234567');if(!($a['ok']??false)||!($b['ok']??false)||!($c['ok']??false))throw new RuntimeException('Setup failed');echo json_encode(['session'=>session_id()]);`);
 const admin=JSON.parse(setup).session;
 const staff=JSON.parse(php(`chdir(${q(sandbox)});$_SERVER['SCRIPT_NAME']='/dokument/index.php';session_save_path(${q(sandbox+'/storage/sessions')});session_id('CustomerRegisterStaffSetup00000001');session_start();require 'functions.php';require 'includes/invoice_auth.php';$r=portal_invoice_auth_login('staff','234567');if(!($r['ok']??false))throw new RuntimeException('Staff login failed');echo json_encode(['session'=>session_id()]);`)).session;
 const guest='CustomerRegisterGuestSession00000001';
 let centralCookie=null;
 function run({actor=admin,entry='index.php',query={tab:'invoice',invoice_view:'customers'},post=null,central=false}={}){
  const output=php(`chdir(${q(sandbox)});$_SERVER['SCRIPT_NAME']=${q('/dokument/'+entry)};$_SERVER['REQUEST_METHOD']=${q(post?'POST':'GET')};session_save_path(${q(sandbox+'/storage/sessions')});session_id(${q(actor)});session_start();${central?`$_COOKIE=json_decode(base64_decode('${b64(centralCookie)}'),true);`:''}http_response_code(200);register_shutdown_function(static function(){echo '\nCUSTOMER_RESPONSE:'.base64_encode(json_encode(['status'=>http_response_code(),'headers'=>headers_list()]));});$_GET=json_decode(base64_decode('${b64(query)}'),true);$_POST=json_decode(base64_decode('${b64(post||{})}'),true);require ${q(entry)};`);
  const parts=output.split('CUSTOMER_RESPONSE:');assert.equal(parts.length,2);return {body:parts[0],...JSON.parse(Buffer.from(parts[1].trim(),'base64').toString())};
 }
 const page=run();let dom=new JSDOM(page.body);let form=dom.window.document.querySelector('.tc-form');assert(form);assert.equal(form.getAttribute('action'),'?tab=invoice&invoice_view=customers');
 // Real rendered customer form has an explicitly applied, non-submitting dictation preview.
 const voiceDom=new JSDOM(page.body,{runScripts:'outside-only',url:'https://example.test/?tab=invoice&invoice_view=customers'});
 voiceDom.window.eval(fs.readFileSync(path.join(root,'assets/invoice_voice.js'),'utf8'));
 voiceDom.window.document.dispatchEvent(new voiceDom.window.Event('DOMContentLoaded'));
 const voicePanel=voiceDom.window.document.querySelector('.tc-form [data-form-dictation]');assert(voicePanel);
 voicePanel.querySelector('[data-dictation-text]').value='Talad testkund';
 let submitted=false;voiceDom.window.document.querySelector('.tc-form').addEventListener('submit',e=>{submitted=true;e.preventDefault()});
 voicePanel.querySelector('[data-dictation-apply]').click();assert.equal(voiceDom.window.document.querySelector('#tc-name').value,'Talad testkund');assert(!submitted);assert.equal(records().length,0);voiceDom.window.close();
 const token=form.querySelector('[name="csrf_token"]').value;
 const customer={action:'save_customer',csrf_token:token,name:'Kund & Testbolag',phone:'070 123 45 67',email:'kund@example.test',references:['Centralskolan – 12345'],personal_id:'',property_id:''};
 const saved=run({post:customer});assert.equal(saved.status,303,'Successful save uses POST/Redirect/GET');assert.equal(records().length,1,'Customer is really written before redirect (regression: old route discarded the POST)');
 const invoiceDom=new JSDOM(run({query:{tab:'invoice'}}).body);assert([...invoiceDom.window.document.querySelectorAll('#invoice-customer-select option')].some(option=>option.dataset.name===customer.name),'Saved customer is also available for new invoice/voice proposals');invoiceDom.window.close();
 const id=records()[0].id;assert.equal(records()[0].name,customer.name);assert.deepEqual(records()[0].references,customer.references);
 const location=saved.headers.find(h=>/^location:/i.test(h));if(location){assert.match(location,/tab=invoice&invoice_view=customers&msg=created/);assert(!location.includes('edit_id'));}
 dom.window.close();dom=new JSDOM(run({query:{tab:'invoice',invoice_view:'customers',msg:'created'}}).body);
 assert([...dom.window.document.querySelectorAll('.tc-customer-card')].some(card=>card.textContent.includes(customer.name)),'Customer appears on a fresh GET, not just in POST memory');
 assert(dom.window.document.querySelector('.tc-alert-success').textContent.includes('lagts till'));
 assert(run().body.includes('Kund &amp; Testbolag'),'Second refresh preserves the saved customer');
 // Editing also returns to a clean list, not a stale edit_id or invoice draft.
 const update=run({query:{tab:'invoice',invoice_view:'customers',edit_id:id,draft_id:'old-draft'},post:{...customer,id,name:'Uppdaterad testkund'}});
 assert.equal(update.status,303);assert.equal(records().length,1);assert.equal(records()[0].name,'Uppdaterad testkund');assert(run().body.includes('Uppdaterad testkund'));
 // Invalid input and bad CSRF keep the submitted form without writing anything.
 const before=JSON.stringify(records());
 let rejected=run({post:{...customer,name:'Ej sparad',phone:''}});assert.equal(rejected.status,422);assert.equal(JSON.stringify(records()),before);let rejectedDom=new JSDOM(rejected.body);assert.equal(rejectedDom.window.document.querySelector('#tc-name').value,'Ej sparad');assert(rejectedDom.window.document.querySelector('#tc-phone[aria-invalid="true"]'));assert(rejected.body.includes('Kunden har inte sparats'));
 rejected=run({query:{tab:'invoice',invoice_view:'customers',msg:'created'},post:{...customer,name:'Behåll vid CSRF-fel',csrf_token:'wrong'}});assert.equal(rejected.status,403);assert.equal(JSON.stringify(records()),before);rejectedDom.window.close();rejectedDom=new JSDOM(rejected.body);assert.equal(rejectedDom.window.document.querySelector('#tc-name').value,'Behåll vid CSRF-fel');assert.equal(rejectedDom.window.document.querySelector('.tc-form [name="csrf_token"]').value,token);assert.equal(rejectedDom.window.document.querySelector('.tc-alert-success'),null,'Stale msg=created cannot claim a failed POST succeeded');
 // Duplicate checks remain opt-in and preserve values until explicitly confirmed.
 rejected=run({post:{...customer,name:'Uppdaterad testkund'}});assert.equal(records().length,1);assert(rejected.body.includes('Möjliga dubbletter hittades'));
 const duplicate=run({post:{...customer,name:'Uppdaterad testkund',confirm_possible_duplicates:'1'}});assert.equal(duplicate.status,303);assert.equal(records().length,2);
 // Legacy GET/POST route is accepted but redirects to the invoice customer view.
 const legacy=run({query:{tab:'customers'},post:{...customer,name:'Legacykund',phone:'076 555 11 22',email:'legacy@example.test'}});assert.equal(legacy.status,303);assert(records().some(row=>row.name==='Legacykund'));
 // Staff may add and edit, but never delete.
 const staffPage=run({actor:staff});const staffDom=new JSDOM(staffPage.body);const staffToken=staffDom.window.document.querySelector('.tc-form [name="csrf_token"]').value;
 const staffSave=run({actor:staff,post:{...customer,csrf_token:staffToken,name:'Personalkund',phone:'073 777 11 22',email:'staff@example.test'}});assert.equal(staffSave.status,303);assert(records().some(row=>row.name==='Personalkund'));
 const staffBefore=JSON.stringify(records());run({actor:staff,post:{action:'delete_customer',csrf_token:staffToken,id}});assert.equal(JSON.stringify(records()),staffBefore);assert.equal(staffDom.window.document.querySelector('.tc-delete-form'),null);
 // Invoice PWA shares this invoice-owned register without leaving its entry.
 const pwaPage=run({entry:'pwa-underlag.php'});const pwaDom=new JSDOM(pwaPage.body);assert(pwaDom.window.document.querySelector('.tc-form [data-form-dictation]'));assert.equal(pwaDom.window.document.querySelector('.tc-form').getAttribute('action'),'?tab=invoice&invoice_view=customers');for(const link of pwaDom.window.document.querySelectorAll('.tc-card-actions a'))assert(link.getAttribute('href').startsWith('?tab=invoice&invoice_view=customers'));
 const pwaSave=run({entry:'pwa-underlag.php',post:{...customer,name:'PWA-kund',phone:'072 888 11 22',email:'pwa@example.test'}});assert.equal(pwaSave.status,303);assert(records().some(row=>row.name==='PWA-kund'));assert(run({entry:'pwa-underlag.php'}).body.includes('PWA-kund'));
 const guardedBefore=JSON.stringify(records());
 const guestDom=new JSDOM(run({actor:guest}).body);const guestToken=guestDom.window.document.querySelector('[name="csrf_token"]').value;guestDom.window.close();
 run({actor:guest,post:{...customer,csrf_token:guestToken,name:'Unauthorized'}});assert.equal(JSON.stringify(records()),guardedBefore);
 run({query:{tab:'invoice'},post:{...customer,name:'Wrong subview'}});assert.equal(JSON.stringify(records()),guardedBefore);
 run({entry:'pwa-protokoll.php',post:{...customer,name:'Wrong PWA'}});assert.equal(JSON.stringify(records()),guardedBefore);
 run({entry:'pwa-kalender.php',post:{...customer,name:'Wrong calendar'}});assert.equal(JSON.stringify(records()),guardedBefore);
 // A failing atomic write must not produce a success redirect or a phantom list item.
 fs.unlinkSync(customerFile+'.lock'); // All isolated requests above have finished.
 fs.symlinkSync(path.join(sandbox,'storage/settings.json'),customerFile+'.lock');
 try{const failed=run({post:{...customer,name:'Lagringsfelkund',phone:'071 111 11 22',email:'failure@example.test'}});assert.equal(failed.status,503);assert.equal(JSON.stringify(records()),guardedBefore);const failureDom=new JSDOM(failed.body);assert.equal(failureDom.window.document.querySelector('#tc-name').value,'Lagringsfelkund');assert(failed.body.includes('Kunden kunde inte sparas'));failureDom.window.close();}finally{fs.unlinkSync(customerFile+'.lock');}
 // Admin deletion still works and persists on reload.
 const deleted=run({post:{action:'delete_customer',csrf_token:token,id}});assert.equal(deleted.status,303);assert(!records().some(row=>row.id===id));
 // Daily copies and full ZIP: check real controller permissions and response.
 const today=php(`require ${q(sandbox+'/includes/register_backup.php')};echo (new DateTimeImmutable('now',new DateTimeZone('Europe/Stockholm')))->format('Y-m-d');`).trim();
 const snapshotFile=path.join(sandbox,'storage/register-backups','registers-'+today+'.json');
 assert(fs.existsSync(snapshotFile),'Authenticated requests create a daily snapshot');
 for(const actor of [admin,staff,guest])assert.equal(run({actor,query:{download_register_backup:today}}).status,403,'Invoice login alone cannot download all customer data');
 centralCookie=JSON.parse(php(`chdir(${q(sandbox)});$_SERVER['SCRIPT_NAME']='/dokument/index.php';session_save_path(${q(sandbox+'/storage/sessions')});session_id(${q(admin)});session_start();require 'functions.php';require 'includes/invoice_auth.php';require 'includes/central_admin_auth.php';$r=portal_central_admin_auth_enroll('123456');if(!($r['ok']??false))throw new RuntimeException('Central setup');$sid=portal_central_admin_auth_with_session(static fn()=>session_id());echo json_encode([portal_central_admin_auth_session_name()=>$sid]);`));
 const download=run({central:true,query:{download_register_backup:today}});assert.equal(download.status,200);assert.deepEqual(JSON.parse(download.body),JSON.parse(fs.readFileSync(snapshotFile,'utf8')),'Central admin download is the verified snapshot');
 assert.equal(run({central:true,query:{download_register_backup:'../customers.json'}}).status,404);
 const deniedPwa=run({central:true,entry:'pwa-underlag.php',query:{download_register_backup:today}});assert(!deniedPwa.body.includes('\"sha256\"') && deniedPwa.body!==download.body,'Scoped PWA strips the download query and cannot download register snapshots');
 const settings=new JSDOM(run({central:true,query:{tab:'settings'}}).body);assert(settings.window.document.querySelector('#settings-register-backup-status').textContent.includes('verifierad'));assert(settings.window.document.querySelector('#settings-register-backup-list a'));settings.window.close();
 const registryBefore=fs.readFileSync(customerFile,'utf8');
 for(const name of ['invoice_articles.json','protocol_articles.json'])fs.writeFileSync(path.join(sandbox,'storage',name),'[{"id":"test","name":"Behåll"}]');
 const zipCheck=JSON.parse(php(`chdir(${q(sandbox)});require 'functions.php';$p=create_backup();if(!is_string($p))throw new RuntimeException('ZIP backup');$z=new ZipArchive();$z->open($p);$files=[];foreach(['customers.json','invoice_articles.json','protocol_articles.json'] as $n)$files[$n]=$z->getFromName('storage/'.$n);$secret=$z->locateName('storage/central_admin_auth.json');$z->close();echo json_encode(['files'=>$files,'secret'=>$secret]);`));
 assert.equal(zipCheck.files['customers.json'],registryBefore);for(const name of ['invoice_articles.json','protocol_articles.json'])assert.equal(zipCheck.files[name],fs.readFileSync(path.join(sandbox,'storage',name),'utf8'));assert.equal(zipCheck.secret,false);
 const originalSnapshot=fs.readFileSync(snapshotFile);fs.writeFileSync(snapshotFile,'invalid archive');
 const failedBackup=run({central:true,query:{tab:'settings'}});assert(failedBackup.body.includes('Dagens backup av kunder och artiklar misslyckades'));assert.equal(fs.readFileSync(customerFile,'utf8'),registryBefore);fs.writeFileSync(snapshotFile,originalSnapshot);
 dom.window.close();rejectedDom.window.close();staffDom.window.close();pwaDom.window.close();
 console.log('PASS: real customer register create/edit/reload, canonical and legacy routes, CSRF/validation retention, duplicates, staff/admin permissions, invoice PWA persistence, cross-app denial and atomic storage failure.');
}finally{fs.rmSync(sandbox,{recursive:true,force:true});}
