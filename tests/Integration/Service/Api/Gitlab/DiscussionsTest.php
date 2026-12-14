<?php
declare(strict_types=1);

namespace DR\Review\Tests\Integration\Service\Api\Gitlab;

use ArrayObject;
use DR\Review\Service\Api\Gitlab\Discussions;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;

#[CoversClass(Discussions::class)]
class DiscussionsTest extends KernelTestCase
{
    /**
     * @throws Throwable
     */
    public function testResolutionFieldsAcrossPages(): void
    {
        self::bootKernel();
        /** @var ArrayObject<int, array{string, string}> $requests */
        $requests = new ArrayObject();
        $client   = new MockHttpClient(static function (string $method, string $url) use ($requests): MockResponse {
            $requests[] = [$method, $url];
            if (count($requests) === 1) {
                return new MockResponse(
                    '[{"id":"first","notes":[{"id":42,"body":"remote","resolvable":true,"resolved":true}]}]',
                    ['response_headers' => ['x-next-page: 2']]
                );
            }

            return new MockResponse(
                '[{"id":"second","notes":[{"id":43,"body":"remote","resolvable":true,"resolved":false},'
                . '{"id":44,"body":"system","resolvable":false},{"id":45,"body":"unknown"}]}]'
            );
        });
        $serializer = self::getContainer()->get(SerializerInterface::class);
        assert($serializer instanceof SerializerInterface);
        $discussions = iterator_to_array(new Discussions($client, $serializer)->getDiscussions(123, 7), false);

        static::assertSame([
            ['GET', 'https://example.com/projects/123/merge_requests/7/discussions?per_page=20&page=1'],
            ['GET', 'https://example.com/projects/123/merge_requests/7/discussions?per_page=20&page=2'],
        ], $requests->getArrayCopy());
        static::assertCount(2, $discussions);
        static::assertTrue($discussions[0]->getNote(0)?->resolvable);
        static::assertTrue($discussions[0]->getNote(0)->resolved);
        static::assertTrue($discussions[1]->getNote(0)?->resolvable);
        static::assertFalse($discussions[1]->getNote(0)->resolved);
        static::assertFalse($discussions[1]->getNote(1)?->resolvable);
        static::assertNull($discussions[1]->getNote(1)->resolved);
        static::assertFalse($discussions[1]->getNote(2)?->resolvable);
        static::assertNull($discussions[1]->getNote(2)->resolved);
    }
}
