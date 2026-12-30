<?php

declare(strict_types=1);

namespace Muensmedia\Timeable\Aspect;

use Neos\ContentRepository\Core\Projection\ContentGraph\NodeTags;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Aop\JoinPointInterface;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;

/**
 * The inspector can save a date and the "Hide" toggle in one go. Saving the date already hides or shows
 * the node, and Neos rejects the request of the toggle if the node is in that state by then.
 */
#[Flow\Aspect]
class InspectorVisibilityAspect
{
    #[Flow\Inject]
    protected ContentRepositoryRegistry $contentRepositoryRegistry;

    #[Flow\Around('method(Neos\Neos\Ui\Domain\Model\Changes\Property->apply())')]
    public function skipVisibilityChangeThatAlreadyHappened(JoinPointInterface $joinPoint): void
    {
        $change = $joinPoint->getProxy();
        if ($change->getPropertyName() === '_hidden') {
            // the subject of the change is older than the other changes of this save, so read the node again
            $subject = $change->getSubject();
            $node = $this->contentRepositoryRegistry->subgraphForNode($subject)->findNodeById($subject->aggregateId);
            if ($node !== null && self::isAlreadyAsRequested($node->tags, $change->getValue())) {
                return;
            }
        }

        $joinPoint->getAdviceChain()->proceed($joinPoint);
    }

    /**
     * @param mixed $hide the value of the "Hide" toggle as the change holds it
     */
    public static function isAlreadyAsRequested(NodeTags $tags, mixed $hide): bool
    {
        // hidden through a parent does not count, the toggle only sets the tag of the node itself
        return $tags->withoutInherited()->contain(NeosSubtreeTag::disabled())
            === filter_var($hide, FILTER_VALIDATE_BOOLEAN);
    }
}
