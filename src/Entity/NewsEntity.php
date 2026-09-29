<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\NewsRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: NewsRepository::class)]
#[ORM\Table(name: 'bzowl_news')]
#[ORM\Index(name: 'idx_news_page', columns: ['page'])]
class NewsEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 256)]
    public string $title = 'News';

    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(name: 'author_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    public ?UserEntity $author = null;

    // optional display name overriding the author (requires NEWS_SET_AUTHOR permission)
    #[ORM\Column(name: 'author_override', type: Types::STRING, length: 255, nullable: true)]
    public ?string $authorOverride = null;

    // contains HTML (rendered from rawContent by NewsEntityListener)
    #[ORM\Column(type: Types::TEXT)]
    public string $content = '';

    // contains Markdown source
    #[ORM\Column(name: 'raw_content', type: Types::TEXT)]
    public string $rawContent = '';

    // which CMS page the entry belongs to (legacy multi-page support)
    #[ORM\Column(type: Types::STRING, length: 100)]
    public string $page = 'news';

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_UTC_IMMUTABLE)]
    public ?DateTimeImmutable $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    public function getAuthorName(): string
    {
        if ($this->authorOverride !== null && $this->authorOverride !== '') {
            return $this->authorOverride;
        }

        return $this->author?->username ?? '';
    }
}
