import type { QuestionPayload, TableCell, TableCells } from '@/types/api';

const isInput = (cell: TableCell | undefined): boolean => !!cell && 'input' in cell;

/** Nombre de cellules à saisir et nombre déjà remplies (pour activer l'envoi). */
export const tableProgress = (payload: QuestionPayload, cells: TableCells): { filled: number; total: number } => {
  let filled = 0;
  let total = 0;
  for (const row of payload.rows ?? []) {
    for (const [col, cell] of Object.entries(row.cells)) {
      if (!isInput(cell)) continue;
      total++;
      if ((cells[row.key]?.[col] ?? '').trim() !== '') filled++;
    }
  }
  return { filled, total };
};
