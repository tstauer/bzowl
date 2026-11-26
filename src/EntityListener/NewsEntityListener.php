<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Entity\NewsEntity;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Parsedown;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

#[AsEntityListener(event: Events::prePersist, method: 'prePersist', entity: NewsEntity::class)]
#[AsEntityListener(event: Events::preUpdate, method: 'preUpdate', entity: NewsEntity::class)]
final readonly class NewsEntityListener
{
    public function __construct(
        private Parsedown $parsedown,
        // Named, else autowiring passes the default sanitizer.
        #[Target('app.news_content')]
        private HtmlSanitizerInterface $appNewsContentSanitizer,
    ) {
    }

    public function prePersist(NewsEntity $news): void
    {
        $this->updateContent($news);
    }

    public function preUpdate(NewsEntity $news): void
    {
        $this->updateContent($news);
    }

    private function updateContent(NewsEntity $news): void
    {
        // Only parse if rawContent has content
        if (!empty($news->rawContent)) {
            // 1. Parse Markdown to HTML
            $html = $this->parsedown->text($news->rawContent);

            // 2. Sanitize HTML output (removes dangerous attributes like onclick)
            $sanitized = $this->appNewsContentSanitizer->sanitize($html);

            // 3. Set sanitized HTML as the content and apply CSP rules (nelmio_security.yaml)
            $news->content = $sanitized;
        } else {
            $news->content = '';
        }
    }
}
