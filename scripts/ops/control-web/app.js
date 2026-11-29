const $=id=>document.getElementById(id);
const canWrite=document.querySelector('meta[name=cv-access]')?.content==='write';
// A presentation boundary only: old records remain in the canonical queue.
const CLEAN_START='2026-11-14T22:24:32.392Z';
const state={data:null,filter:'new',pending:null};
const closed=new Set(['done','failed','cancelled','superseded']);
const statusLabel={new:'Recibida',triaged:'Pendiente de revisión',running:'En curso',verifying:'En revisión técnica',waiting_approval:'Pendiente de aprobación',waiting_ai:'Esperando programación',waiting_external:'Esperando respuesta',blocked:'Necesita revisión',failed:'No se pudo completar',done:'Terminada',superseded:'Sustituida',cancelled:'Cancelada'};
const riskLabel={safe:'Bajo',guarded:'Moderado',sensitive:'Sensible',critical:'Crítico'};
const stamp=v=>Number.isFinite(Date.parse(v))?new Date(v).toLocaleString('es-CU',{timeZone:'America/Havana',dateStyle:'short',timeStyle:'short'}):'Sin fecha verificable';
const fresh=v=>Number.isFinite(Date.parse(v))&&Math.abs(Date.now()-Date.parse(v))<=180000;
function el(tag,text='',cls=''){const n=document.createElement(tag);if(text!==null)n.textContent=text;if(cls)n.className=cls;return n;}
function empty(target,text){target.replaceChildren(el('p',text,'empty'));}
function pill(text,cls=''){return el('span',text,'pill '+cls);}
function isNewRequest(x){return ['control-private','whatsapp-owner'].includes(x.source)&&Date.parse(x.created_at||x.at)>=Date.parse(CLEAN_START);}
function taskCard(x){
 const a=el('article','', 'card');
 const top=el('div','', 'card-top');
 let label=statusLabel[x.status]||'Pendiente de revisión';
 if(x.status==='waiting_approval'&&!state.data.decisions.some(d=>d.task_id===x.id))label='Aprobación no visible en esta muestra';
 top.append(el('h3','#'+x.id+' · '+(x.title||'Solicitud')),pill(label));a.append(top);
 if(x.summary){
  const summary=String(x.summary);
  if(summary.length>1600){
   a.append(el('p',summary.split('\n').slice(0,2).join('\n'),'card-copy'));
   const report=el('details');report.append(el('summary','Leer informe completo'),el('p',summary,'card-copy'));a.append(report);
  }else a.append(el('p',summary,'card-copy'));
 }
 else if(!closed.has(x.status))a.append(el('p',x.status==='triaged'?'Solicitud guardada. Todavía no se ha ejecutado.':'Esperando el siguiente paso.','card-copy'));
 if(x.detail)a.append(el('p',x.detail,'card-error'));
 const details=el('details');details.append(el('summary','Ver detalles'));
 details.append(el('p','Estado: '+label+' · Riesgo: '+(riskLabel[x.risk]||'Sin clasificar')+' · Origen: '+(x.source||'Control OS'),'card-copy'));
 if(x.executor)details.append(el('p','Ejecutor asignado: '+x.executor,'card-copy'));
 a.append(details,el('div',stamp(x.created_at||x.at),'meta'));return a;
}
function decisionCard(x){
  const a=el('article','', 'card decision');const top=el('div','', 'card-top');
  top.append(el('h3','Tarea #'+(x.task_id||'—')+' · '+(x.title||'Decisión')),pill('Requiere decisión','warning'));a.append(top);
  if(x.warning)a.append(el('p',x.warning,'card-copy'));
  const impact=x.impact&&typeof x.impact==='object'?Object.values(x.impact).filter(v=>typeof v==='string').join(' · '):'';
  if(impact)a.append(el('small',impact,'impact'));
  if(!Number.isSafeInteger(Number(x.approval_id))||Number(x.approval_id)<=0||!x.task_id){a.append(el('p','Sin vínculo verificable. Revisar el registro original.','card-copy'));return a;}
  if(!canWrite||state.data.approval_complete!==true||!fresh(state.data.at)||x.actionable!==true||x.task_status!=='waiting_approval'){a.append(el('p','Consulta únicamente: acceso, vigencia, estado o integridad sin confirmar.','card-copy'));return a;}
  const actions=el('div','', 'decision-actions');
  const approve=el('button','Aprobar','approve-btn');approve.type='button';approve.dataset.decision='approve';approve.dataset.approval=String(x.approval_id||'');
  const reject=el('button','Rechazar','reject-btn');reject.type='button';reject.dataset.decision='reject';reject.dataset.approval=String(x.approval_id||'');
  actions.append(reject,approve);a.append(actions,el('p','', 'decision-feedback'),el('div',stamp(x.created_at),'meta'));return a;
}
function lennysCard(x){
  const a=el('article','', 'card priority-'+(x.priority||'p2'));const top=el('div','', 'card-top');
  top.append(el('h3',x.subject||'Asunto de Lennys'),pill(String(x.priority||'p2').toUpperCase(),x.priority||''));a.append(top);
  if(x.summary)a.append(el('p',x.summary,'card-copy'));a.append(el('div',stamp(x.last_activity_at),'meta'));return a;
}
function activityCard(x){
  const a=el('article','', 'activity');a.append(el('strong',(x.title||'Evento').replaceAll('_',' ')));
  let detail='';if(typeof x.detail==='string')detail=x.detail;else if(x.detail&&typeof x.detail==='object')detail=Object.entries(x.detail).slice(0,3).map(([k,v])=>k+': '+(v&&typeof v==='object'?JSON.stringify(v):String(v))).join(' · ');
  if(detail)a.append(el('p',detail));a.append(el('small',(x.provider||'Control OS')+' · '+stamp(x.at)));return a;
}

