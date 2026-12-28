import { useEffect, useRef, useState, type FormEvent } from 'react';
import { request, type Me } from './http';
import { Field, Feedback, Panel, message } from './ui';

export function Profile({me,onChange,onLogout}:{me:Me;onChange:(me:Me)=>void;onLogout:()=>void}){
  const [name,setName]=useState(me.name);
  const [current,setCurrent]=useState('');const [password,setPassword]=useState(''); const [confirmation,setConfirmation]=useState('');
  const [error,setError]=useState('');const [success,setSuccess]=useState('');const [busy,setBusy]=useState(false);
  const [file,setFile]=useState<File|null>(null);const [zoom,setZoom]=useState(1);const [x,setX]=useState(0);const [y,setY]=useState(0);
  const canvas=useRef<HTMLCanvasElement>(null);const [cropReady,setCropReady]=useState(false);
  const [confirmPassword,setConfirmPassword]=useState('');const [qr,setQr]=useState('');const [code,setCode]=useState('');const [codes,setCodes]=useState<string[]>([]);
  useEffect(()=>{
    setCropReady(false);if(!file||!canvas.current)return;
    const url=URL.createObjectURL(file);const img=new Image();let active=true;
    img.onload=()=>{if(!active||!canvas.current)return;const c=canvas.current.getContext('2d');if(!c)return;
      const dimension=Math.min(img.width,img.height)/zoom;
      const sx=(img.width-dimension)*(x+1)/2, sy=(img.height-dimension)*(y+1)/2;
      c.clearRect(0,0,256,256);c.drawImage(img,sx,sy,dimension,dimension,0,0,256,256);setCropReady(true);
    };img.onerror=()=>{if(active)setError('Não foi possível abrir a imagem.');};img.src=url;
    return()=>{active=false;URL.revokeObjectURL(url);};
  },[file,zoom,x,y]);
  async function run(fn:()=>Promise<void>){setBusy(true);setError('');setSuccess('');try{await fn();}catch(e){setError(message(e));}finally{setBusy(false);}}
  function update(e:FormEvent){e.preventDefault();void run(async()=>{onChange(await request<Me>('/me','PUT',{name}));setSuccess('Perfil atualizado.');});}
  async function avatar(){if(!canvas.current||!cropReady)throw new Error('Selecione uma imagem válida.');const blob=await new Promise<Blob|null>(resolve=>canvas.current!.toBlob(resolve,'image/jpeg',0.9));if(!blob)throw new Error('Não foi possível recortar a imagem.');
    const form=new FormData();form.append('avatar',blob,'avatar.jpg');onChange(await request<Me>('/me/avatar','POST',form));setFile(null);setSuccess('Foto atualizada.');}
  async function confirm(){await request('/auth/user/confirm-password','POST',{password:confirmPassword});setConfirmPassword('');}
  return <div className="space-y-5"><Feedback error={error} success={success}/>
    <Panel title="Dados pessoais"><form onSubmit={update} className="form-stack"><Field label="Nome"><input value={name} onChange={e=>setName(e.target.value)} required maxLength={150}/></Field><Field label="E-mail de acesso"><input value={me.email} readOnly/></Field><button className="primary" disabled={busy}>Salvar perfil</button></form></Panel>
    <Panel title="Foto do perfil"><div className="flex flex-wrap items-center gap-4">{me.avatar_url&&<img className="size-20 rounded-full object-cover" src={me.avatar_url} alt="Foto atual"/>}<input type="file" accept="image/jpeg,image/png,image/webp" onChange={e=>{setFile(e.target.files?.[0]||null);setZoom(1);setX(0);setY(0);}}/></div>{file&&<div className="form-stack mt-4"><canvas ref={canvas} width={256} height={256} className="size-48 rounded-xl border" aria-label="Prévia do recorte quadrado"/><Field label="Zoom"><input type="range" min={1} max={3} step={0.05} value={zoom} onChange={e=>setZoom(+e.target.value)}/></Field><Field label="Posição horizontal"><input type="range" min={-1} max={1} step={0.05} value={x} onChange={e=>setX(+e.target.value)}/></Field><Field label="Posição vertical"><input type="range" min={-1} max={1} step={0.05} value={y} onChange={e=>setY(+e.target.value)}/></Field><div className="actions"><button className="primary" disabled={busy||!cropReady} onClick={()=>void run(avatar)}>Salvar recorte</button><button className="secondary" onClick={()=>setFile(null)}>Cancelar</button></div></div>}</Panel>
    <Panel title="Alterar senha"><form className="form-stack" onSubmit={e=>{e.preventDefault();void run(async()=>{await request('/me/password','PUT',{current_password:current,password,password_confirmation:confirmation});onLogout();});}}><Field label="Senha atual"><input type="password" autoComplete="current-password" value={current} onChange={e=>setCurrent(e.target.value)} required/></Field><Field label="Nova senha"><input type="password" autoComplete="new-password" value={password} minLength={12} required onChange={e=>setPassword(e.target.value)}/></Field><Field label="Confirme a nova senha"><input type="password" autoComplete="new-password" value={confirmation} required onChange={e=>setConfirmation(e.target.value)}/></Field><button className="primary" disabled={busy}>Alterar senha</button></form></Panel>
    <Panel title="Autenticação em duas etapas"><p className="muted">{me.two_factor_enabled?'Ativada':'Desativada — recomendamos a ativação.'}</p><div className="form-stack mt-4"><Field label="Confirme sua senha"><input type="password" autoComplete="current-password" value={confirmPassword} onChange={e=>setConfirmPassword(e.target.value)}/></Field>
      {!me.two_factor_enabled&&!qr&&<button className="primary" disabled={busy||!confirmPassword} onClick={()=>void run(async()=>{await confirm();await request('/auth/user/two-factor-authentication','POST');const result=await request<{svg:string}>('/auth/user/two-factor-qr-code');setQr(result.svg);})}>Configurar autenticador</button>}
      {qr&&<><img alt="QR code para vincular seu aplicativo autenticador" width={200} height={200} src={'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(qr)}/><Field label="Código de confirmação"><input inputMode="numeric" autoComplete="one-time-code" value={code} onChange={e=>setCode(e.target.value)}/></Field><button className="primary" disabled={busy||!code} onClick={()=>void run(async()=>{await request('/auth/user/confirmed-two-factor-authentication','POST',{code});setQr('');setCode('');setCodes(await request<string[]>('/auth/user/two-factor-recovery-codes'));onChange(await request<Me>('/me'));})}>Ativar 2FA</button></>}
      {me.two_factor_enabled&&<div className="actions"><button className="secondary" disabled={busy||!confirmPassword} onClick={()=>void run(async()=>{await confirm();setCodes(await request<string[]>('/auth/user/two-factor-recovery-codes'));})}>Ver códigos de recuperação</button><button className="danger" disabled={busy||!confirmPassword} onClick={()=>void run(async()=>{await confirm();await request('/auth/user/two-factor-authentication','DELETE');setCodes([]);onChange(await request<Me>('/me'));})}>Desativar</button></div>}
      {codes.length>0&&<div className="notice"><p>Guarde estes códigos em local seguro. Cada código é de uso único.</p><ul>{codes.map(c=><li key={c}><code>{c}</code></li>)}</ul><button className="secondary" onClick={()=>setCodes([])}>Ocultar códigos</button></div>}
    </div></Panel>
  </div>;
}
