const fs=require('fs'),vm=require('vm'),assert=require('assert');
const source=fs.readFileSync('monthly-report/report.js','utf8');
const html=fs.readFileSync('monthly-report/index.html','utf8');
for(const id of ['journal','state','recipient','journal-meta','toc','chapters','download-pdf','download-pdf-bottom','pdf-send-bot','pdf-send-bot-bottom','pdf-bot-status','pdf-bot-status-bottom','show-month-calendar','month-calendar','owner-editor-link'])assert(html.includes('id="'+id+'"'),id);
assert(html.includes('Проживайте каждый месяц только в плюсе'));
assert(html.includes('report.js?v=monthly-april-art-2027-1'));
async function scenario(initial,opening,calendarMonth=1){
 let calls=[],nodes=new Map(),assets=[],docs=[],bot=0;
 class El{constructor(id=''){this.id=id;this.textContent='';this.dataset={};this.events={};this.attrs={};this.classList={add(){},remove(){},contains(){return true}}}addEventListener(e,fn){this.events[e]=fn}setAttribute(k,v){this.attrs[k]=v}replaceChildren(){}append(){}appendChild(){}remove(){}scrollIntoView(){}}
 const get=id=>{if(!nodes.has(id))nodes.set(id,new El(id));return nodes.get(id)};
 const fakePdf={monthlyStandardVfs:null,addVirtualFileSystem(fonts){this.monthlyStandardVfs=fonts},createPdf(doc){docs.push(doc);return {getBlob(fn){fn(new Blob(['pdf']))}}}};
 const doc={getElementById:get,createElement:()=>new El(),createTextNode:t=>t,querySelector:()=>null,head:{append(s){if(s.src.includes('vfs_fonts'))fakePdf.addVirtualFileSystem({'Roboto-Regular.ttf':'AA'});queueMicrotask(()=>s.events.load())}}};
 const payload={ok:true,state:'open',month:'Январь 2027',calendar_year:2027,calendar_month:1,birth_date:'09.09.1986',chapters:Array.from({length:10},(_,i)=>({title:'Глава '+i,text:'Текст главы '+i}))};
 payload.calendar_month=calendarMonth;payload.month=['','Январь','Февраль','Март','Апрель','Май','Июнь','Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'][calendarMonth]+' 2027';
 const ctx={document:doc,window:{pdfMake:fakePdf,Telegram:{WebApp:{initData:'test'}}},URL,URLSearchParams,Blob,File:class extends Blob{},setTimeout,clearTimeout,console,alert:m=>{throw Error(m)},FileReader:class{readAsDataURL(){this.result='data:font/ttf;base64,AA';queueMicrotask(()=>this.onload())}},fetch:async(url,options={})=>{if(url.includes('editor-api'))return {ok:false};if(url==='/api/numi-monthly-magazine.php'){calls.push(options.method);let state=options.method==='POST'?opening:initial;return {ok:true,json:async()=>state==='open'?payload:{ok:true,state}}}if(url==='/api/numi-monthly-send-bot.php'){bot++;assert.equal(options.method,'POST');assert.equal(options.headers['X-Telegram-Init-Data'],'test');return {ok:true,json:async()=>({ok:true})}}assets.push(url);return {ok:true,blob:async()=>new Blob(['asset'])}}};
 vm.runInNewContext(source,ctx);await new Promise(r=>setTimeout(r,25));
 return {calls,nodes,assets,docs,getBot:()=>bot};
}
(async()=>{
 let a=await scenario('ready_to_open','open');assert.deepEqual(a.calls,['GET','POST']);assert.equal(a.docs.length,1);assert.equal(a.docs[0].footer(1,37).text,'Всего страниц: 37');assert.equal(a.docs[0].footer(1,9).text,'Всего страниц: 9');assert(a.docs[0].footer(2,37).text.includes('2 / 37'));const headers=a.docs[0].content.filter(x=>x.stack&&x.stack[0]?.text?.startsWith('ГЛАВА '));assert.equal(headers.length,10);assert.equal(headers[0].pageBreak,'before');assert(headers.slice(1).every(x=>!x.pageBreak&&x.unbreakable));const toc=a.docs[0].content.find(x=>x.table&&x.table.body);assert.equal(toc.table.body.length,10);assert.equal(toc.table.body[0][0].text,'01');assert.equal(toc.table.body[9][0].text,'10');assert.equal(a.docs[0].styles.tocTitle.fontSize,40);assert.equal(a.docs[0].styles.toc.fontSize,22);assert.equal(a.docs[0].styles.body.fontSize,24);assert.equal(a.assets.length,3);await a.nodes.get('pdf-send-bot').events.click({currentTarget:a.nodes.get('pdf-send-bot')});assert.equal(a.getBot(),1);assert.equal(a.docs.length,1);
 let b=await scenario('open','open');assert.deepEqual(b.calls,['GET']);assert.equal(b.docs.length,1);
 let c=await scenario('premium_required','open');assert.deepEqual(c.calls,['GET']);assert.equal(c.docs.length,0);
 let d=await scenario('ready_to_open','ready_to_open');assert.deepEqual(d.calls,['GET','POST']);assert.equal(d.docs.length,0);assert.equal(d.nodes.get('state-title').textContent,'Не удалось открыть журнал');
 for(let m=1;m<=12;m++){const x=await scenario('open','open',m);assert.equal(x.docs[0].content[2].text,x.nodes.get('cover-month').textContent);assert(x.nodes.get('letter-heading').textContent.startsWith('Ваше письмо на '));assert(x.docs[0].info.title.includes('2027'));if(m===2){assert(x.assets.some(a=>a.endsWith('february-2027-cover.jpg')));assert(x.assets.some(a=>a.endsWith('february-2027-page.jpg')));assert.equal(x.docs[0].styles.coverTitle.color,'#153b48');}else if(m===3){assert(x.assets.some(a=>a.endsWith('march-2027-cover.jpg')));assert(x.assets.some(a=>a.endsWith('march-2027-page.jpg')));assert.equal(x.docs[0].styles.coverTitle.color,'#153b48');}else if(m===4){assert(x.assets.some(a=>a.endsWith('april-2027-cover.jpg')));assert(x.assets.some(a=>a.endsWith('april-2027-page.jpg')));assert.equal(x.docs[0].styles.coverTitle.color,'#153b48');}else{assert(x.assets.some(a=>a.endsWith('january-2027-cover-light.jpg')));}}
 console.log('PASS automatic entry, access gating, ten chapters, background PDF reuse, bot delivery and bounded retry');
})().catch(e=>{console.error(e);process.exit(1)});




