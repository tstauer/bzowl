<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Repository\PathRepository;

#[ORM\Entity(repositoryClass: PathRepository::class)]
#[ORM\Table(name: 'bzowl_cms_paths')]
#[ORM\Index(name: 'idx_request_path', columns: ['request_path'])]
class PathEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 256)]
    private string $requestPath = '/';

    #[ORM\Column(length: 256)]
    private string $title = 'Untitled';

    #[ORM\Column(length: 256)]
    private string $addon = 'staticPageEditor';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRequestPath(): string
    {
        return $this->requestPath;
    }

    public function setRequestPath(string $requestPath): static
    {
        $this->requestPath = $requestPath;
        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getAddon(): string
    {
        return $this->addon;
    }

    public function setAddon(string $addon): static
    {
        $this->addon = $addon;
        return $this;
    }
}
