<?php

declare(strict_types=1);

namespace App\Service\Profile;

use App\Dto\Profile\AccountDto;
use App\Dto\Profile\ChangePasswordDto;
use App\Service\Auth\UserPresenter;
use App\Service\Upload\UploadStorage;
use App\Entity\User;
use App\Exception\ApiException;
use App\Repository\UserRepository;
use Fagathe\CorePhp\Http\ResponseTrait;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Identité du compte (profil du LMS) : nom affiché, e-mail, avatar, mot de passe. */
final readonly class AccountService
{
    use ResponseTrait;

    public const string AVATAR_DIR = 'avatars';
    public const int AVATAR_MAX_BYTES = 2 * 1024 * 1024;
    /** Pas de SVG : un SVG servi depuis le domaine de l'API pourrait embarquer du script. */
    public const array AVATAR_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private UserRepository $userRepository,
        private UserPasswordHasherInterface $hasher,
        private UserPresenter $presenter,
        private UploadStorage $uploads,
    ) {
    }

    public function view(User $user): object
    {
        return $this->sendJson($this->presenter->view($user));
    }

    public function update(User $user, AccountDto $dto): object
    {
        if (null !== $dto->displayName) {
            $user->setDisplayName(trim($dto->displayName));
        }
        if (null !== $dto->email && '' !== trim($dto->email)) {
            $email = User::normalizeEmail($dto->email);
            $owner = $this->userRepository->findOneByEmail($email);
            if (null !== $owner && !$owner->getId()->equals($user->getId())) {
                throw new ApiException('Un compte existe déjà avec cette adresse e-mail.', Response::HTTP_CONFLICT, 'email_taken');
            }
            if ($email !== $user->getEmail()) {
                $user->setEmail($email);
            }
        }
        $this->userRepository->save($user);

        return $this->sendJson($this->presenter->view($user));
    }

    /** Remplace l'avatar (JPEG, PNG ou WebP, 2 Mo max) : l'ancien fichier est supprimé. */
    public function updateAvatar(User $user, UploadedFile $file): object
    {
        $previous = $user->getAvatarPath();
        $user->setAvatarPath($this->uploads->store($file, self::AVATAR_DIR, self::AVATAR_MIME_TYPES, self::AVATAR_MAX_BYTES));
        $this->userRepository->save($user);
        $this->uploads->delete($previous);

        return $this->sendJson($this->presenter->view($user));
    }

    public function deleteAvatar(User $user): object
    {
        $previous = $user->getAvatarPath();
        $user->setAvatarPath(null);
        $this->userRepository->save($user);
        $this->uploads->delete($previous);

        return $this->sendJson($this->presenter->view($user));
    }

    public function changePassword(User $user, ChangePasswordDto $dto): object
    {
        if (!$this->hasher->isPasswordValid($user, $dto->currentPassword)) {
            throw new ApiException('Mot de passe actuel incorrect.', Response::HTTP_BAD_REQUEST, 'invalid_password');
        }
        $user->setPassword($this->hasher->hashPassword($user, $dto->newPassword));
        $this->userRepository->save($user);

        return $this->sendJson(['message' => 'Mot de passe modifié.']);
    }
}
