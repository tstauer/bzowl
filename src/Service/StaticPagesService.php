<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\StaticPagesRepository;

final readonly class StaticPagesService
{
    public function __construct(private StaticPagesRepository $repository)
    {
    }

    public function getContent(string $path): string
    {
        $staticPage = $this->repository->findOneBy(['page' => $path]);
        if (!$staticPage) {
            return '';
        }

        return $staticPage->getContent();
    }
}
