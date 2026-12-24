<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Draft;

use KramKit\SeoSuite\Model\Draft\PublicationAccess;
use Magento\Framework\AuthorizationInterface;
use PHPUnit\Framework\TestCase;

final class PublicationAccessTest extends TestCase
{
    public function testPermissionsFollowTheStoredTarget(): void
    {
        $auth = $this->createStub(AuthorizationInterface::class);
        $auth->method('isAllowed')->willReturnCallback(
            static fn(string $acl): bool => in_array($acl, ['KramKit_SeoSuite::edit', 'Magento_Catalog::products'], true)
        );
        $allows = static fn(string $type, string $field): bool => PublicationAccess::allows(
            $auth,
            ['entity_type' => $type, 'field' => $field]
        );
        self::assertTrue($allows('category', 'meta_title'));
        self::assertTrue($allows('product', 'short_description'));
        self::assertFalse($allows('category', 'short_description'));
        self::assertFalse($allows('category', 'description'));
        self::assertFalse($allows('unknown', 'description'));
    }

    public function testRequestAccessAloneDoesNotAllowPublication(): void
    {
        $auth = $this->createStub(AuthorizationInterface::class);
        $auth->method('isAllowed')->willReturnCallback(static fn(string $acl): bool => $acl !== 'KramKit_SeoSuite::edit');
        self::assertFalse(PublicationAccess::allows($auth, ['entity_type' => 'product', 'field' => 'description']));
        self::assertFalse(PublicationAccess::allows($auth, ['entity_type' => 'category', 'field' => 'h1']));
    }
}
