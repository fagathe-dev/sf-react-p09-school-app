import type { KeyboardEvent } from 'react';
import type { Side } from './types';

interface Props {
  value: Side;
  onChange: (side: Side) => void;
  disabled?: boolean;
  'aria-label'?: string;
}

const SIDES: Side[] = ['debit', 'credit'];

/**
 * Sens de la ligne : Débit (par défaut) | Crédit. Un seul arrêt de tabulation ; au clavier :
 * D / C, Espace, flèches gauche / droite.
 */
export const SideToggle = ({ value, onChange, disabled, 'aria-label': ariaLabel = 'Sens' }: Props) => {
  const onKeyDown = (e: KeyboardEvent) => {
    if (disabled) return;
    const key = e.key.toLowerCase();
    if (key === 'd') onChange('debit');
    else if (key === 'c') onChange('credit');
    else if (key === ' ' || e.key === 'ArrowLeft' || e.key === 'ArrowRight') onChange(value === 'debit' ? 'credit' : 'debit');
    else return;
    e.preventDefault();
  };

  return (
    <div
      className={`side-toggle${disabled ? ' is-disabled' : ''}`}
      role="radiogroup"
      aria-label={ariaLabel}
      aria-disabled={disabled}
      tabIndex={disabled ? -1 : 0}
      onKeyDown={onKeyDown}
    >
      {SIDES.map((side) => (
        <span
          key={side}
          role="radio"
          aria-checked={value === side}
          className={`side-option is-${side}${value === side ? ' is-active' : ''}`}
          onClick={() => !disabled && onChange(side)}
        >
          {side === 'debit' ? 'Débit' : 'Crédit'}
        </span>
      ))}
    </div>
  );
};
