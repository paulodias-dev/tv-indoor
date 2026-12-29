import { useEffect, useMemo, useState } from 'react';
import { allowed, request, type Me } from './http';
import { Feedback, Panel, message } from './ui';
import { formatCents, maxChartValue } from './dashboard-utils';

export { formatCents, maxChartValue } from './dashboard-utils';

type Widget = {
  visible: boolean;
  drilldown?: string | null;
  [key: string]: unknown;
};
type Summary = {
  period: { from: string; to: string; days: number };
  updated_at: string;
  widgets: Record<string, Widget>;
  charts: Record<string, Array<Record<string, string | number>>>;
  top_clients: Array<{ client_id: number; client_name: string; registered_tvs: number; online_tvs: number; completed_playbacks: number }>;
};
type DrilldownResponse = { data?: Array<Record<string, unknown>>; summary?: Record<string, number>; [key: string]: unknown };
type Alert = {
  id: number; client_name: string | null; type: string; severity: 'info' | 'warning' | 'critical';
  status: string; title: string; message: string; read_at: string | null; last_detected_at: string;
};

const dateOnly = (date: Date) => date.toISOString().slice(0, 10);
const initialFrom = () => {
  const date = new Date();
  date.setDate(date.getDate() - 29);
  return dateOnly(date);
};
const initialTo = () => dateOnly(new Date());
const number = (value: unknown) => typeof value === 'number' ? value.toLocaleString('pt-BR') : '—';
const date = (value: unknown) => typeof value === 'string' && value ? new Date(value).toLocaleString('pt-BR') : '—';
const queryString = (filters: { from: string; to: string }) => '?from=' + encodeURIComponent(filters.from) + '&to=' + encodeURIComponent(filters.to);

function useLoad<T>(path: string, revision = 0) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState('');
  useEffect(() => {
    let live = true;
    setData(null);
    setError('');
    if (!path) return () => { live = false; };
    request<T>(path).then(value => { if (live) setData(value); }).catch(errorValue => { if (live) setError(message(errorValue)); });
    return () => { live = false; };
  }, [path, revision]);
  return { data, error };
}

function Metric({ title, value, caption, onClick, tone = '' }: { title: string; value: unknown; caption?: string; onClick?: () => void; tone?: string }) {
  const content = <><small>{title}</small><strong className="text-2xl">{typeof value === 'string' ? value : number(value)}</strong>{caption && <span className="muted">{caption}</span>}</>;
  return onClick
    ? <button className={'panel metric-card text-left '+tone} onClick={onClick}>{content}</button>
    : <div className={'panel metric-card '+tone}>{content}</div>;
}

function MiniChart({ title, rows, valueKey = 'value', color = 'bg-indigo-500' }: { title: string; rows: Array<Record<string, string | number>>; valueKey?: string; color?: string }) {
  const values = rows.map(row => Number(row[valueKey] ?? 0));
  const peak = maxChartValue(values);
  return <div className="subpanel"><div className="toolbar"><strong>{title}</strong><small className="muted">{rows.length ? rows.length+' ponto(s)' : 'Sem dados'}</small></div>{rows.length ? <div className="flex items-end gap-1 h-28" aria-label={title}>{rows.map((row, index) => <div className="flex-1 min-w-0 flex flex-col items-center gap-1" key={String(row.day)+'-'+index}><div className={'w-full rounded-t '+color} style={{ height: Math.max(4, (Number(row[valueKey] ?? 0) / peak) * 100)+'%' }} title={String(row.day)+': '+number(row[valueKey])}/><small className="muted truncate max-w-full">{String(row.day).slice(5)}</small></div>)}</div> : <p className="muted">Os dados aparecerão após a primeira janela de operação.</p>}</div>;
}

