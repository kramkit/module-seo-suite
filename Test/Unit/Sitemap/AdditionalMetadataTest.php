<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Sitemap;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Sitemap\AdditionalMetadata;
use KramKit\SeoSuite\Model\Sitemap\ConfigBackend;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class AdditionalMetadataTest extends TestCase
{
    #[DataProvider('scopedValues')]
    public function testNormalizesStoreValues(string $priority, string $frequency, array $expected): void
    {
        $scope = $this->createMock(ScopeConfigInterface::class);
        $scope->expects(self::exactly(2))->method('getValue')->willReturnCallback(
            static function (string $path, string $type, int $storeId) use ($priority, $frequency): string {
                self::assertSame('store', $type);
                self::assertSame(8, $storeId);
                return match ($path) {
                    'kramkit_seo/sitemap/extra_priority' => $priority,
                    'kramkit_seo/sitemap/extra_changefreq' => $frequency,
                };
            }
        );
        self::assertSame($expected, (new AdditionalMetadata(new Config($scope)))->forStore(8));
    }

    public static function scopedValues(): iterable
    {
        yield 'empty values' => ['', '', ['priority' => '0.5', 'changeFrequency' => 'weekly']];
        yield 'zero priority' => ['0', 'never', ['priority' => '0.0', 'changeFrequency' => 'never']];
        yield 'native precision' => ['0.75', 'hourly', ['priority' => '0.8', 'changeFrequency' => 'hourly']];
        yield 'highest priority' => ['1.00', 'always', ['priority' => '1.0', 'changeFrequency' => 'always']];
        yield 'invalid deployment values' => ['1.1', 'someday', ['priority' => '0.5', 'changeFrequency' => 'weekly']];
    }

    #[DataProvider('invalidSettings')]
    public function testAdminRejectsInvalidValuesBeforeSaving(string $path, string $value, string $message): void
    {
        $backend = (new ReflectionClass(ConfigBackend::class))->newInstanceWithoutConstructor();
        $backend->setData(['path' => Config::PREFIX . $path, 'value' => $value]);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage($message);
        $backend->beforeSave();
    }

    public static function invalidSettings(): iterable
    {
        $priority = 'Enter a sitemap priority between 0 and 1, or leave it blank.';
        yield 'negative priority' => [AdditionalMetadata::PRIORITY_PATH, '-0.1', $priority];
        yield 'precision above range' => [AdditionalMetadata::PRIORITY_PATH, '1.001', $priority];
        yield 'nonnumeric value' => [AdditionalMetadata::PRIORITY_PATH, 'one', $priority];
        yield 'unknown frequency' => [
            AdditionalMetadata::FREQUENCY_PATH,
            'quarterly',
            'Choose a supported sitemap change frequency.',
        ];
    }
}
