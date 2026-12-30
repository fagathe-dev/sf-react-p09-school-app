import { Toggle } from 'core-react/ui';

interface Props {
  label: string;
  checked: boolean;
  onChange: (checked: boolean) => void;
  disabled?: boolean;
  title?: string;
  className?: string;
}

/** Interrupteur libellé (Toggle du kit dans un <label>) : options d'affichage, modes. */
export const SwitchField = ({ label, checked, onChange, disabled, title, className }: Props) => (
  <label className={`switch-field${disabled ? ' is-disabled' : ''}${className ? ` ${className}` : ''}`} title={title}>
    <Toggle checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
    <span>{label}</span>
  </label>
);
