import { useEffect, useState, type FormEvent } from 'react';
import { allowed, request, type Me } from './http';
import { Feedback, Field, Panel, message } from './ui';
type Hours={day:number;start:string;end:string};
type Role={id:number;name:string;scope:'matrix'|'client';client_id:number|null;permissions:string[]};
type Client={id:number;name:string;active:boolean};
type User={id:number;name:string;email:string;client_id:number|null;role_id:number;role:{name:string};active:boolean;is_super_admin:boolean;access_hours:Hours[]|null};
type Page<T>={data:T[];current_page:number;last_page:number};
type RolesResponse={data:Role[];available_permissions:string[]};

function useLoad<T>(path:string,revision=0){
  const [data,setData]=useState<T|null>(null);const [error,setError]=useState('');
  useEffect(()=>{let live=true;setData(null);setError('');request<T>(path).then(x=>{if(live)setData(x);}).catch(e=>{if(live)setError(message(e));});return()=>{live=false;};},[path,revision]);
  return {data,error};
}
const clientName=(clients:Client[],id:number|null)=>id===null?'Matriz':clients.find(c=>c.id===id)?.name??'Cliente '+id;
function Pager({page,setPage,last}:{page:number;setPage:(v:number)=>void;last:number}){
  return <div className="actions"><button className="secondary" disabled={page<=1} onClick={()=>setPage(page-1)}>Anterior</button><span className="muted">Página {page} de {last}</span><button className="secondary" disabled={page>=last} onClick={()=>setPage(page+1)}>Próxima</button></div>;
}
function ClientPicker({value,onChange,globalLabel,disabled=false}:{value:number|null;onChange:(id:number|null)=>void;globalLabel?:string;disabled?:boolean}){
  const [page,setPage]=useState(1);const [term,setTerm]=useState('');const [q,setQ]=useState('');const [selected,setSelected]=useState<Client|null>(null);
  useEffect(()=>{const timer=window.setTimeout(()=>{setQ(term);setPage(1);},350);return()=>window.clearTimeout(timer);},[term]);
  const {data,error}=useLoad<Page<Client>>('/scopes/clients?page='+page+'&q='+encodeURIComponent(q));
  const options=data?.data??[];const remembered=value!==null&&!options.some(c=>c.id===value)?selected?.id===value?selected:{id:value,name:'Cliente '+value,active:true}:null;
  return <div className="form-stack"><Field label="Buscar cliente"><input disabled={disabled} placeholder="Filtrar por nome" value={term} onChange={e=>setTerm(e.target.value)}/></Field><Feedback error={error}/>
    <Field label="Cliente"><select disabled={disabled} value={value??''} onChange={e=>{const id=e.target.value?Number(e.target.value):null;setSelected(options.find(c=>c.id===id)??null);onChange(id);}}><option value="">{globalLabel??'Selecione'}</option>{remembered&&<option value={remembered.id}>{remembered.name}</option>}{options.map(c=><option key={c.id} value={c.id}>{c.name}{!c.active?' (inativo)':''}</option>)}</select></Field>{data&&data.last_page>1&&<Pager page={page} last={data.last_page} setPage={setPage}/>}</div>;
}
export function Users({me}:{me:Me}){
  const [rev,setRev]=useState(0);const [page,setPage]=useState(1);const [q,setQ]=useState('');const [search,setSearch]=useState('');
  const {data,error}=useLoad<Page<User>>('/users?page='+page+'&q='+encodeURIComponent(search),rev);
  const [editing,setEditing]=useState<User|null|undefined>(undefined); const [feedback,setFeedback]=useState('');const [success,setSuccess]=useState('');const [busy,setBusy]=useState(false);
  async function action(fn:()=>Promise<unknown>){setBusy(true);setFeedback('');setSuccess('');try{await fn();setRev(v=>v+1);setSuccess('Operação concluída.');}catch(e){setFeedback(message(e));}finally{setBusy(false);}}
  return <Panel title="Usuários"><Feedback error={error||feedback} success={success}/><div className="toolbar"><form className="actions" onSubmit={e=>{e.preventDefault();setPage(1);setSearch(q);}}><input aria-label="Buscar usuários" placeholder="Buscar nome ou e-mail" value={q} onChange={e=>setQ(e.target.value)}/><button className="secondary">Buscar</button></form>{allowed(me,'users.create')&&allowed(me,'roles.assign')&&allowed(me,'roles.view')&&<button className="primary" onClick={()=>setEditing(null)}>Novo usuário</button>}</div>
    {editing!==undefined&&<UserForm key={editing?.id??'new'} me={me} user={editing} onClose={()=>setEditing(undefined)} onSaved={()=>{setEditing(undefined);setRev(v=>v+1);setSuccess('Usuário salvo.');}}/>}
    {!data&&!error&&<p role="status">Carregando…</p>}{data&&!data.data.length&&<p>Nenhum usuário encontrado.</p>}
    {data&&data.data.length>0&&<div className="table-wrap"><table><thead><tr><th>Nome</th><th>Papel</th><th>Status</th><th>Ações</th></tr></thead><tbody>{data.data.map(user=><tr key={user.id}><td>{user.name}<small>{user.email}</small></td><td>{user.role.name}</td><td>{user.active?'Ativo':'Inativo'}</td><td><div className="actions">{!user.is_super_admin&&user.id!==me.id&&<>{allowed(me,'users.update')&&allowed(me,'roles.view')&&<button className="secondary" onClick={()=>setEditing(user)}>Editar</button>}{allowed(me,user.active?'users.disable':'users.activate')&&<button className="secondary" disabled={busy} onClick={()=>{if(window.confirm(user.active?'Desativar este usuário?':'Ativar este usuário?'))void action(()=>request('/users/'+user.id+'/status','PATCH',{active:!user.active}));}}>{user.active?'Desativar':'Ativar'}</button>}{allowed(me,'users.delete')&&<button className="danger" disabled={busy} onClick={()=>{if(window.confirm('Excluir este usuário? O histórico será preservado.'))void action(()=>request('/users/'+user.id,'DELETE',{confirm:true}));}}>Excluir</button>}</>}</div></td></tr>)}</tbody></table></div>}
    {data&&<Pager page={page} last={data.last_page} setPage={setPage}/>}</Panel>;
}
function UserForm({me,user,onClose,onSaved}:{me:Me;user:User|null;onClose:()=>void;onSaved:()=>void}){
  const roles=useLoad<RolesResponse>('/roles');
  const [client,setClient]=useState<number|null>(user?.client_id??me.client_id??null);const [role,setRole]=useState(user?.role_id??0);
  const [name,setName]=useState(user?.name??'');const [email,setEmail]=useState(user?.email??'');const [password,setPassword]=useState('');
  const [hours,setHours]=useState<Hours[]|null>(user?.access_hours??null);const [error,setError]=useState('');const [busy,setBusy]=useState(false);
  async function submit(e:FormEvent){e.preventDefault();setBusy(true);setError('');try{
    const body:Record<string,unknown>={name,email};
    if(!user){body.client_id=client;body.role_id=role;}else if(allowed(me,'roles.assign')&&role!==user.role_id)body.role_id=role;
    if(password)body.password=password;if(allowed(me,'access_hours.manage'))body.access_hours=hours;
    await request(user?'/users/'+user.id:'/users',user?'PUT':'POST',body);onSaved();
  }catch(e){setError(message(e));}finally{setBusy(false);}}
  const selectable=(roles.data?.data??[]).filter(r=>(r.scope===(client===null?'matrix':'client'))&&(r.client_id===null||r.client_id===client));
  return <form onSubmit={submit} className="form-stack subpanel"><h3>{user?'Editar usuário':'Novo usuário'}</h3><Feedback error={error||roles.error}/>
    <Field label="Nome"><input required value={name} onChange={e=>setName(e.target.value)}/></Field><Field label="E-mail"><input type="email" required value={email} onChange={e=>setEmail(e.target.value)}/></Field><Field label={user?'Nova senha (opcional)':'Senha inicial'}><input type="password" minLength={12} required={!user} value={password} onChange={e=>setPassword(e.target.value)} autoComplete="new-password"/></Field>
    {!user&&me.client_id===null&&<ClientPicker value={client} globalLabel={me.super_admin?'Matriz':undefined} onChange={id=>{setClient(id);setRole(0);}}/>}
    <Field label="Papel"><select value={role} disabled={!!user&&!allowed(me,'roles.assign')} onChange={e=>setRole(+e.target.value)} required><option value={0}>Selecione</option>{selectable.map(r=><option key={r.id} value={r.id}>{r.name}</option>)}</select></Field>
    {allowed(me,'access_hours.manage')&&<div className="form-stack"><Field label="Horário de acesso"><select value={hours===null?'free':'restricted'} onChange={e=>setHours(e.target.value==='free'?null:[])}><option value="free">Sem restrição de horário</option><option value="restricted">Restringir por janela semanal</option></select></Field>{hours!==null&&<>{hours.map((h,i)=><div className="window-row" key={i}><Field label="Dia"><select value={h.day} onChange={e=>setHours(hours.map((a,j)=>j===i?{...a,day:+e.target.value}:a))}>{['Segunda','Terça','Quarta','Quinta','Sexta','Sábado','Domingo'].map((d,j)=><option key={d} value={j+1}>{d}</option>)}</select></Field><Field label="Início"><input type="time" required value={h.start} onChange={e=>setHours(hours.map((a,j)=>j===i?{...a,start:e.target.value}:a))}/></Field><Field label="Fim"><input type="time" required value={h.end} onChange={e=>setHours(hours.map((a,j)=>j===i?{...a,end:e.target.value}:a))}/></Field><button type="button" className="secondary" onClick={()=>setHours(hours.filter((_,j)=>i!==j))}>Remover</button></div>)}<button type="button" className="secondary" onClick={()=>setHours([...hours,{day:1,start:'08:00',end:'18:00'}])}>Adicionar janela</button></>}</div>}
    <div className="actions"><button className="primary" disabled={busy||!role}>Salvar</button><button className="secondary" type="button" onClick={onClose}>Cancelar</button></div>
  </form>;
}
export function Roles({me}:{me:Me}){
  const [rev,setRev]=useState(0);const {data,error}=useLoad<RolesResponse>('/roles',rev);const clients=useLoad<Page<Client>>('/scopes/clients');
  const [selected,setSelected]=useState<Role|null|undefined>(undefined);const [name,setName]=useState('');const [scope,setScope]=useState<'matrix'|'client'>('client');const [client,setClient]=useState<number|null>(me.client_id);const [perms,setPerms]=useState<string[]>([]);const [err,setErr]=useState('');const [busy,setBusy]=useState(false);
  function choose(r:Role|null){setSelected(r);setName(r?.name??'');setScope(r?.scope??'client');setClient(r?.client_id??me.client_id);setPerms(r?.permissions??[]);setErr('');}
  async function save(e:FormEvent){e.preventDefault();setBusy(true);setErr('');try{await request(selected?'/roles/'+selected.id:'/roles',selected?'PUT':'POST',selected?{name,permissions:perms}:{name,scope,client_id:client,permissions:perms});setSelected(undefined);setRev(v=>v+1);}catch(e){setErr(message(e));}finally{setBusy(false);}}
  return <Panel title="Papéis e permissões"><Feedback error={error||err}/><div className="toolbar"><p className="muted">Permissões verificadas pela API em cada operação.</p>{allowed(me,'roles.create')&&<button className="primary" onClick={()=>choose(null)}>Novo papel</button>}</div>{selected!==undefined&&<form className="subpanel form-stack" onSubmit={save}><Field label="Nome"><input value={name} onChange={e=>setName(e.target.value)} required/></Field>{!selected&&<><Field label="Escopo"><select value={scope} onChange={e=>{setScope(e.target.value as 'matrix'|'client');setClient(null);}}><option value="client">Cliente</option>{me.super_admin&&<option value="matrix">Matriz</option>}</select></Field>{scope==='client'&&me.client_id===null&&<ClientPicker value={client} globalLabel={me.super_admin?'Modelo global de cliente':undefined} onChange={setClient}/>}</>}
    <fieldset><legend>Permissões</legend><div className="permission-grid">{data?.available_permissions.map(p=><label key={p}><input type="checkbox" checked={perms.includes(p)} onChange={e=>setPerms(e.target.checked?[...perms,p]:perms.filter(v=>v!==p))}/> {p}</label>)}</div></fieldset><div className="actions"><button className="primary" disabled={busy}>Salvar</button><button type="button" className="secondary" onClick={()=>setSelected(undefined)}>Cancelar</button></div></form>}
    {!data&&!error&&<p role="status">Carregando…</p>}{data?.data.map(r=><div className="list-row" key={r.id}><div><strong>{r.name}</strong><small>{r.scope==='matrix'?'Matriz':r.client_id?clientName(clients.data?.data??[],r.client_id):'Modelo de cliente'} · {r.permissions.length} permissões</small></div>{allowed(me,'roles.update')&&(me.super_admin||r.client_id===me.client_id&&r.client_id!==null)&&<button className="secondary" onClick={()=>choose(r)}>Editar</button>}</div>)}</Panel>;
}
export function Assignments(){
  const operators=useLoad<{id:number;name:string;email:string;active:boolean;deleted_at:string|null}[]>('/scopes/operators');
  const [client,setClient]=useState<number|null>(null);const [ids,setIds]=useState<number[]>([]);const [loaded,setLoaded]=useState(false);const [err,setErr]=useState('');const [success,setSuccess]=useState('');const [busy,setBusy]=useState(false);
  useEffect(()=>{if(!client)return;let active=true;setLoaded(false);setIds([]);setBusy(true);request<{user_ids:number[]}>('/scopes/clients/'+client+'/assignments').then(x=>{if(active){setIds(x.user_ids);setLoaded(true);}}).catch(e=>{if(active)setErr(message(e));}).finally(()=>{if(active)setBusy(false);});return()=>{active=false;};},[client]);
  return <Panel title="Carteira de atendimento"><Feedback error={operators.error||err} success={success}/><p className="muted">Sem operadores selecionados, o cliente fica livre para operadores autorizados.</p><ClientPicker value={client} disabled={busy} onChange={id=>{setLoaded(false);setClient(id);setSuccess('');setErr('');}}/>{client&&<div className="form-stack mt-4">{operators.data?.map(u=><label key={u.id}><input type="checkbox" checked={ids.includes(u.id)} disabled={busy||(!u.active||!!u.deleted_at)&&!ids.includes(u.id)} onChange={e=>setIds(e.target.checked?[...ids,u.id]:ids.filter(id=>id!==u.id))}/> {u.name} ({u.email}){!u.active||u.deleted_at?" — inativo/excluído":""}</label>)}<button className="primary" disabled={busy||!loaded||!operators.data} onClick={async()=>{if(!window.confirm('Salvar a carteira de atendimento?'))return;setBusy(true);try{await request('/scopes/clients/'+client+'/assignments','PUT',{user_ids:ids});setSuccess('Carteira salva.');}catch(e){setErr(message(e));}finally{setBusy(false);}}}>Salvar atribuições</button></div>}</Panel>;
}
export function Settings({me}:{me:Me}){
  const [rev,setRev]=useState(0);return <div className="space-y-4">{allowed(me,'settings.global.manage')&&<NumericSettings revision={rev} changed={()=>setRev(v=>v+1)}/ >}{allowed(me,'integrations.configure')&&<Secrets revision={rev} changed={()=>setRev(v=>v+1)}/>}</div>;
}
const settingLabels:Record<string,string>={billing_notice_days:'Antecedência da cobrança (dias)',billing_grace_days:'Tolerância (dias)',pairing_minutes:'Validade do pareamento (min)',heartbeat_seconds:'Heartbeat (s)',offline_seconds:'Offline (s)',bi_days:'Período BI (dias)',inactive_login_days:'Alerta sem login (dias)',image_max_mb:'Imagem (MB)',video_max_mb:'Vídeo (MB)',video_max_seconds:'Duração vídeo (s)',audio_max_mb:'Áudio (MB)',audit_months:'Retenção auditoria (meses)',tv_session_days:'Retenção sessão TV (dias)',playback_days:'Retenção reprodução (dias)',aggregate_months:'Retenção agregados (meses)'};
function NumericSettings({revision,changed}:{revision:number;changed:()=>void}){
  const {data,error}=useLoad<{key:string;value:number}[]>('/settings',revision);const [err,setErr]=useState('');const [success,setSuccess]=useState('');
  return <Panel title="Parâmetros"><Feedback error={error||err} success={success}/>{data?.map(s=><form key={s.key+':'+s.value} className="setting-row" onSubmit={async e=>{e.preventDefault();const value=Number(new FormData(e.currentTarget).get('value'));try{await request('/settings/'+s.key,'PUT',{value});setSuccess('Parâmetro salvo.');setErr('');changed();}catch(e){setErr(message(e));}}}><Field label={settingLabels[s.key]??s.key}><input type="number" name="value" required defaultValue={s.value}/></Field><button className="secondary">Salvar</button></form>)}</Panel>;
}
function Secrets({revision,changed}:{revision:number;changed:()=>void}){
  const {data,error}=useLoad<{key:string;configured:boolean}[]>('/settings/secrets',revision);const [err,setErr]=useState('');const [success,setSuccess]=useState('');
  return <Panel title="Credenciais Mercado Pago"><p className="muted">Armazenamento protegido. Integração e teste de conexão serão implementados na ME-02.</p><Feedback error={error||err} success={success}/>{data?.map(s=><form key={s.key} className="setting-row" onSubmit={async e=>{e.preventDefault();const form=e.currentTarget;const value=String(new FormData(form).get('value'));try{await request('/settings/'+s.key,'PUT',{value});form.reset();setSuccess('Credencial configurada.');setErr('');changed();}catch(e){setErr(message(e));}}}><Field label={(s.key.includes('sandbox')?'Sandbox':'Produção')+(s.configured?' — configurada':' — não configurada')}><input type="password" name="value" required autoComplete="off"/></Field><button className="secondary">Salvar</button></form>)}</Panel>;
}
export function Audit(){
  const [page,setPage]=useState(1);const {data,error}=useLoad<Page<{id:number;event:string;actor_id:number|null;client_id:number|null;created_at:string;result:string}>>('/audit?page='+page);
  return <Panel title="Auditoria"><Feedback error={error}/>{!data&&!error&&<p role="status">Carregando…</p>}{data&&<><div className="table-wrap"><table><thead><tr><th>Evento</th><th>Autor</th><th>Cliente</th><th>Data (UTC)</th><th>Resultado</th></tr></thead><tbody>{data.data.map(a=><tr key={a.id}><td>{a.event}</td><td>{a.actor_id??'—'}</td><td>{a.client_id??'Matriz'}</td><td>{a.created_at}</td><td>{a.result}</td></tr>)}</tbody></table></div>{!data.data.length&&<p>Nenhum registro.</p>}<Pager page={page} last={data.last_page} setPage={setPage}/></>}</Panel>;
}
