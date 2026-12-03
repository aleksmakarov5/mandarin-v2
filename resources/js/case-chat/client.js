import { reactive } from 'vue';
export const chatState = reactive({byCase:{},total:0,notifications:[],notificationCount:0,error:''});
const drafts=new Map();let refs=0,timer=null,busy=false;
export async function request(path,options={}){
 const headers={Accept:'application/json','X-Requested-With':'XMLHttpRequest',...(options.headers||{})};
 const csrf=document.querySelector('meta[name="csrf-token"]')?.content;
 if(csrf)headers['X-CSRF-TOKEN']=csrf;
 else {const c=document.cookie.split('; ').find(x=>x.startsWith('XSRF-TOKEN='));if(c)headers['X-XSRF-TOKEN']=decodeURIComponent(c.slice(11));}
 if(options.body&&!(options.body instanceof FormData)){headers['Content-Type']='application/json';options={...options,body:JSON.stringify(options.body)};}
 const res=await fetch('/case-chat/'+path,{...options,headers,credentials:'same-origin'});
 const data=await res.json().catch(()=>({}));
 if(!res.ok){const e=new Error(Object.values(data.errors||{}).flat()[0]||data.message||`Ошибка ${res.status}`);e.status=res.status;throw e;}return data;
}
export function applySummary(s){chatState.byCase=s.by_case||{};chatState.total=s.total||0;window.dispatchEvent(new CustomEvent('case-chat:summary',{detail:s}));}
export async function refreshSummary(){
 if(busy||document.hidden)return;busy=true;
 try{const [s,n]=await Promise.all([request('summary'),request('notifications')]);applySummary(s);chatState.notifications=n.notifications;chatState.notificationCount=n.unread_count;chatState.error='';}
 catch(e){chatState.error=e.message;}finally{busy=false;}
}
export function subscribeSummary(){refs++;if(!timer){refreshSummary();timer=setInterval(refreshSummary,8000);document.addEventListener('visibilitychange',refreshSummary);}return ()=>{refs=Math.max(0,refs-1);if(!refs){clearInterval(timer);timer=null;document.removeEventListener('visibilitychange',refreshSummary);}};}
export function countForCases(ids){return [...new Set((ids||[]).map(String))].reduce((a,id)=>a+Number(chatState.byCase[id]||0),0);}
export function newToken(){if(globalThis.crypto?.randomUUID)return crypto.randomUUID();const b=new Uint8Array(16);crypto.getRandomValues(b);b[6]=(b[6]&15)|64;b[8]=(b[8]&63)|128;const s=[...b].map(x=>x.toString(16).padStart(2,'0')).join('');return `${s.slice(0,8)}-${s.slice(8,12)}-${s.slice(12,16)}-${s.slice(16,20)}-${s.slice(20)}`;}
export function draftFor(userId,id){const key=`mandarin-chat:${userId}:${id}`;if(!drafts.has(key)){let saved={};try{saved=JSON.parse(sessionStorage.getItem(key)||'{}');}catch(_){}drafts.set(key,reactive({body:'',audience:'note',recipients:[],reply:null,files:[],token:newToken(),...saved,files:[]}));}return drafts.get(key);}
export function persistDraft(userId,id,d){try{sessionStorage.setItem(`mandarin-chat:${userId}:${id}`,JSON.stringify({body:d.body,audience:d.audience,recipients:d.recipients,reply:d.reply,token:d.token}));}catch(_){} }
export function openCaseChat(applicationId,messageId=null){window.dispatchEvent(new CustomEvent('case-chat:open',{detail:{applicationId,messageId}}));}
