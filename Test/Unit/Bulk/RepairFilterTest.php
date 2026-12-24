<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Bulk;

use KramKit\SeoSuite\Model\Bulk\RepairFilter;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RepairFilterTest extends TestCase
{
    private const OPTIONS = ['source' => 'stored', 'strategy' => 'name', 'fields' => ['title']];

    public function testCriteriaNarrowTheScopeAndNeverTurnAnEmptySelectionIntoAllTypes(): void
    {
        $filter = new RepairFilter(self::OPTIONS + [
            'type' => 'product', 'q' => 'éTé', 'targets' => 'product:3, category:3, product:8', 'ids' => '3, 5',
        ]);
        $row = ['entity_type' => 'product', 'entity_id' => 3, 'meta_description' => 'Été 2027'];
        self::assertTrue($filter->matches($row));
        self::assertFalse($filter->matches(['entity_type' => 'category'] + $row));
        self::assertFalse($filter->matches(['entity_id' => 5] + $row));
        self::assertFalse($filter->matches(['entity_id' => 8] + $row));
        self::assertFalse($filter->matches(['meta_description' => 'Winter'] + $row));
    }

    public static function invalid(): iterable
    {
        yield [['fields' => ['url_key']]];
        yield [['fields' => []]];
        yield [['fields' => [['title']]]];
        yield [['type' => 'home']];
        yield [['ids' => '1,2']];
        yield [['type' => 'category', 'ids' => '2,0']];
        yield [['source' => 'draft']];
        yield [['strategy' => 'replace']];
        yield [['targets' => 'product:2,category:0']];
        yield [['targets' => 'cms:3,4']];
        yield [['targets' => ['product:1']]];
        yield [['q' => str_repeat('z', 201)]];
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalidScopeBeforeAnyCatalogReads(array $input): void
    {
        $this->expectException(LocalizedException::class);
        new RepairFilter($input + self::OPTIONS);
    }
}
