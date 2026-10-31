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
#[ORM\UniqueConstraint(name: 'uniq_news_submission', columns: ['author_id', 'submission_key'])]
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

    // A hash of the new-entry form's one-time key and what was sent (SubmissionKeyType),
    // unique per author: the same form sent twice must not add the entry twice, while a form
    // changed after sending is a new entry. Null for entries added before the key existed.
    #[ORM\Column(name: 'submission_key', type: Types::STRING, length: 32, nullable: true)]
    public ?string $submissionKey = null;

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
