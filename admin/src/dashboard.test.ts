import test from 'node:test';
import assert from 'node:assert/strict';
import { formatCents, maxChartValue } from './dashboard-utils.ts';

test('formata valores financeiros em centavos no padrão brasileiro', () => {
  assert.equal(formatCents(123456), 'R$ 1.234,56');
  assert.equal(formatCents(null), '—');
});

test('mantém escala mínima para gráfico sem dados', () => {
  assert.equal(maxChartValue([]), 1);
  assert.equal(maxChartValue([0, 4, 2]), 4);
});
