export function formatCents(value: number | null | undefined): string {
  if (value === null || value === undefined) return '—';
  return (value / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function maxChartValue(values: number[]): number {
  return Math.max(1, ...values);
}
