<?php

declare(strict_types=1);

namespace App\Service\Referentiel;

use App\Entity\BaremeTable;
use App\Entity\GlossaryTerm;
use App\Entity\MementoBoard;
use App\Entity\PcgAccount;
use App\Entity\PcgClass;
use App\Entity\PcgDeprecatedAccount;
use App\Repository\BaremeRateRepository;
use App\Repository\BaremeSetRepository;
use App\Repository\BaremeTableRepository;
use App\Repository\GlossaryTermRepository;
use App\Repository\MementoBoardRepository;
use App\Repository\PcgAccountRepository;
use App\Repository\PcgClassRepository;
use App\Repository\PcgDeprecatedAccountRepository;
use App\Repository\TrackModuleRepository;
use Fagathe\CorePhp\Http\ResponseTrait;

/**
 * Référentiels des outils compagnons : glossaire technique et Mémentos & Antisèches.
 * Servis en entier (petits volumes) puis mis en cache côté client : recherche et filtrage locaux possibles,
 * filtres serveur par tag / parcours / module pour le tiroir latéral du cours.
 */
final readonly class ReferentielService
{
    use ResponseTrait;

    private const array CACHE_HEADERS = ['Cache-Control' => 'private, max-age=3600'];

    public function __construct(
        private GlossaryTermRepository $glossaryRepository,
        private MementoBoardRepository $mementoRepository,
        private TrackModuleRepository $trackModuleRepository,
        private PcgClassRepository $classRepository,
        private PcgAccountRepository $accountRepository,
        private PcgDeprecatedAccountRepository $deprecatedRepository,
        private BaremeSetRepository $baremeSetRepository,
        private BaremeRateRepository $baremeRateRepository,
        private BaremeTableRepository $baremeTableRepository,
    ) {
    }

    /**
     * Plan Comptable Général (PCG 2025) servi en entier une fois : explorateur, autocomplétion des comptes de
     * l'Atelier et pastilles {{pcg:…}} des cours, sans appel serveur à chaque frappe.
     */
    public function pcg(): object
    {
        return $this->sendJson([
            'classes' => array_map(static fn (PcgClass $c): array => [
                'number' => $c->getNumber(),
                'title' => $c->getTitle(),
                'statement' => $c->getStatement(),
                'defaultSide' => $c->getDefaultSide(),
                'increasesOn' => $c->getIncreasesOn(),
                'summary' => $c->getSummary(),
            ], $this->classRepository->findBy(['isActive' => true], ['position' => 'ASC'])),
            'accounts' => array_map(static fn (PcgAccount $a): array => [
                'code' => $a->getCode(),
                'parentCode' => $a->getParentCode(),
                'level' => $a->getLevel(),
                'label' => $a->getLabel(),
                'classNumber' => $a->getClassNumber(),
                'statement' => $a->getStatement(),
                'category' => $a->getCategory(),
                'normalBalance' => $a->getNormalBalance(),
                'isMandatory' => $a->isMandatory(),
                'keywords' => $a->getKeywords(),
                'relatedCodes' => $a->getRelatedCodes(),
                'tip' => $a->getTip(),
            ], $this->accountRepository->findActiveOrdered()),
            'deprecated' => array_map(static fn (PcgDeprecatedAccount $d): array => [
                'oldCode' => $d->getOldCode(),
                'oldLabel' => $d->getOldLabel(),
                'newCodes' => $d->getNewCodes(),
                'note' => $d->getNote(),
            ], $this->deprecatedRepository->findBy(['isActive' => true])),
        ], headers: self::CACHE_HEADERS);
    }

    /** Barèmes fiscaux et sociaux en vigueur : taux (alias résolus) et tableaux par tranches. */
    public function currentBaremes(): object
    {
        $set = $this->baremeSetRepository->findCurrent();
        if (null === $set) {
            return $this->sendJson(['year' => null, 'lastUpdated' => null, 'sourceNotes' => null, 'rates' => (object) [], 'tables' => []], headers: self::CACHE_HEADERS);
        }

        $all = $this->baremeRateRepository->findActiveBySet($set);
        $rates = [];
        foreach ($all as $rate) {
            if (null === $rate->getAliasOf()) {
                $rates[$rate->getRateKey()] = [
                    'value' => $rate->getValue(),
                    'unit' => $rate->getUnit(),
                    'label' => $rate->getLabel(),
                    'legalRef' => $rate->getLegalRef(),
                    'notes' => $rate->getNotes(),
                    'decimals' => $rate->getDecimals(),
                ];
            }
        }
        foreach ($all as $rate) {
            if (null !== $rate->getAliasOf() && isset($rates[$rate->getAliasOf()])) {
                $rates[$rate->getRateKey()] = $rates[$rate->getAliasOf()];
            }
        }

        return $this->sendJson([
            'year' => $set->getEffectiveYear(),
            'lastUpdated' => $set->getLastUpdated()?->format('Y-m-d'),
            'sourceNotes' => $set->getSourceNotes(),
            'rates' => (object) $rates,
            'tables' => array_map(static fn (BaremeTable $t): array => [
                'key' => $t->getTableKey(),
                'label' => $t->getLabel(),
                'unit' => $t->getUnit(),
                'legalRef' => $t->getLegalRef(),
                'brackets' => $t->getBrackets(),
            ], $this->baremeTableRepository->findBy(['baremeSet' => $set, 'isActive' => true], ['position' => 'ASC'])),
        ], headers: self::CACHE_HEADERS);
    }

    public function glossary(?string $tag = null): object
    {
        $terms = $this->glossaryRepository->findBy(['isActive' => true], ['slug' => 'ASC']);
        if (null !== $tag && '' !== $tag) {
            $terms = array_values(array_filter($terms, static fn (GlossaryTerm $t): bool => self::hasTag($t->getTags(), $tag)));
        }

        // Parcours de chaque module (une seule requête) : filtre « par parcours » de la page Glossaire.
        $tracksByModule = [];
        foreach ($this->trackModuleRepository->findActiveOrdered() as $link) {
            $tracksByModule[$link->getModule()->getSlug()][] = $link->getTrack()->getSlug();
        }

        return $this->sendJson(array_map(static fn (GlossaryTerm $t): array => [
            'slug' => $t->getSlug(),
            'term' => $t->getTerm(),
            'englishTerm' => $t->getEnglishTerm(),
            'simpleDefinition' => $t->getSimpleDefinition(),
            'technicalDefinition' => $t->getTechnicalDefinition(),
            'example' => $t->getExample(),
            'confusionNote' => $t->getConfusionNote(),
            'tags' => $t->getTags(),
            'module' => null === $t->getModule() ? null : [
                'slug' => $t->getModule()->getSlug(),
                'code' => $t->getModule()->getCode(),
                'title' => $t->getModule()->getTitle(),
                'tracks' => $tracksByModule[$t->getModule()->getSlug()] ?? [],
            ],
        ], $terms), headers: self::CACHE_HEADERS);
    }

    /**
     * Planches du mémento, filtrables :
     * - `tag`    : domaine (SQL, Pandas, DAX, VBA, Agile, BPMN, Stats…), insensible à la casse ;
     * - `track`  : planches liées au parcours, ou à l'un de ses modules, ou transversales (sans liaison) ;
     * - `module` : planches liées au module, ou transversales.
     */
    public function mementos(?string $tag = null, ?string $track = null, ?string $module = null): object
    {
        $trackModules = [];
        if (null !== $track && '' !== $track) {
            foreach ($this->trackModuleRepository->findActiveOrdered() as $link) {
                if ($link->getTrack()->getSlug() === $track) {
                    $trackModules[] = $link->getModule()->getSlug();
                }
            }
        }

        $boards = array_filter(
            $this->mementoRepository->findBy(['isActive' => true], ['position' => 'ASC']),
            static function (MementoBoard $b) use ($tag, $track, $module, $trackModules): bool {
                if (null !== $tag && '' !== $tag && !self::hasTag($b->getTags(), $tag)) {
                    return false;
                }
                $transversal = [] === $b->getLinkedTrackSlugs() && [] === $b->getLinkedModuleSlugs();
                if (null !== $track && '' !== $track && !$transversal
                    && !\in_array($track, $b->getLinkedTrackSlugs(), true)
                    && [] === array_intersect($trackModules, $b->getLinkedModuleSlugs())) {
                    return false;
                }

                return null === $module || '' === $module || $transversal || \in_array($module, $b->getLinkedModuleSlugs(), true);
            },
        );

        return $this->sendJson(array_values(array_map(static fn (MementoBoard $b): array => [
            'slug' => $b->getSlug(),
            'position' => $b->getPosition(),
            'title' => $b->getTitle(),
            'description' => $b->getDescription(),
            'tags' => $b->getTags(),
            'linkedTracks' => $b->getLinkedTrackSlugs(),
            'linkedModules' => $b->getLinkedModuleSlugs(),
            'blocks' => $b->getBlocks(),
            'comparisonTable' => $b->getComparisonTable(),
        ], $boards)), headers: self::CACHE_HEADERS);
    }

    /** Tags distincts du glossaire et du mémento (pastilles de filtre du LMS). */
    public function tags(): object
    {
        $tags = [];
        foreach ($this->mementoRepository->findBy(['isActive' => true]) as $board) {
            foreach ($board->getTags() as $tag) {
                $tags[mb_strtolower($tag)] ??= $tag;
            }
        }
        foreach ($this->glossaryRepository->findBy(['isActive' => true]) as $term) {
            foreach ($term->getTags() as $tag) {
                $tags[mb_strtolower($tag)] ??= $tag;
            }
        }
        ksort($tags);

        return $this->sendJson(array_values($tags), headers: self::CACHE_HEADERS);
    }

    /** @param list<string> $tags */
    private static function hasTag(array $tags, string $tag): bool
    {
        $needle = mb_strtolower($tag);

        return array_any($tags, static fn (string $t): bool => mb_strtolower($t) === $needle);
    }
}
