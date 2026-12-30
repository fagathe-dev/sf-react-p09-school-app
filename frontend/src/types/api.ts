// Types des réponses de l'API Digital School (relevés sur les réponses réelles des contrôleurs Symfony).

// ───────────── Compte ─────────────
export interface User {
  id: string;
  email: string;
  displayName: string;
  avatarUrl: string | null;
  roles: string[];
  isAdmin: boolean;
  isVerified: boolean;
  activeTrack: string | null;
  /** Accueil « Vos acquis » terminé ; null : à proposer. */
  onboardedAt: string | null;
  priorDiploma: PriorDiploma;
  createdAt: string;
}

export type PriorDiploma = 'none' | 'bts_cg' | 'bts_cgo' | 'dcg';

export interface PriorLearningView {
  priorDiploma: PriorDiploma;
  acquiredTracks: string[];
  exemptedUnits: string[];
  onboardedAt: string | null;
  diplomas: {
    value: PriorDiploma;
    label: string;
    shortLabel: string;
    description: string;
    acquiredTracks: string[];
    exemptedUnits: string[];
  }[];
  units: { slug: string; code: string; title: string; number: number; track: string; trackTitle: string }[];
}

export interface AuthResponse {
  token: string;
  user: User;
}

export interface MessageResponse {
  message: string;
  mailerEnabled?: boolean;
}

// ───────────── Parcours, modules, chapitres ─────────────
export type CourseAccess = 'locked' | 'available' | 'in_progress' | 'cooldown' | 'deep_review_required' | 'validated';

export interface TrackStats {
  validatedCourses: number;
  totalCourses: number;
  validatedModules: number;
  mandatoryModules: number;
  optionalModules: number;
  /** Modules acquis (diplôme obtenu, UE dispensée) : hors progression. */
  exemptModules: number;
}

export type TrackCategory = 'data' | 'compta';

export interface TrackSummary {
  slug: string;
  title: string;
  description: string;
  level: string;
  icon: string | null;
  tools: string[];
  category: TrackCategory;
  isEnrolled: boolean;
  priority: number | null;
  /** Diplôme déjà obtenu : lecture libre, compté comme fait. */
  isAcquired: boolean;
  isCompleted: boolean;
  /** Fermé tant que le prérequis n'est pas terminé ou acquis. */
  isLocked: boolean;
  prerequisite: { slug: string; title: string } | null;
  moduleCount: number;
  stats: TrackStats;
}

export interface TracksResponse {
  activeTrack: string | null;
  tracks: TrackSummary[];
}

export interface CourseRef {
  slug: string;
  code: string;
  title: string;
  access: CourseAccess;
}

export interface ChapterItem extends CourseRef {
  durationMinutes: number;
  hasOffAppTp: boolean;
  cooldownUntil: string | null;
  bestScorePercent: number | null;
}

export interface ModuleView {
  slug: string;
  code: string;
  title: string;
  description: string;
  domain: string;
  level: string;
  estimatedHours: number | null;
  tags: string[];
  tools: string[];
  position: number;
  isOptional: boolean;
  isAvailable: boolean;
  isValidated: boolean;
  /** Acquis : relecture libre, hors progression et planning. */
  isExempt: boolean;
  unit: ModuleUnit | null;
  synthesisCase: SynthesisCase | null;
  validatedCount: number;
  courseCount: number;
  courses: ChapterItem[];
  next: CourseRef | null;
  tracks?: { slug: string; title: string }[];
}

/** UE (ou processus du BTS) d'un module comptable : un module par partie. */
export interface ModuleUnit {
  slug: string;
  code: string;
  title: string;
  number: number;
  pole?: string;
  is_mandatory?: boolean;
  diploma: string;
}

/** Cas de synthèse de fin de partie : corrigé servi seulement une fois le module validé ou acquis. */
export interface SynthesisCase {
  slug?: string;
  title: string;
  duration_label?: string | null;
  context?: string | null;
  annexes?: unknown[];
  questions?: (string | Record<string, unknown>)[];
  hasCorrection: boolean;
  correction: unknown;
}

export interface TrackDetail extends Omit<TrackSummary, 'moduleCount'> {
  modules: ModuleView[];
  next: (CourseRef & { moduleSlug: string; moduleTitle: string }) | null;
}

// ───────────── Contenu d'un chapitre ─────────────
export interface CodeBlockData {
  language: string;
  code: string;
  caption?: string | null;
}

export interface TableData {
  title?: string | null;
  headers: string[];
  rows: (string | number | null)[][];
}

