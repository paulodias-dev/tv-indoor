import { useEffect, useState, type FormEvent } from 'react';
import { allowed, request, type Me } from './http';
import { Feedback, Field, Panel, message } from './ui';

type Page<T> = { data: T[]; current_page: number; last_page: number; total: number };
type Client = { id: number; name: string; active: boolean };
type Point = { id: number; name: string; unit: { name: string }; active: boolean };
type Device = {
  id: number; name: string; client_id: number; client_name: string | null; unit_name: string | null; point_name: string | null;
  orientation: 'horizontal' | 'vertical'; inventory_status: string; connection_status: string; authorization_status: string;
  playback_status: string; content_mode: string; last_seen_at: string | null; current_content: { id: number; title: string } | null;
  last_error: { code: string; message: string | null } | null; contracted_tvs: number | null;
};
type Summary = { registered: number; online: number; delayed: number; offline: number; never_connected: number; blocked: number; fallback: number };
type MonitorResponse = Page<Device> & { summary: Summary };
type Pairing = { pairing_id: string; code: string; status: string; orientation: string; device_name: string | null; app_version: string | null; browser: string | null; expires_at: string; created_at: string; };

function useLoad<T>(path: string, revision = 0) {
  const [data, setData] = useState<T | null>(null); const [error, setError] = useState('');
  useEffect(() => { let live = true; setData(null); setError(''); request<T>(path).then(value => { if (live) setData(value); }).catch(e => { if (live) setError(message(e)); }); return () => { live = false; }; }, [path, revision]);
  return { data, error, reload: () => { setData(null); setError(''); void request<T>(path).then(setData).catch(e => setError(message(e))); } };
}

const date = (value: string | null) => value ? new Date(value).toLocaleString('pt-BR') : 'Nunca';
const statusLabel: Record<string, string> = { online: 'Online', delayed: 'Comunicação atrasada', offline: 'Offline', never_connected: 'Nunca conectada', blocked: 'Bloqueada', authorized: 'Autorizada', unconfigured: 'Sem credencial', institutional: 'Institucional', content: 'Conteúdo próprio', neutral: 'Sem conteúdo' };
const statusClass = (value: string) => ['online', 'authorized', 'content'].includes(value) ? 'status-ok' : ['offline', 'blocked', 'unconfigured'].includes(value) ? 'status-off' : 'notice';

export function TvMonitoring({ me }: { me: Me }) {
  const [tab, setTab] = useState<'monitor' | 'pairings'>('monitor');
  if (!allowed(me, 'tv.monitor') && !allowed(me, 'tv.pair')) return null;
  return <div className="space-y-4">
    <div className="toolbar"><div><h2>TVs e monitoramento</h2><p className="muted">Veja quais telas estão conectadas, aprove pareamentos e envie comandos autorizados.</p></div><div className="actions" role="tablist" aria-label="Operação de TVs">
      {allowed(me, 'tv.monitor') && <button className={tab === 'monitor' ? 'primary' : 'secondary'} onClick={() => setTab('monitor')}>Monitoramento</button>}
      {allowed(me, 'tv.pair') && <button className={tab === 'pairings' ? 'primary' : 'secondary'} onClick={() => setTab('pairings')}>Novos pareamentos</button>}
    </div></div>
    {tab === 'monitor' && <Monitor me={me}/>} {tab === 'pairings' && <Pairings me={me}/>} 
  </div>;
}

function Monitor({ me }: { me: Me }) {
  const [revision, setRevision] = useState(0); const [q, setQ] = useState(''); const [search, setSearch] = useState('');
  const { data, error, reload } = useLoad<MonitorResponse>('/tv-devices/monitoring?page=1&q='+encodeURIComponent(search), revision);
  async function command(id: number, type: 'play' | 'pause' | 'sync') { try { await request(`/tv-devices/${id}/commands`, 'POST', { command_type: type }); reload(); } catch (e) { window.alert(message(e)); } }
  async function revoke(id: number) { if (!window.confirm('Revogar a credencial desta TV? Ela precisará ser pareada novamente.')) return; try { await request(`/tv-devices/${id}/revoke`, 'POST', { confirm: true }); setRevision(v => v + 1); } catch (e) { window.alert(message(e)); } }
  const summary = data?.summary;
  return <>
    <div className="grid grid-cols-2 md:grid-cols-4 gap-3">{[['registered','Cadastradas'],['online','Online'],['offline','Offline'],['never_connected','Nunca conectadas']].map(([key,label])=><div className="panel" key={key}><small>{label}</small><strong className="text-2xl">{summary?.[key as keyof Summary] ?? '—'}</strong></div>)}</div>
    <Panel title="Status das TVs"><Feedback error={error}/><div className="toolbar"><form className="actions" onSubmit={e => { e.preventDefault(); setSearch(q); }}><input aria-label="Buscar TVs" placeholder="Nome da TV" value={q} onChange={e => setQ(e.target.value)}/><button className="secondary">Buscar</button></form><button className="secondary" onClick={() => { setRevision(v => v + 1); reload(); }}>Atualizar</button></div>
      {!data&&!error&&<p role="status">Carregando…</p>}{data?.data.length === 0&&<p className="muted">Nenhuma TV encontrada.</p>}{data&&<div className="table-wrap"><table><thead><tr><th>TV</th><th>Conectividade</th><th>Autorização</th><th>Conteúdo</th><th>Último contato</th><th>Ações</th></tr></thead><tbody>{data.data.map(device=><tr key={device.id}><td><strong>{device.name}</strong><small>{device.client_name} · {device.unit_name??'—'} · {device.point_name??'—'} · {device.orientation === 'vertical' ? 'Vertical' : 'Horizontal'}</small></td><td><span className={statusClass(device.connection_status)}>{statusLabel[device.connection_status]??device.connection_status}</span></td><td><span className={statusClass(device.authorization_status)}>{statusLabel[device.authorization_status]??device.authorization_status}</span></td><td>{device.current_content?.title??statusLabel[device.content_mode]??device.content_mode}<small>{device.playback_status}</small></td><td>{date(device.last_seen_at)}</td><td><div className="actions">{allowed(me,'tv.play')&&<button className="secondary" onClick={()=>void command(device.id,'play')}>Play</button>}{allowed(me,'tv.pause')&&<button className="secondary" onClick={()=>void command(device.id,'pause')}>Pausar</button>}{allowed(me,'tv.sync')&&<button className="secondary" onClick={()=>void command(device.id,'sync')}>Sincronizar</button>}{allowed(me,'tv.revoke')&&<button className="danger" onClick={()=>void revoke(device.id)}>Revogar</button>}</div></td></tr>)}</tbody></table></div>}</Panel>
  </>;
}

