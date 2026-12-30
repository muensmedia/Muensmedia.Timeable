<?php
declare(strict_types=1);

namespace Muensmedia\Timeable\Hook;

use Muensmedia\Timeable\Service\TimeableUpdateService;
use Neos\ContentRepository\Core\CommandHandler\CommandHookInterface;
use Neos\ContentRepository\Core\Factory\CommandHookFactoryInterface;
use Neos\ContentRepository\Core\Factory\CommandHooksFactoryDependencies;
use Neos\Flow\Annotations as Flow;

#[Flow\Proxy(false)]
class TimeableUpdateCommandHookFactory implements CommandHookFactoryInterface
{
    public function build(CommandHooksFactoryDependencies $commandHooksFactoryDependencies): CommandHookInterface
    {
        return new TimeableUpdateCommandHook(
            $commandHooksFactoryDependencies->contentGraphReadModel,
            new TimeableUpdateService($commandHooksFactoryDependencies->nodeTypeManager),
        );
    }
}
