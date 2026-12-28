import { test } from 'node:test';
import assert from 'node:assert/strict';
import { checkConnection, healthUrl } from './api.ts';

test('normaliza endpoint health e restringe configurações inseguras', () => {
  assert.equal(healthUrl('https://api.example.test/api/v1/')?.href, 'https://api.example.test/api/v1/health');
  assert.equal(healthUrl('http://localhost:8000/api/v1')?.pathname, '/api/v1/health');
  for (const value of [undefined, '', 'javascript:alert(1)', 'http://example.test', 'https://user:secret@example.test', 'https://example.test?token=secret']) assert.equal(healthUrl(value), null);
});

test('sem configuração não envia requisição', async () => {
  assert.equal(await checkConnection(undefined, async () => { throw new Error('não deve chamar'); }), 'unconfigured');
});

test('só aceita resposta saudável explícita', async () => {
  const base = 'https://api.example.test/api/v1';
  assert.equal(await checkConnection(base, async () => Response.json({ status: 'ok' })), 'online');
  assert.equal(await checkConnection(base, async () => new Response('html')), 'offline');
  assert.equal(await checkConnection(base, async () => Response.json({ status: 'error' })), 'offline');
  assert.equal(await checkConnection(base, async () => new Response('', { status: 503 })), 'offline');
  assert.equal(await checkConnection(base, async () => { throw new Error('rede'); }), 'offline');
});
