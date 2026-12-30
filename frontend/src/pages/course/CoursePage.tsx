import { useMemo, useState } from 'react';
import { Badge, Button, Card, TabContent, TabList, Tabs, TabTrigger } from 'core-react/ui';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { Icon, type IconName } from '@/components/Icon';
import { AutoTestContext, type AutoTestState, RichText } from '@/components/RichText';
import { AccessBadge, Alert, PageError, PageHeader, Spinner } from '@/components/ui';
import { useAsync } from '@/hooks/useAsync';
import { getErrorMessage } from '@/http/apiError';
import { fetchCourse, markRead } from '@/services/learning.api';
import { useDrawerStore } from '@/stores/drawer.store';
import { useTestModeStore } from '@/stores/testMode.store';
import { CourseIntroduction, CourseSectionView, ExerciseCard } from './CourseContent';
import { MementoTab } from './MementoTab';
import { QuizTab } from './QuizTab';
import { TpTab } from './TpTab';
import { formatDate, plainText } from '@/utils/format';
import { sectionAnchor } from './anchors';

type TabKey = 'cours' | 'auto-test' | 'memento' | 'quiz' | 'tp';

const TABS: { key: TabKey; label: string; icon: IconName }[] = [
  { key: 'cours', label: 'Cours', icon: 'book' },
  { key: 'auto-test', label: 'Auto-Test', icon: 'eyeOff' },
  { key: 'memento', label: 'Mémento', icon: 'memo' },
  { key: 'quiz', label: "Quiz d'audit", icon: 'target' },
  { key: 'tp', label: 'TP Hors-Appli', icon: 'tool' },
];

