/* Elektriko pagalba: paslaugų, miestų ir DUK puslapių animacijos, DUK, slapukai ir skaitiklis */
(()=>{
const live=location.hostname==='elektrikopagalba.lt';

/* GSAP animacijos */
if(window.gsap){
 const mm=gsap.matchMedia();
 mm.add('(prefers-reduced-motion: no-preference)',()=>{
  if(window.ScrollTrigger)gsap.registerPlugin(ScrollTrigger);
  const tl=gsap.timeline({defaults:{ease:'expo.out'}});
  tl.from('.top',{yPercent:-100,duration:1})
    .from('.bc,.kick',{y:16,opacity:0,duration:.8,stagger:.08},'<.1')
    .from('.ph h1 .ln>span',{yPercent:110,duration:1.2,stagger:.1},'<.1')
    .from('.lead',{y:24,opacity:0,duration:1},'<.35')
    .from('.ph .acts>*',{y:20,opacity:0,duration:.8,stagger:.06},'<.15');
  gsap.from('.glow',{scale:.6,opacity:0,duration:2.2,ease:'power2.out'});
  gsap.to('.glow',{yPercent:12,ease:'none',scrollTrigger:window.ScrollTrigger?{trigger:'.ph',start:'top top',end:'bottom top',scrub:true}:undefined});
  if(window.ScrollTrigger){
   gsap.utils.toArray('.h2').forEach(h=>gsap.from(h,{y:40,opacity:0,duration:1.1,ease:'expo.out',scrollTrigger:{trigger:h,start:'top 88%'}}));
   ScrollTrigger.batch('.wl li,.st li,.card,.pl div,.faq details,.prose p,.fl>div',{start:'top 92%',once:true,
    onEnter:b=>gsap.from(b,{y:34,opacity:0,duration:.9,ease:'expo.out',stagger:.07,overwrite:true})});
   const big=document.querySelector('.big');if(big)gsap.from(big,{xPercent:-6,opacity:0,duration:1.3,ease:'expo.out',scrollTrigger:{trigger:big,start:'top 92%'}});
  }
 });
}

/* DUK: sklandus atidarymas ir uždarymas */
document.querySelectorAll('.faq details').forEach(d=>{
 const s=d.querySelector('summary'),a=d.querySelector('.a');
 s.addEventListener('click',e=>{
  if(!window.gsap||matchMedia('(prefers-reduced-motion: reduce)').matches)return;
  e.preventDefault();
  if(d.open){gsap.to(a,{height:0,opacity:0,duration:.45,ease:'power3.inOut',onComplete:()=>{d.open=false;gsap.set(a,{clearProps:'all'})}})}
  else{d.open=true;gsap.fromTo(a,{height:0,opacity:0},{height:'auto',opacity:1,duration:.6,ease:'expo.out',onComplete:()=>gsap.set(a,{clearProps:'all'})});
   window.epTrack&&epTrack('faq_open',{q:s.textContent.slice(0,80)})}
 });
});

/* Google Analytics tik gavus sutikimą (tas pats raktas kaip pagrindiniame puslapyje) */
{const GA='G-YHFEQLXK10',K='ep_consent',bar=document.getElementById('ckBar');let loaded=false;
 window.gtag=window.gtag||function(){(window.dataLayer=window.dataLayer||[]).push(arguments)};
 function load(){if(loaded||!live)return;loaded=true;gtag('js',new Date());gtag('config',GA,{anonymize_ip:true});const sc=document.createElement('script');sc.async=true;sc.src='https://www.googletagmanager.com/gtag/js?id='+GA;document.head.appendChild(sc)}
 const get=()=>{try{const o=JSON.parse(localStorage.getItem(K)||'null');return o&&Date.now()-o.t<365*864e5?o.v:null}catch(e){return null}};
 const set=v=>{try{localStorage.setItem(K,JSON.stringify({v,t:Date.now()}))}catch(e){}};
 const v=get();if(v==='y')load();else if(v===null&&bar)bar.hidden=false;
 document.getElementById('ckYes').onclick=()=>{set('y');window.epHit&&epHit('consent_y');bar.hidden=true;load()};
 document.getElementById('ckNo').onclick=()=>{set('n');window.epHit&&epHit('consent_n');bar.hidden=true;if(loaded){document.cookie.split(';').forEach(c=>{const n=c.split('=')[0].trim();if(/^_ga/.test(n))['',location.hostname,'.'+location.hostname].forEach(d=>document.cookie=n+'=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/'+(d?';domain='+d:''))});location.reload()}};
 document.getElementById('ckOpen').onclick=()=>{bar.hidden=false;document.getElementById('ckYes').focus()};
 window.epTrack=(n,p)=>{if(loaded)gtag('event',n,p||{})};
 document.addEventListener('click',e=>{const a=e.target.closest('a[href]');if(!a)return;const h=a.getAttribute('href');
  if(h.startsWith('tel:'))epTrack('click_call');else if(h.startsWith('viber:'))epTrack('click_viber');else if(h.includes('wa.me'))epTrack('click_whatsapp');else if(h.startsWith('mailto:'))epTrack('click_email')},true);
}

/* savas skaitiklis be slapukų (kaip pagrindiniame puslapyje) */
{let own=false;try{own=localStorage.getItem('ep_owner')==='1'}catch(e){}
 const q=new URLSearchParams(location.search),r=(()=>{try{return new URL(document.referrer).hostname}catch(e){return ''}})();
 const KN=['google','bing','apple','alio','skelbiu','paslaugos','facebook'];let src=(q.get('utm_source')||'').toLowerCase();
 if(q.has('gclid')||q.get('utm_medium')==='cpc')src='google_ads';else if(!KN.includes(src)){src=
  /(^|\.)google\./.test(r)?'google':/bing\.com$/.test(r)?'bing':/apple\.com$/.test(r)?'apple':/alio\.lt$/.test(r)?'alio':/skelbiu\.lt$/.test(r)?'skelbiu':/paslaugos\.lt$/.test(r)?'paslaugos':/(facebook|fb)\.com$|^l\.facebook|^m\.facebook/.test(r)?'facebook':(!r||r===location.hostname)?'tiesiogiai':'kita'}
 const dev=matchMedia('(pointer:coarse)').matches?'m':'d';
 window.epHit=e=>{if(!live||own)return;const f=new FormData();f.append('e',e);f.append('s',src);f.append('d',dev);try{navigator.sendBeacon('/api/hit.php',f)}catch(x){}};
 epHit('view');
 let vis=0,since=document.visibilityState==='visible'?Date.now():0,first=true;
 document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible'){since=Date.now();return}
  if(since){vis+=Date.now()-since;since=0}const t=Math.min(3600,Math.round(vis/1000));if(t<1||!live||own)return;
  const f=new FormData();f.append('e','dur');f.append('s',src);f.append('d',dev);f.append('t',t);f.append('f',first?'1':'0');first=false;vis=0;
  try{navigator.sendBeacon('/api/hit.php',f)}catch(x){}});
 document.addEventListener('click',e=>{const a=e.target.closest('a[href]');if(!a)return;const h=a.getAttribute('href');
  if(h.startsWith('tel:'))epHit('call');else if(h.startsWith('viber:'))epHit('viber');else if(h.includes('wa.me'))epHit('whatsapp');else if(h.startsWith('mailto:'))epHit('email')},true);
}
})();