function showTab(name){
 document.querySelectorAll('[data-tab]').forEach(b=>{const selected=b.dataset.tab===name;b.classList.toggle('selected',selected);b.setAttribute('aria-pressed',String(selected));});
 document.querySelectorAll('.view').forEach(v=>v.hidden=v.id!==name);
 const group=document.querySelector('[data-tab="'+name+'"]')?.closest('[data-nav-group]')?.dataset.navGroup;
 document.querySelectorAll('[data-group]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.group===group)));
 document.querySelectorAll('[data-nav-group]').forEach(g=>g.classList.toggle('group-active',g.dataset.navGroup===group));
}
function setFilter(name){
 state.filter=name;document.querySelectorAll('[data-filter]').forEach(b=>b.classList.toggle('selected',b.dataset.filter===name));renderTasks();
}
function renderTasks(){
 const all=Array.isArray(state.data?.tasks)?state.data.tasks:[];
 let rows=state.filter==='pending'?all.filter(x=>!['done','cancelled','superseded'].includes(x.status)):all.filter(x=>state.filter==='history'?!isNewRequest(x):isNewRequest(x));
 if(state.filter==='done')rows=rows.filter(x=>closed.has(x.status));
 const term=$('task-search').value.trim().toLocaleLowerCase('es');
 if(term)rows=rows.filter(x=>('#'+x.id+' '+x.title+' '+(x.summary||'')).toLocaleLowerCase('es').includes(term));
 rows.sort((a,b)=>Date.parse(b.created_at||b.at)-Date.parse(a.created_at||a.at));
 const labels={new:'Tus solicitudes nuevas',pending:'Todas las pendientes recibidas',done:'Solicitudes nuevas finalizadas',history:'Historial anterior'};
 $('list-help').textContent=state.filter==='history'?'Muestra del historial conservado. Las tareas anteriores siguen registradas; esta vista no las cancela ni las ejecuta.':'Tus solicitudes nuevas aparecerán aquí, con la más reciente primero. Lo anterior está en Historial anterior.';
 $('list-title').textContent=labels[state.filter];$('task-count').textContent=rows.length;
 if(state.filter==='pending')$('list-help').textContent=state.data?.pending_complete===true?'Pendientes consultadas sin corte temporal, incluidos los fallos que requieren revisión.':'Muestra parcial: no se puede certificar que estén todas las pendientes.';
 $('tasks-list').replaceChildren(...rows.map(taskCard));
 if(!rows.length)empty($('tasks-list'),term?'No hay coincidencias en esta vista.':state.filter==='new'?'Todo listo para empezar. Pulsa Salud del sistema o escribe tu primera solicitud.':'No hay solicitudes en esta vista.');
 $('legacy-details').hidden=state.filter!=='history';
}
function renderOperationalViews(data){
 const tasks=Array.isArray(data.tasks)?data.tasks:[];
 const overview=[['incidents','Incidencias',Array.isArray(data.findings)?data.findings.length+' en la muestra':'Fuente no disponible'],['today','Aprobaciones',data.approval_complete===true?data.decisions.length+' formales pendientes':'Consulta incompleta'],['today','Revisiones sin aprobación',Array.isArray(data.reviews_blocked)?data.reviews_blocked.length+' identificadas':'Sin comprobación'],['work','Pendientes',data.pending_complete===true?tasks.filter(x=>!['done','cancelled','superseded'].includes(x.status)).length+' registradas':'Muestra parcial']];
 $('home-list').replaceChildren(...overview.map(([tab,title,detail])=>{const card=el('button','','card overview-card');card.type='button';card.append(el('span',title,'cv-kpi-label'),el('strong',detail,'cv-kpi-value'));card.addEventListener('click',()=>{showTab(tab);if(tab==='work')setFilter('pending');});return card;}));
 $('coverage').textContent='Fuente: cola de Control OS · '+stamp(data.at)+'. '+(data.coverage?.tasks||'Muestra limitada; no es el total histórico.');
 const findings=Array.isArray(data.findings)?data.findings:null;
 const incidents=$('incidents-list');
 if(findings?.length)incidents.replaceChildren(...findings.map(x=>{
  const a=el('article','','card');a.append(el('h3',x.title||'Incidencia'),pill(String(x.priority||'Sin prioridad')),el('p',x.detail||'Sin detalle','card-copy'));return a;
 }));else empty(incidents,findings?'No hay incidencias en la muestra recibida.':'Fuente de incidencias no disponible.');
 const pending=Array.isArray(data.reviews_blocked)?data.reviews_blocked:[];
 const target=$('approval-review-list');
 if(pending.length)target.replaceChildren(...pending.map(taskCard));else empty(target,data.approval_complete===true&&data.pending_complete===true?'No hay revisiones sin aprobación formal en esta consulta.':'No se puede certificar la ausencia de revisiones sin aprobación.');
 const conversations=Array.isArray(data.lennys)?data.lennys:null;
 const c=$('conversation-list');
 if(conversations?.length)c.replaceChildren(...conversations.map(lennysCard));else empty(c,conversations?'Sin conversaciones en esta muestra.':'Fuente no disponible.');
 const dev=tasks.filter(x=>x.status==='waiting_ai'||(typeof x.executor==='string'&&/^(dev|dev-worker|qwen|opencode|claude-code)$/i.test(x.executor)));
 const d=$('developer-list');
 if(dev.length)d.replaceChildren(...dev.map(taskCard));else empty(d,'Sin tareas de programación identificables en esta muestra.');
 const programmer=data.programmer||{}, heartbeat=programmer.heartbeat;
 $('developer-status').textContent='Servicio Dev Worker: '+({active:'activo',inactive:'inactivo',failed:'falló'}[programmer.worker_status]||'sin comprobar')+'. Un servicio activo no confirma que haya una tarea ejecutándose.';
 $('local-status').textContent=heartbeat?'Último aviso local: '+stamp(heartbeat.at)+' · Modelo declarado: '+(heartbeat.modelo||'sin dato')+'. El aviso no certifica disponibilidad actual.':'Sin aviso registrado del programador local.';
 $('ai-status').textContent='Presupuesto adicional autorizado: 0 USD. Gasto, cuotas y renovaciones: sin datos certificados; no se interpretan como cero.';
 const inventory=[['VivaBot',data.system?.vivabot?.status==='online'?'Servicio conectado; modelo y consumo sin datos.':'Estado no confirmado.']];
 if(heartbeat)inventory.push(['Ollama / Qwen',(heartbeat.modelo||'Modelo sin dato')+' · Declarado el '+stamp(heartbeat.at)]);
 $('ai-list').replaceChildren(...inventory.map(([name,detail])=>{const card=el('article','','card');card.append(el('h3',name),el('p',detail,'card-copy'));return card;}));
}
function render(data){
 state.data=data;data.decisions=Array.isArray(data.decisions)?data.decisions:[];
 const stale=!fresh(data.at);
 $('freshness').textContent=stale?'Estado sin actualizar':'Actualizado '+stamp(data.at);
 $('connection').classList.toggle('bad',stale);$('error').hidden=!stale;
 if(stale)$('error').textContent='No hemos recibido un estado reciente. Pulsa Actualizar; no vuelvas a enviar la misma solicitud.';
 $('decision-count').textContent=data.decisions.length;
 $('decisions-list').replaceChildren(...data.decisions.map(decisionCard));
 if(!data.decisions.length)empty($('decisions-list'),data.approval_complete?'No hay aprobaciones formales pendientes en esta consulta.':'No se puede certificar la lista de aprobaciones.');
 $('approval-integrity').textContent=data.approval_complete?'Consulta de aprobaciones dentro del límite comprobado.':'Auditoría incompleta: no se habilitan decisiones web.';
 renderOperationalViews(data);
 renderHoy(data);
 renderTasks();
 const l=Array.isArray(data.lennys)?data.lennys:[];$('lennys-list').replaceChildren(...l.map(lennysCard));
 if(!l.length)empty($('lennys-list'),'No hay mensajes anteriores en esta muestra.');
 const local=data.infrastructure;
 const useLocal=fresh(local?.at)&&Date.parse(local.at)>Date.parse(data.at);
 const sys=useLocal?local:(data.system||{});
 const infraStale=stale&&!useLocal;
 $('infra-freshness').textContent=useLocal?'VPS actualizado '+stamp(local.at)+' · datos del panel con fecha independiente':infraStale?'Sin diagnóstico reciente':'VPS actualizado '+stamp(data.at);
$('system-badge').textContent=infraStale?'Sin estado reciente':sys.ok?'Procesos operativos':'Revisar conexión';
 $('system-badge').classList.toggle('bad',infraStale||!sys.ok);
 const labels={online:'En ejecución',stale:'Sin estado reciente',active:'Activo',offline:'Desconectado',stopped:'Detenido',inactive:'Inactivo'};
 const rows=[['Receptor VivaBot',sys.receiver?.status],['VivaBot principal',sys.vivabot?.status],['Puente de operaciones',sys.bridge?.status],['Sincronización del panel',stale?'stale':syncStatus(data)]];
 $('system-grid').replaceChildren(...rows.map(([name,status])=>{const a=el('article','', 'system-card');a.append(el('small',name),el('strong',(infraStale?'Sin estado reciente':labels[status])||'Sin comprobar'));return a;}));
 const act=Array.isArray(data.activity)?data.activity:[];$('activity-list').replaceChildren(...act.map(activityCard));
 if(state.pending){
  const task=(data.tasks||[]).find(x=>x.request_id===state.pending.id);
  if(task){setTaskFeedback('Solicitud #'+task.id+' · '+(statusLabel[task.status]||'Recibida')+'. '+(closed.has(task.status)?'Resultado disponible abajo.':'Puedes seguir su estado abajo.'));if(closed.has(task.status))state.pending=null;}
  else setTaskFeedback('Solicitud recibida. Esperando que la cola asigne su número; no hace falta enviarla otra vez.');
 }
}
let loading=false,readFailures=0;
async function refresh(){
 if(loading)return;loading=true;$('refresh').classList.add('spin');
 const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),30000);
 try{const r=await fetch('./?action=state',{cache:'no-store',signal:controller.signal});if(r.status===401)throw Error('Tu sesión venció. Recarga la página e inicia sesión.');const b=await r.json();if(!r.ok||!b.success)throw Error(b.data?.message||'No se pudo consultar el estado.');render(b.data);readFailures=0;}
 catch(e){
 readFailures++;
 const recent=state.data&&Date.now()-Date.parse(state.data.at)<180000;
 if(recent&&readFailures<3){$('error').hidden=true;$('freshness').textContent='Reintentando · último estado '+stamp(state.data.at);}
 else{$('error').hidden=false;$('error').textContent=e.name==='AbortError'?'La conexión está tardando. Puedes consultar de nuevo sin reenviar la solicitud.':e.message;$('freshness').textContent='Sin conexión con el estado';$('connection').classList.add('bad');}
 }
 finally{clearTimeout(timer);loading=false;$('refresh').classList.remove('spin');}
}
$('refresh').addEventListener('click',refresh);
document.querySelectorAll('[data-tab]').forEach(b=>b.addEventListener('click',()=>showTab(b.dataset.tab)));
document.querySelectorAll('[data-filter]').forEach(b=>b.addEventListener('click',()=>setFilter(b.dataset.filter)));
$('task-search').addEventListener('input',renderTasks);
document.querySelectorAll('[data-query]').forEach(b=>b.addEventListener('click',()=>{$('task-text').value=b.dataset.query;$('task-form').requestSubmit();}));
$('decisions-list').addEventListener('click',async e=>{
 const btn=e.target.closest('[data-decision]');if(!btn)return;
 const card=btn.closest('.card'),feedback=card.querySelector('.decision-feedback');
 const approval=Number(btn.dataset.approval),decision=btn.dataset.decision;
 const record=state.data?.decisions.find(x=>Number(x.approval_id)===approval);
 if(!canWrite||state.data?.approval_complete!==true||!fresh(state.data?.at)||!Number.isSafeInteger(approval)||approval<=0||!['approve','reject'].includes(decision)||record?.actionable!==true)return;
 card.querySelectorAll('[data-decision]').forEach(x=>x.disabled=true);feedback.textContent='Registrando decisión…';
 try{const r=await fetch('./?action=decision',{method:'POST',headers:{'Content-Type':'application/json','X-CV-Nonce':document.querySelector('meta[name=cv-nonce]').content},body:JSON.stringify({approval_id:approval,decision})});const b=await r.json();if(!r.ok||!b.success)throw Error(b.data?.message||'No se pudo guardar la decisión.');feedback.textContent='Decisión recibida. Esperando confirmación del registro; no implica un despliegue.';setTimeout(refresh,12000);}
 catch(err){feedback.textContent=err.message;card.querySelectorAll('[data-decision]').forEach(x=>x.disabled=false);}
});
// Envío único y compartido (asistente, consultas rápidas y HOY): una sola petición en vuelo,
// el texto se conserva hasta que el servidor confirma la recepción y el resultado queda visible.
let taskInFlight=false;
function setTaskFeedback(msg){['task-feedback','hoy-feedback'].forEach(id=>{const n=$(id);if(n)n.textContent=msg;});}
function taskButtons(){return[$('task-form')?.querySelector('button[type=submit]'),$('hoy-form')?.querySelector('button[type=submit]'),...document.querySelectorAll('[data-query]')].filter(Boolean);}
async function submitTask(text,origin){
 if(taskInFlight||!canWrite)return false;
 const input=$(origin==='hoy'?'hoy-text':'task-text');
 taskInFlight=true;const buttons=taskButtons();buttons.forEach(b=>b.disabled=true);setTaskFeedback('Enviando solicitud…');
 let confirmed=false;
 try{
  const r=await fetch('./?action=task',{method:'POST',headers:{'Content-Type':'application/json','X-CV-Nonce':document.querySelector('meta[name=cv-nonce]').content},body:JSON.stringify({text})});
  const b=await r.json();if(!r.ok||!b.success)throw Error(b.data?.message||'No se pudo guardar.');
  confirmed=true;state.pending={id:b.data.id};
  // Conservar texto nuevo escrito durante la espera y el borrador del otro formulario.
  if(input?.value===text)input.value='';$('task-search').value='';
  setTaskFeedback('Solicitud recibida. Asignando número…');
  if(origin!=='hoy'){showTab('work');setFilter('new');}
  refresh();setTimeout(refresh,4000);setTimeout(refresh,12000);
 }catch(err){setTaskFeedback(err instanceof TypeError?'No pude confirmar la recepción. Tu texto sigue aquí. Pulsa Actualizar y revisa la lista antes de reenviar.':err.message+' Tu texto sigue aquí.');}
 finally{taskInFlight=false;buttons.forEach(b=>b.disabled=false);}
 return confirmed;
}
$('task-form').addEventListener('submit',e=>{e.preventDefault();submitTask($('task-text').value,'assistant');});
document.querySelectorAll('[data-group]').forEach(b=>b.addEventListener('click',()=>{const first=document.querySelector('[data-nav-group="'+b.dataset.group+'"] [data-tab]');if(first)showTab(first.dataset.tab);}));
function toggleAssistant(open){$('assistant-panel').hidden=!open;document.querySelectorAll('.cv-assistant-toggle').forEach(b=>b.setAttribute('aria-expanded',String(open)));if(open){$('assistant-panel').scrollIntoView({block:'nearest'});if(canWrite)$('task-text').focus();}}
document.querySelectorAll('.cv-assistant-toggle').forEach(b=>b.addEventListener('click',()=>toggleAssistant($('assistant-panel').hidden)));
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!$('assistant-panel').hidden)toggleAssistant(false);});
// CV-MOBILE-001 · Pantalla HOY: resumen móvil con los mismos datos de ?action=state.
const STALE_MS=180000;
function hoyAge(at){
 const t=Date.parse(at);if(!Number.isFinite(t))return 'Sin fecha verificable';
 const m=Math.max(0,Math.round((Date.now()-t)/60000));
 return m<1?'hace menos de 1 min':m<60?'hace '+m+' min':m<1440?'hace '+Math.round(m/60)+' h':'hace '+Math.round(m/1440)+' d';
}
function hoyRow(title,detail,cls=''){const a=el('article','','hoy-row '+cls);a.append(el('strong',title));if(detail)a.append(el('span',detail));return a;}
function hoyFill(id,rows,emptyText){const t=$(id);if(rows.length)t.replaceChildren(...rows);else empty(t,emptyText);}
function firstLine(v,max=180){const s=String(v||'').split('\n').find(x=>x.trim())||'';return s.length>max?s.slice(0,max-1)+'…':s;}
function updateHoyFreshness(){
 const at=state.data?.at;const stale=!at||!Number.isFinite(Date.parse(at))||Date.now()-Date.parse(at)>STALE_MS;
 const age=$('hoy-age'),banner=$('hoy-stale');if(!age||!banner)return;
 age.textContent=at?'Estado '+hoyAge(at):'Sin estado recibido';age.classList.toggle('bad',stale);
 banner.hidden=!stale;
 if(stale)banner.textContent=at?'Información desactualizada: el último estado verificado es de '+stamp(at)+' ('+hoyAge(at)+'). No tomes decisiones con estos datos sin actualizar.':'Todavía no hay un estado verificado.';
}
function syncStatus(data){
 // 'stale' = sin evidencia vigente propia. Solo cuenta control_sync.at (no infrastructure.at ni data.at del VPS).
 const own=data?.system?.control_sync;
 if(!own||typeof own.status!=='string'||!own.status)return undefined;
 return fresh(own.at)&&fresh(data.at)?own.status:'stale';
}
function renderHoy(data){
 const tasks=Array.isArray(data.tasks)?data.tasks:[];
 const local=data.infrastructure;const useLocal=fresh(local?.at)&&Date.parse(local.at)>Date.parse(data.at);
 const sys=useLocal?local:(data.system||{});const stale=!fresh(data.at)&&!useLocal;
 const names={online:'En ejecución',active:'Activo',stopped:'Detenido',inactive:'Inactivo',failed:'Falló',offline:'Desconectado'};
 const good=new Set(['online','active']);
 const services=[['VivaBot',sys.vivabot?.status],['Receptor',sys.receiver?.status],['Puente',sys.bridge?.status],['Sincronización',syncStatus(data)]];
 $('hoy-services').replaceChildren(...services.map(([n,st])=>{
  // La sincronización se evalúa con su propia evidencia; los diagnósticos recientes del VPS no la validan.
  const own=n==='Sincronización';const old=own?st==='stale':stale;
  const a=el('article','','hoy-service '+(old?'unknown':good.has(st)?'ok':st?'bad':'unknown'));
  a.append(el('small',n),el('strong',old?'Sin estado reciente':names[st]||'Sin comprobar'));return a;}));
 const running=tasks.filter(x=>['running','verifying','waiting_ai'].includes(x.status)).sort((a,b)=>Date.parse(b.created_at||b.at)-Date.parse(a.created_at||a.at)).slice(0,5);
 hoyFill('hoy-running',running.map(x=>hoyRow('#'+x.id+' · '+(x.title||'Tarea'),(statusLabel[x.status]||x.status)+(x.executor?' · '+x.executor:''))),data.pending_complete===true?'No hay tareas en ejecución.':'Muestra parcial: no se puede certificar que no haya tareas en ejecución.');
 const findings=Array.isArray(data.findings)?data.findings:null;
 hoyFill('hoy-incidents',(findings||[]).slice(0,3).map(x=>hoyRow(x.title||'Incidencia',String(x.priority||'Sin prioridad'),'warn')),findings?'Sin incidencias en la muestra recibida.':'Fuente de incidencias no disponible.');
 const decisions=Array.isArray(data.decisions)?data.decisions:[];
 hoyFill('hoy-approvals',decisions.slice(0,3).map(x=>hoyRow('Tarea #'+(x.task_id||'—')+' · '+(x.title||'Decisión'),'Requiere decisión','warn')),data.approval_complete===true?'No hay aprobaciones pendientes.':'No se puede certificar la lista de aprobaciones.');
 const results=tasks.filter(x=>['done','failed'].includes(x.status)).sort((a,b)=>Date.parse(b.updated_at||b.created_at||b.at)-Date.parse(a.updated_at||a.created_at||a.at)).slice(0,5);
 hoyFill('hoy-results',results.map(x=>hoyRow('#'+x.id+' · '+(x.title||'Tarea')+' · '+(statusLabel[x.status]||x.status),[x.executor,firstLine(x.summary||x.detail)].filter(Boolean).join(' · '),x.status==='failed'?'bad':'')),'Sin resultados recientes en la muestra.');
 updateHoyFreshness();
}
document.querySelectorAll('[data-tab-link]').forEach(b=>b.addEventListener('click',()=>showTab(b.dataset.tabLink)));
$('hoy-form')?.addEventListener('submit',e=>{
 // Misma cola y mismo endpoint (?action=task); el texto de HOY no se borra hasta confirmar recepción.
 e.preventDefault();submitTask($('hoy-text').value,'hoy');
});
// Actualización automática: cada 15 s solo con la pantalla visible; al volver o recuperar red, al momento.
function autoRefresh(){if(!document.hidden&&navigator.onLine!==false)refresh();}
document.addEventListener('visibilitychange',()=>{if(!document.hidden){autoRefresh();updateHoyFreshness();}});
window.addEventListener('online',autoRefresh);
window.addEventListener('offline',()=>{$('freshness').textContent='Sin conexión · último estado '+(state.data?stamp(state.data.at):'no recibido');$('connection').classList.add('bad');updateHoyFreshness();});
// PWA: el service worker solo guarda style.css y app.js; nunca datos ni páginas autenticadas.
if('serviceWorker' in navigator&&window.isSecureContext){window.addEventListener('load',()=>{navigator.serviceWorker.register('./?action=pwa-sw',{scope:'./'}).catch(()=>{});});}
showTab('home');refresh();setInterval(autoRefresh,15000);setInterval(updateHoyFreshness,30000);

