export type Orientation = 'horizontal' | 'vertical';

// A orientação física configurada no servidor terá prioridade após pareamento.
export function viewportOrientation(width: number, height: number): Orientation {
  return height > width ? 'vertical' : 'horizontal';
}