export interface CourseSection {
  id: string;
  title: string;
  level?: string;
  explanation?: string;
  method_steps?: string[];
  examples?: Record<string, string>;
  code_block?: CodeBlockData;
  visual_table?: TableData;
  case_study?: { title?: string | null; enonce: string; correction: string };
  pitfalls?: string[];
  vigilance_exceptions?: string[];
  linked_chapters?: string[];
}

export interface Exercise {
  kind: string;
  slug: string | null;
  title: string;
  enonce: string;
  hints: string[];
  questions: string[];
  expected_method: string | null;
  correction: string;
}

export interface OffAppTp {
  slug: string;
  title: string;
  tools_required: string[];
  dataset_filename: string | null;
  business_brief: string;
  deliverables: string[];
  audit_checklist: string[];
  solution_code: CodeBlockData;
  storytelling_restitution: string;
  estimated_minutes: number | null;
}

export interface CourseProgressView {
  access: CourseAccess;
  status: string | null;
  cycle: number;
  attemptsInCycle: number;
  cooldownUntil: string | null;
  validatedAt: string | null;
  bestScorePercent: number | null;
  courseReadAt: string | null;
  synthesisReviewedAt: string | null;
  reviewRequiredSince: string | null;
  deepReviewDone: boolean;
}

export interface CourseAttemptItem {
  id: string;
  mode: AttemptMode;
  attemptNumber: number;
  scorePercent: number | null;
  passed: boolean | null;
  completedAt: string | null;
}

export interface CourseDetail {
  slug: string;
  code: string;
  title: string;
  durationMinutes: number;
  contentUpdatedAt: string | null;
  sourceReference: string | null;
  introduction: {
    position: string;
    objectives: string[];
    prerequisites: string[];
    utility: string;
    plan: string[];
    duration_label: string;
  };
  sections: CourseSection[];
  synthesis: {
    key_points: string[];
    rules_to_remember: string[];
    method_steps: string[];
    summary_table: TableData | null;
    common_confusions: string[];
    exam_expectations: string;
  };
  memo: {
    title: string | null;
    usage_note: string | null;
    formulas_or_rules: string[];
    syntax: CodeBlockData[];
    procedures_checklists: string[];
    thresholds_deadlines: string[];
    decision_table: TableData | null;
  };
  practice: { exercises: Exercise[]; off_app_tp?: OffAppTp };
  glossary: { slug: string; term: string; englishTerm: string | null; tags: string[] }[];
  module: {
    slug: string;
    code: string;
    title: string;
    domain: string;
    tags: string[];
    tools: string[];
    businessCase: Record<string, unknown>;
  };
  tracks: { slug: string; title: string }[];
  quiz: {
    slug: string;
    title: string;
    questionCount: number;
    passThresholdPercent: number;
    maxAttempts: number;
    lockoutHours: number;
  } | null;
  progress: CourseProgressView;
  attempts: CourseAttemptItem[];
  inProgressAttemptId: string | null;
  navigation: { previous: CourseRef | null; next: CourseRef | null };
}

// ───────────── Quiz ─────────────
export type AttemptMode = 'validation' | 'practice';
export type QuestionType = 'qcm' | 'vrai_faux' | 'calcul' | 'tableau_interactif' | 'bordereau';

/** Tableau interactif : colonnes, lignes ; une cellule est donnée (value) ou à saisir (input, éventuellement à choix). */
export interface TableColumn {
  key: string;
  label: string;
  type: string;
}

export type TableCell = { value: string | number | null } | { input: true; kind?: 'choice'; options?: string[] };

export interface TablePayload {
  title: string;
  kind: string;
  template: string | null;
  columns: TableColumn[];
  rows: { key: string; label: string; cells: Record<string, TableCell> }[];
}

/** Saisie d'un tableau : ligne → colonne → texte saisi. */
export type TableCells = Record<string, Record<string, string>>;
export type CellStatus = 'correct' | 'wrong' | 'empty';

export interface Choice {
  key: string;
  label: string;
}

/** Pièce justificative d'un bordereau (facture, relevé…), fictive, affichée avec l'énoncé. */
export interface PieceJustificative {
  kind: string;
  reference?: string;
  date?: string;
  issuer?: string;
  recipient?: string;
  description?: string;
  lines?: { label: string; amount: number }[];
  totals?: Record<string, number>;
  notes?: string;
}

