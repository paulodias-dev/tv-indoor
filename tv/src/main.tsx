import { StrictMode, useEffect, useMemo, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import {
  cachedSource, clearDeviceToken, clearPairingSession, playerRequest, preloadManifest, readDeviceToken,
  readPairingSession, saveDeviceToken, savePairingSession, type ManifestItem, type Orientation, type PairingSession,
  type PlaybackStatus, type PlayerCommand, type PlayerManifest, PlayerApiError, viewportOrientation,
} from './device';
import './styles.css';

const APP_VERSION = '0.4.0';

function Player() {
  const [token, setToken] = useState<string | null>(() => readDeviceToken());
  const [pairing, setPairing] = useState<PairingSession | null>(() => readPairingSession());
  const [manifest, setManifest] = useState<PlayerManifest | null>(null);
  const [sessionId, setSessionId] = useState<string | null>(null);
  const [index, setIndex] = useState(0);
  const [paused, setPaused] = useState(false);
  const [source, setSource] = useState<string | null>(null);
  const [error, setError] = useState('');
  const pairingStarted = useRef(false);
  const advanceLock = useRef<{ key: string; at: number } | null>(null);
  const orientation = manifest?.orientation ?? viewportOrientation(window.innerWidth, window.innerHeight);
  const current = manifest?.items[index % (manifest.items.length || 1)] ?? null;
  const sourceRef = useRef<string | null>(null);

  async function beginPairing() {
    if (pairingStarted.current) return;
    pairingStarted.current = true;
    try {
      const result = await playerRequest<PairingSession & { polling_secret: string }>('/player/pairings', undefined, {
        method: 'POST', body: JSON.stringify({ orientation: viewportOrientation(window.innerWidth, window.innerHeight), app_version: APP_VERSION, browser: navigator.userAgent.slice(0, 120) }),
      });
      const next = { pairing_id: result.pairing_id, polling_secret: result.polling_secret, code: result.code, orientation: result.orientation, expires_at: result.expires_at };
      savePairingSession(next); setPairing(next); setError('');
    } catch {
      setError('Não foi possível iniciar o pareamento. Verifique a conexão da TV.');
    } finally {
      pairingStarted.current = false;
    }
  }

  async function refreshManifest(activeToken: string) {
    const next = await playerRequest<PlayerManifest>('/player/manifest', activeToken);
    setManifest(next); setIndex(0); setError(''); void preloadManifest(next);
  }

  function loseCredential() {
    clearDeviceToken(); clearPairingSession(); setToken(null); setPairing(null); setManifest(null); setSessionId(null); setSource(null);
  }

  useEffect(() => {
    if (!token && !pairing) void beginPairing();
  }, [token, pairing]);

  useEffect(() => {
    if (!pairing) return;
    let live = true;
    const poll = async () => {
      try {
        const result = await playerRequest<{ status: string; device_token: string | null }>(`/player/pairings/${pairing.pairing_id}?secret=${encodeURIComponent(pairing.polling_secret)}`);
        if (!live) return;
        if (result.status === 'approved' && result.device_token) {
          saveDeviceToken(result.device_token); setToken(result.device_token);
          await playerRequest(`/player/pairings/${pairing.pairing_id}/claim`, undefined, { method: 'POST', body: JSON.stringify({ secret: pairing.polling_secret }) });
          clearPairingSession(); setPairing(null); return;
        }
        if (['declined', 'cancelled', 'expired'].includes(result.status)) {
          clearPairingSession(); setPairing(null); setError('Este código expirou ou foi recusado. Gerando um novo código…');
        }
      } catch {
        if (live) setError('Aguardando comunicação com a plataforma…');
      }
    };
    void poll();
    const timer = window.setInterval(() => void poll(), 3000);
    return () => { live = false; window.clearInterval(timer); };
  }, [pairing]);

  useEffect(() => {
    if (!token) return;
    let live = true;
    const connect = async () => {
      try {
        const session = await playerRequest<{ session_id: string }>('/player/sessions', token, { method: 'POST', body: JSON.stringify({ app_version: APP_VERSION, browser: navigator.userAgent.slice(0, 120) }) });
        if (!live) return;
        setSessionId(session.session_id); await refreshManifest(token);
      } catch {
        if (!live) return;
        loseCredential(); setError('A credencial desta TV não está mais válida. Um novo pareamento será iniciado.');
      }
    };
    void connect();
    return () => { live = false; };
  }, [token]);

  useEffect(() => {
    if (!token || !sessionId || !manifest) return;
    const interval = Math.max(10, manifest.poll_after_seconds || 60) * 1000;
    const sendHeartbeat = async () => {
      try {
        await playerRequest('/player/heartbeat', token, { method: 'POST', body: JSON.stringify({ session_id: sessionId, manifest_revision: manifest.revision, playback_status: paused ? 'paused' : current ? 'playing' : 'no_content', content_mode: manifest.mode, current_ad_id: current?.ad_id ?? null, current_media_id: current?.media_id ?? null, app_version: APP_VERSION }) });
      } catch (error) {
        if (error instanceof PlayerApiError && error.status === 401) loseCredential();
        else setError('Comunicação temporariamente indisponível.');
      }
    };
    void sendHeartbeat();
    const heartbeat = window.setInterval(() => void sendHeartbeat(), interval);
    const refresh = window.setInterval(() => void refreshManifest(token).catch((error) => {
      if (error instanceof PlayerApiError && error.status === 401) loseCredential();
      else setError('Não foi possível atualizar a programação.');
    }), 60000);
    const commands = window.setInterval(() => void receiveCommands(), 5000);
    return () => { window.clearInterval(heartbeat); window.clearInterval(refresh); window.clearInterval(commands); };
  }, [token, sessionId, manifest?.revision, paused, current?.ad_id, current?.media_id]);

  useEffect(() => {
    if (!manifest || !current) { setSource(null); return; }
    let live = true; const previous = sourceRef.current;
    void cachedSource(current.url, manifest.authorization_until).then(value => { if (live) { sourceRef.current = value; setSource(value); } });
    return () => { live = false; if (previous?.startsWith('blob:')) URL.revokeObjectURL(previous); };
  }, [manifest?.revision, index, current?.url]);

  useEffect(() => {
    if (!manifest || !current || paused) return;
    const timer = window.setTimeout(() => advance(current), Math.max(1, current.duration_seconds) * 1000);
    return () => window.clearTimeout(timer);
  }, [manifest?.revision, index, paused, current?.duration_seconds]);

  async function receiveCommands() {
    if (!token) return;
    try {
      const result = await playerRequest<{ commands: PlayerCommand[] }>('/player/commands', token);
      for (const command of result.commands) {
        try {
          if (command.command_type === 'play') setPaused(false);
          if (command.command_type === 'pause') setPaused(true);
          if (command.command_type === 'sync') { setPaused(false); await refreshManifest(token); }
          await playerRequest(`/player/commands/${command.id}/ack`, token, { method: 'POST', body: JSON.stringify({ status: 'acknowledged', result: { applied: true } }) });
        } catch (commandError) {
          await playerRequest(`/player/commands/${command.id}/ack`, token, { method: 'POST', body: JSON.stringify({ status: 'failed', error_message: commandError instanceof Error ? commandError.message : 'Falha ao executar comando.' }) }).catch(() => undefined);
        }
      }
    } catch {
      // Heartbeat remains the source of monitoring state; command polling is best effort.
    }
  }

  function advance(item: ManifestItem) {
    if (!manifest || paused) return;
    const key = `${manifest.revision}:${item.ad_id}:${item.variant_id}:${index}`;
    const previous = advanceLock.current;
    if (previous?.key === key && Date.now() - previous.at < 1000) return;
    advanceLock.current = { key, at: Date.now() };
    void sendPlaybackEvent(item, 'completed');
    setIndex(value => manifest.items.length ? (value + 1) % manifest.items.length : 0);
  }

  function sendPlaybackEvent(item: ManifestItem, type: 'started' | 'completed' | 'failed', errorCode?: string) {
    if (!token || !sessionId) return Promise.resolve();
    const eventId = crypto.randomUUID?.() ?? `${Date.now()}-${Math.random()}`;
    return playerRequest('/player/playback-events', token, { method: 'POST', body: JSON.stringify({ events: [{ event_id: eventId, event_type: type, occurred_at: new Date().toISOString(), session_id: sessionId, ad_id: item.ad_id, media_id: item.media_id, error_code: errorCode ?? null }] }) }).catch(() => undefined);
  }

  if (!token || pairing) return <PairingScreen pairing={pairing} error={error}/>;
  return <main className="screen" data-orientation={orientation} data-paused={paused}>
    {manifest && current && source && <Media item={current} source={source} paused={paused} onStarted={() => { void sendPlaybackEvent(current, 'started'); }} onEnded={() => advance(current)} onError={() => { void sendPlaybackEvent(current, 'failed', 'MEDIA_LOAD'); advance(current); }}/>}
    {manifest && !current && <NeutralScreen text="Aguardando conteúdo"/>}
    {!manifest && <NeutralScreen text={error || 'Conectando à plataforma…'}/>}
    {paused && <div className="paused-badge" aria-live="polite">Pausado</div>}
  </main>;
}

function PairingScreen({ pairing, error }: { pairing: PairingSession | null; error: string }) {
  return <main className="screen pairing-screen"><section aria-labelledby="pairing-heading"><p className="brand">TV Indoor</p><h1 id="pairing-heading">Ativação da TV</h1>{pairing ? <><p>Informe este código ao administrador:</p><strong className="pairing-code">{pairing.code}</strong><p className="pairing-help">O código expira em {new Date(pairing.expires_at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}. Não é necessário usuário ou senha.</p></> : <p>{error || 'Gerando código de ativação…'}</p>}{error && pairing && <p className="pairing-error">{error}</p>}</section></main>;
}

function Media({ item, source, paused, onStarted, onEnded, onError }: { item: ManifestItem; source: string; paused: boolean; onStarted: () => void; onEnded: () => void; onError: () => void }) {
  if (item.media_type === 'image') return <img className="media" src={source} alt="" onLoad={onStarted} onError={onError}/>;
  if (item.media_type === 'audio') return <div className="audio-placeholder"><span aria-hidden="true">♪</span><p>Conteúdo em áudio</p><audio src={source} autoPlay={!paused} controls={false} onPlay={onStarted} onEnded={onEnded} onError={onError}/></div>;
  return <video className="media" src={source} autoPlay={!paused} muted={false} playsInline onPlay={onStarted} onEnded={onEnded} onError={onError}/>;
}

function NeutralScreen({ text }: { text: string }) {
  return <section className="neutral-screen" aria-live="polite"><p className="brand">TV Indoor</p><p>{text}</p></section>;
}

createRoot(document.getElementById('root')!).render(<StrictMode><Player /></StrictMode>);
