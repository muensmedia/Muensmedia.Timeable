<?php
declare(strict_types=1);

namespace Muensmedia\Timeable\Hook;

use Muensmedia\Timeable\Service\TimeableUpdateService;
use Neos\ContentRepository\Core\CommandHandler\CommandHookInterface;
use Neos\ContentRepository\Core\CommandHandler\CommandInterface;
use Neos\ContentRepository\Core\CommandHandler\Commands;
use Neos\ContentRepository\Core\EventStore\PublishedEvents;
use Neos\ContentRepository\Core\Feature\NodeCreation\Command\CreateNodeAggregateWithNode;
use Neos\ContentRepository\Core\Feature\NodeModification\Command\SetNodeProperties;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentGraphReadModelInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\Flow\Annotations as Flow;

#[Flow\Proxy(false)]
final readonly class TimeableUpdateCommandHook implements CommandHookInterface
{
    public function __construct(
        private ContentGraphReadModelInterface $contentGraphReadModel,
        private TimeableUpdateService $timeableUpdateService,
    ) {
    }

    public function onBeforeHandle(CommandInterface $command): CommandInterface
    {
        return $command;
    }

    public function onAfterHandle(CommandInterface $command, PublishedEvents $events): Commands
    {
        $writtenProperties = match (true) {
            $command instanceof SetNodeProperties => $command->propertyValues->values,
            $command instanceof CreateNodeAggregateWithNode => $command->initialPropertyValues->values,
            default => [],
        };
        // Only a change of the schedule may change the visibility. Editing anything else
        // must neither show a node hidden by hand nor one whose time is over.
        // A cleared date is written as null, so only the keys matter.
        if (!array_key_exists('enableAfterDateTime', $writtenProperties)
            && !array_key_exists('disableAfterDateTime', $writtenProperties)) {
            return Commands::createEmpty();
        }

        $node = $this->contentGraphReadModel
            ->getContentGraph($command->workspaceName)
            ->getSubgraph($command->originDimensionSpacePoint->toDimensionSpacePoint(), VisibilityConstraints::createEmpty())
            ->findNodeById($command->nodeAggregateId);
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
