<?php
declare(strict_types=1);

namespace Muensmedia\Timeable\Hook;

use Muensmedia\Timeable\Service\TimeableUpdateService;
use Neos\ContentRepository\Core\CommandHandler\CommandHookInterface;
use Neos\ContentRepository\Core\CommandHandler\CommandInterface;
use Neos\ContentRepository\Core\CommandHandler\Commands;
use Neos\ContentRepository\Core\EventStore\PublishedEvents;
use Neos\ContentRepository\Core\Feature\NodeModification\Command\SetNodeProperties;
use Neos\ContentRepository\Core\Feature\Security\Exception\AccessDenied;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\Flow\Annotations as Flow;

/**
 * @Flow\Scope("singleton")
 */
class TimeableUpdateCommandHook implements CommandHookInterface
{
    #[Flow\Inject]
    protected TimeableUpdateService $timeableUpdateService;

    #[Flow\Inject]
    protected \Neos\ContentRepositoryRegistry\ContentRepositoryRegistry $contentRepositoryRegistry;

    public function onBeforeHandle(CommandInterface $command): CommandInterface
    {
        return $command;
    }

    /**
     * @throws AccessDenied
     */
    public function onAfterHandle(CommandInterface $command, PublishedEvents $events): Commands
    {
        if (!$command instanceof SetNodeProperties) {
            return Commands::createEmpty();
        }

        $cr = $this->contentRepositoryRegistry->get(
            \Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId::fromString('default')
        );

        $subgraph = $cr->getContentGraph($command->workspaceName)
            ->getSubgraph(
                $command->originDimensionSpacePoint->toDimensionSpacePoint(),
                VisibilityConstraints::createEmpty()
            );

        $node = $subgraph->findNodeById($command->nodeAggregateId);
        if ($node === null) {
            return Commands::createEmpty();
        }

        $timeableUpdateCommand = $this->timeableUpdateService->buildTimeableUpdateCommand($command, $node);
        if ($timeableUpdateCommand === null) {
            return Commands::createEmpty();
        }

        return Commands::fromArray([$timeableUpdateCommand]);
    }
}
