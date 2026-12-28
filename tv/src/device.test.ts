import { test } from 'node:test';
import assert from 'node:assert/strict';
import { viewportOrientation } from './device.ts';

test('identifica as duas proporções aprovadas e desempata quadrado', () => {
  assert.equal(viewportOrientation(1920, 1080), 'horizontal');
  assert.equal(viewportOrientation(1080, 1920), 'vertical');
  assert.equal(viewportOrientation(1080, 1080), 'horizontal');
});
