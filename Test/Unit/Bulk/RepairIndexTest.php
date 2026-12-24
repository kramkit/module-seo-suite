<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Bulk;

use KramKit\SeoSuite\Model\Bulk\RepairIndex;
use PHPUnit\Framework\TestCase;

final class RepairIndexTest extends TestCase
{
    private function page(string $type, int $id, string $title, bool $selected = true): array
    {
        return [
            'type' => $type, 'id' => $id, 'name' => 'Page ' . $id,
            'identifier' => $type . '-' . $id, 'path' => '/' . $type . '-' . $id,
            'effective' => ['title' => $title, 'description' => '', 'h1' => ''],
            'stored' => ['title' => $title, 'description' => '', 'h1' => ''],
            'selected' => $selected, 'shared' => false, 'blocked' => [],
        ];
    }

    private function build(array $pages, array $fields = ['title'], string $source = 'stored'): array
    {
        return (new RepairIndex())->build($pages, [
            'fields' => $fields, 'source' => $source, 'strategy' => 'name',
        ], ['title' => 60, 'description' => 160, 'h1' => 70]);
    }

    public function testOneOriginalIsKeptAcrossTypesAndSameNumericIds(): void
    {
        $result = $this->build([
            $this->page('product', 1, 'Shared'),
            $this->page('category', 1, 'shared'),
            $this->page('cms', 1, '  SHARED  '),
            $this->page('product', 2, ''),
        ]);
        self::assertCount(2, $result['rows']);
        self::assertCount(2, array_unique(array_map(
            static fn (array $row): string => $row['type'] . ':' . $row['id'],
            $result['rows']
        )));
        foreach ($result['rows'] as $row) {
            self::assertNotSame('shared', mb_strtolower(trim($row['after']['title'])));
        }
        self::assertFalse($result['more']);
    }

    public function testOutsideSelectionAndProtectedMembersRemainUnchanged(): void
    {
        $shared = $this->page('cms', 3, 'Common');
        $shared['shared'] = true;
        $blocked = $this->page('product', 4, 'Common');
        $blocked['blocked'] = ['title' => true];
        $result = $this->build([
            $this->page('product', 1, 'Common'),
            $this->page('category', 2, 'Common'),
            $shared,
            $blocked,
            $this->page('cms', 5, 'Common', false),
        ]);
        $keys = array_map(static fn (array $row): string => $row['type'] . ':' . $row['id'], $result['rows']);
        self::assertContains('product:1', $keys);
        self::assertContains('category:2', $keys);
        self::assertNotContains('cms:3', $keys);
        self::assertNotContains('product:4', $keys);
        self::assertNotContains('cms:5', $keys);
    }

    public function testCandidatesAvoidStoredAndEffectiveValuesAndFieldsStaySeparate(): void
    {
        $first = $this->page('product', 1, 'Repeated');
        $second = $this->page('product', 2, 'Repeated');
        $second['name'] = 'Blue';
        $collision = $this->page('cms', 3, 'Independent', false);
        $collision['stored']['title'] = 'Repeated | Blue';
        $collision['effective']['title'] = 'Repeated | product-2';
        $first['stored']['description'] = $first['effective']['description'] = 'Repeated';
        $second['stored']['description'] = $second['effective']['description'] = 'Unique';
        $result = $this->build([$first, $second, $collision], ['title', 'description']);
        self::assertCount(1, $result['rows']);
        $after = $result['rows'][0]['after'];
        self::assertArrayNotHasKey('description', $after);
        self::assertNotContains(mb_strtolower($after['title']), ['repeated | blue', 'repeated | product-2']);
    }

    public function testLargeCatalogChecksEveryPageBeyondTheFormerLimit(): void
    {
        $pages = [];
        for ($i = 1; $i <= 1002; ++$i) {
            $pages[] = $this->page('product', $i, 'Repeated');
        }
        $keeper = $this->page('cms', 1, 'Repeated', false);
        $pages[] = $keeper;
        $collision = $this->page('cms', 2, 'Repeated | Page 1', false);
        $pages[] = $collision;
        $result = $this->build($pages);
        self::assertCount(1002, $result['rows']);
        self::assertFalse($result['more']);
        foreach ($result['rows'] as $row) {
            self::assertNotSame('repeated | page 1', mb_strtolower($row['after']['title']));
        }
    }
}