export interface QuestionPayload {
  choices?: Choice[];
  shuffle?: boolean;
  unit?: string;
  decimals?: number | null;
  code_snippet?: { language: string; code: string };
  // Tableau interactif
  title?: string;
  kind?: string;
  template?: string | null;
  columns?: TableColumn[];
  rows?: TablePayload['rows'];
  // Bordereau de saisie : squelette seulement, jamais les écritures attendues
  journals?: string[];
  journal_required?: boolean;
  piece?: PieceJustificative | null;
  date_required?: boolean;
  date_hint?: string | null;
  multi_entry?: boolean;
  allow_autocomplete?: boolean;
  initial_rows?: number;
}

/** Bordereau envoyé : la feuille saisie (écritures, lignes en compte / sens / montant), journal et date à la racine. */
export interface BordereauResponseLine {
  id?: string;
  account: string;
  label?: string;
  isLabelCustomized?: boolean;
  amount: string;
  side: 'debit' | 'credit';
}

export interface BordereauResponseEntry {
  id?: string;
  journal?: string;
  date?: string;
  piece?: string;
  lines: BordereauResponseLine[];
}

export type BordereauLineStatus = 'correct' | 'wrong_side' | 'wrong_amount' | 'wrong_account' | 'extra_line';

/** Détail non révélateur d'un bordereau corrigé : statut de chaque ligne saisie (index tels qu'envoyés). */
export interface BordereauResultDetails {
  is_balanced?: boolean;
  entries?: { entry: number; is_balanced: boolean; gap: number }[];
  lines?: { entry: number; line: number; status: BordereauLineStatus }[];
  missing_lines?: number;
  deprecated_accounts?: { code: string; replacements: string[] }[];
}

/** Corrigé d'un bordereau (servi seulement quand la politique d'affichage l'autorise). */
export interface BordereauCorrection {
  journal?: string;
  date?: string;
  entries?: { label: string; lines: { account: string; alternatives: string[]; label: string; side: 'debit' | 'credit'; amount: number }[] }[];
  rayonX?: { impact_resultat?: string; impact_tresorerie?: string };
}

export interface AttemptSummary {
  id: string;
  mode: AttemptMode;
  status: string;
  isTest: boolean;
  quiz: { slug: string; title: string };
  course: { slug: string; code: string; title: string };
  attemptNumber: number | null;
  cycle: number;
  maxAttempts: number;
  questionCount: number;
  answeredCount: number;
  passThresholdPercent: number;
  startedAt: string;
  expiresAt: string;
  completedAt: string | null;
}

export interface PlayableQuestion {
  slug: string;
  position: number;
  total: number;
  type: QuestionType;
  typeLabel: string;
  difficulty: string;
  points: number;
  prompt: string;
  payload: QuestionPayload;
  timeoutSeconds: number;
  servedAt: string;
  deadlineAt: string;
  serverNow: string;
  remainingSeconds: number;
}

export interface CurrentQuestionResponse {
  done: boolean;
  attempt: AttemptSummary;
  question: PlayableQuestion | null;
}

export type QuestionResponse = {
  key?: string;
  value?: string;
  cells?: TableCells;
  // Bordereau
  title?: string;
  journal?: string;
  date?: string;
  entries?: BordereauResponseEntry[];
};

export interface AnswerAck {
  accepted: boolean;
  timeout: boolean;
  done: boolean;
  answeredCount: number;
  result: Record<string, unknown> | null;
}

export interface ResultQuestion {
  position: number;
  slug: string;
  type: QuestionType;
  typeLabel: string;
  prompt: string;
  notionTested: string;
  isCorrect: boolean;
  isTimeout: boolean;
  diagnostics: { code?: string; message?: string }[];
  scoreRatio: number;
  response: QuestionResponse | null;
  payload: QuestionPayload;
  /** Statut non révélateur de chaque cellule d'un tableau ou de chaque ligne d'un bordereau (toujours servi). */
  details?: ({ cells?: Record<string, Record<string, CellStatus>>; correct?: number; total?: number } & BordereauResultDetails) | unknown[];
  correction?: BordereauCorrection & {
    answerKey?: string;
    answerLabel?: string;
    expected?: number | null;
    unit?: string;
    tolerance?: number;
    /** Tableau : valeur attendue de chaque cellule à saisir. */
    cells?: Record<string, Record<string, string | number | null>>;
  };
  explanation?: string;
  distractorExplanation?: string | null;
}

export interface AttemptResult extends AttemptSummary {
  scorePercent: number;
  scorePoints: number;
  maxPoints: number;
  passed: boolean;
  revealed: boolean;
  progress: {
    status: string;
    attemptsInCycle: number;
    cycle: number;
    cooldownUntil: string | null;
    validatedAt: string | null;
    bestScorePercent: number | null;
  } | null;
  questions: ResultQuestion[];
}

