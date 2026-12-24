<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Audit;

use Generator;
use KramKit\SeoSuite\Console\Audit;
use KramKit\SeoSuite\Model\Audit\Csv;
use KramKit\SeoSuite\Model\Audit\Inspection;
use KramKit\SeoSuite\Model\Audit\Limits;
use KramKit\SeoSuite\Model\Audit\Report;
use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

final class AuditTest extends TestCase
{
    public function testUnicodeLengthsWhitespaceAndDuplicates(): void
    {
        $rows = [
            [
                'entity_type' => 'product', 'entity_id' => 1, 'meta_title' => 'CAFÉ ANKLE BOOTS',
                'meta_description' => "\u{00A0}\t", 'request_path' => 'Boots.html',
            ],
            [
                'entity_type' => 'category', 'entity_id' => 4, 'meta_title' => " café ankle\u{00A0}boots ",
                'meta_description' => str_repeat('é', 161), 'request_path' => 'boots.html',
            ],
        ];
        $inspection = $this->inspection();

        $findings = iterator_to_array($inspection->inspect($rows), false);

        self::assertSame(
            ['too_short', 'duplicate', 'missing', 'too_short', 'duplicate', 'too_long'],
            array_column($findings, 'issue')
        );
        self::assertSame([16, 16, 161], array_column($findings, 'length'));
        self::assertSame('category', $findings[1]['first_entity_type']);
        self::assertSame(4, $findings[1]['first_entity_id']);
        self::assertSame('product', $findings[4]['first_entity_type']);
        self::assertSame(1, $findings[4]['first_entity_id']);
        self::assertSame([2, 2], array_column($findings, 'duplicate_count'));
        $otherStore = iterator_to_array($inspection->inspect([$rows[1]]), false);
        self::assertSame(['too_short', 'too_long'], array_column($otherStore, 'issue'));
    }

    public function testCommandSelectsStoreAndOutputsJson(): void
    {
        $manager = $this->createStub(StoreManagerInterface::class);
        $manager->method('getStores')->willReturn([
            $this->store(4, 'gb'),
            $this->store(3, 'inactive', false),
            $this->store(2, 'default'),
            $this->store(0, 'admin'),
        ]);
        $source = $this->createMock(Source::class);
        $source->expects(self::exactly(4))->method('read')->willReturnCallback(static function (): Generator {
            yield ['entity_type' => 'product', 'entity_id' => 8, 'meta_title' => 'Café boots'];
        });
        $tester = new CommandTester(new Audit(new Scope($manager), $source, $this->inspection(), new NullLogger()));

        $tester->execute(['--format' => 'json', '--store' => 'gb']);
        self::assertSame(0, $tester->getStatusCode());
        self::assertSame([4], array_column(json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR), 'store_id'));

