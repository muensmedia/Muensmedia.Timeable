<?php

declare(strict_types=1);

namespace Muensmedia\Timeable\Service;

use Neos\ContentRepository\Core\CommandHandler\CommandInterface;
use Neos\ContentRepository\Core\Feature\NodeDisabling\Command\DisableNodeAggregate;
use Neos\ContentRepository\Core\Feature\NodeDisabling\Command\EnableNodeAggregate;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\SharedModel\Node\NodeVariantSelectionStrategy;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;
use Neos\Flow\Annotations as Flow;

#[Flow\Scope('singleton')]
class TimeableUpdateService
{
    #[Flow\Inject]
    protected ContentRepositoryRegistry $contentRepositoryRegistry;

    public function buildTimeableUpdateCommand(CommandInterface $command, Node $node): ?CommandInterface
    {
        $contentRepository = $this->contentRepositoryRegistry->get($node->contentRepositoryId);

        if (!$contentRepository->getNodeTypeManager()
            ->getNodeType($node->nodeTypeName)
            ?->isOfType('Neos.TimeableNodeVisibility:Timeable')) {
            return null;
        }

        $enableAfterDateTime = $command->propertyValues->values['enableAfterDateTime']
            ?? $node->getProperty('enableAfterDateTime');

        $shouldBeDisabled = false;
        $isDisabled = $node->tags->contain(NeosSubtreeTag::disabled());

        if ($enableAfterDateTime instanceof \DateTimeInterface) {
            $now = new \DateTimeImmutable();
            $shouldBeDisabled = $enableAfterDateTime->getTimestamp() > $now->getTimestamp();
        }

        if ($shouldBeDisabled && !$isDisabled) {
            return DisableNodeAggregate::create(
                $command->workspaceName,
                $command->nodeAggregateId,
                $command->originDimensionSpacePoint->toDimensionSpacePoint(),
                NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS
            );
        }

        if (!$shouldBeDisabled && $isDisabled) {
            return EnableNodeAggregate::create(
                $command->workspaceName,
                $command->nodeAggregateId,
                $command->originDimensionSpacePoint->toDimensionSpacePoint(),
                NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS
            );
        }

        return null;
    }
}
