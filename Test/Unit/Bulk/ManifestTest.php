<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Bulk;

use KramKit\SeoSuite\Model\Bulk\Manifest;
use KramKit\SeoSuite\Model\Bulk\PlanCsv;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

final class ManifestTest extends TestCase
{
    public function testGalleryOnlyPlanUsesNewVersionWithoutChangingCsvColumns(): void
    {
        $manifest = new Manifest();
        $plan = $manifest->create(3, 'gb', 'https://store.example/gb/', [[
            'type' => 'product', 'id' => 6, 'image_id' => 10, 'shared' => false, 'cms_assignments' => [],
            'before' => [], 'after' => [],
            'gallery' => [[
                'id' => 11, 'file' => '/side.jpg', 'position' => 3, 'roles' => ['thumbnail'],
                'before' => ['value' => '=Inherited', 'local' => false], 'after' => 'Rear view',
            ]],
        ]]);
        $manifest->validate($plan);
        self::assertSame(2, $plan['version']);
        $csv = iterator_to_array((new PlanCsv())->lines($plan), false);
        self::assertSame(
            'store_id,type,entity_id,field,before,after,had_store_override,shared_cms',
            trim($csv[0])
        );
        self::assertSame(['3', 'product', '6', 'gallery:11:/side.jpg', "'=Inherited", 'Rear view', '0', '0'],
            str_getcsv(trim($csv[1]), ',', '"', '')
        );
        $plan['version'] = 1;
        $this->expectException(LocalizedException::class);
        $manifest->validate($plan);
    }

    public function testGalleryCannotWriteTheSameImageTwice(): void
    {
        $manifest = new Manifest();
        $image = [
            'id' => 11, 'file' => '/side.jpg', 'position' => 3, 'roles' => [],
            'before' => ['value' => null, 'local' => false], 'after' => 'Rear view',
        ];
        $plan = $manifest->create(3, 'gb', 'https://store.example/gb/', [[
            'type' => 'product', 'id' => 6, 'image_id' => 10, 'shared' => false, 'cms_assignments' => [],
            'before' => [], 'after' => [], 'gallery' => [$image, $image],
        ]]);
        $this->expectException(LocalizedException::class);
        $manifest->validate($plan);
    }

    public function testPlanPreservesInheritedStateAndExportsSafeCsv(): void
    {
        $manifest = new Manifest();
        $plan = $manifest->create(3, 'gb', 'https://store.example/gb/', [[
            'type' => 'category', 'id' => 6, 'image_id' => null, 'shared' => false, 'cms_assignments' => [],
            'before' => ['title' => ['value' => '+ Existing', 'local' => false]],
            'after' => ['title' => 'New café heading'],
        ]]);
        $path = sys_get_temp_dir() . '/template-plan-' . bin2hex(random_bytes(12)) . '.json';

        try {
            $manifest->save($path, $plan);
            self::assertSame($plan, $manifest->load($path));
            self::assertSame(1, $plan['version']);
            self::assertSame(0600, fileperms($path) & 0777);
            $csv = iterator_to_array((new PlanCsv())->lines($plan), false);
            self::assertStringContainsString("'+ Existing", $csv[1]);
            self::assertStringContainsString('New café heading', $csv[1]);

            $this->expectException(LocalizedException::class);
            $manifest->save($path, $plan);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testPlanCannotChangeSharedCmsUrl(): void
    {
        $manifest = new Manifest();
        $plan = $manifest->create(3, 'gb', 'https://store.example/gb/', [[
            'type' => 'cms', 'id' => 6, 'image_id' => null, 'shared' => true, 'cms_assignments' => [0],
            'before' => ['url_key' => ['value' => 'old', 'local' => true]],
            'after' => ['url_key' => 'new'],
        ]]);

        $this->expectException(LocalizedException::class);
        $manifest->save('/unused-template-plan.json', $plan);
    }
}
