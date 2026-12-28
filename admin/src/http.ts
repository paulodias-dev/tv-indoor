export class ApiError extends Error {
  readonly status: number;
  constructor(status: number, message: string) { super(message); this.status = status; }
}

export type Me = {
  id: number; name: string; email: string; client_id: number | null; client_name: string | null;
  role: string; super_admin: boolean; permissions: string[]; two_factor_enabled: boolean; avatar_url: string | null;
};

export function csrfCookie(cookie: string): string | undefined {
  const value = cookie.split(';').map(item => item.trim()).find(item => item.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
  if (!value) return undefined;
  try { return decodeURIComponent(value); } catch { return undefined; }
}

export async function request<T>(path: string, method = 'GET', body?: unknown): Promise<T> {
  if (!path.startsWith('/') || path.startsWith('//') || path.includes('\\')) throw new Error('Endpoint inválido.');
  const headers = new Headers({ Accept: 'application/json' });
  if (method !== 'GET') {
    const csrf = await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', redirect: 'error', cache: 'no-store' });
    if (!csrf.ok) throw new ApiError(csrf.status, 'Não foi possível iniciar uma sessão segura.');
    const token = csrfCookie(document.cookie);
    if (!token) throw new ApiError(419, 'Cookie de segurança indisponível.');
    headers.set('X-XSRF-TOKEN', token);
  }
  const form = body instanceof FormData;
  if (body !== undefined && !form) headers.set('Content-Type', 'application/json');
  const response = await fetch('/api/v1'+path, { method, headers, credentials: 'same-origin', redirect: 'error', cache: 'no-store',
    body: body === undefined ? undefined : form ? body : JSON.stringify(body) });
  const data = response.status === 204 ? null : await response.json().catch(() => null);
  if (!response.ok) {
    if (response.status === 401) window.dispatchEvent(new Event('indoor:session-ended'));
    const error = data?.errors ? Object.values(data.errors).flat()[0] : null;
    throw new ApiError(response.status, typeof error === 'string' ? error : data?.message || 'Não foi possível concluir a operação.');
  }
  return data as T;
}

export const allowed = (me: Me, permission: string) => me.super_admin || me.permissions.includes(permission);
