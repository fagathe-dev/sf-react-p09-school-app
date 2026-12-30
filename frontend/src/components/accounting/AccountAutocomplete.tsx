import { Input } from 'core-react/ui';
import { Fragment, useId, useLayoutEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { createPortal } from 'react-dom';
import { useReferentielStore } from '@/stores/referentiel.store';
import type { PcgDeprecated } from '@/types/api';
import type { FieldState } from './AmountInput';
import { highlight, searchAccounts, type AccountSuggestion } from './pcgSearch';

const Marked = ({ text, query }: { text: string; query: string }) => (
  <>{highlight(text, query).map((part, i) => (part.match ? <mark key={i}>{part.text}</mark> : <Fragment key={i}>{part.text}</Fragment>))}</>
);

type Option = { kind: 'deprecated'; code: string; deprecated: PcgDeprecated; label: string } | { kind: 'account'; code: string; suggestion: AccountSuggestion };

interface Props {
  value: string;
  onChange: (code: string) => void;
  /** false : saisie libre sans suggestion (Mode Examen blanc) */
  suggestionsEnabled?: boolean;
  disabled?: boolean;
  'aria-label'?: string;
  state?: FieldState;
  /** Accès au champ (focus sur la ligne créée). */
  inputRef?: (node: HTMLInputElement | null) => void;
}

const GAP = 4;
const MARGIN = 8;
const MAX_HEIGHT = 320;

/** Place la liste (position fixe, hors de tout conteneur à défilement) sous le champ, ou au-dessus faute de place. */
const placeList = (input: HTMLInputElement, list: HTMLUListElement) => {
  const rect = input.getBoundingClientRect();
  const vw = window.innerWidth;
  const vh = window.innerHeight;
  const width = Math.max(rect.width, Math.min(448, vw - MARGIN * 2));
  const spaceBelow = vh - rect.bottom - GAP - MARGIN;
  const spaceAbove = rect.top - GAP - MARGIN;
  const above = spaceBelow < 180 && spaceAbove > spaceBelow;
  list.style.left = `${Math.max(MARGIN, Math.min(rect.left, vw - width - MARGIN))}px`;
  list.style.width = `${width}px`;
  list.style.top = above ? '' : `${rect.bottom + GAP}px`;
  list.style.bottom = above ? `${vh - rect.top + GAP}px` : '';
  list.style.maxHeight = `${Math.max(120, Math.min(MAX_HEIGHT, above ? spaceAbove : spaceBelow))}px`;
};

/**
 * N° de compte : combobox branchée sur le PCG 2025 (comptes + comptes supprimés). Recherche par préfixe de numéro,
 * intitulé ou mot-clé ; surbrillance ; étiquette obligatoire / facultatif ; suggestion des comptes de remplacement
 * quand un ancien compte (ANC 2022-06) est saisi. Un intitulé tapé sans choisir de compte ne garde que ses chiffres.
 */
export const AccountAutocomplete = ({ value, onChange, suggestionsEnabled = true, disabled, 'aria-label': ariaLabel = 'N° de compte', state, inputRef }: Props) => {
  const id = useId();
  const accounts = useReferentielStore((s) => s.pcgAccounts);
  const pcgByCode = useReferentielStore((s) => s.pcgByCode);
  const deprecatedByCode = useReferentielStore((s) => s.deprecatedByCode);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);
  const input = useRef<HTMLInputElement | null>(null);
  const list = useRef<HTMLUListElement | null>(null);

  const options = useMemo<Option[]>(() => {
    if (!suggestionsEnabled || !value.trim()) return [];
    const result = searchAccounts(accounts, Object.values(deprecatedByCode), value);
    return [
      ...result.deprecated.flatMap((deprecated) => deprecated.newCodes.map((code) => ({ kind: 'deprecated' as const, code, deprecated, label: pcgByCode[code]?.label ?? '' }))),
      ...result.suggestions.map((suggestion) => ({ kind: 'account' as const, code: suggestion.account.code, suggestion })),
    ];
  }, [accounts, deprecatedByCode, pcgByCode, suggestionsEnabled, value]);

  const expanded = open && options.length > 0;

  // Position recalculée à l'ouverture, au défilement et au redimensionnement (style DOM direct, sans re-rendu)
  useLayoutEffect(() => {
    if (!expanded) return;
    const place = () => input.current && list.current && placeList(input.current, list.current);
    place();
    window.addEventListener('scroll', place, true);
    window.addEventListener('resize', place);
    return () => {
      window.removeEventListener('scroll', place, true);
      window.removeEventListener('resize', place);
    };
  }, [expanded, options.length]);

  const optionId = (index: number) => `${id}-option-${index}`;

  const select = (option: Option) => {
    onChange(option.code);
    setOpen(false);
    setActive(-1);
  };

  const onKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'ArrowDown' && options.length > 0) {
      e.preventDefault();
      setOpen(true);
      setActive((i) => (i + 1) % options.length);
    } else if (e.key === 'ArrowUp' && expanded) {
      e.preventDefault();
      setActive((i) => (i <= 0 ? options.length - 1 : i - 1));
    } else if (e.key === 'Escape' && expanded) {
      e.preventDefault();
      setOpen(false);
      setActive(-1);
    } else if ((e.key === 'Enter' || e.key === 'Tab') && expanded && active >= 0 && options[active]) {
      // Entrée choisit le compte sans créer de ligne (preventDefault lu par le bordereau)
      if (e.key === 'Enter') e.preventDefault();
      select(options[active]);
    }
  };

  return (
    <div className="account-field">
      <Input
        ref={(node: HTMLInputElement | null) => {
          input.current = node;
          inputRef?.(node);
        }}
        role={suggestionsEnabled ? 'combobox' : undefined}
        aria-label={ariaLabel}
        aria-autocomplete={suggestionsEnabled ? 'list' : undefined}
        aria-expanded={suggestionsEnabled ? expanded : undefined}
        aria-controls={suggestionsEnabled ? `${id}-listbox` : undefined}
        aria-activedescendant={expanded && active >= 0 ? optionId(active) : undefined}
        className={`account-input text-mono${state ? ` is-${state}` : ''}`}
        $validationState={state === 'ok' ? 'valid' : state === 'error' ? 'invalid' : 'default'}
        inputMode={suggestionsEnabled ? 'text' : 'numeric'}
        autoComplete="off"
        spellCheck={false}
        placeholder="N° de compte"
        value={value}
        disabled={disabled}
        onChange={(e) => {
          // Texte de recherche quand les suggestions sont actives, sinon chiffres seulement
          onChange(suggestionsEnabled ? e.target.value : e.target.value.replace(/\D/g, ''));
          setOpen(true);
          setActive(-1);
        }}
        onFocus={() => setOpen(true)}
        onBlur={() => {
          setOpen(false);
          setActive(-1);
          if (/\D/.test(value)) onChange(value.replace(/\D/g, ''));
        }}
        onKeyDown={onKeyDown}
      />
      {expanded &&
        createPortal(
          <ul ref={list} id={`${id}-listbox`} role="listbox" aria-label="Comptes du PCG 2025" className="account-suggestions">
            {options.map((option, index) => (
              <li
                key={option.kind === 'deprecated' ? `d-${option.deprecated.oldCode}-${option.code}` : option.code}
                id={optionId(index)}
                role="option"
                aria-selected={index === active}
                className={`account-suggestion${index === active ? ' is-active' : ''}${option.kind === 'deprecated' ? ' is-deprecated' : ''}`}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => select(option)}
              >
                {option.kind === 'deprecated' ? (
                  <>
                    <span className="account-suggestion-code">{option.code}</span>
                    <span className="account-suggestion-label">
                      {option.label || 'Compte de remplacement'}
                      <small>
                        Le {option.deprecated.oldCode} ({option.deprecated.oldLabel}) a été supprimé par le règlement ANC n° 2022-06 : utilisez le {option.code}.
                      </small>
                    </span>
                    <span className="account-tag is-warning">PCG 2025</span>
                  </>
                ) : (
                  <>
                    <span className="account-suggestion-code">
                      <Marked text={option.code} query={option.suggestion.matchedOn === 'code' ? value : ''} />
                    </span>
                    <span className="account-suggestion-label">
                      <Marked text={option.suggestion.account.label} query={option.suggestion.matchedOn === 'label' ? value : ''} />
                      {option.suggestion.keyword && <small> · {option.suggestion.keyword}</small>}
                    </span>
                    <span className={`account-tag${option.suggestion.account.isMandatory ? ' is-mandatory' : ''}`}>
                      {option.suggestion.account.isMandatory ? 'Obligatoire' : 'Facultatif'}
                    </span>
                  </>
                )}
              </li>
            ))}
          </ul>,
          document.body,
        )}
    </div>
  );
};
