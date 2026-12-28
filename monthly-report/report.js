(() => {
  'use strict';
  const api='/api/numi-monthly-magazine.php';
  const $=id=>document.getElementById(id);
  const state=$('state'),title=$('state-title'),message=$('state-text'),actions=$('state-actions');
  let payload=null,pdfPromise=null;
  function showState(heading,text,links=[]){
    state.classList.remove('hidden');$('journal').classList.add('hidden');
    title.textContent=heading;message.textContent=text;actions.replaceChildren();
    for(const l of links){const a=document.createElement('a');a.className='button '+(l.alt?'alt':'');a.href=l.href;a.textContent=l.title;actions.appendChild(a);}
  }
  async function request(open=false) {
    const r=await fetch(api,{method:open?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:open?{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'}:{'Accept':'application/json'},body:open?'{}':undefined});
    let data;try{data=await r.json();}catch(_){throw new Error('Сервис временно недоступен.');}
    if(!r.ok||data.ok!==true){if(r.status===401)return {state:'login_required'};throw new Error('Не удалось проверить доступ. Попробуйте позже.');}
    return data;
  }
  function button(label,callback) {
    const b=document.createElement('button');b.type='button';b.className='button';b.textContent=label;b.addEventListener('click',callback);actions.replaceChildren(b);return b;
  }
  async function openJournal() {
    showState('Открываем ваш журнал','Закрепляем один разбор на январь за датой из личного кабинета.');
    try{handle(await request(true));}catch(e){showState('Не удалось открыть журнал',e.message||'Попробуйте позже.');}
  }
  function handle(data){
    switch(data.state){
      case 'login_required':
        showState('Нужно войти в личный кабинет','Войдите на сайте через Telegram или почту, затем откройте журнал снова.',[{title:'Войти в личный кабинет',href:'/'}]);return;
      case 'premium_required':
        showState('Доступно только по подписке 990 рублей','Личный разбор месяца доступен только при активной подписке «Клуб Премиум» за 990 рублей.',[{title:'Оформить премиум-подписку',href:'/?monthly_premium=1'}]);return;
      case 'not_yet_available':
        showState('Откроется 1 января 2027 года','Персональные январские журналы станут доступны подписчикам «Клуб Премиум» с первого января.');return;
      case 'birth_required':
        showState('Укажите дату рождения','Введите дату рождения в личном кабинете и сохраните её. Журнал будет создан только для этой даты.',[{title:'Перейти в личный кабинет',href:'/'}]);return;
      case 'ready_to_open':
        showState('Ваш январский журнал','Один личный разбор за месяц по дате рождения, сохранённой в личном кабинете.');
        button('Открыть личный разбор января',openJournal);return;
      case 'open':
        if(!Array.isArray(data.chapters)||data.chapters.length!==10)throw new Error('Не удалось загрузить главы.');
        payload=data;render();return;
      default:showState('Временно недоступно','Пожалуйста, попробуйте открыть журнал позже.');
    }
  }
  function render(){
    state.classList.add('hidden');$('journal').classList.remove('hidden');
    const who=(payload.name?payload.name+' · ':'')+'Дата рождения '+payload.birth_date;
    $('recipient').textContent='Подготовлено лично для вас · '+who;
    $('journal-meta').textContent='Январь 2027 · '+who+' · 10 глав · Один закреплённый разбор за месяц';
    const toc=$('toc'),host=$('chapters');toc.replaceChildren();host.replaceChildren();
    payload.chapters.forEach((c,i)=>{
      const li=document.createElement('li'),a=document.createElement('a'),num=document.createElement('span');
      num.className='num';num.textContent=String(i+1).padStart(2,'0');a.href='#chapter-'+(i+1);a.append(num,document.createTextNode(c.title));
      li.append(a);toc.append(li);
      const section=document.createElement('section');section.className='chapter';section.id='chapter-'+(i+1);
      const label=document.createElement('div');label.className='n';label.textContent='ГЛАВА '+(i+1);
      const heading=document.createElement('h2');heading.textContent=c.title;section.append(label,heading);
      String(c.text).split(/\n\s*\n/).filter(Boolean).forEach(part=>{const p=document.createElement('p');p.textContent=part.replace(/\s*\n\s*/g,' ');section.append(p);});
      host.append(section);
    });
    if(Array.isArray(payload.important_dates)&&payload.important_dates.length){
      const section=document.createElement('section');section.className='chapter';section.id='important-dates';
      const heading=document.createElement('h2');heading.textContent='Важные даты января';section.append(heading);
      payload.important_dates.forEach(g=>{
        const title=document.createElement('h3');title.textContent=g.category;section.append(title);
        const dates=document.createElement('p');dates.textContent=(g.dates||[]).join(', ');section.append(dates);
        const text=document.createElement('p');text.textContent=g.text;section.append(text);
      });host.append(section);
      const li=document.createElement('li'),a=document.createElement('a');a.href='#important-dates';a.textContent='Важные даты января';li.append(a);toc.append(li);
    }
  }
  function loadScript(src){
    return new Promise((resolve,reject)=>{
      const existing=document.querySelector('script[src="'+src+'"]');
      if(existing){if(existing.dataset.loaded==='1')return resolve();existing.addEventListener('load',resolve,{once:true});existing.addEventListener('error',reject,{once:true});return;}
      const sc=document.createElement('script');sc.src=src;sc.async=true;
      sc.addEventListener('load',()=>{sc.dataset.loaded='1';resolve();},{once:true});
      sc.addEventListener('error',error=>{sc.remove();reject(error);},{once:true});document.head.append(sc);
    });
  }
  async function pdfMake(){
    if(window.pdfMake&&window.pdfMake.vfs&&window.pdfMake.vfs['Roboto-Regular.ttf'])return window.pdfMake;
    if(!pdfPromise)pdfPromise=loadScript('https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/pdfmake.min.js')
      .then(()=>loadScript('https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/vfs_fonts.js'))
      .then(()=>window.pdfMake);
    return pdfPromise;
  }
  function paragraphBlocks(text){return String(text).split(/\n\s*\n/).filter(Boolean).map(p=>({text:p.replace(/\s*\n\s*/g,' '),style:'body',margin:[0,0,0,13]}));}
  async function assetDataUrl(path){
    const response=await fetch(path,{cache:'force-cache'});
    if(!response.ok)throw new Error('Не удалось загрузить оформление PDF');
    const blob=await response.blob();
    return new Promise((resolve,reject)=>{
      const reader=new FileReader();reader.onload=()=>resolve(reader.result);
      reader.onerror=()=>reject(new Error('Не удалось загрузить оформление PDF'));
      reader.readAsDataURL(blob);
    });
  }
  let preparedPdf=null, preparingPdf=null, preparedUrl=null;
  async function createMonthlyPdf(){
    if(preparedPdf)return preparedPdf;
    if(preparingPdf)return preparingPdf;
    preparingPdf=(async()=>{
      const pdf=await pdfMake();if(!pdf)throw new Error('Модуль PDF недоступен');
      // Keep the approved artwork when it can be loaded; use a lightweight
      // printable layout if a phone cannot load one of the artwork assets.
      const [coverImage,pageImage,serifData]=await Promise.race([
        Promise.all([
          assetDataUrl('/monthly-report/assets/january-2027-cover.jpg'),
          assetDataUrl('/monthly-report/assets/january-2027-page.jpg'),
          assetDataUrl('/monthly-report/assets/january-serif.ttf')
        ]).catch(()=>[null,null,null]),
        new Promise(resolve=>setTimeout(()=>resolve([null,null,null]),12000))
      ]);
      pdf.vfs=pdf.vfs||{};
      if(serifData)pdf.vfs['january-serif.ttf']=serifData.split(',')[1];
      pdf.fonts=pdf.fonts||{};
      pdf.fonts.Roboto=pdf.fonts.Roboto||{normal:'Roboto-Regular.ttf',bold:'Roboto-Medium.ttf',italics:'Roboto-Italic.ttf',bolditalics:'Roboto-MediumItalic.ttf'};
      pdf.fonts.Storybook=serifData?{normal:'january-serif.ttf',bold:'january-serif.ttf',italics:'january-serif.ttf',bolditalics:'january-serif.ttf'}:pdf.fonts.Roboto;
      const rawName=(payload.name||'').trim();
      const name=/^(пользователь|user)$/i.test(rawName)?'':rawName;
      const content=[
        {text:'НУМЕРОЛОГИЯ ОНЛАЙН',style:'brand',margin:[0,44,0,75]},
        {text:'Личный разбор\nмесяца',style:'coverTitle',margin:[0,0,0,28]},
        {text:'ЯНВАРЬ 2027',style:'coverMonth',margin:[0,0,0,34]},
        {text:'Деньги · Любовь · Работа · Возможности · Важные решения',style:'tagline',margin:[0,0,0,72]},
        {text:'Подготовлено лично для вас'+(name?' · '+name:'')+'\nДата рождения '+payload.birth_date,style:'recipient',pageBreak:'after'},
        {text:'Содержание',style:'chapterTitle',margin:[0,10,0,22]},
        ...payload.chapters.map((c,i)=>({text:(i+1)+'. '+c.title,style:'toc',margin:[0,0,0,13]})),
      ];
      payload.chapters.forEach((c,i)=>{
        content.push({text:'ГЛАВА '+(i+1),style:'chapterKicker',margin:[0,22,0,0]});
        content.push({text:c.title,style:'chapterTitle',margin:[0,5,0,22]});
        content.push(...paragraphBlocks(c.text));
      });
      if(Array.isArray(payload.important_dates)&&payload.important_dates.length){
        content.push({text:'Важные даты января',style:'chapterTitle',margin:[0,24,0,16]});
        payload.important_dates.forEach(g=>{
          content.push({text:g.category,style:'toc',margin:[0,14,0,6]});
          content.push({text:(g.dates||[]).join(', '),style:'body',margin:[0,0,0,6]});
          content.push(...paragraphBlocks(g.text));
        });
      }
      const doc={
        pageSize:'A4',pageMargins:[53,62,53,60],content,
        images:{cover:coverImage,interior:pageImage},
        background:(page,size)=>({image:page===1?'cover':'interior',width:size.width,height:size.height}),
        styles:{
          brand:{font:'Storybook',fontSize:11,alignment:'center',color:'#f5dfac',characterSpacing:2},
          coverTitle:{font:'Storybook',fontSize:34,color:'#fff5df',alignment:'center',bold:false,lineHeight:1.2},
          coverMonth:{font:'Storybook',fontSize:19,alignment:'center',color:'#f2d394',characterSpacing:2},
          tagline:{fontSize:10,alignment:'center',color:'#f5efe1'},
          recipient:{fontSize:11,alignment:'center',color:'#fff8eb',lineHeight:1.7},
          chapterKicker:{fontSize:10,color:'#a47f43',characterSpacing:1.4},
          chapterTitle:{font:'Storybook',fontSize:21,color:'#173e43',bold:false,lineHeight:1.25},
          toc:{fontSize:13,color:'#21473f'},body:{fontSize:11.5,lineHeight:1.5,color:'#293e36',alignment:'left'}
        },
        defaultStyle:{font:'Roboto'},
        footer:(current,total)=>current===1?null:({text:current+' / '+total+' · Нумерология онлайн',alignment:'center',fontSize:8,color:'#8b8b83',margin:[0,17,0,0]}),
        info:{title:'Личный разбор месяца, январь 2027',author:'Нумерология онлайн',subject:'Персональный журнал'}
      };
      const plainDoc=()=>{
        const simple={...doc,styles:{...doc.styles}};
        delete simple.images;
        simple.background=(page,size)=>page===1?{canvas:[{type:'rect',x:20,y:20,w:size.width-40,h:size.height-40,lineColor:'#b99a62',lineWidth:1}]}:undefined;
        simple.styles.brand={...doc.styles.brand,font:'Roboto',color:'#9b7948'};
        simple.styles.coverTitle={...doc.styles.coverTitle,font:'Roboto',color:'#21473f'};
        simple.styles.coverMonth={...doc.styles.coverMonth,font:'Roboto',color:'#a47f43'};
        simple.styles.tagline={...doc.styles.tagline,color:'#627771'};
        simple.styles.recipient={...doc.styles.recipient,color:'#456057'};
        simple.styles.chapterTitle={...doc.styles.chapterTitle,font:'Roboto'};
        return simple;
      };
      const makeBlob=(definition,ms)=>new Promise((resolve,reject)=>{
        const timeout=setTimeout(()=>reject(new Error('PDF готовится слишком долго')),ms);
        try{
          pdf.createPdf(definition).getBlob(result=>{
            clearTimeout(timeout);
            if(!result || !result.size)reject(new Error('Файл PDF пуст'));
            else resolve(result);
          });
        }catch(error){clearTimeout(timeout);reject(error);}
      });
      // Some mobile browsers cannot render the images or extra font. Retry
      // the same content without them, so the journal is still available.
      let blob;
      if(coverImage && pageImage && serifData){
        try{blob=await makeBlob(doc,20000);}
        catch(_){blob=await makeBlob(plainDoc(),60000);}
      }else blob=await makeBlob(plainDoc(),60000);
      return blob;
    })();
    try{preparedPdf=await preparingPdf;return preparedPdf;}
    catch(error){pdfPromise=null;throw error;}
    finally{preparingPdf=null;}
  }
  function telegramInitData(){
    const direct=window.Telegram?.WebApp?.initData;
    if(typeof direct==='string'&&direct)return direct;
    try{return new URLSearchParams(window.location.hash.replace(/^#/, '')).get('tgWebAppData')||'';}
    catch(_){return '';}
  }
  function botStatus(text){
    for(const id of ['pdf-bot-status','pdf-bot-status-bottom'])$(id).textContent=text;
  }
  async function savePdf(event){
    if(!payload)return;
    const btn=event.currentTarget,old=btn.textContent;btn.disabled=true;btn.textContent='Готовим PDF…';
    try{
      const blob=await createMonthlyPdf();
      if(!preparedUrl)preparedUrl=URL.createObjectURL(blob);
      for(const id of ['download-pdf','download-pdf-bottom']){
        const original=$(id);
        const previous=document.getElementById(id+'-ready');
        if(previous)previous.remove();
        const link=document.createElement('a');
        link.id=id+'-ready';link.className=original.className;
        link.href=preparedUrl;link.download='Личный-разбор-январь-2027.pdf';
        link.textContent='Открыть готовый PDF';
        original.insertAdjacentElement('afterend',link);
        original.style.display='none';
      }
    }catch(error){alert('Не удалось подготовить PDF. Проверьте соединение и попробуйте ещё раз.');}
    finally{btn.disabled=false;btn.textContent=old;}
  }
  async function sendPdfToBot(event){
    if(!payload)return;
    const signed=telegramInitData();
    if(!signed){botStatus('Чтобы отправить разбор в бот, откройте сайт через нашего Telegram-бота.');return;}
    const btn=event.currentTarget,old=btn.textContent;
    btn.disabled=true;btn.textContent='Готовим PDF…';botStatus('');
    try{
      const blob=await createMonthlyPdf();
      btn.textContent='Отправляем PDF…';
      const response=await fetch('/api/numi-monthly-send-bot.php',{
        method:'POST',credentials:'same-origin',cache:'no-store',
        headers:{'Content-Type':'application/pdf','X-Monthly-Bot':'1','X-Telegram-Init-Data':signed},
        body:blob
      });
      let result=null;try{result=await response.json();}catch(_){}
      if(!response.ok||result?.ok!==true){
        if(result?.error==='TELEGRAM')throw new Error('TELEGRAM');
        throw new Error('DELIVERY');
      }
      botStatus('PDF отправлен в бот. Откройте чат с ботом, чтобы скачать файл.');
    }catch(error){
      botStatus(error?.message==='TELEGRAM'
        ?'Не удалось подтвердить Telegram. Откройте сайт через нашего бота и попробуйте ещё раз.'
        :'Не удалось отправить PDF в бот. Откройте чат с ботом, нажмите «Начать» и попробуйте ещё раз.');
    }finally{btn.disabled=false;btn.textContent=old;}
  }
  $('download-pdf').addEventListener('click',savePdf);
  $('download-pdf-bottom').addEventListener('click',savePdf);
  $('pdf-send-bot').addEventListener('click',sendPdfToBot);
  $('pdf-send-bot-bottom').addEventListener('click',sendPdfToBot);
  fetch('/monthly-magazine/editor-api.php?check=1',{credentials:'same-origin',cache:'no-store'})
    .then(r=>r.ok?r.json():null).then(d=>{if(d&&d.owner===true)$('owner-editor-link').classList.remove('hidden');}).catch(()=>{});
  request().then(handle).catch(()=>showState('Временно недоступно','Не удалось проверить подписку. Попробуйте позже.'));
})();