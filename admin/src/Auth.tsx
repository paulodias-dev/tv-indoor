import { useState, type FormEvent } from 'react';
import { request, type Me } from './http';
import { Field, Feedback, message } from './ui';
type Mode = 'login'|'forgot'|'reset'|'challenge';

export function Auth({onLogin}: {onLogin: (me:Me)=>void}) {
  const params = new URLSearchParams(window.location.search);
  const [mode,setMode] = useState<Mode>(window.location.pathname==='/reset-password'&&params.has('token')?'reset':'login');
  const [email,setEmail] = useState(params.get('email')||'');
  const [password,setPassword]=useState('');
  const [confirmation,setConfirmation]=useState('');
  const [code,setCode]=useState('');
  const [recovery,setRecovery]=useState(false);
  const [error,setError]=useState('');
  const [success,setSuccess]=useState('');
  const [busy,setBusy]=useState(false);
  function go(next:Mode){setMode(next);setError('');setSuccess('');setPassword('');setConfirmation('');setCode('');}
  async function submit(e:FormEvent){
    e.preventDefault();setBusy(true);setError('');setSuccess('');
    try {
      if(mode==='forgot'){
        const result=await request<{message:string}>('/auth/forgot-password','POST',{email});setSuccess(result.message);
      } else if(mode==='reset'){
        await request('/auth/reset-password','POST',{email,token:params.get('token'),password,password_confirmation:confirmation});
        window.history.replaceState(null,'','/');go('login');setSuccess('Senha redefinida. Entre com a nova senha.');
      } else if(mode==='challenge'){
        await request('/auth/two-factor-challenge','POST',recovery?{recovery_code:code}:{code});onLogin(await request<Me>('/me'));
      } else {
        const result=await request<{two_factor?:boolean}|null>('/auth/login','POST',{email,password});
        if(result?.two_factor){go('challenge');return;}
        onLogin(await request<Me>('/me'));
      }
    }catch(e){setError(message(e));}finally{setBusy(false);}
  }
  const title={login:'Entre na sua conta',forgot:'Recuperar senha',reset:'Definir nova senha',challenge:'Verificação em duas etapas'}[mode];
  return <main className="auth-layout">
    <aside className="auth-brand"><div className="brand-mark">TV</div><p className="eyebrow">TV Indoor</p><h1>Publicidade em movimento.</h1><p>Gerencie seus clientes, conteúdos e telas em um só lugar.</p></aside>
    <section className="auth-content"><div className="auth-card"><div className="brand-mobile">TV Indoor</div><h1>{title}</h1><p className="muted">{mode==='login'?'Acesse seu ambiente de gestão.':mode==='challenge'?'Use o autenticador ou um código de recuperação.':'Informe os dados para continuar.'}</p>
      <form onSubmit={submit} className="form-stack">
        {mode!=='challenge'&&<Field label="E-mail"><input type="email" value={email} onChange={e=>setEmail(e.target.value)} autoComplete="email" required/></Field>}
        {(mode==='login'||mode==='reset')&&<Field label="Senha"><input type="password" value={password} onChange={e=>setPassword(e.target.value)} autoComplete={mode==='login'?'current-password':'new-password'} minLength={mode==='reset'?12:undefined} required/></Field>}
        {mode==='reset'&&<Field label="Confirme a senha"><input type="password" value={confirmation} onChange={e=>setConfirmation(e.target.value)} autoComplete="new-password" required minLength={12}/></Field>}
        {mode==='challenge'&&<><Field label={recovery?'Código de recuperação':'Código do autenticador'}><input value={code} onChange={e=>setCode(e.target.value)} autoComplete="one-time-code" inputMode={recovery?'text':'numeric'} required/></Field><button type="button" className="link" onClick={()=>{setRecovery(!recovery);setCode('');}}>{recovery?'Usar autenticador':'Usar código de recuperação'}</button></>}
        <Feedback error={error} success={success}/>
        <button className="primary" disabled={busy}>{busy?'Aguarde…':mode==='login'?'Entrar':mode==='forgot'?'Enviar instruções':mode==='reset'?'Redefinir senha':'Confirmar'}</button>
        <button className="link" type="button" onClick={()=>go(mode==='login'?'forgot':'login')} disabled={busy}>{mode==='login'?'Esqueci minha senha':'Voltar ao login'}</button>
      </form></div></section>
  </main>;
}
