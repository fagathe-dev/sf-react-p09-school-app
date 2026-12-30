import { useEffect, useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { Icon, type IconName } from './Icon';
import { stepIndex, typeaheadIndex } from './selectNavigation';

export interface SelectOption<T extends string = string> {
  value: T;
  label: string;
  /** Sous-titre affiché sous le libellé dans la liste. */
  description?: string;
  /** Pastille d'icône, dans la liste et sur le déclencheur. */
  icon?: IconName;
  /** Complément aligné à droite dans la liste (compteur, code…). */
  meta?: ReactNode;
  disabled?: boolean;
}

interface CustomSelectProps<T extends string> {
  value: T;
  options: readonly SelectOption<T>[];
  onChange: (value: T) => void;
  /** Nom accessible : l'id d'un libellé visible (préférable) ou, à défaut, `aria-label`. */
  'aria-labelledby'?: string;
  'aria-label'?: string;
  /** Texte affiché quand `value` ne correspond à aucune option. */
  placeholder?: string;
  size?: 'sm' | 'md';
  /** Largeur ajustée au contenu plutôt que toute la largeur disponible. */
  inline?: boolean;
  /** Aligne le menu sur le bord droit (select placé en bout de barre d'outils). */
  align?: 'start' | 'end';
  disabled?: boolean;
  className?: string;
}

const TYPEAHEAD_RESET_MS = 600;
const PAGE_STEP = 8;
/** Hauteur à laisser sous le déclencheur avant d'ouvrir le menu vers le haut. */
const MENU_ROOM_PX = 280;

/**
 * Liste déroulante personnalisée (reprise en React du Custom Select du Design System) : motif ARIA
 * « select-only combobox ». Le focus reste sur le déclencheur ; l'option active est désignée par
 * aria-activedescendant. Clavier : flèches, Début/Fin, Page préc./suiv., Entrée/Espace, Échap,
 * Tab, et recherche à la frappe sur le début des libellés.
 */
export const CustomSelect = <T extends string>({
  value,
  options,
  onChange,
  'aria-labelledby': labelledBy,
  'aria-label': ariaLabel,
  placeholder = 'Choisir…',
  size = 'md',
  inline = false,
  align = 'start',
  disabled = false,
  className,
}: CustomSelectProps<T>) => {
  const uid = useId();
  const listboxId = `${uid}-listbox`;
  const optionId = (index: number) => `${uid}-option-${index}`;
  const comboRef = useRef<HTMLDivElement>(null);
  const listRef = useRef<HTMLDivElement>(null);
  const typed = useRef({ text: '', at: 0 });
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);
  const [dropUp, setDropUp] = useState(false);

  const selectedIndex = options.findIndex((o) => o.value === value);
  const selected = selectedIndex >= 0 ? options[selectedIndex] : undefined;

  // Garde l'option active visible pendant la navigation au clavier.
  useEffect(() => {
    if (open && active >= 0) listRef.current?.children[active]?.scrollIntoView({ block: 'nearest' });
  }, [open, active]);

  const openMenu = (index: number) => {
    if (disabled || options.length === 0) return;
    const rect = comboRef.current?.getBoundingClientRect();
    if (rect) {
      const below = window.innerHeight - rect.bottom;
      setDropUp(below < MENU_ROOM_PX && rect.top > below);
    }
    setActive(index >= 0 && !options[index]?.disabled ? index : stepIndex(options, -1, 1));
    setOpen(true);
  };

  const choose = (index: number) => {
    const option = options[index];
    if (option && !option.disabled && option.value !== value) onChange(option.value);
    setOpen(false);
  };

  const typeahead = (char: string): number => {
    const now = Date.now();
    const text = now - typed.current.at > TYPEAHEAD_RESET_MS ? char : typed.current.text + char;
    typed.current = { text, at: now };
    return typeaheadIndex(options, text, open ? active : selectedIndex);
  };

  const onKeyDown = (e: KeyboardEvent<HTMLDivElement>) => {
    if (disabled) return;
    const end = options.length;
    if (!open) {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) {
        e.preventDefault();
        openMenu(selectedIndex);
        return;
      }
      if (e.key === 'Home' || e.key === 'End') {
        e.preventDefault();
        openMenu(e.key === 'Home' ? stepIndex(options, -1, 1) : stepIndex(options, end, -1));
        return;
      }
    } else {
      const moves: Record<string, () => number> = {
        ArrowDown: () => stepIndex(options, active, 1),
        ArrowUp: () => stepIndex(options, active, -1),
        PageDown: () => stepIndex(options, active, 1, PAGE_STEP),
        PageUp: () => stepIndex(options, active, -1, PAGE_STEP),
        Home: () => stepIndex(options, -1, 1),
        End: () => stepIndex(options, end, -1),
      };
      if (e.key === 'ArrowUp' && e.altKey) {
        e.preventDefault();
        choose(active);
        return;
      }
      const move = moves[e.key];
      if (move) {
        e.preventDefault();
        setActive(move());
        return;
      }
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        choose(active);
        return;
      }
      if (e.key === 'Escape') {
        // Ferme le menu sans fermer pour autant le tiroir ou la modale qui le contient.
        e.preventDefault();
        e.stopPropagation();
        setOpen(false);
        return;
      }
      if (e.key === 'Tab') {
        setOpen(false);
        return;
      }
    }
    if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
      const match = typeahead(e.key);
      if (match < 0) return;
      e.preventDefault();
      if (open) setActive(match);
      else openMenu(match);
    }
  };

  const classes = ['custom-select', size === 'sm' && 'custom-select-sm', inline && 'custom-select-inline', disabled && 'is-disabled', className].filter(Boolean).join(' ');
  const menuClasses = ['custom-select-menu', open && 'show', dropUp && 'is-up', align === 'end' && 'custom-select-menu-end'].filter(Boolean).join(' ');

  return (
    <div className={classes}>
      <div
        ref={comboRef}
        role="combobox"
        tabIndex={disabled ? -1 : 0}
        className={`custom-select-trigger${selected ? '' : ' is-placeholder'}`}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={listboxId}
        aria-activedescendant={open && active >= 0 ? optionId(active) : undefined}
        aria-labelledby={labelledBy}
        aria-label={labelledBy ? undefined : ariaLabel}
        aria-disabled={disabled || undefined}
        onClick={() => (open ? setOpen(false) : openMenu(selectedIndex))}
        onKeyDown={onKeyDown}
        onBlur={() => setOpen(false)}
      >
        {selected?.icon && (
          <span className="custom-select-icon" aria-hidden="true">
            <Icon name={selected.icon} size={16} />
          </span>
        )}
        <span className="custom-select-value">{selected ? selected.label : placeholder}</span>
        <Icon name="chevronDown" size={18} className="custom-select-chevron" />
      </div>

      {/* mousedown neutralisé : un clic dans la liste ne retire pas le focus du déclencheur. */}
      <div
        ref={listRef}
        id={listboxId}
        role="listbox"
        aria-labelledby={labelledBy}
        aria-label={labelledBy ? undefined : ariaLabel}
        className={menuClasses}
        onMouseDown={(e) => e.preventDefault()}
      >
        {options.map((option, index) => (
          <div
            key={option.value}
            id={optionId(index)}
            role="option"
            aria-selected={index === selectedIndex}
            aria-disabled={option.disabled || undefined}
            className={`custom-select-option${index === active ? ' is-active' : ''}`}
            onMouseEnter={() => !option.disabled && setActive(index)}
            onClick={() => !option.disabled && choose(index)}
          >
            {option.icon && (
              <span className="custom-select-icon" aria-hidden="true">
                <Icon name={option.icon} size={16} />
              </span>
            )}
            <span className="custom-select-body">
              <span className="custom-select-label">{option.label}</span>
              {option.description && <span className="custom-select-description">{option.description}</span>}
            </span>
            {option.meta !== undefined && <span className="custom-select-meta">{option.meta}</span>}
            <Icon name="check" size={16} className="custom-select-check" />
          </div>
        ))}
      </div>
    </div>
  );
};
