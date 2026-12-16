<?php
declare(strict_types=1);

namespace DR\Review\Tests\Integration\Service\RemoteEvent\Gitlab;

use DR\Review\Model\Api\Gitlab\Project;
use DR\Review\Model\Webhook\Gitlab\MergeRequestEvent;
use DR\Review\Repository\Config\RepositoryRepository;
use DR\Review\Service\RemoteEvent\Gitlab\UpdatedMergeRequestEventHandler;
use DR\Review\Service\RemoteEvent\RemoteEventHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(UpdatedMergeRequestEventHandler::class)]
class UpdatedMergeRequestEventHandlerTest extends KernelTestCase
{
    public function testUpdateWebhookIsRouted(): void
    {
        self::bootKernel();
        $repositoryRepository = $this->createMock(RepositoryRepository::class);
        $repositoryRepository->expects($this->once())->method('findByProperty')->with('gitlab-project-id', '123')->willReturn(null);
        self::getContainer()->set(RepositoryRepository::class, $repositoryRepository);

        $event               = new MergeRequestEvent();
        $event->project      = new Project();
        $event->project->id  = 123;
        $event->project->name = 'project';
        $event->iid          = 7;
        $event->action       = 'update';
        $event->sourceBranch = 'feature';

        $handler = self::getContainer()->get(RemoteEventHandler::class);
        assert($handler instanceof RemoteEventHandler);
        $handler->handle($event);
    }
}
