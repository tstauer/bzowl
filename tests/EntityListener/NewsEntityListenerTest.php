<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Entity\NewsEntity;
use App\EntityListener\NewsEntityListener;
use Parsedown;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class NewsEntityListenerTest extends TestCase
{
    private Parsedown&MockObject $parsedown;
    private HtmlSanitizerInterface&MockObject $sanitizer;
    private NewsEntityListener $listener;

    protected function setUp(): void
    {
        // Mock Parsedown as well so we only test the Listener's behavior
        $this->parsedown = $this->createMock(Parsedown::class);

        // Create a mock sanitizer
        $this->sanitizer = $this->createMock(HtmlSanitizerInterface::class);

        $this->listener = new NewsEntityListener($this->parsedown, $this->sanitizer);
    }

    public function testPrePersistSanitizesContent(): void
    {
        // Setup
        $news = new NewsEntity();
        $news->rawContent = "**bold** and [link](http://example.com)";

        // 1. Expect Parsedown to be called with the raw Markdown
        $this->parsedown
            ->expects($this->once())
            ->method('text')
            ->with("**bold** and [link](http://example.com)")
            ->willReturn('<p><strong>bold</strong> and <a href="http://example.com">link</a></p>');

        // 2. Expect Sanitizer to be called with whatever Parsedown returned
        $this->sanitizer
            ->expects($this->once())
            ->method('sanitize')
            ->with('<p><strong>bold</strong> and <a href="http://example.com">link</a></p>')
            ->willReturn('sanitized_html');

        // Execute
        $this->listener->prePersist($news);

        // Assert - Ensure the final result is what the sanitizer outputted
        $this->assertEquals('sanitized_html', $news->content);
    }

    public function testEmptyContentHandled(): void
    {
        // Setup
        $news = new NewsEntity();
        $news->rawContent = '';

        // Parsedown should not be called for empty input
        $this->parsedown
            ->expects($this->never())
            ->method('text');

        // Sanitizer should not be called for empty input
        $this->sanitizer
            ->expects($this->never())
            ->method('sanitize');

        // Execute
        $this->listener->prePersist($news);

        // Assert
        $this->assertEquals('', $news->content);
    }
}
