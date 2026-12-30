// Formats français (dates, pourcentages) partagés par les pages.

export const formatDate = (iso: string | null | undefined, options: Intl.DateTimeFormatOptions = { dateStyle: 'medium' }): string =>
  iso ? new Intl.DateTimeFormat('fr-FR', options).format(new Date(iso)) : '—';

export const formatPercent = (value: number | null | undefined): string =>
  value === null || value === undefined ? '—' : `${new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(value)} %`;

/** Texte sans marqueurs Markdown (`**`, `*`, backticks) : clé de tri et de recherche des intitulés. */
export const plainText = (value: string): string => value.replace(/[*`]/g, '').trim();

/** Forme de comparaison insensible à la casse, aux accents et aux marqueurs Markdown. */
export const searchKey = (value: string): string =>
  plainText(value)
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase();
