(()=>{ 'use strict';
const key='upk_cookie_notice_v1';
const banner=document.getElementById('cookie-banner');
if(!banner)return;
const closeButton=document.getElementById('cookie-close');
const ack=document.getElementById('cookie-ack');
let previous=null;
let saved=0;
try{saved=Number(window.localStorage.getItem(key))||0;}catch{}
banner.hidden=saved>0&&saved<=Date.now()&&Date.now()-saved<183*86400000;
function close(){try{window.localStorage.setItem(key,String(Date.now()));}catch{}banner.hidden=true;if(previous&&previous.isConnected)previous.focus();previous=null;}
function reopen(event){previous=event.currentTarget;banner.hidden=false;closeButton?.focus();}
closeButton?.addEventListener('click',close);
ack?.addEventListener('click',close);
document.querySelectorAll('#cookie-settings,[data-cookie-reopen]').forEach(button=>button.addEventListener('click',reopen));
banner.addEventListener('keydown',event=>{if(event.key==='Escape')close();});
})();