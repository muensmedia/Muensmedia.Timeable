<?php

declare(strict_types=1);

namespace Muensmedia\Timeable\Tests\Unit;

use Muensmedia\Timeable\Hook\TimeableUpdateCommandHook;
use Muensmedia\Timeable\Service\TimeableUpdateService;
use Neos\ContentRepository\Core\CommandHandler\CommandInterface;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\EventStore\PublishedEvents;
use Neos\ContentRepository\Core\Feature\NodeCreation\Command\CreateNodeAggregateWithNode;
use Neos\ContentRepository\Core\Feature\NodeDisabling\Command\DisableNodeAggregate;
use Neos\ContentRepository\Core\Feature\NodeDisabling\Command\EnableNodeAggregate;
use Neos\ContentRepository\Core\Feature\NodeModification\Command\SetNodeProperties;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\PropertyValuesToWrite;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\SerializedPropertyValues;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTag;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTags;
use Neos\ContentRepository\Core\Infrastructure\Property\PropertyConverter;
use Neos\ContentRepository\Core\NodeType\NodeTypeManager;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentGraphInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentGraphReadModelInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentSubgraphInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\Projection\ContentGraph\NodeTags;
use Neos\ContentRepository\Core\Projection\ContentGraph\PropertyCollection;
use Neos\ContentRepository\Core\Projection\ContentGraph\Timestamps;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateClassification;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeVariantSelectionStrategy;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Serializer;

final class TimeableUpdateCommandHookTest extends TestCase
{
    private const string TIMEABLE = 'Vendor.Site:Page';
    private const string PLAIN = 'Vendor.Site:Plain';
    private const array VISIBLE = [[], []];
    private const array HIDDEN = [['disabled'], []];
    private const array HIDDEN_BY_PARENT = [[], ['disabled']];

    /**
     * Stored dates are relative to now, null is a date that is not set
     *
     * @return iterable<string, array{?string, ?string, array{string[], string[]}, ?string}>
     */
    public static function schedules(): iterable
    {
        yield 'publish date in the future' => ['+1 day', null, self::VISIBLE, 'hide'];
        yield 'publish date in the past' => ['-1 day', null, self::HIDDEN, 'show'];
        yield 'dates cleared on a hidden node' => [null, null, self::HIDDEN, null];
        yield 'dates cleared on a visible node' => [null, null, self::VISIBLE, null];
        yield 'expiry in the future' => [null, '+1 day', self::VISIBLE, null];
        yield 'expiry in the past' => [null, '-1 day', self::VISIBLE, 'hide'];
        yield 'within the period' => ['-1 day', '+1 day', self::VISIBLE, null];
        yield 'before the period' => ['+1 day', '+2 days', self::VISIBLE, 'hide'];
        yield 'after the period' => ['-2 days', '-1 day', self::VISIBLE, 'hide'];
        yield 'before the pause' => ['+2 days', '+1 day', self::VISIBLE, null];
        yield 'during the pause' => ['+1 day', '-1 day', self::VISIBLE, 'hide'];
        yield 'after the pause' => ['-1 day', '-2 days', self::HIDDEN, 'show'];
        yield 'already hidden as scheduled' => ['+1 day', null, self::HIDDEN, null];
        yield 'hidden by the parent, nothing to show' => ['-1 day', null, self::HIDDEN_BY_PARENT, null];
        yield 'hidden by the parent, still hidden on its own' => ['+1 day', null, self::HIDDEN_BY_PARENT, 'hide'];
    }

    /**
     * @param array{string[], string[]} $tags
     */
    #[Test]
    #[DataProvider('schedules')]
    public function visibilityFollowsTheSchedule(?string $enableAfter, ?string $disableAfter, array $tags, ?string $expected): void
    {
        $command = $this->setProperties(['enableAfterDateTime' => null]);

        self::assertSame(
            $expected === null ? [] : [self::commandClass($expected)],
            $this->commandsAfter($command, $this->node($enableAfter, $disableAfter, $tags)),
        );
    }

    /**
     * @return iterable<string, array{?string, ?string, array{string[], string[]}}>
     */
    public static function nodesThatAnEditMustNotTouch(): iterable
    {
        yield 'hidden by hand' => [null, null, self::HIDDEN];
        yield 'expired and hidden by the job' => [null, '-1 day', self::HIDDEN];
        yield 'hidden by hand after its publish date' => ['-1 day', null, self::HIDDEN];
        yield 'hidden by the parent' => [null, null, self::HIDDEN_BY_PARENT];
    }

    /**
     * @param array{string[], string[]} $tags
     */
    #[Test]
    #[DataProvider('nodesThatAnEditMustNotTouch')]
    public function editingOtherPropertiesKeepsTheVisibility(?string $enableAfter, ?string $disableAfter, array $tags): void
    {
        $command = $this->setProperties(['title' => 'New title']);

        self::assertSame([], $this->commandsAfter($command, $this->node($enableAfter, $disableAfter, $tags)));
    }