        $tester->execute(['--format' => 'json', '--store' => '2']);
        self::assertSame(['default'], array_column(json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR), 'store_code'));

        $tester->execute(['--format' => 'json']);
        $json = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([2, 4], array_column($json, 'store_id'));
        self::assertSame(['too_short', 'too_short'], array_column($json, 'issue'));

        $tester->execute(['--store' => 'missing', '--format' => 'json'], ['capture_stderr_separately' => true]);
        self::assertSame(2, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertStringContainsString('Unknown or inactive', $tester->getErrorOutput());
    }

    public function testFailedJsonScanNeverPublishesPartialReport(): void
    {
        $manager = $this->createStub(StoreManagerInterface::class);
        $manager->method('getStores')->willReturn([$this->store(2, 'default')]);
        $source = $this->createStub(Source::class);
        $source->method('read')->willReturnCallback(static function (): Generator {
            yield ['entity_type' => 'product', 'entity_id' => 8, 'meta_title' => 'Café boots'];
            throw new RuntimeException('Read failed');
        });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $tester = new CommandTester(new Audit(new Scope($manager), $source, $this->inspection(), $logger));

        $tester->execute(['--format' => 'json'], ['capture_stderr_separately' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertStringContainsString('could not be completed', $tester->getErrorOutput());
    }

    public function testReportFiltersAfterFindingCrossTypeDuplicatesAndExportsSafeCells(): void
    {
        $store = $this->store(7, 'gb');
        $source = $this->createMock(Source::class);
        $source->expects(self::once())->method('read')->with($store, null, [], true)
            ->willReturnCallback(static function (): Generator {
                yield ['entity_type' => 'product', 'entity_id' => 8, 'meta_title' => 'Straße du Café'];
                yield [
                    'entity_type' => 'category', 'entity_id' => 8, 'meta_title' => "STRASSE DU\u{00A0}CAFÉ",
                    'name' => " =SUM(A1)\nCategory",
                ];
                yield ['entity_type' => 'cms', 'entity_id' => 9, 'meta_title' => 'Strasse du café'];
            });
        $report = new Report($source, $this->inspection());
        $filters = $report->filters(['type' => 'category', 'issue' => 'duplicate', 'q' => 'Category']);

        [$headers, $finding] = iterator_to_array((new Csv($report))->lines($store, $filters), false);

        $record = array_combine($headers, $finding);
        self::assertSame('category', $record['entity_type']);
        self::assertSame("' =SUM(A1)\nCategory", $record['name']);
        self::assertSame('product', $record['first_entity_type']);
        self::assertSame('8', $record['first_entity_id']);
        self::assertSame('3', $record['duplicate_count']);
    }

    public function testReportIncludesTheFirstDuplicateOnPageOneAndCountsMatchesBeyondBothPages(): void
    {
        $store = $this->store(7, 'gb');
        $source = $this->createMock(Source::class);
        $source->expects(self::exactly(2))->method('read')->with($store, null, [], true)
            ->willReturnCallback(static function (): Generator {
                for ($id = 1; $id <= Report::PAGE_SIZE + 1; ++$id) {
                    yield 0 => ['entity_type' => 'product', 'entity_id' => $id, 'meta_title' => 'Shared title'];
                }
                yield 0 => ['entity_type' => 'category', 'entity_id' => 1, 'meta_title' => 'Shared title'];
                yield 0 => ['entity_type' => 'cms', 'entity_id' => 1, 'meta_title' => 'Shared title'];
            });
        $report = new Report($source, $this->inspection());
        $filters = $report->filters(['type' => 'product', 'field' => 'meta_title', 'issue' => 'duplicate']);

        $first = $report->page($store, $filters);
        $second = $report->page($store, ['p' => 2] + $filters);

        self::assertTrue($first['has_next']);
        self::assertSame(range(1, Report::PAGE_SIZE), array_column($first['rows'], 'entity_id'));
        self::assertSame(2, $first['rows'][0]['findings'][0]['first_entity_id']);
        self::assertSame(Report::PAGE_SIZE + 3, $first['rows'][0]['findings'][0]['duplicate_count']);
        self::assertFalse($second['has_next']);
        self::assertSame([Report::PAGE_SIZE + 1], array_column($second['rows'], 'entity_id'));
        self::assertSame(1, $second['rows'][0]['findings'][0]['first_entity_id']);
        self::assertSame(Report::PAGE_SIZE + 3, $second['rows'][0]['findings'][0]['duplicate_count']);
    }

    public function testCommandAndReportUseSelectedStoreLimitsAndOptionalKeywords(): void
    {
        $manager = $this->createStub(StoreManagerInterface::class);
        $defaultStore = $this->store(2, 'default');
        $customStore = $this->store(7, 'gb');
        $manager->method('getStores')->willReturn([$defaultStore, $customStore]);
        $source = $this->createStub(Source::class);
        $source->method('read')->willReturnCallback(static function (): Generator {
            yield ['entity_type' => 'product', 'entity_id' => 8, 'meta_title' => 'Café boots', 'meta_keywords' => 'café leather'];
            yield ['entity_type' => 'category', 'entity_id' => 5, 'meta_keywords' => 'CAFÉ LEATHER'];
            yield ['entity_type' => 'cms', 'entity_id' => 7, 'meta_keywords' => null, 'heading' => str_repeat('é', 71)];
        });

        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(static fn (string $path, string $scope, int $id): string =>
            $id !== 7 ? '' : match ($path) {
                'kramkit_seo/audit/meta_title_length' => '5-10',
                'kramkit_seo/audit/meta_keywords_length' => '1-4',
                'kramkit_seo/audit/heading_length' => '80-1',
                default => '',
            });
        $config->method('isSetFlag')->willReturnCallback(static fn (string $path, string $scope, int $id): bool =>
            $path === 'kramkit_seo/audit/meta_keywords' && $id === 7);
        $inspection = $this->inspection($config);
        $tester = new CommandTester(new Audit(new Scope($manager), $source, $inspection, new NullLogger()));

        $tester->execute(['--format' => 'json']);
        self::assertSame(0, $tester->getStatusCode());
        $findings = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['meta_title', 'heading'], array_column(array_filter($findings, static fn ($row) => $row['store_id'] === 2), 'field'));
        self::assertSame(
            ['too_long', 'duplicate', 'too_long', 'duplicate', 'too_long', 'missing'],
            array_column(array_filter($findings, static fn ($row) => $row['store_id'] === 7), 'issue')
        );
        self::assertSame([2, 2], array_column($findings, 'duplicate_count'));

        $report = new Report($source, $inspection);
        self::assertFalse($report->hasKeywordFindings($defaultStore));
        self::assertTrue($report->hasKeywordFindings($customStore));
        $grid = $report->page($customStore, $report->filters(['field' => 'meta_keywords', 'issue' => 'duplicate']));
        self::assertSame([8, 5], array_column($grid['rows'], 'entity_id'));
        self::assertSame(5, $grid['rows'][0]['findings'][0]['first_entity_id']);
        self::assertSame(8, $grid['rows'][1]['findings'][0]['first_entity_id']);
    }

    private function inspection(?ScopeConfigInterface $config = null): Inspection
    {
        if ($config === null) {
            $config = $this->createStub(ScopeConfigInterface::class);
            $config->method('isSetFlag')->willReturn(false);
        }
        return new Inspection(new Limits(new Config($config)));
    }

    public function testValidRanges(): void
    {
        self::assertNull(Limits::parse(''));
        self::assertSame([0, 60], Limits::parse('0-60'));
        self::assertSame([30, 60], Limits::parse(' 30 – 60 '));
        self::assertSame([1, 65535], Limits::parse('1-65535'));
    }

    #[DataProvider('invalidRanges')]
    public function testRejectsInvalidRanges(string $range): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Limits::parse($range);
    }

    public static function invalidRanges(): iterable
    {
        yield ['-1-60'];
        yield ['30-20'];
        yield ['0-0'];
        yield ['1-65536'];
        yield ['1.5-40'];
        yield ["30-60\n70-80"];
    }

    private function store(int $id, string $code, bool $active = true): StoreInterface
    {
        return $this->createConfiguredStub(StoreInterface::class, [
            'getId' => $id, 'getCode' => $code, 'getIsActive' => $active,
        ]);
    }
}
