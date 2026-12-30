import { Input } from 'core-react/ui';
import type { InputHTMLAttributes, Ref } from 'react';
import { formatAmountInput, sanitizeAmountInput } from './amounts';

export type FieldState = 'ok' | 'error' | 'warning';

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange' | 'type'> & {
  value: string;
  onChange: (value: string) => void;
  state?: FieldState;
  ref?: Ref<HTMLInputElement>;
};

/**
 * Montant positif : chiffres, virgule ou point (converti), formaté à 2 décimales à la sortie du champ,
 * aligné à droite en chiffres tabulaires, clavier numérique décimal sur mobile.
 */
export const AmountInput = ({ value, onChange, onBlur, state, className, ...props }: Props) => (
  <Input
    {...props}
    type="text"
    inputMode="decimal"
    autoComplete="off"
    className={`amount-input${state ? ` is-${state}` : ''}${className ? ` ${className}` : ''}`}
    $validationState={state === 'ok' ? 'valid' : state === 'error' ? 'invalid' : 'default'}
    value={value}
    onChange={(e) => onChange(sanitizeAmountInput(e.target.value))}
    onBlur={(e) => {
      onChange(formatAmountInput(value));
      onBlur?.(e);
    }}
  />
);
