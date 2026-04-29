<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

final readonly class AvatarManager
{
    public function __construct(
        private FilesystemOperator $avatarStorage,
        private SluggerInterface $slugger,
        private LoggerInterface $logger,
    ) {}

    public function uploadAvatar(UploadedFile $file, UserEntity|TeamEntity $entity): void
    {
        $originalFilename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeFilename = $this->slugger->slug($originalFilename)->toString();
        $newFilename = $safeFilename.'-'.uniqid('', true).'.'.$file->guessExtension();

        try {
            $this->avatarStorage->write(
                $newFilename,
                $file->getContent()
            );

            // Delete old if exists
            if ($entity->avatarFilename !== null) {
                try {
                    $this->avatarStorage->delete($entity->avatarFilename);
                } catch (\Throwable $e) {
                    $this->logger->warning('Failed to delete old avatar {filename}: {message}', [
                        'filename' => $entity->avatarFilename,
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            $entity->avatarFilename = $newFilename;
        } catch (\Throwable $e) {
            $this->logger->error('Failed to upload avatar: {message}', [
                'message' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to upload avatar.');
        }
    }

    public function removeAvatar(UserEntity|TeamEntity $entity): void
    {
        if ($entity->avatarFilename !== null) {
            try {
                $this->avatarStorage->delete($entity->avatarFilename);
            } catch (\Throwable $e) {
                $this->logger->warning('Failed to delete old avatar {filename}: {message}', [
                    'filename' => $entity->avatarFilename,
                    'message' => $e->getMessage(),
                ]);
            }
            $entity->avatarFilename = null;
        }
    }
}
