<?php

declare(strict_types=1);

namespace Muensmedia\Timeable\Service;

use Neos\ContentRepository\Core\Feature\NodeDisabling\Command\DisableNodeAggregate;
use Neos\ContentRepository\Core\Feature\NodeDisabling\Command\EnableNodeAggregate;
use Neos\ContentRepository\Core\Feature\NodeModification\Command\SetNodeProperties;
use Neos\ContentRepository\Core\Feature\Security\Exception\AccessDenied;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\SharedModel\Node\NodeVariantSelectionStrategy;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;

#[Flow\Scope('singleton')]
class TimeableUpdateService
{
  #[Flow\Inject]
  protected ContentRepositoryRegistry $contentRepositoryRegistry;

  /**
   * @throws AccessDenied
   */
  public function buildTimeableUpdateCommand(SetNodeProperties $command, Node $node): ?SetNodeProperties
  {
    $contentRepository = $this->contentRepositoryRegistry->get($node->contentRepositoryId);

    if (!$contentRepository->getNodeTypeManager()
      ->getNodeType($node->nodeTypeName)
      ?->isOfType('Neos.TimeableNodeVisibility:Timeable')) {
      return null;
    }

    // Read from the incoming command first; the node property isn't persisted yet
    $enableAfterDateTime = $command->propertyValues->values['enableAfterDateTime']
      ?? $node->getProperty('enableAfterDateTime');

    if (!$enableAfterDateTime instanceof \DateTimeInterface) {
      return null;
    }

    $now = new \DateTimeImmutable();
    $shouldBeDisabled = $enableAfterDateTime->getTimestamp() > $now->getTimestamp();
    $isDisabled = $node->tags->contain(NeosSubtreeTag::disabled());

    if ($shouldBeDisabled && !$isDisabled) {
      $contentRepository->handle(
        DisableNodeAggregate::create(
          $command->workspaceName,
          $command->nodeAggregateId,
          $command->originDimensionSpacePoint->toDimensionSpacePoint(),
          NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS
        )
      );
    } elseif (!$shouldBeDisabled && $isDisabled) {
      $contentRepository->handle(
        EnableNodeAggregate::create(
          $command->workspaceName,
          $command->nodeAggregateId,
          $command->originDimensionSpacePoint->toDimensionSpacePoint(),
          NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS
        )
      );
    }

    return null;
  }
}