export interface ResultItem {
  id: string;
  mode: AttemptMode;
  status: string;
  attemptNumber: number | null;
  cycle: number;
  scorePercent: number;
  passThresholdPercent: number;
  passed: boolean;
  completedAt: string;
  course: { slug: string; code: string; title: string };
  module: { slug: string; code: string; title: string; domain: string };
}

// ───────────── Profil & planning ─────────────
export interface AvailabilityView {
  weekdays: { value: number; label: string }[];
  periods: { value: string; label: string; intervals: string[][] }[];
  slots: { weekday: number; period: string }[];
}

export interface EnrollmentsView {
  activeTrack: string | null;
  maxTracks: number;
  tracks: {
    slug: string;
    title: string;
    level: string;
    icon: string | null;
    category: TrackCategory;
    enrolled: boolean;
    priority: number | null;
    acquired: boolean;
    completed: boolean;
    locked: boolean;
    prerequisite: string | null;
  }[];
}

export interface StudySession {
  id: string;
  kind: 'study' | 'quiz' | 'retake';
  kindLabel: string;
  reason: string | null;
  status: 'planned' | 'done' | 'missed';
  startsAt: string;
  endsAt: string;
  course: {
    slug: string;
    code: string;
    title: string;
    moduleSlug: string;
    moduleCode: string;
    moduleTitle: string;
    domain: string;
  };
}

export interface PlanningView {
  from: string;
  to: string;
  generatedAt: string | null;
  availability: { start: string; end: string }[];
  sessions: StudySession[];
}

// ───────────── Référentiels ─────────────
export interface GlossaryTerm {
  slug: string;
  term: string;
  englishTerm: string | null;
  simpleDefinition: string;
  technicalDefinition: string;
  example: string | null;
  confusionNote: string | null;
  tags: string[];
  /** Module d'origine et parcours qui le suivent (slugs). */
  module: { slug: string; code: string; title: string; tracks: string[] } | null;
}

export type MementoBlock =
  | { type: 'code'; title: string | null; language: string; code: string; caption: string | null }
  | { type: 'text'; title?: string | null; content: string }
  | { type: 'list'; title?: string | null; note?: string | null; items: string[] }
  /** Fiche libellé / valeur (planches comptables). */
  | { type: 'definitions'; title: string | null; note: string | null; items: { label: string; value: string }[] }
  /** Schéma d'écriture comptable : lignes au débit puis au crédit. */
  | { type: 'journal'; title: string | null; note: string | null; entries: JournalLine[] };

export interface JournalLine {
  side: 'D' | 'C';
  account: string;
  label: string;
  /** Montant ou formule (texte DSL : {{secret:…}}, {{taux:…}}). */
  amount: string;
}

export interface MementoBoard {
  slug: string;
  position: number;
  title: string;
  description: string | null;
  tags: string[];
  linkedTracks: string[];
  linkedModules: string[];
  blocks: MementoBlock[];
  comparisonTable: TableData | null;
}

// --- Plan Comptable Général 2025 (GET /referentiels/pcg) ---

export interface PcgClass {
  number: number;
  title: string;
  statement: string;
  defaultSide: string;
  increasesOn: string;
  summary: string;
}

export interface PcgAccount {
  code: string;
  parentCode: string | null;
  level: number;
  label: string;
  classNumber: number;
  statement: string;
  category: string;
  normalBalance: string;
  isMandatory: boolean;
  keywords: string[];
  relatedCodes: string[];
  tip: string | null;
}

/** Compte supprimé par le règlement ANC n° 2022-06 et ses comptes de remplacement. */
export interface PcgDeprecated {
  oldCode: string;
  oldLabel: string;
  newCodes: string[];
  note: string | null;
}

export interface PcgReferentiel {
  classes: PcgClass[];
  accounts: PcgAccount[];
  deprecated: PcgDeprecated[];
}

export interface SearchResults {
  query: string;
  results: {
    tracks: { slug: string; title: string; level: string }[];
    modules: { slug: string; code: string; title: string; domain: string }[];
    courses: { slug: string; code: string; title: string; moduleSlug: string }[];
    glossary: { slug: string; term: string; simpleDefinition: string; tags: string[] }[];
    mementos: { slug: string; title: string; tags: string[] }[];
  };
}

export interface ImportRun {
  id: string;
  startedAt: string;
  finishedAt: string | null;
  mode: string;
  status: string;
  triggeredBy: string;
  stats: Record<string, Record<string, number>>;
  errorCount: number;
  warningCount: number;
  errors: { code: string; message: string; file?: string | null; slug?: string | null }[];
  warnings: { code: string; message: string; file?: string | null; slug?: string | null }[];
}
