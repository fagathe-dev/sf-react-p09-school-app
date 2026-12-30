import { useEffect, useState } from 'react';
import { Badge, Card, EmptyState, IconButton, Input, TabContent, TabList, Tabs, TabTrigger, Table, Tbody, Td, Th, Thead, TRow } from 'core-react/ui';
import { CodeBlock } from '@/components/code/CodeBlock';
import { RichText } from '@/components/RichText';
import { useAsync } from '@/hooks/useAsync';
import { fetchMementos, fetchTags } from '@/services/referentiel.api';
import { type DrawerTab, useDrawerStore } from '@/stores/drawer.store';
import { useGlossaryStore } from '@/stores/glossary.store';
import { useTracksStore } from '@/stores/tracks.store';
import type { JournalLine, MementoBlock, MementoBoard } from '@/types/api';
import { plainText, searchKey } from '@/utils/format';
import { CustomSelect, type SelectOption } from './CustomSelect';
import { Icon } from './Icon';
import { ICON_NAMES, trackIcon } from './iconNames';
import { DataTable, PageError, Spinner } from './ui';

const BlockTitle = ({ title, note }: { title?: string | null; note?: string | null }) => (
  <>
    {title && (
      <p className="memento-block-title">
        <RichText text={title} />
      </p>
    )}
    {note && <RichText as="div" text={note} className="text-small text-muted" />}
  </>
);

/** Un bloc de planche : extrait de code (copiable), texte DSL, liste, fiche libellé / valeur ou schéma d'écriture. */
const Block = ({ block }: { block: MementoBlock }) => {
  if (block.type === 'journal') {
    return (
      <div className="stack stack-sm">
        <BlockTitle title={block.title} note={block.note} />
        <JournalTable entries={block.entries} />
      </div>
    );
  }
  if (block.type === 'definitions') {
    return (
      <div className="stack stack-sm">
        <BlockTitle title={block.title} note={block.note} />
        <dl className="memento-definitions mb-0">
          {block.items.map((item, i) => (
            <div key={i}>
              <dt>
                <RichText text={item.label} />
              </dt>
              <dd>
                <RichText text={item.value} />
              </dd>
            </div>
          ))}
        </dl>
      </div>
    );
  }
  if (block.type === 'code') {
    return (
      <div>
        {block.title && <p className="memento-block-title"><RichText text={block.title} /></p>}
        <CodeBlock language={block.language} code={block.code} caption={block.caption} compact />
      </div>
    );
  }
  if (block.type === 'list') {
    return (
      <div>
        <BlockTitle title={block.title} note={block.note} />
        <ul className="mb-0">
          {block.items.map((item, i) => (
            <li key={i}>
              <RichText text={item} />
            </li>
          ))}
        </ul>
      </div>
    );
  }
  return (
    <div>
      {block.title && <p className="memento-block-title"><RichText text={block.title} /></p>}
      <RichText as="div" text={block.content} />
    </div>
  );
};

/** Écriture type : comptes débités puis crédités (crédit en retrait, comme au journal). */
const JournalTable = ({ entries }: { entries: JournalLine[] }) => (
  <div className="table-wrap">
    <Table $dense className="data-table journal-table">
      <Thead>
        <TRow>
          <Th scope="col">Compte</Th>
          <Th scope="col">Libellé</Th>
          <Th scope="col">Débit</Th>
          <Th scope="col">Crédit</Th>
        </TRow>
      </Thead>
      <Tbody>
        {entries.map((line, i) => (
          <TRow key={i} className={line.side === 'C' ? 'is-credit' : undefined}>
            <Td className="text-mono">{line.account}</Td>
            <Td>
              <RichText text={line.label} />
            </Td>
            <Td>{line.side === 'D' && <RichText text={line.amount} />}</Td>
            <Td>{line.side === 'C' && <RichText text={line.amount} />}</Td>
          </TRow>
        ))}
      </Tbody>
    </Table>
  </div>
);

export const MementoCard = ({ board }: { board: MementoBoard }) => (
  <Card as="article" className="card memento">
    <Card.Header className="memento-header">
      <Card.Title><RichText text={board.title} /></Card.Title>
      <div className="row">
        {board.tags.map((tag) => (
          <Badge key={tag} $variant="primary" className="text-mono">
            {tag}
          </Badge>
        ))}
      </div>
    </Card.Header>
    <Card.Body className="stack stack-sm">
      {board.description && <p className="text-muted text-small mb-0">{board.description}</p>}
      <div className="memento-blocks">
        {board.blocks.map((block, i) => (
          <Block key={i} block={block} />
        ))}
      </div>
      {board.comparisonTable && <DataTable table={board.comparisonTable} />}
    </Card.Body>
  </Card>
);