export function Dashboard({ me }: { me: Me }) {
  const [from, setFrom] = useState(initialFrom);
  const [to, setTo] = useState(initialTo);
  const [applied, setApplied] = useState({ from: initialFrom(), to: initialTo() });
  const [selected, setSelected] = useState<string | null>(null);
  const query = queryString(applied);
  const { data, error } = useLoad<Summary>('/dashboard'+query);

  const clients = data?.widgets.clients;
  const logins = data?.widgets.logins;
  const tvs = data?.widgets.tvs;
  const billing = data?.widgets.billing;
  const storage = data?.widgets.storage;
  const playback = data?.widgets.playback;
  const alerts = data?.widgets.alerts;
  const drill = selected ? '/dashboard/drilldowns/'+selected+query : '';
  const drilldown = useLoad<DrilldownResponse>(drill, 0);
  const paymentRows = useMemo(() => data?.charts.payments ?? [], [data]);
  function open(type: string | null) { setSelected(type); }

  return <div className="space-y-4">
    <div className="toolbar"><div><h2>Visão operacional</h2><p className="muted">Decida rapidamente quais clientes, TVs e cobranças exigem atenção.</p></div><form className="actions" onSubmit={event => { event.preventDefault(); setApplied({ from, to }); setSelected(null); }}><label className="field compact"><span>De</span><input type="date" value={from} onChange={event => setFrom(event.target.value)}/></label><label className="field compact"><span>Até</span><input type="date" value={to} onChange={event => setTo(event.target.value)}/></label><button className="primary">Atualizar</button></form></div>
    <Feedback error={error}/>
    {!data && !error && <p role="status">Carregando indicadores…</p>}
    {data && <><p className="muted">Período: {new Date(data.period.from).toLocaleDateString('pt-BR')} a {new Date(data.period.to).toLocaleDateString('pt-BR')} · atualizado {new Date(data.updated_at).toLocaleTimeString('pt-BR')}</p>
      <div className="grid grid-cols-2 xl:grid-cols-4 gap-3">
        <Metric title="Clientes ativos" value={clients?.active} caption="Em operação" onClick={() => open('clients')} tone="border-l-4 border-l-emerald-500"/>
        <Metric title="Clientes inativos" value={clients?.inactive} caption="Exigem contato" onClick={() => open('clients')} tone="border-l-4 border-l-amber-500"/>
        <Metric title="Novos clientes" value={clients?.new} caption="No período" onClick={() => open('clients')} tone="border-l-4 border-l-indigo-500"/>
        <Metric title="Faturas vencidas" value={billing?.visible ? billing.overdue_count : 'Restrito'} caption={billing?.visible ? formatCents(Number(billing.overdue_amount_cents ?? 0)) : 'Sem permissão'} onClick={billing?.visible ? () => open('invoices') : undefined} tone="border-l-4 border-l-rose-500"/>
      </div>
      <div className="grid grid-cols-2 xl:grid-cols-4 gap-3">
        <Metric title="Sem login recente" value={logins?.inactive} caption="Acima do parâmetro" onClick={() => open('login_inactive')}/>
        <Metric title="Nunca acessaram" value={logins?.never} caption="Clientes sem login" onClick={() => open('login_inactive')}/>
        <Metric title="Alertas abertos" value={alerts?.visible ? alerts.open : 'Restrito'} caption={alerts?.visible ? String(alerts.critical ?? 0)+' críticos' : 'Sem permissão'} onClick={alerts?.visible ? () => open('alerts') : undefined}/>
        <Metric title="TVs offline" value={tvs?.visible ? tvs.offline : 'Restrito'} caption={tvs?.visible ? String(tvs.online ?? 0)+' online · '+String(tvs.delayed ?? 0)+' atrasadas' : 'Sem permissão'} onClick={tvs?.visible ? () => open('tvs') : undefined}/>
      </div>
      <div className="grid grid-cols-2 xl:grid-cols-5 gap-3">
        <Metric title="TVs cadastradas" value={tvs?.visible ? tvs.registered : '—'} onClick={tvs?.visible ? () => open('tvs') : undefined}/>
        <Metric title="Nunca conectadas" value={tvs?.visible ? tvs.never_connected : '—'} onClick={tvs?.visible ? () => open('tvs') : undefined}/>
        <Metric title="TVs bloqueadas" value={tvs?.visible ? tvs.blocked : '—'} onClick={tvs?.visible ? () => open('tvs') : undefined}/>
        <Metric title="TVs sem conteúdo" value={tvs?.visible ? tvs.no_content : '—'} onClick={tvs?.visible ? () => open('tvs') : undefined}/>
        <Metric title="Reproduções concluídas" value={playback?.visible ? playback.completed : 'Restrito'} onClick={playback?.visible ? () => open('playback') : undefined}/>
      </div>
      <div className="grid lg:grid-cols-2 gap-4">
        <MiniChart title="Novos clientes por dia" rows={data.charts.new_clients ?? []} color="bg-indigo-500"/>
        <MiniChart title="Sessões de TV por dia" rows={data.charts.tv_sessions ?? []} color="bg-emerald-500"/>
        {playback?.visible && <MiniChart title="Reproduções por dia" rows={(data.charts.playback ?? []).filter(row => row.event_type === 'completed')} color="bg-violet-500"/>}
        {billing?.visible && <MiniChart title="Recebimentos por dia" rows={paymentRows} valueKey="value_cents" color="bg-amber-500"/>}
      </div>
      <Panel title="Clientes que merecem atenção"><div className="table-wrap"><table><thead><tr><th>Cliente</th><th>TVs online</th><th>TVs cadastradas</th><th>Reproduções concluídas</th></tr></thead><tbody>{data.top_clients.map(client => <tr key={client.client_id}><td>{client.client_name}</td><td>{client.online_tvs}</td><td>{client.registered_tvs}</td><td>{client.completed_playbacks}</td></tr>)}</tbody></table></div>{!data.top_clients.length && <p className="muted">Nenhum cliente no escopo disponível.</p>}</Panel>
      {selected && <Drilldown title={'Detalhamento: '+selected.replaceAll('_', ' ')} response={drilldown.data} error={drilldown.error} onClose={() => setSelected(null)}/>}
      {storage?.visible && <Panel title="Armazenamento"><div className="grid grid-cols-2 md:grid-cols-4 gap-3"><Metric title="Objetos ativos" value={storage.objects} onClick={() => open('storage')}/><Metric title="Espaço utilizado" value={((Number(storage.bytes ?? 0)) / 1024 / 1024).toFixed(1)+' MB'} onClick={() => open('storage')}/><Metric title="Falhas" value={storage.failed} onClick={() => open('storage')}/><Metric title="Processando" value={storage.processing} onClick={() => open('storage')}/></div></Panel>}
    </>}
  </div>;
}

