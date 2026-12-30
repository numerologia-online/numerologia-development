const fs=require('fs');
const path=require('path');
const vm=require('vm');
const assert=require('assert');
const {pathToFileURL}=require('url');
const moduleRoot=process.env.PDF_CHECK_MODULES;
if(!moduleRoot)throw Error('PDF_CHECK_MODULES missing');
const pdf=require(path.join(moduleRoot,'pdfmake/build/pdfmake'));
const fontModule=require(path.join(moduleRoot,'pdfmake/build/vfs_fonts'));
const fonts=fontModule.pdfMake?fontModule.pdfMake.vfs:fontModule;
let resolvePdf,rejectPdf,capturedDoc;
const generated=new Promise((resolve,reject)=>{resolvePdf=resolve;rejectPdf=reject});
const create=pdf.createPdf.bind(pdf);
pdf.createPdf=(doc,...args)=>{
  capturedDoc=doc;
  const real=create(doc,...args);
  return {getBlob(callback){real.getBuffer(buffer=>{try{callback(new Blob([buffer],{type:'application/pdf'}));resolvePdf(buffer)}catch(e){rejectPdf(e)}})}};
};
const nodes=new Map();
class El{
  constructor(){this.classList={add(){},remove(){},contains(){return true}};this.events={};this.textContent='';this.dataset={};}
  addEventListener(type,fn){this.events[type]=fn}
  replaceChildren(){} append(){} appendChild(){} setAttribute(){} remove(){} scrollIntoView(){}
}
const testMonth=Number(process.env.PDF_TEST_MONTH||1);
const titles=[testMonth===4?'Главная история апреля':testMonth===3?'Главная история марта':testMonth===2?'Главная история февраля':'Главная история января','Ваши возможности и главный поворот','Деньги и финансовые перспективы','Работа, дело и новые направления','Любовь и близкие отношения','Семья, друзья и окружение','Внутреннее состояние и ресурс','Главный риск и возможные ошибки','Важные решения и ситуации месяца','Главное послание и завершение месяца'];
const payload={ok:true,state:'open',month:testMonth===4?'Апрель 2027':testMonth===3?'Март 2027':testMonth===2?'Февраль 2027':'Январь 2027',calendar_year:2027,calendar_month:testMonth,name:'',birth_date:'09.09.1986',chapters:titles.map(title=>({title,text:('Это текст для проверки читаемости и расположения глав в готовом журнале. '.repeat(16)+'\n\n').repeat(2)}))};
global.window=global;window.pdfMake=pdf;
global.document={
  getElementById(id){if(!nodes.has(id))nodes.set(id,new El());return nodes.get(id)},
  createElement(){return new El()},createTextNode(text){return text},querySelector(){return null},
  head:{append(s){if(s.src.includes('vfs_fonts')){if(typeof pdf.addVirtualFileSystem==='function')pdf.addVirtualFileSystem(fonts);else pdf.vfs=fonts}queueMicrotask(()=>s.events.load())}}
};
global.alert=msg=>rejectPdf(Error(msg));
global.FileReader=class{readAsDataURL(blob){blob.arrayBuffer().then(buffer=>{this.result='data:'+blob.type+';base64,'+Buffer.from(buffer).toString('base64');this.onload()}).catch(e=>this.onerror?.(e))}};
global.fetch=async url=>{
  if(url.includes('editor-api'))return {ok:false};
  if(url==='/api/numi-monthly-magazine.php')return {ok:true,json:async()=>payload};
  const filename=path.basename(url),bytes=fs.readFileSync(path.join(process.cwd(),'monthly-report/assets',filename));
  return {ok:true,blob:async()=>new Blob([bytes],{type:filename.endsWith('.jpg')?'image/jpeg':'font/ttf'})};
};
vm.runInThisContext(fs.readFileSync('monthly-report/report.js','utf8'));
(async()=>{
  const buffer=await Promise.race([generated,new Promise((_,reject)=>setTimeout(()=>reject(Error('PDF timeout')),90000))]);
  if(process.env.PDF_SAVE_PATH)fs.writeFileSync(process.env.PDF_SAVE_PATH,buffer);
  const pdfjs=await import(pathToFileURL(path.join(moduleRoot,'pdfjs-dist/legacy/build/pdf.mjs')).href);
  const doc=await pdfjs.getDocument({data:new Uint8Array(buffer),useSystemFonts:true}).promise;
  assert(doc.numPages>=3,'PDF must have at least three pages');
  async function text(page){const p=await doc.getPage(page),data=await p.getTextContent();return data.items.map(x=>x.str).join(' ').replace(/\s+/g,' ').trim()}
  const page1=await text(1),page2=await text(2),page3=await text(3);
  assert(page1.includes('Всего страниц: '+doc.numPages),'cover page count differs');
  if(testMonth>=2&&testMonth<=4){assert(page1.includes(testMonth===4?'АПРЕЛЬ 2027':testMonth===3?'МАРТ 2027':'ФЕВРАЛЬ 2027'),'cover month missing');assert.equal(capturedDoc.styles.coverTitle.color,'#153b48');}
  assert(page2.includes('Содержание'),'contents heading missing on page 2');
  const toc=capturedDoc.content.find(x=>x.table&&x.table.body);assert.equal(toc.table.body.length,10);assert.equal(toc.table.body[0][0].text,'01');assert.equal(toc.table.body[9][0].text,'10');
  for(const title of titles)assert(page2.includes(title),'missing contents item: '+title);
  assert(!page2.includes('ГЛАВА 1'),'chapter begins on contents page');
  assert(page3.includes('ГЛАВА 1')&&page3.includes(titles[0]),'chapter 1 must begin on page 3');
  const headers=capturedDoc.content.filter(x=>x.stack&&x.stack[0]?.text?.startsWith('ГЛАВА '));
  assert.equal(headers.length,10);assert.equal(headers[0].pageBreak,'before');
  assert(headers.every(h=>h.unbreakable&&h.stack.length===2),'chapter number and title must stay together');
  assert(headers.slice(1).every(h=>!h.pageBreak),'later chapters must flow continuously');
  assert.equal(capturedDoc.styles.tocTitle.fontSize,40);assert.equal(capturedDoc.styles.toc.fontSize,22);assert.equal(capturedDoc.styles.body.fontSize,24);
  console.log('PASS real PDF: contents page 2, chapter 1 page 3, 10 headings, page count '+doc.numPages);
  process.exit(0);
})().catch(err=>{console.error(err);process.exit(1)});




