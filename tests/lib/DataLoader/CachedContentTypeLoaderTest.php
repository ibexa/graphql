<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\GraphQL\DataLoader;

use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\GraphQL\DataLoader\CachedContentTypeLoader;
use Ibexa\GraphQL\DataLoader\ContentTypeLoader;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Ibexa\GraphQL\DataLoader\CachedContentTypeLoader
 */
final class CachedContentTypeLoaderTest extends TestCase
{
    private const CONTENT_TYPE_ID = 2;
    private const CONTENT_TYPE_IDENTIFIER = 'article';

    /** @var ContentTypeLoader&MockObject */
    private MockObject $innerLoader;

    private CachedContentTypeLoader $loader;

    protected function setUp(): void
    {
        $this->innerLoader = $this->createMock(ContentTypeLoader::class);
        $this->loader = new CachedContentTypeLoader($this->innerLoader);
    }

    public function testLoadReusesContentTypeLoadedEarlierInTheSameRequest(): void
    {
        $contentType = $this->createContentType('Article');
        $this->innerLoader
            ->expects(self::once())
            ->method('load')
            ->with(self::CONTENT_TYPE_ID)
            ->willReturn($contentType);

        $this->loader->load(self::CONTENT_TYPE_ID);

        self::assertSame($contentType, $this->loader->load(self::CONTENT_TYPE_ID));
    }

    /**
     * The inner loader resolves names in the current SiteAccess languages, so after the worker resets the services
     * a request on another SiteAccess (or after the content type was edited) must get a freshly loaded object.
     */
    public function testLoadAfterResetDoesNotReturnContentTypeCachedForThePreviousRequest(): void
    {
        $reloadedContentType = $this->createContentType('Artikel');
        $this->innerLoader
            ->expects(self::exactly(2))
            ->method('load')
            ->with(self::CONTENT_TYPE_ID)
            ->willReturnOnConsecutiveCalls($this->createContentType('Article'), $reloadedContentType);

        $this->loader->load(self::CONTENT_TYPE_ID);
        $this->loader->reset();

        self::assertSame($reloadedContentType, $this->loader->load(self::CONTENT_TYPE_ID));
    }

    public function testLoadReusesContentTypeLoadedByIdentifier(): void
    {
        $contentType = $this->createContentType('Article');
        $this->innerLoader
            ->expects(self::once())
            ->method('loadByIdentifier')
            ->with(self::CONTENT_TYPE_IDENTIFIER)
            ->willReturn($contentType);
        $this->innerLoader
            ->expects(self::never())
            ->method('load');

        self::assertSame($contentType, $this->loader->loadByIdentifier(self::CONTENT_TYPE_IDENTIFIER));
        self::assertSame($contentType, $this->loader->load(self::CONTENT_TYPE_ID));
    }

    private function createContentType(string $name): ContentType
    {
        return new ContentType([
            'id' => self::CONTENT_TYPE_ID,
            'identifier' => self::CONTENT_TYPE_IDENTIFIER,
            'names' => ['eng-GB' => $name],
            'mainLanguageCode' => 'eng-GB',
        ]);
    }
}
