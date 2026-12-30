<?php

declare(strict_types=1);

namespace App\Service\Content;

use App\Entity\AbstractContentEntity;
use App\Entity\BaremeRate;
use App\Entity\BaremeSet;
use App\Entity\BaremeTable;
use App\Entity\ContentImportRun;
use App\Entity\Course;
use App\Entity\GlossaryTerm;
use App\Entity\LearningModule;
use App\Entity\MementoBoard;
use App\Entity\PcgAccount;
use App\Entity\PcgClass;
use App\Entity\PcgDeprecatedAccount;
use App\Entity\Question;
use App\Entity\Quiz;
use App\Entity\Track;
use App\Entity\TrackModule;
use App\Service\Content\Normalizer\ContentNormalizerInterface;
use App\Service\Content\Normalizer\TracksNormalizer;
use App\Service\Content\Validation\ContentValidator;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\Enum\LoggerLevelEnum;
use Fagathe\CorePhp\Trait\LoggerTrait;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Import idempotent du contenu (dossier JSON → base), par slug + empreinte SHA-256 :
 * tracks*.json (parcours + liaisons), mod-<slug>.json (module, chapitres, quiz), fichiers d'UE des diplômes comptables
 * (bts/, dcg/, dscg/ : une partie d'UE = un module), mementos.json, référentiels PCG 2025 et barèmes fiscaux et sociaux.
 *
 * Garanties : l'id d'un contenu ne change jamais (UPDATE en place), aucun DELETE (archivage),
 * validation complète avant écriture, écriture dans une transaction unique (rollback en cas d'erreur),
 * garde-fou contre l'archivage massif. Le mode « essai » exécute tout puis annule la transaction.
 */
final class ContentImporter
{
    use LoggerTrait;

    /** Ordre topologique d'écriture (un parent avant ses enfants). */
    public const array WRITE_ORDER = [
        BaremeSet::class,
        BaremeRate::class,
        BaremeTable::class,
        PcgClass::class,
        PcgAccount::class,
        PcgDeprecatedAccount::class,
        Track::class,
        LearningModule::class,
        TrackModule::class,
        GlossaryTerm::class,
        Course::class,
        Quiz::class,
        Question::class,
        MementoBoard::class,
    ];

    /** @var list<ContentNormalizerInterface> */
    private array $normalizers;

    /** @param iterable<ContentNormalizerInterface> $normalizers */
    public function __construct(
        #[AutowireIterator('app.content_normalizer')]
        iterable $normalizers,
        private readonly ContentSourceReader $sourceReader,
        private readonly ContentValidator $validator,
        private readonly ContentHasher $hasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly float $maxArchiveRatio,
    ) {
        $this->normalizers = [...$normalizers];
    }

    /**
     * @param bool $apply  false = essai (tout est exécuté puis annulé)
     * @param bool $strict false = les erreurs de contenu deviennent des avertissements (fixtures de développement)
     */
    public function import(string $sourceDir, bool $apply, bool $strict = true, ?float $maxArchiveRatio = null, string $triggeredBy = 'cli'): ImportReport
    {
        $startedAt = new \DateTimeImmutable();
        $report = new ImportReport();
        self::raiseMemoryLimit();

        $records = $this->collect($sourceDir, $report);
        $this->validator->validate($records, $report);

        if (!$strict) {
            $report->demoteErrorsToWarnings();
        }
        if ($report->hasErrors()) {
            $report->abort('Contenu invalide : aucune écriture.');
            $this->recordRun($report, $startedAt, $sourceDir, $apply, $triggeredBy, 'failed');

            return $report;
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $this->write($records, $report, $maxArchiveRatio ?? $this->maxArchiveRatio);
            $this->entityManager->flush();
            if ($apply && null === $report->getAbortReason()) {
                $connection->commit();
                $report->markApplied();
            } else {
                $connection->rollBack();
                $this->entityManager->clear();
            }
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $this->entityManager->clear();
            $report->error('IMPORT_TECHNICAL_ERROR', $e->getMessage());
            $report->abort('Erreur technique : transaction annulée.');
            $this->generateLog(LoggerLevelEnum::Critical, ['message' => 'Import de contenu en échec', 'exception' => $e->getMessage()], ['action' => 'content.import.error']);
        }

        $status = $report->isApplied() ? 'success' : (null !== $report->getAbortReason() ? 'failed' : 'dry_run');
        $this->recordRun($report, $startedAt, $sourceDir, $apply, $triggeredBy, $status);

        return $report;
    }

    /**
     * Lecture et normalisation de tous les fichiers, regroupés par type d'entité, glossaire dédoublonné.
     *
     * @return array<class-string<AbstractContentEntity>, list<ContentRecord>>
     */
    private function collect(string $sourceDir, ImportReport $report): array
    {
        $records = [];
        $hasTracks = false;
        $manifestFiles = [];
        foreach ($this->sourceReader->read($sourceDir, $report) as $document) {
            $normalizer = $this->normalizerFor($document['data']);
            if (null === $normalizer) {
                $report->warning('FILE_UNKNOWN_KIND', 'Type de fichier non reconnu (ni tracks, ni module_slug, ni ue_slug, ni boards, ni référentiel PCG / barèmes) : ignoré.', $document['path']);
                continue;
            }
            if ($normalizer instanceof TracksNormalizer) {
                $hasTracks = true;
                $manifestFiles[$document['path']] = true;
            }
            foreach ($normalizer->normalize($document['data'], $document['path'], $report) as $record) {
                $records[$record->class][] = $record;
            }
        }
        if (!$hasTracks && [] !== ($records[LearningModule::class] ?? [])) {
            $report->warning('TRACKS_MANIFEST_MISSING', 'tracks.json absent : les modules sont importés sans être rattachés à un parcours.');
        }

        // Slugs en double : glossaire dédoublonné si identique, conflit sinon ; ailleurs, erreur
        foreach ($records as $class => $list) {
            $kept = [];
            foreach ($list as $record) {
                if ('' === $record->slug) {
                    $report->error('SLUG_EMPTY', \sprintf('%s sans slug.', $record->shortClass()), $record->sourceFile);
                    continue;
                }
                if (!isset($kept[$record->slug])) {
                    $kept[$record->slug] = $record;
                    continue;
                }
                // Liaison parcours ↔ module déclarée à la fois dans tracks.json et dans le module : tracks.json prévaut
                if (TrackModule::class === $class && (isset($manifestFiles[$record->sourceFile]) xor isset($manifestFiles[$kept[$record->slug]->sourceFile]))) {
                    if (isset($manifestFiles[$record->sourceFile])) {
                        $kept[$record->slug] = $record;
                    }
                    continue;
                }
                // Même terme défini à l'identique dans deux chapitres (même de modules différents) : fusionné sans erreur
                if (GlossaryTerm::class === $class && $this->hasher->canonicalJson($kept[$record->slug]->fields) === $this->hasher->canonicalJson($record->fields)) {
                    continue;
                }
                $message = \sprintf('Slug « %s » défini deux fois avec un contenu différent (%s, %s) : la première définition est conservée.', $record->slug, $kept[$record->slug]->sourceFile, $record->sourceFile);
                // Le glossaire est commun à tous les modules : un terme repris avec une autre formulation n'est
                // qu'un avertissement (première définition conservée) ; tout autre doublon de slug bloque l'import.
                if (GlossaryTerm::class === $class) {
                    $report->warning('GLOSSARY_SLUG_CONFLICT', $message, $record->sourceFile, $record->slug);
                } else {
                    $report->error('SLUG_DUPLICATE', $message, $record->sourceFile, $record->slug);
                }
            }
            $records[$class] = array_values($kept);
        }

        return $records;
    }

    /**
     * Lot complet (modules Data, UE BTS / DCG / DSCG, PCG, barèmes : plusieurs milliers d'entités tenues dans une
     * transaction unique) : la limite mémoire est portée à IMPORT_MEMORY_LIMIT si elle est plus basse.
     */
    private static function raiseMemoryLimit(): void
    {
        $current = trim((string) ini_get('memory_limit'));
        if ('-1' === $current) {
            return;
        }
        $bytes = (int) $current * match (strtolower(substr($current, -1))) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        };
        if ($bytes < self::IMPORT_MEMORY_LIMIT_BYTES) {
            ini_set('memory_limit', self::IMPORT_MEMORY_LIMIT);
        }
    }

    private const string IMPORT_MEMORY_LIMIT = '1024M';
    private const int IMPORT_MEMORY_LIMIT_BYTES = 1024 ** 3;

    /** @param array<string, mixed> $data */
    private function normalizerFor(array $data): ?ContentNormalizerInterface
    {
        foreach ($this->normalizers as $normalizer) {
            if ($normalizer->supports($data)) {
                return $normalizer;
            }
        }

        return null;
    }

    /** @param array<class-string<AbstractContentEntity>, list<ContentRecord>> $records */
    private function write(array $records, ImportReport $report, float $maxArchiveRatio): void
    {
        $now = new \DateTimeImmutable();
        /** @var array<class-string, array<string, AbstractContentEntity>> $entities */
        $entities = [];

        foreach (self::WRITE_ORDER as $class) {
            $list = $records[$class] ?? [];
            $short = (new \ReflectionClass($class))->getShortName();
            /** @var list<AbstractContentEntity> $existingList */
            $existingList = $this->entityManager->getRepository($class)->findAll();
            $existing = [];
            $activeCount = 0;
            foreach ($existingList as $entity) {
                $existing[$entity->getSlug()] = $entity;
                $activeCount += $entity->isActive() ? 1 : 0;
            }
            $entities[$class] = $existing;

            // Import partiel : un type absent du lot n'est ni modifié ni archivé
            if ([] === $list) {
                continue;
            }

            usort($list, static fn (ContentRecord $a, ContentRecord $b): int => $a->position <=> $b->position);
            $seen = [];
            foreach ($list as $record) {
                $hash = $this->hasher->hash($record);
                $entity = $existing[$record->slug] ?? null;
                $action = 'updated';

                if (null === $entity) {
                    foreach ($record->previousSlugs as $previous) {
                        if (isset($existing[$previous]) && !isset($seen[$previous])) {
                            $entity = $existing[$previous];
                            $seen[$previous] = true;
                            $entity->renameSlug($record->slug);
                            $report->warning('SLUG_RENAMED', \sprintf('Slug renommé : %s → %s (id conservé).', $previous, $record->slug), $record->sourceFile, $record->slug);
                            break;
                        }
                    }
                }

                if (null === $entity) {
                    $entity = new $class($record->slug);
                    $this->entityManager->persist($entity);
                    $action = 'inserted';
                } elseif (!$entity->isActive()) {
                    $entity->reactivate();
                    $action = 'reactivated';
                } elseif ($entity->getContentHash() === $hash) {
                    $seen[$record->slug] = true;
                    $entities[$class][$record->slug] = $entity;
                    $report->count($short, 'unchanged');
                    continue;
                }

                $fields = $record->fields;
                $fields['@relations'] = $this->resolveRelations($record, $entities, $report);
                $entity->applyContent($fields);
                $entity->setPosition($record->position)
                    ->setContentHash($hash)
                    ->setContentUpdatedAt(null !== $record->contentUpdatedAt ? (\DateTimeImmutable::createFromFormat('!Y-m-d', $record->contentUpdatedAt) ?: null) : null);
                if ('inserted' !== $action) {
                    $entity->touch($now);
                }

                $seen[$record->slug] = true;
                $entities[$class][$record->slug] = $entity;
                $report->count($short, $action);
            }

            // Archivage doux de ce qui a disparu du dossier de contenu (jamais de DELETE)
            $archived = 0;
            foreach ($existing as $slug => $entity) {
                if ($entity->isActive() && !isset($seen[$slug]) && !isset($seen[$entity->getSlug()])) {
                    $entity->archive($now);
                    ++$archived;
                }
            }
            if ($archived > 0) {
                $report->count($short, 'archived', $archived);
                if ($activeCount >= 10 && $archived / $activeCount > $maxArchiveRatio) {
                    $report->error('ARCHIVE_GUARD', \sprintf('%d %s sur %d seraient archivés (seuil %.0f %%) : dossier de contenu incomplet ?', $archived, $short, $activeCount, $maxArchiveRatio * 100));
                    $report->abort('Garde-fou d\'archivage déclenché.');
                }
            }

            $this->entityManager->flush();
        }

        $this->updateCurrentBaremeSet($entities[BaremeSet::class] ?? []);
    }

    /**
     * Jeu de barèmes courant : celui de l'année la plus récente encore active (servi aux nouvelles tentatives).
     *
     * @param array<string, AbstractContentEntity> $sets
     */
    private function updateCurrentBaremeSet(array $sets): void
    {
        $current = null;
        foreach ($sets as $set) {
            if ($set instanceof BaremeSet && $set->isActive() && (null === $current || $set->getEffectiveYear() > $current->getEffectiveYear())) {
                $current = $set;
            }
        }
        foreach ($sets as $set) {
            if ($set instanceof BaremeSet) {
                $set->setIsCurrent($set === $current);
            }
        }
        $this->entityManager->flush();
    }

    /**
     * @param array<class-string, array<string, AbstractContentEntity>> $entities
     *
     * @return array<string, AbstractContentEntity|list<AbstractContentEntity>|null>
     */
    private function resolveRelations(ContentRecord $record, array $entities, ImportReport $report): array
    {
        $resolved = [];
        foreach ($record->relations as $property => [$class, $target]) {
            if (null === $target) {
                $resolved[$property] = null;
                continue;
            }
            if (\is_array($target)) {
                $resolved[$property] = array_values(array_filter(array_map(static fn (string $slug): ?AbstractContentEntity => $entities[$class][$slug] ?? null, $target)));
                continue;
            }
            $entity = $entities[$class][$target] ?? null;
            if (null === $entity) {
                throw new \RuntimeException(\sprintf('%s « %s » : parent %s « %s » introuvable.', $record->shortClass(), $record->slug, $property, $target));
            }
            $resolved[$property] = $entity;
        }

        return $resolved;
    }

    private function recordRun(ImportReport $report, \DateTimeImmutable $startedAt, string $sourceDir, bool $apply, string $triggeredBy, string $status): void
    {
        try {
            $this->entityManager->persist(new ContentImportRun(
                $startedAt,
                new \DateTimeImmutable(),
                $apply ? 'apply' : 'dry_run',
                $status,
                $sourceDir,
                $triggeredBy,
                $report->getStats(),
                $report->getErrors(),
                $report->getWarnings(),
            ));
            $this->entityManager->flush();
        } catch (\Throwable) {
            // La trace de l'import ne doit jamais masquer son résultat
        }
        $this->generateLog(LoggerLevelEnum::Info, [
            'message' => 'Import de contenu terminé',
            'status' => $status,
            'writes' => $report->totalWrites(),
            'errors' => \count($report->getErrors()),
            'warnings' => \count($report->getWarnings()),
        ], ['action' => \sprintf('content.import.%s', $status)]);
    }
}
