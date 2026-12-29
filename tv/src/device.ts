export type Orientation = 'horizontal' | 'vertical';
export type PlaybackStatus = 'waiting' | 'playing' | 'paused' | 'no_content' | 'fallback' | 'error';

export type PairingSession = {
  pairing_id: string;
  polling_secret: string;
  code: string;
  orientation: Orientation;
  expires_at: string;
};

export type ManifestItem = {
  ad_id: number;
  variant_id: number;
  title: string;
  category: string | null;
  duration_seconds: number;
  order: number;
  media_id: number;
  media_type: 'image' | 'video' | 'audio';
  mime_type: string;
  checksum_sha256: string | null;
  bytes: number;
  url: string;
};

export type PlayerManifest = {
  device_id: number;
  revision: string;
  server_time: string;
  orientation: Orientation;
  authorization_until: string;
  items: ManifestItem[];
  fallback: boolean;
  mode: 'content' | 'institutional' | 'neutral';
  compatibility: { schema: string; player_api: string };
  poll_after_seconds: number;
};

export type PlayerCommand = {
  id: number;
  command_id: string;
  command_type: 'play' | 'pause' | 'sync';
  status: string;
  payload: Record<string, unknown>;
  expires_at: string;
};

export class PlayerApiError extends Error {
  public readonly status: number;

  constructor(message: string, status: number) {
    super(message);
    this.status = status;
    this.name = 'PlayerApiError';
  }
}

export function viewportOrientation(width: number, height: number): Orientation {
  return height > width ? 'vertical' : 'horizontal';
}

export function apiPath(path: string): string {
  return `/api/v1${path.startsWith('/') ? path : `/${path}`}`;
}

export async function playerRequest<T>(path: string, token?: string, init: RequestInit = {}): Promise<T> {
  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  if (token) headers.set('Authorization', `Bearer ${token}`);
  if (init.body && !headers.has('Content-Type')) headers.set('Content-Type', 'application/json');
  const response = await fetch(apiPath(path), { ...init, headers, credentials: 'omit', redirect: 'error', cache: 'no-store' });
  const data = response.status === 204 ? null : await response.json().catch(() => null);
  if (!response.ok) throw new PlayerApiError(typeof data?.message === 'string' ? data.message : `Falha de comunicação (${response.status}).`, response.status);

  return data as T;
}

function browserStorage(kind: 'local' | 'session'): Storage | null {
  try {
    return kind === 'local' ? window.localStorage : window.sessionStorage;
  } catch {
    return null;
  }
}

export function readDeviceToken(): string | null {
  return browserStorage('local')?.getItem('tv-indoor-device-token') ?? null;
}

export function saveDeviceToken(token: string): void {
  browserStorage('local')?.setItem('tv-indoor-device-token', token);
}

export function clearDeviceToken(): void {
  browserStorage('local')?.removeItem('tv-indoor-device-token');
}

export function readPairingSession(): PairingSession | null {
  const raw = browserStorage('session')?.getItem('tv-indoor-pairing');
  if (!raw) return null;
  try { return JSON.parse(raw) as PairingSession; } catch { return null; }
}

export function savePairingSession(session: PairingSession): void {
  browserStorage('session')?.setItem('tv-indoor-pairing', JSON.stringify(session));
}

export function clearPairingSession(): void {
  browserStorage('session')?.removeItem('tv-indoor-pairing');
}

export async function preloadManifest(manifest: PlayerManifest): Promise<void> {
  if (typeof caches === 'undefined' || Date.parse(manifest.authorization_until) <= Date.now()) return;
  let budget = 32 * 1024 * 1024;
  const cache = await caches.open('tv-indoor-player-v1');
  const expected = new Set(manifest.items.map(item => item.url));
  for (const request of await cache.keys()) {
    if (!expected.has(request.url)) await cache.delete(request);
  }
  for (const item of manifest.items) {
    if (item.media_type === 'audio' || item.bytes > budget) continue;
    try {
      const response = await fetch(item.url, { cache: 'no-store', redirect: 'error' });
      if (response.ok) {
        await cache.put(item.url, response.clone());
        budget -= item.bytes;
      }
    } catch {
      // A preload failure does not stop the current loop; the URL is retried on playback.
    }
  }
}

export async function cachedSource(url: string, authorizationUntil: string): Promise<string> {
  if (Date.parse(authorizationUntil) <= Date.now() || typeof caches === 'undefined') return url;
  try {
    const response = await (await caches.open('tv-indoor-player-v1')).match(url);
    if (!response) return url;
    return URL.createObjectURL(await response.blob());
  } catch {
    return url;
  }
}
