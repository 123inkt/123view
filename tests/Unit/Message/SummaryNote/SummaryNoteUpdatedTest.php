<?php
declare(strict_types=1);

namespace DR\Review\Tests\Unit\Message\SummaryNote;

use DR\Review\Message\SummaryNote\SummaryNoteUpdated;
use DR\Review\Tests\Unit\Message\AbstractMessageEventTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SummaryNoteUpdated::class)]
class SummaryNoteUpdatedTest extends AbstractMessageEventTestCase
{
    public function testAccessors(): void
    {
        static::assertCodeReviewEvent(
            new SummaryNoteUpdated(5, 6, 7, 8),
            'summary-note-updated',
            5,
            ['reviewId' => 5, 'noteId' => 6, 'mergeRequestIid' => 7, 'projectId' => 8]
        );
    }
}
