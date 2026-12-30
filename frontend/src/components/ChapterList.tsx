import { Link } from 'react-router-dom';
import type { ChapterItem } from '@/types/api';
import { RichText } from '@/components/RichText';
import { Icon } from './Icon';
import { AccessBadge } from './ui';
import { ACCESS_META } from '@/components/accessMeta';
import { formatDate, formatPercent } from '@/utils/format';

/** Chapitres d'un module, dans l'ordre imposé : un chapitre verrouillé n'est pas cliquable. */
export const ChapterList = ({ chapters }: { chapters: ChapterItem[] }) => (
  <ul className="chapter-list">
    {chapters.map((c) => {
      const meta = ACCESS_META[c.access];
      const locked = c.access === 'locked';
      return (
        <li key={c.slug} className={`chapter-item ${meta.item}`}>
          <span className="chapter-status" aria-hidden="true">
            <Icon name={meta.icon} size={14} />
          </span>
          <div className="flex-1">
            {locked ? (
              <span className="chapter-title"><RichText text={c.title} /></span>
            ) : (
              <Link to={`/cours/${c.slug}`} className="chapter-title">
                <RichText text={c.title} />
              </Link>
            )}
            <div className="row text-xs text-muted">
              <span className="chapter-code">{c.code}</span>
              <span>· {c.durationMinutes} min</span>
              {c.hasOffAppTp && (
                <span>
                  · <Icon name="tool" size={12} /> TP hors-appli
                </span>
              )}
              {c.bestScorePercent !== null && <span className="text-mono">· meilleur score {formatPercent(c.bestScorePercent)}</span>}
              {c.cooldownUntil && <span>· reprise le {formatDate(c.cooldownUntil, { dateStyle: 'short', timeStyle: 'short' })}</span>}
            </div>
          </div>
          <AccessBadge access={c.access} />
        </li>
      );
    })}
  </ul>
);
