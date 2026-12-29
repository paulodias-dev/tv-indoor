import { StrictMode, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { allowed, request, type Me } from './http';
import { Auth } from './Auth';
import { Profile } from './Profile';
import { Assignments, Audit, Roles, Settings, Users } from './Management';
import { Commercial } from './Commercial';
import { MediaContent } from './MediaContent';
import { TvMonitoring } from './TvMonitoring';
import { AlertsPanel, Dashboard } from './Dashboard';
import { Feedback, Panel, message } from './ui';
import './styles.css';

function App() {
  const [me,setMe]=useState<Me|null>(null);const [loading,setLoading]=useState(true);const [page,setPage]=useState('home');const [error,setError]=useState('');
  function logout(){setMe(null);setPage('home');}
  useEffect(()=>{let live=true;const ended=()=>{logout();};window.addEventListener('indoor:session-ended',ended);
    request<Me>('/me').then(user=>{if(live)setMe(user);}).catch(()=>{}).finally(()=>{if(live)setLoading(false);});
    return()=>{live=false;window.removeEventListener('indoor:session-ended',ended);};
  },[]);
  if(loading)return <main className="loading" role="status">Carregando…</main>;
  if(!me)return <Auth onLogin={user=>{setMe(user);setPage('home');setError('');}}/>;
  const menus=[{key:'home',label:'Painel',show:true},{key:'alerts',label:'Alertas',show:allowed(me,'alert.view')},{key:'clients',label:'Clientes',show:allowed(me,'clients.view')},{key:'finance',label:'Planos e faturamento',show:allowed(me,'plans.view')||allowed(me,'subscriptions.view')||allowed(me,'invoices.view')},{key:'content',label:'Mídias e publicidade',show:allowed(me,'media.view')||allowed(me,'ads.view')},{key:'tvs',label:'TVs e monitoramento',show:allowed(me,'tv.monitor')||allowed(me,'tv.pair')},{key:'users',label:'Usuários',show:allowed(me,'users.view')},{key:'roles',label:'Papéis e permissões',show:allowed(me,'roles.view')},{key:'assignments',label:'Carteiras',show:me.super_admin},{key:'settings',label:'Configurações',show:allowed(me,'settings.global.manage')||allowed(me,'integrations.configure')},{key:'audit',label:'Auditoria',show:allowed(me,'audit.view')},{key:'profile',label:'Meu perfil',show:true}].filter(x=>x.show);
  const active=menus.some(x=>x.key===page)?page:'home';
  return <div className="app-shell"><aside className="sidebar"><div className="logo"><span className="brand-mark">TV</span><strong>TV Indoor</strong></div><div className="scope">{me.client_name??'Matriz'}<small>{me.role}</small></div><nav aria-label="Menu principal">{menus.map(item=><button key={item.key} aria-current={active===item.key?'page':undefined} onClick={()=>setPage(item.key)}>{item.label}</button>)}</nav><button className="logout" onClick={async()=>{try{await request('/auth/logout','POST');logout();}catch(e){setError(message(e));}}}>Sair</button></aside><main className="workspace"><header className="topbar"><h1>{menus.find(x=>x.key===active)?.label}</h1><span>{me.name}</span></header><Feedback error={error}/><div className="content">{active==='home'?(allowed(me,'dashboard.view')||me.super_admin?<Dashboard me={me}/>:<Panel title={'Olá, '+me.name}><p className="muted">Você está no ambiente {me.client_name??'da matriz'}. Seu perfil não possui acesso ao BI. Use o menu para gerenciar os recursos disponíveis à sua conta.</p></Panel>):active==='alerts'?<AlertsPanel me={me}/>:active==='profile'?<Profile me={me} onChange={setMe} onLogout={logout}/>:active==='users'?<Users me={me}/>:active==='roles'?<Roles me={me}/>:active==='assignments'?<Assignments/>:active==='settings'?<Settings me={me}/>:active==='audit'?<Audit/>:active==='clients'?<Commercial me={me} initialTab="clients"/>:active==='finance'?<Commercial me={me} initialTab="plans"/>:active==='content'?<MediaContent me={me}/>:active==='tvs'?<TvMonitoring me={me}/>:<Panel title={'Olá, '+me.name}><p className="muted">Você está no ambiente {me.client_name??'da matriz'}. Use o menu para gerenciar os recursos disponíveis à sua conta.</p>{!me.two_factor_enabled&&<div className="notice mt-4"><p>Proteja seu acesso com autenticação em duas etapas.</p><button className="secondary" onClick={()=>setPage('profile')}>Configurar segurança</button></div>}</Panel>}</div></main></div>;
}
createRoot(document.getElementById('root')!).render(<StrictMode><App /></StrictMode>);
