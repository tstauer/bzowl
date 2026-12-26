<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\EntityListener\TeamEntityListener;
use App\Service\TeamDescriptionRenderer;
use Parsedown;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class TeamEntityListenerTest extends TestCase
{
    private Parsedown&MockObject $parsedown;
    private HtmlSanitizerInterface&MockObject $sanitizer;
    private TeamEntityListener $listener;

    protected function setUp(): void
    {
        // Mock Parsedown as well so we only test the Listener's behavior
        $this->parsedown = $this->createMock(Parsedown::class);

        // Create a mock sanitizer
        $this->sanitizer = $this->createMock(HtmlSanitizerInterface::class);

        $this->listener = new TeamEntityListener(new TeamDescriptionRenderer($this->parsedown, $this->sanitizer));
    }

    public function testPrePersistSanitizesDescription(): void
    {
        // Setup
        $team = new TeamEntity(new UserEntity());
        $team->rawDescription = "**bold** and [link](http://example.com)";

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
        $this->listener->prePersist($team);

        // Assert - Ensure the final result is what the sanitizer outputted
        $this->assertEquals('sanitized_html', $team->description);
    }

    public function testEmptyDescriptionHandled(): void
    {
        // Setup
        $team = new TeamEntity(new UserEntity());
        $team->rawDescription = '';

        // Parsedown should not be called for empty input
        $this->parsedown
            ->expects($this->never())
            ->method('text');

        // Sanitizer should not be called for empty input
        $this->sanitizer
            ->expects($this->never())
            ->method('sanitize');

        // Execute
        $this->listener->prePersist($team);

        // Assert
        $this->assertEquals('', $team->description);
    }

}