function Drilldown({ title, response, error, onClose }: { title: string; response: DrilldownResponse | null; error: string; onClose: () => void }) {
  const columns = response?.data?.[0] ? Object.keys(response.data[0]).slice(0, 6) : [];
  return <Panel title={title}><div className="toolbar"><span className="muted">Consulta sob demanda para evitar sobrecarregar o painel.</span><button className="secondary" onClick={onClose}>Fechar</button></div><Feedback error={error}/>{!response && !error && <p role="status">Carregando detalhes…</p>}{response && columns.length > 0 && <div className="table-wrap"><table><thead><tr>{columns.map(key => <th key={key}>{key.replaceAll('_', ' ')}</th>)}</tr></thead><tbody>{response.data?.map((row, index) => <tr key={index}>{columns.map(key => <td key={key}>{typeof row[key] === 'object' ? JSON.stringify(row[key]) : String(row[key] ?? '—')}</td>)}</tr>)}</tbody></table></div>}{response && columns.length === 0 && <p className="muted">Nenhum registro encontrado.</p>}</Panel>;
}

export function AlertsPanel({ me }: { me: Me }) {
  const [revision, setRevision] = useState(0);
  const { data, error } = useLoad<{ data: Alert[]; summary: Record<string, number> }>('/alerts?status=open', revision);
  async function update(id: number, action: 'read' | 'resolve') {
    try { await request('/alerts/'+id+'/'+action, 'PATCH'); setRevision(value => value + 1); } catch (errorValue) { window.alert(message(errorValue)); }
  }
  return <Panel title="Central de alertas"><Feedback error={error}/>{data && <p className="muted">{data.summary.unread ?? 0} não lido(s) · {data.summary.critical ?? 0} crítico(s)</p>}{!data && !error && <p role="status">Carregando alertas…</p>}{data?.data.length === 0 && <p className="muted">Nenhum alerta operacional aberto.</p>}{data?.data.map(alert => <div className={'subpanel alert-row '+alert.severity} key={alert.id}><div><strong>{alert.title}</strong><small>{alert.client_name ?? 'Matriz'} · {date(alert.last_detected_at)}</small><p>{alert.message}</p></div><div className="actions">{allowed(me, 'alert.read') && !alert.read_at && <button className="secondary" onClick={() => void update(alert.id, 'read')}>Marcar lido</button>}{allowed(me, 'alert.resolve') && <button className="secondary" onClick={() => void update(alert.id, 'resolve')}>Resolver</button>}</div></div>)}</Panel>;
}