    #[Test]
    public function aNodeCreatedWithAFutureDateIsHidden(): void
    {
        $command = CreateNodeAggregateWithNode::create(
            WorkspaceName::forLive(),
            NodeAggregateId::fromString('page'),
            NodeTypeName::fromString(self::TIMEABLE),
            OriginDimensionSpacePoint::fromArray([]),
            NodeAggregateId::fromString('parent'),
            initialPropertyValues: PropertyValuesToWrite::fromArray(['enableAfterDateTime' => new \DateTimeImmutable('+1 day')]),
        );

        self::assertSame([self::commandClass('hide')], $this->commandsAfter($command, $this->node('+1 day', null, self::VISIBLE)));
    }

    #[Test]
    public function nodeTypesWithoutDatesAreLeftAlone(): void
    {
        $command = $this->setProperties(['enableAfterDateTime' => null]);

        self::assertSame([], $this->commandsAfter($command, $this->node('-1 day', null, self::HIDDEN, self::PLAIN)));
    }

    /**
     * The class of the command differs between Neos versions, so ask the factory
     */
    private static function commandClass(string $action): string
    {
        $factory = $action === 'hide' ? DisableNodeAggregate::class : EnableNodeAggregate::class;

        return $factory::create(
            WorkspaceName::forLive(),
            NodeAggregateId::fromString('page'),
            DimensionSpacePoint::fromArray([]),
            NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS,
        )::class;
    }

    /**
     * @param array<string,mixed> $values
     */
    private function setProperties(array $values): SetNodeProperties
    {
        return SetNodeProperties::create(
            WorkspaceName::forLive(),
            NodeAggregateId::fromString('page'),
            OriginDimensionSpacePoint::fromArray([]),
            PropertyValuesToWrite::fromArray($values),
        );
    }

    /**
     * @return class-string[] the commands the hook adds
     */
    private function commandsAfter(CommandInterface $command, Node $node): array
    {
        $subgraph = $this->createStub(ContentSubgraphInterface::class);
        $subgraph->method('findNodeById')->willReturn($node);
        $contentGraph = $this->createStub(ContentGraphInterface::class);
        $contentGraph->method('getSubgraph')->willReturn($subgraph);
        $readModel = $this->createStub(ContentGraphReadModelInterface::class);
        $readModel->method('getContentGraph')->willReturn($contentGraph);

        $nodeTypeManager = NodeTypeManager::createFromArrayConfiguration([
            'Neos.TimeableNodeVisibility:Timeable' => ['abstract' => true],
            self::TIMEABLE => ['superTypes' => ['Neos.TimeableNodeVisibility:Timeable' => true]],
            self::PLAIN => [],
        ]);
        $hook = new TimeableUpdateCommandHook($readModel, new TimeableUpdateService($nodeTypeManager));

        $commands = [];
        foreach ($hook->onAfterHandle($command, PublishedEvents::createEmpty()) as $added) {
            $commands[] = $added::class;
        }

        return $commands;
    }

    /**
     * @param array{string[], string[]} $tags own and inherited ones
     */
    private function node(?string $enableAfter, ?string $disableAfter, array $tags, string $nodeTypeName = self::TIMEABLE): Node
    {
        $properties = [];
        foreach (['enableAfterDateTime' => $enableAfter, 'disableAfterDateTime' => $disableAfter] as $name => $date) {
            if ($date !== null) {
                $properties[$name] = ['type' => \DateTimeImmutable::class, 'value' => (new \DateTimeImmutable($date))->format(\DateTimeInterface::RFC3339)];
            }
        }
        $subtreeTags = static fn (array $names) => SubtreeTags::fromArray(array_map(SubtreeTag::fromString(...), $names));

        return Node::create(
            ContentRepositoryId::fromString('default'),
            WorkspaceName::forLive(),
            DimensionSpacePoint::fromArray([]),
            NodeAggregateId::fromString('page'),
            OriginDimensionSpacePoint::fromArray([]),
            NodeAggregateClassification::CLASSIFICATION_REGULAR,
            NodeTypeName::fromString($nodeTypeName),
            new PropertyCollection(SerializedPropertyValues::fromArray($properties), new PropertyConverter(new Serializer([new DateTimeNormalizer()]))),
            null,
            NodeTags::create($subtreeTags($tags[0]), $subtreeTags($tags[1])),
            Timestamps::create(new \DateTimeImmutable('2026-01-01T00:00:00+00:00'), new \DateTimeImmutable('2026-01-01T00:00:00+00:00'), null, null),
            VisibilityConstraints::createEmpty(),
        );
    }
}