const MementosTab = () => {
  const { tag, track, module, setFilters } = useDrawerStore();
  const tracks = useTracksStore((s) => s.tracks);
  const tags = useAsync(fetchTags, [], 'Étiquettes indisponibles.');
  const boards = useAsync(() => fetchMementos({ tag, track, module }), [tag, track, module], 'Mémentos indisponibles.');
  const trackOptions: SelectOption[] = [{ value: '', label: 'Tous les parcours', icon: 'layers' }, ...tracks.map((t) => ({ value: t.slug, label: t.title, icon: trackIcon(t.icon) }))];

  return (
    <>
      <div className="drawer-filters">
        <div className="nav-pills" role="group" aria-label="Filtrer par technologie">
          <button type="button" className={`nav-pill${tag === null ? ' active' : ''}`} aria-pressed={tag === null} onClick={() => setFilters({ tag: null })}>
            Tout
          </button>
          {(tags.data ?? []).map((t) => (
            <button key={t} type="button" className={`nav-pill${tag === t ? ' active' : ''}`} aria-pressed={tag === t} onClick={() => setFilters({ tag: t })}>
              {t}
            </button>
          ))}
        </div>
        <div className="row">
          <CustomSelect
            aria-label="Filtrer par parcours"
            value={track ?? ''}
            options={trackOptions}
            onChange={(value) => setFilters({ track: value || null, module: null })}
            size="sm"
            inline
          />
          {module && (
            <button type="button" className="badge-link" onClick={() => setFilters({ module: null })} aria-label="Retirer le filtre « module du chapitre »">
              <Badge $variant="secondary" $pill>
                Module du chapitre <Icon name="close" size={12} />
              </Badge>
            </button>
          )}
        </div>
      </div>
      <div className="drawer-body">
        {boards.loading && <Spinner />}
        {boards.error && <PageError message={boards.error} onRetry={boards.reload} />}
        {boards.data && boards.data.length === 0 && <EmptyState icon={ICON_NAMES.memo} title="Aucun mémento pour ces filtres." />}
        <div className="stack">{boards.data?.map((board) => <MementoCard key={board.slug} board={board} />)}</div>
      </div>
    </>
  );
};

const GlossaryTab = () => {
  const { termSlug } = useDrawerStore();
  const { status, bySlug, terms, load } = useGlossaryStore();
  const [query, setQuery] = useState('');
  const openTerm = useDrawerStore((s) => s.openTerm);
  useEffect(() => {
    void load();
  }, [load]);

  const term = termSlug ? bySlug[termSlug] : undefined;
  const q = searchKey(query.trim());
  const matches = q.length >= 2 ? terms.filter((t) => searchKey(`${t.term} ${t.englishTerm ?? ''}`).includes(q)).slice(0, 12) : [];

  return (
    <div className="drawer-body stack">
      <div className="search-box">
        <Icon name="search" size={16} />
        <Input type="search" placeholder="Chercher un terme…" value={query} onChange={(e) => setQuery(e.target.value)} aria-label="Chercher un terme" />
      </div>
      {matches.length > 0 && (
        <div className="nav-pills">
          {matches.map((t) => (
            <button key={t.slug} type="button" className={`nav-pill${t.slug === termSlug ? ' active' : ''}`} aria-pressed={t.slug === termSlug} onClick={() => openTerm(t.slug)}>
              {plainText(t.term)}
            </button>
          ))}
        </div>
      )}
      {status === 'loading' && <Spinner />}
      {term ? (
        <Card as="article" className="card">
          <Card.Header>
            <div>
              <Card.Title as="h3">
                <RichText text={term.term} />
              </Card.Title>
              {term.englishTerm && <span className="glossary-en">{plainText(term.englishTerm)}</span>}
            </div>
          </Card.Header>
          <Card.Body as="dl" className="glossary-entry">
            <dt>En bref</dt>
            <dd>
              <RichText as="div" text={term.simpleDefinition} />
            </dd>
            <dt>Définition technique</dt>
            <dd>
              <RichText as="div" text={term.technicalDefinition} />
            </dd>
            {term.example && (
              <>
                <dt>Exemple</dt>
                <dd>
                  <RichText as="div" text={term.example} />
                </dd>
              </>
            )}
            {term.confusionNote && (
              <>
                <dt>Confusion à éviter</dt>
                <dd>
                  <RichText as="div" text={term.confusionNote} />
                </dd>
              </>
            )}
            {term.module && (
              <dd className="text-muted text-small mb-0">
                {term.module.code} · <RichText text={term.module.title} />
              </dd>
            )}
          </Card.Body>
        </Card>
      ) : (
        status === 'ready' && termSlug && <EmptyState icon={ICON_NAMES.glossary} title={`Terme « ${termSlug} » introuvable dans le glossaire.`} />
      )}
    </div>
  );
};

/** Tiroir « Mémentos & Antisèches » : planches SQL, Pandas, DAX, VBA, Agile, BPMN, Stats et glossaire. */
export const MementoDrawer = () => {
  const { open, tab, setTab, close } = useDrawerStore();

  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && close();
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open, close]);

  return (
    <>
      {open && <div className="drawer-backdrop" onClick={close} />}
      <aside className={`drawer${open ? ' is-open' : ''}`} aria-hidden={!open} aria-label="Mémentos et antisèches">
        <div className="drawer-header">
          <Icon name="memo" size={20} />
          <h2>Mémentos & Antisèches</h2>
          <IconButton name={ICON_NAMES.close} className="drawer-close" onClick={close} aria-label="Fermer" />
        </div>
        <Tabs value={tab} onValueChange={(value) => setTab(value as DrawerTab)} className="drawer-tabs">
          <TabList aria-label="Contenu du tiroir">
            <TabTrigger value="mementos">
              <Icon name="memo" size={16} /> Antisèches
            </TabTrigger>
            <TabTrigger value="glossary">
              <Icon name="glossary" size={16} /> Glossaire
            </TabTrigger>
          </TabList>
          {open && (
            <>
              <TabContent value="mementos" className="drawer-panel">
                <MementosTab />
              </TabContent>
              <TabContent value="glossary" className="drawer-panel">
                <GlossaryTab />
              </TabContent>
            </>
          )}
        </Tabs>
      </aside>
    </>
  );
};
