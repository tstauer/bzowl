<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StaticPagesRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StaticPagesRepository::class)]
#[ORM\Table(name: 'bzowl_static_pages')]
#[ORM\Index(name: 'idx_page', columns: ['page'])]
class StaticPagesEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'author', type: Types::INTEGER)]
    private int $author = 0;

    // The address, such as "/Rules/". Not utf8mb4 as the rest of the table: an
    // index over 1,000 of its characters would be longer than MySQL allows.
    #[ORM\Column(name: 'page', type: Types::STRING, length: 1000, options: ['charset' => 'utf8mb3'])]
    private string $page = '';

    // contains HTML
    #[ORM\Column(name: 'content', type: Types::TEXT)]
    private string $content = '';

    // contains Markdown, or BBCODE for a text of the old website
    #[ORM\Column(name: 'raw_content', type: Types::TEXT)]
    private string $rawContent = '';

    #[ORM\Column(name: 'last_modified', type: Types::DATETIME_UTC_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private DateTimeImmutable $lastModified;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    public function getAuthor(): int
    {
        return $this->author;
    }

    public function setAuthor(int $author): void
    {
        $this->author = $author;
    }

    public function getPage(): string
    {
        return $this->page;
    }

    public function setPage(string $page): void
    {
        $this->page = $page;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): void
    {
        $this->content = $content;
    }

    public function getRawContent(): string
    {
        return $this->rawContent;
    }

    public function setRawContent(string $rawContent): void
    {
        $this->rawContent = $rawContent;
    }

    public function getLastModified(): DateTimeImmutable
    {
        return $this->lastModified;
    }

    public function setLastModified(DateTimeImmutable $lastModified): void
    {
        $this->lastModified = $lastModified;
    }
}
