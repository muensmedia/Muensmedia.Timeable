<?php

declare(strict_types=1);

namespace Muensmedia\Timeable\Service;

use Neos\ContentRepository\Core\CommandHandler\CommandInterface;
use Neos\ContentRepository\Core\Feature\NodeCreation\Command\CreateNodeAggregateWithNode;
use Neos\ContentRepository\Core\Feature\NodeDisabling\Command\DisableNodeAggregate;
use Neos\ContentRepository\Core\Feature\NodeDisabling\Command\EnableNodeAggregate;
use Neos\ContentRepository\Core\Feature\NodeModification\Command\SetNodeProperties;
use Neos\ContentRepository\Core\NodeType\NodeTypeManager;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\SharedModel\Node\NodeVariantSelectionStrategy;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;

#[Flow\Proxy(false)]
final readonly class TimeableUpdateService
{
    public function __construct(
        private NodeTypeManager $nodeTypeManager,
    ) {
    }

    /**
     * The command that brings the visibility of the node in line with its dates, if one is needed
     */
    public function buildTimeableUpdateCommand(
        SetNodeProperties|CreateNodeAggregateWithNode $command,
        Node $node,
    ): ?CommandInterface {
        if (!$this->nodeTypeManager->getNodeType($node->nodeTypeName)?->isOfType('Neos.TimeableNodeVisibility:Timeable')) {
            return null;
        }

        $enableAfter = $node->getProperty('enableAfterDateTime');
        $disableAfter = $node->getProperty('disableAfterDateTime');
        // without a date the editor decides, so clearing the dates leaves the node as it is
        if ($enableAfter === null && $disableAfter === null) {
            return null;
        }

        $shouldBeDisabled = $this->isHiddenBySchedule($enableAfter, $disableAfter, new \DateTimeImmutable());
        // a node that is hidden through its parent only has no tag of its own to remove
        $isDisabled = $node->tags->withoutInherited()->contain(NeosSubtreeTag::disabled());
        if ($shouldBeDisabled === $isDisabled) {
            return null;
        }

        $commandClass = $shouldBeDisabled ? DisableNodeAggregate::class : EnableNodeAggregate::class;

        return $commandClass::create(
            $command->workspaceName,
            $command->nodeAggregateId,
            $command->originDimensionSpacePoint->toDimensionSpacePoint(),
            NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS,
        );
    }

    /**
     * Follows the rules of the background job of Neos.TimeableNodeVisibility:
     * "enable before disable" is a period of visibility, "disable before enable" is a pause.
     */
    private function isHiddenBySchedule(
        ?\DateTimeInterface $enableAfter,
        ?\DateTimeInterface $disableAfter,
        \DateTimeImmutable $now,
    ): bool {
        $notYetEnabled = $enableAfter !== null && $enableAfter > $now;
        $alreadyDisabled = $disableAfter !== null && $disableAfter <= $now;
        if ($enableAfter !== null && $disableAfter !== null && $disableAfter < $enableAfter) {
            return $notYetEnabled && $alreadyDisabled;
        }

        return $notYetEnabled || $alreadyDisabled;
    }
}
