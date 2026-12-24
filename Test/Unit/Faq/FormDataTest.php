<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Model\Faq\FormData;
use Magento\Framework\App\Request\DataPersistorInterface;
use PHPUnit\Framework\TestCase;

final class FormDataTest extends TestCase
{
    public function testRetainsInvalidFieldsAndBlankTranslationsWithoutSessionSecrets(): void
    {
        $values = FormData::bounded([
            'content' => '<strong>New title</strong>', 'items' => '12:9999999:bad:1',
            'targets' => "path:/one\ninvalid", 'store_id' => '2', 'sort_order' => '-4',
            'is_active' => '1', 'on_landing' => '0',
            'localized' => [1 => 'Texte français', 2 => ''],
            'form_key' => 'private', 'key' => 'private', 'translations' => 'private',
        ]);
        self::assertSame('12:9999999:bad:1', $values['items']);
        self::assertSame("path:/one\ninvalid", $values['targets']);
        self::assertSame('<strong>New title</strong>', $values['content']);
        self::assertSame([1 => 'Texte français', 2 => ''], $values['localized']);
        self::assertSame('-4', $values['sort_order']);
        self::assertArrayNotHasKey('form_key', $values);
        self::assertArrayNotHasKey('key', $values);
        self::assertArrayNotHasKey('translations', $values);
        self::assertSame($values, FormData::bounded($values));
    }

    public function testFailedFormCanOnlyBeRecoveredByTheSameRecordAndOnlyOnce(): void
    {
        $state = [];
        $session = $this->createStub(DataPersistorInterface::class);
        // Mutable closures model the per-administrator data persistor.
        $session->method('get')->willReturnCallback(static function ($key) use (&$state) {
            return $state[$key] ?? null;
        });
        $session->method('set')->willReturnCallback(static function ($key, $value) use (&$state) {
            $state[$key] = $value;
        });
        $session->method('clear')->willReturnCallback(static function ($key) use (&$state) {
            unset($state[$key]);
        });
        FormData::remember($session, 'group', 7, ['content' => 'Changed', 'localized' => [2 => '']]);
        self::assertNull(FormData::recover($session, 'answer', 7));
        self::assertNull(FormData::recover($session, 'group', 0));
        self::assertSame('Changed', FormData::recover($session, 'group', 7)['content']);
        self::assertNull(FormData::recover($session, 'group', 7));
    }

    public function testScopeAcceptsDefaultAndRejectsUntrustedStructures(): void
    {
        self::assertSame(0, FormData::scope('0'));
        self::assertSame(2, FormData::scope('2'));
        self::assertSame('', FormData::scope(['2']));
        self::assertSame('', FormData::scope('-1'));
        self::assertSame('', FormData::scope(null));
    }

    public function testIncompleteSubmissionDoesNotInventMissingFieldsOrUncheckFlags(): void
    {
        $partial = FormData::bounded(['content' => 'Changed', 'localized' => [1 => 'One']]);
        self::assertArrayNotHasKey('items', $partial);
        self::assertArrayNotHasKey('targets', $partial);
        self::assertArrayNotHasKey('is_active', $partial);
        $complete = FormData::bounded(['content' => 'Changed', 'localized' => [1 => 'One'], 'view_count' => '1']);
        self::assertSame('0', $complete['is_active']);
        self::assertSame('0', $complete['on_landing']);
    }

    public function testOversizedOrMalformedDataIsRejectedWithoutPartialRestoration(): void
    {
        self::assertNull(FormData::bounded(['content' => str_repeat('a', 65537)]));
        self::assertNull(FormData::bounded(['localized' => array_fill(1, 501, '')]));
        self::assertNull(FormData::bounded(['localized' => [0 => 'Invalid store']]));
        self::assertNull(FormData::bounded(['localized' => [1 => ['Nested']]]));
        self::assertNull(FormData::bounded(['content' => "\xff"]));
        self::assertNull(FormData::bounded(['items' => [], 'localized' => []]));
        self::assertNull(FormData::bounded(['localized' => array_fill(1, 5, str_repeat('a', 65536))]));
    }
}
