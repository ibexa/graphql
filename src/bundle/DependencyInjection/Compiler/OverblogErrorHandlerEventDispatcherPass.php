<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Bundle\GraphQL\DependencyInjection\Compiler;

use Overblog\GraphQLBundle\Error\ErrorHandler;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * OverblogGraphQLBundle wires its ErrorHandler with the EventDispatcherInterface alias,
 * which is deprecated since Symfony 8.2.
 *
 * @internal
 */
final readonly class OverblogErrorHandlerEventDispatcherPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ErrorHandler::class)) {
            return;
        }

        $container->getDefinition(ErrorHandler::class)->replaceArgument(0, new Reference('event_dispatcher'));
    }
}