function Pairings({ me }: { me: Me }) {
  const [revision, setRevision] = useState(0); const { data, error } = useLoad<Page<Pairing>>('/tv-pairings?page=1', revision);
  return <Panel title="Dispositivos aguardando aprovação"><Feedback error={error}/><p className="muted">Confira verbalmente o código exibido na TV antes de vinculá-la ao cliente e ao ponto.</p>{!data&&!error&&<p role="status">Carregando…</p>}{data?.data.length === 0&&<p className="muted">Nenhum novo dispositivo aguardando aprovação.</p>}{data?.data.map(pairing=><PairingRow key={pairing.pairing_id} me={me} pairing={pairing} onDone={()=>setRevision(v=>v+1)}/>)}</Panel>;
}

function PairingRow({ me, pairing, onDone }: { me: Me; pairing: Pairing; onDone: () => void }) {
  const clients = useLoad<Page<Client>>('/clients?page=1'); const [clientId, setClientId] = useState(''); const points = useLoad<Page<Point>>(`/clients/${clientId||0}/points?page=1`); const [pointId, setPointId] = useState(''); const [name, setName] = useState(pairing.device_name??''); const [existingId, setExistingId] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  async function approve(e: FormEvent) { e.preventDefault(); setBusy(true); setError(''); try { await request(`/tv-pairings/${pairing.pairing_id}/approve`, 'POST', { code: pairing.code, client_id: Number(clientId), point_id: Number(pointId), name: name || null, tv_device_id: existingId ? Number(existingId) : null }); onDone(); } catch (e) { setError(message(e)); } finally { setBusy(false); } }
  async function decline() { if (!window.confirm('Recusar este pareamento?')) return; try { await request(`/tv-pairings/${pairing.pairing_id}/decline`, 'POST'); onDone(); } catch (e) { setError(message(e)); } }
  return <div className="subpanel form-stack"><div className="toolbar"><div><strong>Código: <span className="text-xl tracking-widest">{pairing.code}</span></strong><small>{pairing.device_name??'Dispositivo sem nome'} · {pairing.orientation === 'vertical' ? 'Vertical' : 'Horizontal'} · expira {date(pairing.expires_at)}</small></div><button className="danger" onClick={()=>void decline()}>Recusar</button></div><Feedback error={error}/><form className="grid md:grid-cols-4 gap-3 items-end" onSubmit={approve}><Field label="Cliente"><select required value={clientId} onChange={e=>{setClientId(e.target.value);setPointId('');}}><option value="">Selecione</option>{clients.data?.data.map(client=><option key={client.id} value={client.id}>{client.name}</option>)}</select></Field><Field label="Ponto"><select required disabled={!clientId} value={pointId} onChange={e=>setPointId(e.target.value)}><option value="">Selecione</option>{points.data?.data.map(point=><option key={point.id} value={point.id}>{point.unit.name} · {point.name}</option>)}</select></Field><Field label="Nome da TV"><input value={name} onChange={e=>setName(e.target.value)} placeholder="TV do ponto"/></Field><Field label="ID de TV existente (opcional)"><input inputMode="numeric" value={existingId} onChange={e=>setExistingId(e.target.value.replace(/\D/g,''))} placeholder="Criar nova se vazio"/></Field><div className="md:col-span-4 actions"><button className="primary" disabled={busy||!allowed(me,'tv.pair')}>Aprovar e vincular</button></div></form></div>;
}
