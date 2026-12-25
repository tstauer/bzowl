<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StaticPageVersionRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One saved text of a page the league writes itself (docs/domain/static-pages.md
 * "Versions"). Every save adds one; none is changed later.
 *
 * It names its page by address, as bzowl_static_pages does: a page such as
 * Rules may have no row anywhere before its first save.
 */
#[ORM\Entity(repositoryClass: StaticPageVersionRepository::class)]
#[ORM\Table(name: 'bzowl_static_page_version')]
// Two saves at the same moment: the database takes one.
#[ORM\UniqueConstraint(name: 'uniq_static_page_version', columns: ['page', 'number'])]
class StaticPageVersionEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 256)]
    public string $page;

    /** 1 for the first version of a page. */
    #[ORM\Column]
    public int $number;

    /** Markdown. Empty beside a content for a text nobody wrote here, such as one of the old website. */
    #[ORM\Column(type: Types::TEXT)]
    public string $rawContent;

    /** The HTML visitors saw. */
    #[ORM\Column(type: Types::TEXT)]
    public string $content;

    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?UserEntity $author;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public DateTimeImmutable $createdAt;

    public function __construct(
        string $page,
        int $number,
        string $rawContent,
        string $content,
        ?UserEntity $author,
        DateTimeImmutable $createdAt,
    ) {
        $this->page = $page;
        $this->number = $number;
        $this->rawContent = $rawContent;
        $this->content = $content;
        $this->author = $author;
        $this->createdAt = $createdAt;
    }
}