export const CoursePage = () => {
  const { slug = '' } = useParams();
  const [params, setParams] = useSearchParams();
  const testMode = useTestModeStore((s) => s.enabled);
  const openTerm = useDrawerStore((s) => s.openTerm);
  const { data: course, setData, error, loading, reload } = useAsync(() => fetchCourse(slug), [slug, testMode]);
  const [autoTest, setAutoTest] = useState<AutoTestState>({ enabled: true, revealAll: false, version: 0 });
  const [saving, setSaving] = useState<'course' | 'synthesis' | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);

  const hasTp = Boolean(course?.practice.off_app_tp);
  const tabs = useMemo(() => TABS.filter((t) => t.key !== 'tp' || hasTp), [hasTp]);
  const requested = params.get('tab') as TabKey | null;
  const tab: TabKey = requested && tabs.some((t) => t.key === requested) ? requested : 'cours';

  const selectTab = (key: TabKey) => {
    setParams(key === 'cours' ? {} : { tab: key }, { replace: true });
    window.scrollTo({ top: 0 });
  };

  const read = async (kind: 'course' | 'synthesis') => {
    if (!course) return;
    setSaving(kind);
    setSaveError(null);
    try {
      const progress = await markRead(course.slug, kind);
      setData({ ...course, progress });
    } catch (err) {
      setSaveError(getErrorMessage(err, 'Lecture non enregistrée.'));
    } finally {
      setSaving(null);
    }
  };

  if (loading && !course) return <Spinner label="Chargement du chapitre…" />;
  if (error || !course) {
    return (
      <div className="stack">
        <PageError message={error ?? 'Chapitre introuvable.'} onRetry={reload} />
        <div className="text-center">
          <Button href="/parcours" $variant="outline">
            <Icon name="arrowLeft" size={16} /> Retour aux parcours
          </Button>
        </div>
      </div>
    );
  }

  const { navigation } = course;

  return (
    <>
      <PageHeader
        crumbs={
          <>
            <Link to="/parcours">Parcours</Link>
            <span className="breadcrumb-sep">/</span>
            <Link to={`/modules/${course.module.slug}`}>
              <RichText text={course.module.title} />
            </Link>
            <span className="breadcrumb-sep">/</span>
            <span className="text-mono">{course.code}</span>
          </>
        }
        eyebrow={
          <span className="row">
            <span className="text-mono">{course.code}</span>
            <span>· {course.introduction.duration_label || `${course.durationMinutes} min`}</span>
            {course.tracks.map((t) => (
              <Badge key={t.slug} $variant="neutral" $pill>
                {t.title}
              </Badge>
            ))}
          </span>
        }
        title={<RichText text={course.title} />}
        actions={<AccessBadge access={course.progress.access} />}
      />

      <Tabs value={tab} onValueChange={(value) => selectTab(value as TabKey)}>
        <TabList aria-label="Contenu du chapitre">
          {tabs.map((t) => (
            <TabTrigger key={t.key} value={t.key}>
              <Icon name={t.icon} size={16} /> {t.label}
            </TabTrigger>
          ))}
        </TabList>

        {saveError && (
          <div className="mt-2">
            <Alert variant="danger" onClose={() => setSaveError(null)}>
              {saveError}
            </Alert>
          </div>
        )}

        <div className="course-layout">
          <div className="stack">
            <TabContent value="cours" className="course-tab stack">
              <AutoTestContext.Provider value={{ enabled: false, revealAll: true, version: 0 }}>
                <CourseIntroduction course={course} />
                {course.sections.map((s) => (
                  <CourseSectionView key={s.id} section={s} />
                ))}
                <div className="row row-between">
                  <span className="text-small text-muted">
                    {course.progress.courseReadAt ? `Cours lu le ${formatDate(course.progress.courseReadAt, { dateStyle: 'medium', timeStyle: 'short' })}.` : 'Cours pas encore marqué comme lu.'}
                  </span>
                  <Button $loading={saving === 'course'} disabled={saving !== null} onClick={() => void read('course')}>
                    <Icon name="check" size={16} /> J'ai lu le cours
                  </Button>
                </div>
              </AutoTestContext.Provider>
            </TabContent>

            <TabContent value="auto-test" className="course-tab stack">
              <AutoTestContext.Provider value={autoTest}>
                <div className="autotest-bar">
                  <Icon name="eyeOff" size={18} />
                  <span>
                    <strong>Auto-Test</strong> : les notions clés sont masquées. Retrouvez-les de mémoire, puis cliquez pour vérifier.
                  </span>
                  <Button $variant="outline" className="autotest-toggle" onClick={() => setAutoTest((s) => ({ ...s, revealAll: !s.revealAll }))}>
                    <Icon name={autoTest.revealAll ? 'eyeOff' : 'eye'} size={14} /> {autoTest.revealAll ? 'Tout masquer' : 'Tout révéler'}
                  </Button>
                  <Button $variant="ghost" onClick={() => setAutoTest((s) => ({ enabled: true, revealAll: false, version: s.version + 1 }))}>
                    <Icon name="refresh" size={14} /> Recommencer
                  </Button>
                </div>
                {course.sections.map((s) => (
                  <CourseSectionView key={s.id} section={s} />
                ))}
                {course.practice.exercises.length > 0 && (
                  <>
                    <h2 className="mt-2">Exercices d'application</h2>
                    {course.practice.exercises.map((ex, i) => (
                      <ExerciseCard key={ex.slug ?? i} exercise={ex} />
                    ))}
                  </>
                )}
              </AutoTestContext.Provider>
            </TabContent>

            <TabContent value="memento" className="course-tab">
              <MementoTab course={course} saving={saving === 'synthesis'} onMarkRead={() => void read('synthesis')} />
            </TabContent>
            <TabContent value="quiz" className="course-tab">
              <QuizTab course={course} />
            </TabContent>
            {course.practice.off_app_tp && (
              <TabContent value="tp" className="course-tab">
                <TpTab tp={course.practice.off_app_tp} />
              </TabContent>
            )}

            <nav className="row row-between mt-2" aria-label="Chapitres voisins">
              {navigation.previous ? (
                <Button href={`/cours/${navigation.previous.slug}`} $variant="ghost" className="chapter-nav">
                  <Icon name="arrowLeft" size={16} /> <RichText text={navigation.previous.title} />
                </Button>
              ) : (
                <span />
              )}
              {navigation.next &&
                (navigation.next.access === 'locked' ? (
                  <Button $variant="ghost" className="chapter-nav" disabled aria-label="Chapitre suivant verrouillé : validez ce chapitre pour le débloquer">
                    <Icon name="lock" size={16} /> <RichText text={navigation.next.title} />
                  </Button>
                ) : (
                  <Button href={`/cours/${navigation.next.slug}`} $variant="ghost" className="chapter-nav">
                    <RichText text={navigation.next.title} /> <Icon name="arrowRight" size={16} />
                  </Button>
                ))}
            </nav>
          </div>

          <aside className="course-aside">
            {(tab === 'cours' || tab === 'auto-test') && course.sections.length > 0 && (
              <Card $elevation="none" className="card">
                <Card.Body>
                  <h3>Sommaire</h3>
                  <ul className="toc">
                    {course.sections.map((s) => (
                      <li key={s.id}>
                        <a href={`#${sectionAnchor(s.id)}`}>
                          <RichText text={s.title} />
                        </a>
                      </li>
                    ))}
                  </ul>
                </Card.Body>
              </Card>
            )}
            {course.glossary.length > 0 && (
              <Card $elevation="none" className="card">
                <Card.Body className="stack stack-sm">
                  <h3>Glossaire du chapitre</h3>
                  <ul className="term-list">
                    {course.glossary.map((g) => (
                      <li key={g.slug}>
                        <button type="button" className="term-link" onClick={() => openTerm(g.slug)}>
                          {plainText(g.term)}
                        </button>
                      </li>
                    ))}
                  </ul>
                </Card.Body>
              </Card>
            )}
            {course.module.tools.length > 0 && (
              <Card $elevation="none" className="card">
                <Card.Body className="stack stack-sm">
                  <h3>Outils du module</h3>
                  <div className="tool-list">
                    {course.module.tools.map((tool) => (
                      <span key={tool} className="tool-chip">
                        {tool}
                      </span>
                    ))}
                  </div>
                </Card.Body>
              </Card>
            )}
            {course.sourceReference && <p className="text-xs text-muted">Source : {course.sourceReference}</p>}
          </aside>
        </div>
      </Tabs>
    </>
  );};
