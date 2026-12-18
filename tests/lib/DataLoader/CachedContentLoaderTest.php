<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\GraphQL\DataLoader;

use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\ContentId;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\GraphQL\DataLoader\CachedContentLoader;
use Ibexa\GraphQL\DataLoader\ContentLoader;
use Ibexa\GraphQL\DataLoader\Exception\ArgumentsException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Ibexa\GraphQL\DataLoader\CachedContentLoader
 */
final class CachedContentLoaderTest extends TestCase
{
    private const CONTENT_ID = 42;

    /** @var ContentLoader&MockObject */
    private MockObject $innerLoader;

    private CachedContentLoader $loader;

    protected function setUp(): void
    {
        $this->innerLoader = $this->createMock(ContentLoader::class);
        $this->loader = new CachedContentLoader($this->innerLoader);
    }

    public function testFindSingleReusesContentLoadedEarlierInTheSameRequest(): void
    {
        $content = $this->createContent();
        $this->innerLoader
            ->expects(self::once())
            ->method('findSingle')
            ->with(new ContentId(self::CONTENT_ID))
            ->willReturn($content);

        $this->loader->findSingle(new ContentId(self::CONTENT_ID));

        self::assertSame($content, $this->loader->findSingle(new ContentId(self::CONTENT_ID)));
    }

    /**
     * User A loads content they can read, the worker resets the services, then user B, who cannot read it,
     * asks for the same id and must get the inner loader's (permission-aware) answer, not A's cached item.
     */
    public function testFindSingleAfterResetDoesNotReturnContentCachedForThePreviousUser(): void
    {
        $this->innerLoader
            ->expects(self::exactly(2))
            ->method('findSingle')
            ->with(new ContentId(self::CONTENT_ID))
            ->willReturnOnConsecutiveCalls(
                $this->createContent(),
                self::throwException(new ArgumentsException('Could not find content')),
            );

        $this->loader->findSingle(new ContentId(self::CONTENT_ID));
        $this->loader->reset();

        $this->expectException(ArgumentsException::class);
        $this->expectExceptionMessage('Could not find content');
        $this->loader->findSingle(new ContentId(self::CONTENT_ID));
    }

    private function createContent(): Content
    {
        return new Content([
            'versionInfo' => new VersionInfo([
                'contentInfo' => new ContentInfo(['id' => self::CONTENT_ID]),
            ]),
        ]);
    }
}
