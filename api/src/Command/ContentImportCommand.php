<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Content\ContentImporter;
use App\Service\Content\ImportReport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Import idempotent du contenu pédagogique (dossier data/ : tracks.json, mod-*.json, mementos.json).
 * Codes de sortie : 0 succès, 1 contenu invalide, 2 garde-fou déclenché, 3 erreur technique.
 */
#[AsCommand(name: 'app:content:import', aliases: ['app:content:sync'], description: 'Importe le contenu (parcours, modules, chapitres, quiz, mémentos) depuis le dossier data/')]
final class ContentImportCommand extends Command
{
    public const int EXIT_INVALID = 1;
    public const int EXIT_GUARD = 2;
    public const int EXIT_TECHNICAL = 3;

    public function __construct(
        private readonly ContentImporter $importer,
        #[Autowire('%env(resolve:CONTENT_SOURCE_DIR)%')]
        private readonly string $contentSourceDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'Dossier à importer (défaut : CONTENT_SOURCE_DIR)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Essai : tout est exécuté puis annulé (défaut)')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Écrit en base si aucune erreur bloquante')
            ->addOption('lenient', null, InputOption::VALUE_NONE, 'Rétrograde les erreurs de contenu en avertissements (développement uniquement)')
            ->addOption('allow-archive-ratio', null, InputOption::VALUE_REQUIRED, 'Part maximale d\'éléments archivés par type (ex. 0.1)')
            ->addOption('report', null, InputOption::VALUE_REQUIRED, 'Format du rapport : text ou json', 'text')
            ->addOption('triggered-by', null, InputOption::VALUE_REQUIRED, 'Origine : cli, deploy ou cron', 'cli');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $source = (string) ($input->getOption('source') ?: $this->contentSourceDir);
        $apply = (bool) $input->getOption('apply') && !$input->getOption('dry-run');
        $ratio = $input->getOption('allow-archive-ratio');

        $report = $this->importer->import(
            $source,
            $apply,
            !$input->getOption('lenient'),
            null !== $ratio ? (float) $ratio : null,
            (string) $input->getOption('triggered-by'),
        );

        if ('json' === $input->getOption('report')) {
            $output->writeln(json_encode([
                'applied' => $report->isApplied(),
                'abort_reason' => $report->getAbortReason(),
                'stats' => $report->getStats(),
                'errors' => $report->getErrors(),
                'warnings' => $report->getWarnings(),
            ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
        } else {
            self::printReport($io, $report, $source, $apply);
        }

        return self::exitCode($report);
    }

    public static function exitCode(ImportReport $report): int
    {
        foreach ($report->getErrors() as $error) {
            if ('IMPORT_TECHNICAL_ERROR' === $error['code']) {
                return self::EXIT_TECHNICAL;
            }
            if ('ARCHIVE_GUARD' === $error['code']) {
                return self::EXIT_GUARD;
            }
        }

        return $report->hasErrors() ? self::EXIT_INVALID : Command::SUCCESS;
    }

    public static function printReport(SymfonyStyle $io, ImportReport $report, string $source, bool $apply): void
    {
        $io->title(\sprintf('Import du contenu — %s', $apply ? 'application' : 'essai (aucune écriture conservée)'));
        $io->text('Source : ' . $source);

        $rows = [];
        foreach ($report->getStats() as $entity => $actions) {
            $rows[] = [$entity, $actions['inserted'] ?? 0, $actions['updated'] ?? 0, $actions['unchanged'] ?? 0, $actions['archived'] ?? 0, $actions['reactivated'] ?? 0];
        }
        if ([] !== $rows) {
            $io->table(['Entité', 'Insérés', 'Mis à jour', 'Inchangés', 'Archivés', 'Réactivés'], $rows);
        }

        foreach (['Erreurs' => false, 'Avertissements' => true] as $label => $warnings) {
            $byCode = $report->countByCode($warnings);
            if ([] === $byCode) {
                continue;
            }
            $io->section(\sprintf('%s (%d)', $label, array_sum($byCode)));
            $io->listing(array_map(static fn (string $code, int $n): string => \sprintf('%s × %d', $code, $n), array_keys($byCode), $byCode));
            $items = $warnings ? $report->getWarnings() : $report->getErrors();
            foreach (\array_slice($items, 0, $warnings ? 15 : 40) as $item) {
                $io->text(\sprintf('  %s %s  %s  %s', $warnings ? '!' : '✗', $item['code'], trim($item['file'] . ' ' . $item['slug']), $item['message']));
            }
            if (\count($items) > ($warnings ? 15 : 40)) {
                $io->text(\sprintf('  … %d autres (--report=json pour la liste complète)', \count($items) - ($warnings ? 15 : 40)));
            }
        }

        if (null !== $report->getAbortReason()) {
            $io->error($report->getAbortReason());
        } elseif ($report->isApplied()) {
            $io->success(\sprintf('Import appliqué : %d écriture(s).', $report->totalWrites()));
        } else {
            $io->note(\sprintf('Essai réussi : %d écriture(s) seraient faites. Relancer avec --apply.', $report->totalWrites()));
        }
    }
}
