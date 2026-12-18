<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\GraphQL\Resolver;

use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Core\FieldType\Relation\Value as RelationValue;
use Ibexa\Core\FieldType\RelationList\Value as RelationListValue;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\GraphQL\DataLoader\ContentLoader;
use Ibexa\GraphQL\ItemFactory;
use Ibexa\GraphQL\Relay\PageAwareConnection;
use Ibexa\GraphQL\Resolver\LocationGuesser\LocationGuesser;
use Ibexa\GraphQL\Resolver\RelationFieldResolver;
use Ibexa\GraphQL\Resolver\SiteaccessGuesser\SiteaccessGuesser;
use Ibexa\GraphQL\Value\Field;
use Ibexa\GraphQL\Value\Item;
use Overblog\GraphQLBundle\Definition\Argument;
use Overblog\GraphQLBundle\Relay\Connection\ConnectionBuilder;
use Overblog\GraphQLBundle\Relay\Connection\Output\Edge;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Ibexa\GraphQL\Resolver\RelationFieldResolver
 */
final class RelationFieldResolverTest extends TestCase
{
    private const RELATION_ORDER = [30, 10, 50, 20, 40];

    /**
     * @dataProvider providePages
     *
     * @param array<string, mixed> $args
     * @param int[] $expectedContentIds
     */
    public function testPaginatedRelationListPreservesFieldOrder(
        array $args,
        array $expectedContentIds
    ): void {
        $resolver = $this->createResolver(true, self::RELATION_ORDER);

        $connection = $resolver->resolveRelationFieldValue(
            $this->createRelationListField(self::RELATION_ORDER),
            true,
            new Argument($args)
        );

        self::assertInstanceOf(PageAwareConnection::class, $connection);
        self::assertSame(count(self::RELATION_ORDER), $connection->totalCount);
        self::assertSame(
            $expectedContentIds,
            array_map(
                static fn (Edge $edge): int => $edge->getNode()->getContent()->id,
                $connection->edges
            )
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int[]}>
     */
    public static function providePages(): iterable
    {
        $connectionBuilder = new ConnectionBuilder();

        yield 'first page' => [['first' => 2], [30, 10]];
        yield 'second page' => [['first' => 2, 'after' => $connectionBuilder->offsetToCursor(1)], [50, 20]];
        yield 'last, partial page' => [['first' => 2, 'after' => $connectionBuilder->offsetToCursor(3)], [40]];
        yield 'all items on one page' => [['first' => 10], self::RELATION_ORDER];
    }

    public function testNonPaginatedRelationListPreservesFieldOrder(): void
    {
        $resolver = $this->createResolver(false, self::RELATION_ORDER);

        $items = $resolver->resolveRelationFieldValue(
            $this->createRelationListField(self::RELATION_ORDER),
            true
        );

        self::assertSame(self::RELATION_ORDER, $this->getContentIds($items));
    }

    public function testRelationListSkipsContentThatCannotBeLoaded(): void
    {
        $resolver = $this->createResolver(false, [30, 50, 40]);

        $items = $resolver->resolveRelationFieldValue(
            $this->createRelationListField(self::RELATION_ORDER),
            true
        );

        self::assertSame([30, 50, 40], $this->getContentIds($items));
    }

    /**
     * @dataProvider providePagesWithUnreadableContent
     *
     * @param array<string, mixed> $args
     * @param int[] $expectedContentIds
     */
    public function testPaginatedRelationListSkipsContentThatCannotBeLoaded(
        array $args,
        array $expectedContentIds,
        bool $expectedHasNextPage
    ): void {
        $resolver = $this->createResolver(true, [30, 50, 20, 40]);

        $connection = $resolver->resolveRelationFieldValue(
            $this->createRelationListField(self::RELATION_ORDER),
            true,
            new Argument($args)
        );

        self::assertInstanceOf(PageAwareConnection::class, $connection);
        self::assertSame(4, $connection->totalCount);
        self::assertSame($expectedHasNextPage, $connection->pageInfo->getHasNextPage());
        self::assertSame(
            $expectedContentIds,
            array_map(
                static fn (Edge $edge): int => $edge->getNode()->getContent()->id,
                $connection->edges
            )
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int[], bool}>
     */
    public static function providePagesWithUnreadableContent(): iterable
    {
        $connectionBuilder = new ConnectionBuilder();

        yield 'first page' => [['first' => 2], [30, 50], true];
        yield 'second page' => [['first' => 2, 'after' => $connectionBuilder->offsetToCursor(1)], [20, 40], false];
        yield 'last page' => [['last' => 2], [20, 40], false];
    }

    public function testRelationReturnsNullWhenContentCannotBeLoaded(): void
    {
        $resolver = $this->createResolver(false, []);

        self::assertNull(
            $resolver->resolveRelationFieldValue(
                new Field(['value' => new RelationValue(10)])
            )
        );
    }

    /**
     * Content loader returning the loadable content in an order different from the field order,
     * the way a search engine does.
     *
     * @param int[] $loadableContentIds
     */
    private function createResolver(
        bool $enablePagination,
        array $loadableContentIds
    ): RelationFieldResolver {
        $contentLoader = $this->createStub(ContentLoader::class);
        $contentLoader
            ->method('find')
            ->willReturnCallback(function (Query $query) use ($loadableContentIds): array {
                $contentIds = array_values(array_intersect($loadableContentIds, $query->filter->value));
                sort($contentIds);

                return array_map(
                    fn (int $contentId): Content => $this->createContent($contentId),
                    array_slice($contentIds, $query->offset, $query->limit)
                );
            });
        $contentLoader
            ->method('count')
            ->willReturnCallback(
                static fn (Query $query): int => count(array_intersect($loadableContentIds, $query->filter->value))
            );

        return new RelationFieldResolver(
            $contentLoader,
            new ItemFactory(
                $this->createStub(LocationGuesser::class),
                $this->createStub(SiteaccessGuesser::class)
            ),
            $enablePagination
        );
    }

    /**
     * @param int[] $destinationContentIds
     */
    private function createRelationListField(array $destinationContentIds): Field
    {
        return new Field(['value' => new RelationListValue($destinationContentIds)]);
    }

    private function createContent(int $contentId): Content
    {
        return new Content([
            'versionInfo' => new VersionInfo([
                'contentInfo' => new ContentInfo(['id' => $contentId]),
            ]),
        ]);
    }

    /**
     * @param Item[] $items
     *
     * @return int[]
     */
    private function getContentIds(array $items): array
    {
        return array_map(
            static fn (Item $item): int => $item->getContent()->getId(),
            $items
        );
    }
}
