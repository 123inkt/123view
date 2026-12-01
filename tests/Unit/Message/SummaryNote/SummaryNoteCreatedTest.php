<?php
declare(strict_types=1);

namespace DR\Review\Tests\Unit\Message\SummaryNote;

use DR\Review\Message\SummaryNote\SummaryNoteCreated;
use DR\Review\Tests\Unit\Message\AbstractMessageEventTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SummaryNoteCreated::class)]
class SummaryNoteCreatedTest extends AbstractMessageEventTestCase
{
    public function testAccessors(): void
    {
        static::assertCodeReviewEvent(
            new SummaryNoteCreated(5, 6, 7, 8),
            'summary-note-created',
            5,
            ['reviewId' => 5, 'noteId' => 6, 'mergeRequestIid' => 7, 'projectId' => 8]
        );
    }
}
