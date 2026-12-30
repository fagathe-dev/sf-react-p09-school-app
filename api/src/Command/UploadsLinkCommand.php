<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Upload\UploadStorage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Crée le dossier uploads/ (racine de l'API) et le lien symbolique public/uploads → uploads/,
 * pour que le serveur web serve les fichiers comme s'ils étaient dans public/uploads/.
 * Idempotent : lancé par `composer install` (auto-scripts) et par le déploiement.
 * Sous Windows sans droit de créer un lien symbolique, une jonction NTFS est utilisée.
 */
#[AsCommand(name: 'app:uploads:link', description: 'Crée uploads/ et le lien symbolique public/uploads vers ce dossier')]
final class UploadsLinkCommand
{
    public function __construct(
        private readonly UploadStorage $storage,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $fs = new Filesystem();
        $target = $this->storage->uploadsDir();
        $link = $this->projectDir . '/public/' . UploadStorage::PUBLIC_PREFIX;
        $fs->mkdir($target);

        if (false !== realpath($link) && realpath($link) === realpath($target)) {
            $io->success(\sprintf('Lien déjà en place : public/%s → %s', UploadStorage::PUBLIC_PREFIX, $target));

            return Command::SUCCESS;
        }
        // Lien (ou jonction Windows) vers une autre cible : remplacé ; vrai dossier : on ne touche à rien
        if (is_link($link) || false !== @readlink($link)) {
            '\\' === \DIRECTORY_SEPARATOR ? @rmdir($link) || @unlink($link) : $fs->remove($link);
        } elseif (file_exists($link)) {
            $io->error(\sprintf('%s existe déjà et n\'est pas un lien : déplacez son contenu dans %s puis relancez.', $link, $target));

            return Command::FAILURE;
        }

        // Cible relative si possible (déplacement du projet sans casser le lien)
        $relative = rtrim($fs->makePathRelative($target, \dirname($link)), '/');
        if (!@symlink($relative, $link) && '\\' === \DIRECTORY_SEPARATOR) {
            exec(\sprintf('mklink /J %s %s', escapeshellarg(str_replace('/', '\\', $link)), escapeshellarg(str_replace('/', '\\', $target))), $out, $code);
        }
        if (!file_exists($link) || realpath($link) !== realpath($target)) {
            $io->error(\sprintf('Impossible de créer le lien %s → %s.', $link, $target));

            return Command::FAILURE;
        }
        $io->success(\sprintf('Lien créé : public/%s → %s', UploadStorage::PUBLIC_PREFIX, $target));

        return Command::SUCCESS;
    }
}
