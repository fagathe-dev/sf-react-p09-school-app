<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Command\ContentImportCommand;
use App\Service\Content\ContentImporter;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Charge tout le contenu (parcours, modules, chapitres, quiz, glossaire, mémentos)
 * depuis CONTENT_SOURCE_DIR, avec le même importeur que la commande app:content:sync.
 *
 * Mode tolérant : les anomalies du contenu sont affichées
 * en avertissements au lieu de bloquer le chargement. En production, l'import reste strict.
 */
final class ContentFixtures extends Fixture implements FixtureGroupInterface
{
    public function __construct(
        private readonly ContentImporter $importer,
        #[Autowire('%env(resolve:CONTENT_SOURCE_DIR)%')]
        private readonly string $contentSourceDir,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    public static function getGroups(): array
    {
        return ['content'];
    }

    public function load(ObjectManager $manager): void
    {
        $report = $this->importer->import($this->contentSourceDir, apply: true, strict: false, maxArchiveRatio: 1.0, triggeredBy: 'fixtures');

        $verbosity = 'test' === $this->environment ? OutputInterface::VERBOSITY_QUIET : OutputInterface::VERBOSITY_NORMAL;
        $io = new SymfonyStyle(new ArrayInput([]), new ConsoleOutput($verbosity));
        ContentImportCommand::printReport($io, $report, $this->contentSourceDir, true);

        if (!$report->isApplied()) {
            throw new \RuntimeException(\sprintf('Le chargement du contenu a échoué : %s', $report->getAbortReason() ?? 'raison inconnue'));
        }
    }
}
