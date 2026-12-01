<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Bundle\GraphQL\DependencyInjection\Compiler;

use Ibexa\Bundle\GraphQL\DependencyInjection\Compiler\OverblogErrorHandlerEventDispatcherPass;
use Overblog\GraphQLBundle\Error\ErrorHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class OverblogErrorHandlerEventDispatcherPassTest extends TestCase
{
    public function testReplacesTheDeprecatedEventDispatcherAlias(): void
    {
        $container = new ContainerBuilder();
        $container->register(ErrorHandler::class)
            ->setArgument(0, new Reference(EventDispatcherInterface::class))
            ->setArgument(1, 'converter')
            ->setArgument(2, 'message');

        (new OverblogErrorHandlerEventDispatcherPass())->process($container);

        $arguments = $container->getDefinition(ErrorHandler::class)->getArguments();
        self::assertEquals(new Reference('event_dispatcher'), $arguments[0]);
        self::assertSame(['converter', 'message'], [$arguments[1], $arguments[2]]);
    }

    public function testSkipsWhenErrorHandlerIsNotRegistered(): void
    {
        $container = new ContainerBuilder();

        (new OverblogErrorHandlerEventDispatcherPass())->process($container);

        self::assertFalse($container->hasDefinition(ErrorHandler::class));
    }
}
