<?php
declare(strict_types=1);

namespace DR\Review\Tests\Unit\Repository\Review;

use DR\Review\Entity\Repository\Repository;
use DR\Review\Repository\Review\CommentRepository;
use DR\Review\Tests\AbstractRepositoryTestCase;
use DR\Review\Tests\DataFixtures\Test\CommentFixtures;
use DR\Utils\Assert;
use Exception;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CommentRepository::class)]
class CommentRepositoryTest extends AbstractRepositoryTestCase
{
    /**
     * @throws Exception
     */
    public function testFindByReview(): void
    {
        $commentRepository = static::getService(CommentRepository::class);
        $comment           = Assert::notNull($commentRepository->findOneBy(['message' => 'message']));
        $review            = Assert::notNull($comment->getReview());

        static::assertCount(1, $commentRepository->findByReview($review, ['filepath']));
        static::assertCount(0, $commentRepository->findByReview($review, ['foobar']));

        $review->setId(-123);
        static::assertCount(0, $commentRepository->findByReview($review, ['filepath']));
    }

    /**
     * @throws Exception
     */
    public function testFindByMergeRequestScopes(): void
    {
        $commentRepository = static::getService(CommentRepository::class);
        $comment           = Assert::notNull($commentRepository->findOneBy(['message' => 'message']));
        $repository        = $comment->getReview()->getRepository();
        $comment->setExtReferenceId('7:discussion:42');
        $commentRepository->save($comment, true);

        static::assertSame([$comment], $commentRepository->findByMergeRequest($repository, 7));
        static::assertSame([], $commentRepository->findByMergeRequest($repository, 77));

        $comment->setExtReferenceId('77:discussion:42');
        $commentRepository->save($comment, true);
        static::assertSame([], $commentRepository->findByMergeRequest($repository, 7));

        $otherRepository = new Repository()->setId($repository->getId() + 1);
        static::assertSame([], $commentRepository->findByMergeRequest($otherRepository, 77));
    }

    /**
     * @inheritDoc
     */
    protected function getFixtures(): array
    {
        return [CommentFixtures::class];
    }
}
