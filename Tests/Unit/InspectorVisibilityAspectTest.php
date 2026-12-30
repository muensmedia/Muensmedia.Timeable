<?php

declare(strict_types=1);

namespace Muensmedia\Timeable\Tests\Unit;

use Muensmedia\Timeable\Aspect\InspectorVisibilityAspect;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTag;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTags;
use Neos\ContentRepository\Core\Projection\ContentGraph\NodeTags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InspectorVisibilityAspectTest extends TestCase
{
    /**
     * The toggle arrives as "1" or "" from the inspector
     *
     * @return iterable<string, array{string[], string[], string, bool}>
     */
    public static function toggles(): iterable
    {
        yield 'show a node that the date has shown already' => [[], [], '', true];
        yield 'hide a node that the date has hidden already' => [['disabled'], [], '1', true];
        yield 'show a hidden node' => [['disabled'], [], '', false];
        yield 'hide a visible node' => [[], [], '1', false];
        yield 'hide a node below a hidden one' => [[], ['disabled'], '1', false];
        yield 'show a node that is only hidden through its parent' => [[], ['disabled'], '', true];
    }

    /**
     * @param string[] $ownTags
     * @param string[] $inheritedTags
     */
    #[Test]
    #[DataProvider('toggles')]
    public function onlyARealChangeIsPassedOn(array $ownTags, array $inheritedTags, string $hide, bool $isAlreadyAsRequested): void
    {
        $subtreeTags = static fn (array $names) => SubtreeTags::fromArray(array_map(SubtreeTag::fromString(...), $names));
        $tags = NodeTags::create($subtreeTags($ownTags), $subtreeTags($inheritedTags));

        self::assertSame($isAlreadyAsRequested, InspectorVisibilityAspect::isAlreadyAsRequested($tags, $hide));
    }
}
