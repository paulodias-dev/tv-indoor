export type ConnectionStatus = 'online' | 'offline' | 'unconfigured';

export function healthUrl(base: string | undefined): URL | null {
  if (!base?.trim()) return null;
  try {
    const url = new URL(base);
    if (url.username || url.password || url.search || url.hash) return null;
    if (url.protocol !== 'https:' && !(url.protocol === 'http:' && ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname))) return null;
    url.pathname = url.pathname.replace(/\/+$/, '') + '/health';
    return url;
  } catch {
    return null;
  }
}

export async function checkConnection(
  base: string | undefined,
  request: typeof fetch = fetch,
): Promise<ConnectionStatus> {
  const url = healthUrl(base);
  if (!url) return 'unconfigured';
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), 5000);
  try {
    const response = await request(url, {
      signal: controller.signal,
      headers: { Accept: 'application/json' },
      cache: 'no-store',
      credentials: 'omit',
      redirect: 'error',
    });
    if (!response.ok) return 'offline';
    const data: unknown = await response.json();
    return typeof data === 'object' && data !== null && 'status' in data && data.status === 'ok'
      ? 'online' : 'offline';
  } catch {
    return 'offline';
  } finally {
    clearTimeout(timeout);
  }
}
