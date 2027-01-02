(()=>{'use strict';
let checking=false,queued=false,shown=false;
async function check(){
 const host=document.querySelector('#year .year-intro');
 if(!host||shown)return;
 if(checking){queued=true;return;}
 checking=true;
 try{
  const r=await fetch('/year-editor/api.php?check=1',{credentials:'same-origin',cache:'no-store'});
  if(!r.ok)return;
  const d=await r.json();if(d.owner!==true)return;
  if(!host.querySelector('a[href="/year-editor/"]')){
   const p=document.createElement('p'),a=document.createElement('a');
   a.href='/year-editor/';a.textContent='Открыть редактор нового разбора года';
   a.style.cssText='display:inline-block;padding:10px 16px;border-radius:10px;background:#20473e;color:#fff;text-decoration:none;font:600 14px system-ui';
   p.append(a);host.append(p);
  }
  shown=true;
 }catch(_){}finally{
  checking=false;
  if(queued&&!shown){queued=false;setTimeout(check,0);}
 }
}
function start(){
 check();
 const year=document.querySelector('#year');
 if(year)new MutationObserver(check).observe(year,{attributes:true,attributeFilter:['class','hidden']});
 setTimeout(check,2000);
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
window.addEventListener('numi:account-session-changed',check);
window.addEventListener('pageshow',check);
window.addEventListener('focus',check);
document.addEventListener('visibilitychange',()=>{if(!document.hidden)check();});
})();
