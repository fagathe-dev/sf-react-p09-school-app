import { Badge, Button, Input } from 'core-react/ui';
import { useEffect, useMemo, useState } from 'react';
import { Icon } from '@/components/Icon';
import { RichText } from '@/components/RichText';
import { Alert, PageError, Spinner } from '@/components/ui';
import { useReferentielStore } from '@/stores/referentiel.store';
import type { PcgAccount } from '@/types/api';
import { filterPcg } from './pcgSearch';

/** Amène le compte ouvert par un lien dans la zone visible (une seule fois par compte). */
const scrollIntoViewOnce = (el: HTMLLIElement | null) => {
  if (el && !el.dataset.scrolled) {
    el.dataset.scrolled = '1';
    el.scrollIntoView({ block: 'nearest' });
  }
};

const AccountDetail = ({ account, onSelect }: { account: PcgAccount; onSelect: (code: string) => void }) => {
  const pcgClass = useReferentielStore((s) => s.pcgClasses.find((c) => c.number === account.classNumber));
  const byCode = useReferentielStore((s) => s.pcgByCode);
  const parent = account.parentCode ? byCode[account.parentCode] : undefined;

  return (
    <div className="pcg-detail stack stack-sm">
      <div>
        <Badge $variant={account.isMandatory ? 'primary' : 'secondary'} $pill>
          {account.isMandatory ? 'Compte obligatoire' : 'Compte facultatif'}
        </Badge>
      </div>
      <dl className="pcg-facts">
        <dt>Classe</dt>
        <dd>
          {account.classNumber} — {pcgClass?.title ?? ''}
        </dd>
        <dt>État</dt>
        <dd>{account.statement}</dd>
        <dt>Nature</dt>
        <dd>{account.category}</dd>
        <dt>Sens habituel</dt>
        <dd>{account.normalBalance}</dd>
        {parent && (
          <>
            <dt>Compte parent</dt>
            <dd>
              <Button $size="sm" $variant="ghost" onClick={() => onSelect(parent.code)}>
                <span className="text-mono">{parent.code}</span> {parent.label}
              </Button>
            </dd>
          </>
        )}
      </dl>
      {account.tip && (
        <Alert variant="info" title="À savoir">
          <RichText text={account.tip} />
        </Alert>
      )}
      {account.relatedCodes.length > 0 && (
        <div className="stack stack-xs">
          <span className="text-small text-muted">Contreparties fréquentes</span>
          <div className="row">
            {account.relatedCodes.map((code) => (
              <Button key={code} $size="sm" $variant="outline" onClick={() => onSelect(code)}>
                <span className="text-mono">{code}</span> {byCode[code]?.label ?? ''}
              </Button>
            ))}
          </div>
        </div>
      )}
      {account.keywords.length > 0 && <p className="text-small text-muted mb-0">Mots-clés : {account.keywords.join(', ')}</p>}
    </div>
  );
};

/** Plan Comptable Général 2025 : recherche par numéro, intitulé ou mot-clé métier, fiche d'identité du compte. */
export const PcgExplorer = ({ initialCode = null }: { initialCode?: string | null }) => {
  const { status, load, pcgAccounts, pcgByCode, pcgClasses, deprecatedByCode } = useReferentielStore();
  const [query, setQuery] = useState('');
  const [selected, setSelected] = useState<string | null>(initialCode);
  // Compte ouvert par un lien (cours, compte parent, contrepartie) : affiché en tête même s'il est filtré
  const [pinned, setPinned] = useState<string | null>(initialCode);
  const [classFilter, setClassFilter] = useState<number | null>(null);

  useEffect(() => {
    void load();
  }, [load]);

  const results = useMemo(() => filterPcg(pcgAccounts, classFilter, query), [pcgAccounts, classFilter, query]);
  const pinnedAccount = pinned ? pcgByCode[pinned] : undefined;
  const items = useMemo(() => (pinnedAccount && !results.includes(pinnedAccount) ? [pinnedAccount, ...results] : results), [pinnedAccount, results]);
  const deprecated = initialCode ? deprecatedByCode[initialCode] : undefined;

  const openLinked = (code: string) => {
    setPinned(code);
    setSelected(code);
  };

  if (status === 'loading' || status === 'idle') return <Spinner label="Chargement du PCG…" />;
  if (status === 'error') return <PageError message="Plan Comptable Général indisponible." />;

  return (
    <div className="stack">
      <label className="search-box">
        <Icon name="search" size={16} />
        <span className="visually-hidden">Rechercher un compte</span>
        <Input type="search" inputMode="search" placeholder="Numéro, intitulé ou mot-clé (camionnette, loyer, TVA…)" value={query} onChange={(e) => setQuery(e.target.value)} />
      </label>
      <div className="nav-pills" role="group" aria-label="Filtrer par classe">
        <button type="button" className={`nav-pill${classFilter === null ? ' active' : ''}`} aria-pressed={classFilter === null} onClick={() => setClassFilter(null)}>
          Toutes
        </button>
        {pcgClasses.map((c) => (
          <button
            key={c.number}
            type="button"
            className={`nav-pill${classFilter === c.number ? ' active' : ''}`}
            aria-pressed={classFilter === c.number}
            onClick={() => setClassFilter(classFilter === c.number ? null : c.number)}
          >
            Classe {c.number} · {c.title}
          </button>
        ))}
      </div>
      {deprecated && (
        <Alert variant="warning" title={`Compte ${deprecated.oldCode} supprimé (ANC 2022-06)`}>
          {deprecated.oldLabel} → {deprecated.newCodes.join(', ')}. {deprecated.note}
        </Alert>
      )}
      <span className="text-small text-muted" aria-live="polite">
        {results.length} compte{results.length > 1 ? 's' : ''}
      </span>
      <ul className="pcg-list">
        {items.map((a) => {
          const open = a.code === selected;
          return (
            <li key={a.code} className={`pcg-item${open ? ' is-open' : ''}`} ref={open && a.code === pinned ? scrollIntoViewOnce : undefined}>
              <button type="button" className="pcg-row" aria-expanded={open} aria-controls={`pcg-${a.code}`} onClick={() => setSelected(open ? null : a.code)}>
                <span className="pcg-code">{a.code}</span>
                <span className="pcg-label">{a.label}</span>
                <Icon name={open ? 'chevronUp' : 'chevronDown'} size={18} />
              </button>
              {open && (
                <div id={`pcg-${a.code}`} role="region" aria-label={`Compte ${a.code}`} className="pcg-panel">
                  <AccountDetail account={a} onSelect={openLinked} />
                </div>
              )}
            </li>
          );
        })}
      </ul>
      {items.length === 0 && (
        <p className="text-muted">
          <Icon name="search" size={16} /> Aucun compte ne correspond.
        </p>
      )}
    </div>
  );
};
