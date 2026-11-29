// uPakk — misura anonima delle visite con Matomo ospitato da noi (nessun cookie, nessun dato a terzi).
// Si attiva solo se la build ha PUBLIC_MATOMO_URL e PUBLIC_MATOMO_SITE_ID. Rispetta Global Privacy Control,
// Do Not Track e la scelta "Non misurare le mie visite" (salvata solo in questo browser).
(()=>{'use strict';
const KEY='upk_stats_optout';
const me=document.currentScript;
const base=me&&me.dataset.matomo||'';const site=me&&me.dataset.site||'';
const optedOut=()=>{try{return localStorage.getItem(KEY)==='1';}catch{return false;}};
const refused=navigator.globalPrivacyControl===true||navigator.doNotTrack==='1'||window.doNotTrack==='1';
// Pulsante nel riquadro cookie: mostra lo stato e permette di cambiare idea.
const btn=document.querySelector('[data-stats-toggle]');
function paint(){if(!btn)return;const off=optedOut()||refused;btn.hidden=false;btn.textContent=off?btn.dataset.on:btn.dataset.off;btn.setAttribute('aria-pressed',String(off));btn.disabled=refused;if(refused)btn.textContent=btn.dataset.refused;}
btn&&btn.addEventListener('click',()=>{try{optedOut()?localStorage.removeItem(KEY):localStorage.setItem(KEY,'1');}catch{}paint();});
paint();
if(!/^https:\/\/[a-z0-9.-]+\/$/.test(base)||!/^[0-9]{1,6}$/.test(site)||refused||optedOut())return;
if(/^\/(studio|backend)\//.test(location.pathname))return;
// Solo parametri di campagna: niente token PayPal, ID ordine o altri parametri nell'URL registrato.
const u=new URL(location.href);const keep=new URLSearchParams();
for(const [k,v] of u.searchParams)if(/^(utm_(source|medium|campaign|term|content)|pk_(campaign|kwd))$/.test(k))keep.set(k,v.slice(0,100));
const clean=u.origin+u.pathname+(keep.toString()?'?'+keep:'');
const ref=document.referrer&&new URL(document.referrer).origin!==u.origin?new URL(document.referrer).origin+'/':'';
const _paq=window._paq=window._paq||[];
_paq.push(['disableCookies'],['setCustomUrl',clean],['setReferrerUrl',ref],['setTrackerUrl',base+'matomo.php'],['setSiteId',site],['enableLinkTracking'],['trackPageView']);
const s=document.createElement('script');s.async=true;s.src=base+'matomo.js';document.head.appendChild(s);
})();
