<?php
declare(strict_types=1);

namespace DR\Review\Tests\Unit\Service\Search\RipGrep\Iterator;

use DR\Review\Service\Search\RipGrep\Iterator\ProcessOutputIterator;
use DR\Review\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ProcessOutputIterator::class)]
class ProcessOutputIteratorTest extends AbstractTestCase
{
    public function testGetIterator(): void
    {
        $handle = $this->openProcess();
        static::assertIsResource($handle);

        $iterator = new ProcessOutputIterator($handle);
        $output   = iterator_to_array($iterator);
        unset($iterator);

        static::assertSame(["first\n", 'second'], $output);

        // test if resource is closed
        static::assertSame('resource (closed)', get_debug_type($handle));
    }

    public function testEmptyProcessOutput(): void
    {
        $handle = popen(escapeshellarg(PHP_BINARY) . ' -n -r "exit(0);"', 'r');
        static::assertIsResource($handle);

        $iterator = new ProcessOutputIterator($handle);
        static::assertSame([], iterator_to_array($iterator));
        static::assertSame('resource (closed)', get_debug_type($handle));
    }

    public function testGetIteratorWithEarlyTerminations(): void
    {
        $handle = $this->openProcess();
        static::assertIsResource($handle);

        $iterator = new ProcessOutputIterator($handle);
        $firstLine = null;
        foreach ($iterator as $line) {
            $firstLine = $line;
            break;
        }
        unset($iterator);

        static::assertSame("first\n", $firstLine);

        // test if resource is closed
        static::assertSame('resource (closed)', get_debug_type($handle));
    }

    /**
     * @return resource|false
     */
    private function openProcess()
    {
        return popen(escapeshellarg(PHP_BINARY) . ' -n -r "echo \'first\', chr(10), \'second\';"', 'r');
    }
}
