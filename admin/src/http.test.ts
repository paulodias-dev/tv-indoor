import { test } from 'node:test';
import assert from 'node:assert/strict';
import { csrfCookie, allowed, type Me } from './http.ts';

test('lê somente o cookie CSRF e rejeita valores inválidos', () => {
  assert.equal(csrfCookie('other=x; XSRF-TOKEN=a%2Bb'), 'a+b');
  assert.equal(csrfCookie('XSRF-TOKEN=%zz'), undefined);
  assert.equal(csrfCookie('not-XSRF-TOKEN=x'), undefined);
});
test('permissões da interface respeitam ações exatas', () => {
  const me = { super_admin: false, permissions: ['users.view'] } as Me;
  assert.equal(allowed(me,'users.view'),true);
  assert.equal(allowed(me,'users.delete'),false);
  assert.equal(allowed({...me,super_admin:true},'users.delete'),true);
});
