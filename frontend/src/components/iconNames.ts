/**
 * Noms d'icônes du LMS → icônes Material Design du kit core-react (jeu du Design System).
 * Les glyphes absents du kit sont fournis par ui/appIcons.ts via <UIProvider icons>.
 * Ajouter une icône = ajouter une entrée ici (et, si besoin, son tracé dans appIcons.ts).
 */
export const ICON_NAMES = {
  dashboard: 'view-dashboard-outline',
  route: 'map-marker-path',
  book: 'book-open-outline',
  calendar: 'calendar-week',
  chart: 'chart-bar',
  glossary: 'text-box-search-outline',
  memo: 'note-text-outline',
  search: 'magnify',
  user: 'account-outline',
  settings: 'cog-outline',
  upload: 'cloud-upload-outline',
  download: 'download',
  logout: 'logout',
  menu: 'menu',
  close: 'close',
  check: 'check',
  checkCircle: 'check-circle-outline',
  lock: 'lock-outline',
  clock: 'clock-outline',
  play: 'play',
  arrowLeft: 'arrow-left',
  arrowRight: 'arrow-right',
  chevronDown: 'chevron-down',
  copy: 'content-copy',
  code: 'code-tags',
  database: 'database',
  tool: 'wrench-outline',
  target: 'target',
  bulb: 'lightbulb-outline',
  alert: 'alert-outline',
  info: 'information-outline',
  eye: 'eye-outline',
  eyeOff: 'eye-off-outline',
  flask: 'flask-outline',
  compass: 'compass-outline',
  pipeline: 'transit-connection-variant',
  flag: 'flag-outline',
  refresh: 'restore',
  layers: 'layers-outline',
  maximize: 'fullscreen',
  minimize: 'fullscreen-exit',
  // Atelier comptable et Plan Comptable Général
  plus: 'plus',
  delete: 'delete',
  printer: 'printer',
  checkAll: 'check-all',
  rowPlus: 'table-row-plus-after',
  chevronUp: 'chevron-up',
  entryPlus: 'pencil-plus-outline',
  fileEdit: 'file-document-edit-outline',
  fileText: 'file-document-outline',
  fileBlank: 'file-outline',
  table: 'table',
  listNumbered: 'format-list-numbered',
  grid: 'view-grid-outline',
  calendarClock: 'calendar-clock',
  pencil: 'pencil-outline',
  // Parcours comptables (champ « icon » de tracks-compta.json)
  calculator: 'calculator',
  balance: 'scale-balance',
  graduation: 'school',
} as const satisfies Record<string, string>;

export type IconName = keyof typeof ICON_NAMES;

/** Icône d'un parcours (champ « icon » de tracks.json), avec repli générique. */
export const trackIcon = (icon: string | null | undefined): IconName => (icon && icon in ICON_NAMES ? (icon as IconName) : 'route');
