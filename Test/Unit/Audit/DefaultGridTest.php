<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Audit;

use Generator;
use KramKit\SeoSuite\Model\Audit\Editor;
use KramKit\SeoSuite\Model\Audit\Inspection;
use KramKit\SeoSuite\Model\Audit\PreviewStorage;
use KramKit\SeoSuite\Model\Audit\Report;
use KramKit\SeoSuite\Model\Audit\SavedViews;
use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Audit\Source;
use KramKit\SeoSuite\Model\Audit\WriteMetadata;
use Magento\Backend\Model\Auth\Session as Auth;
use Magento\Backend\Model\Session;
use Magento\Framework\Api\ObjectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Ui\Api\BookmarkManagementInterface;
use Magento\Ui\Api\BookmarkRepositoryInterface;
use Magento\Ui\Api\Data\BookmarkInterface;
use Magento\Ui\Api\Data\BookmarkSearchResultsInterface;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;

final class DefaultGridTest extends TestCase
{
    public function testOnlyAdminGridResolvesDefaultScope(): void
    {
        $store = $this->store();
        $manager = $this->createMock(StoreManagerInterface::class);
        $manager->expects(self::once())->method('getStore')->with(0)->willReturn($store);
        $manager->method('getStores')->willReturn([$store]);
        $scope = new Scope($manager);

        self::assertNull($scope->find('0'));
        self::assertSame($store, $scope->findGridStore('0'));
    }

    public function testDefaultGridUsesDedicatedCategorySource(): void
    {
        $source = $this->createMock(Source::class);
        $source->expects(self::never())->method('read');
        $source->expects(self::once())->method('readDefaultCategories')->willReturnCallback(
            static function (): Generator {
                yield ['entity_type' => 'category', 'entity_id' => 2, 'name' => 'Visible'];
                yield ['entity_type' => 'category', 'entity_id' => 5, 'name' => 'Disabled'];
            }
        );
        $report = $this->report($source);
        $filters = $report->filters(['store' => '0', 'type' => 'product', 'mode' => 'report']);

        self::assertSame('editor', $filters['mode']);
        self::assertSame('category', $filters['type']);
        self::assertSame([2, 5], array_column($report->page($this->store(), $filters)['rows'], 'entity_id'));
    }

    public function testDefaultPreviewRejectsOtherEntityTypes(): void
    {
        $source = $this->createMock(Source::class);
        $source->expects(self::never())->method('read');
        $source->expects(self::never())->method('readDefaultCategories');
        $editor = new Editor($source, $this->createStub(WriteMetadata::class));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('only for categories');
        $editor->preview($this->store(), ['product-3'], ['product-3' => ['meta_title' => 'Updated']]);
    }

    public function testDefaultApplyLocksCategoryAndWritesScopeZero(): void
    {
        $source = $this->createMock(Source::class);
        $source->expects(self::never())->method('read');
        $source->expects(self::once())->method('readDefaultCategories')->with([3], true)->willReturnCallback(
            static function (): Generator {
                yield ['entity_type' => 'category', 'entity_id' => 3, 'meta_title' => 'Before'];
            }
        );
        $writer = $this->createMock(WriteMetadata::class);
        $writer->expects(self::once())->method('transaction')->willReturnCallback(static fn (callable $write) => $write());
        $writer->expects(self::once())->method('write')->with('category', 3, 0, ['meta_title' => 'After']);
        $writer->expects(self::once())->method('refresh')->willReturn(true);
        $editor = new Editor($source, $writer);

        self::assertSame(['saved' => 1, 'refreshed' => true], $editor->apply($this->store(), [[
            'entity_type' => 'category', 'entity_id' => 3,
            'before' => ['meta_title' => 'Before'], 'after' => ['meta_title' => 'After'],
        ]]));
    }

    public function testDefaultApplyRequiresExplicitConfirmationAndConsumesTokenOnce(): void
    {
        $state = ['store' => 0, 'expires_at' => time() + 600, 'token' => 'preview', 'changes' => []];
        $session = $this->createStub(Session::class);
        $session->method('getData')->willReturnCallback(
            static function (string $key, bool $clear = false) use (&$state): array {
                $current = $state;
                if ($clear) {
                    $state = [];
                }
                return $current;
            }
        );
        $storage = new PreviewStorage($session);

        try {
            $storage->consume('preview', true);
            self::fail('Confirmation should be required for default scope.');
        } catch (LocalizedException $error) {
            self::assertStringContainsString('default category', $error->getMessage());
        }
        self::assertSame(0, $storage->consume('preview', false, true)['store']);
        self::assertSame([], $storage->current());
    }

    public function testBookmarkRestoresOnlyOwnedAndStructuredFilters(): void
    {
        $owned = $this->bookmark(7);
        $foreign = $this->bookmark(8);
        $results = $this->createStub(BookmarkSearchResultsInterface::class);
        $results->method('getItems')->willReturn([$owned, $foreign]);
        $management = $this->createMock(BookmarkManagementInterface::class);
        $management->expects(self::exactly(2))->method('loadByNamespace')->with('kramkit_seo_metadata_grid')
            ->willReturn($results);
        $repository = $this->createMock(BookmarkRepositoryInterface::class);
        $repository->expects(self::never())->method('delete');

        $views = new SavedViews(
            $this->auth(),
            $management,
            $repository,
            $this->createStub(ObjectFactory::class),
            $this->report($this->createStub(Source::class)),
            $this->createStub(Scope::class)
        );

        self::assertSame([[
            'id' => 'audit-' . str_repeat('7', 32), 'name' => 'My view',
            'filters' => ['store' => 0, 'mode' => 'editor', 'type' => 'category', 'issue' => '', 'field' => ''],
        ]], $views->all());
        $this->expectException(LocalizedException::class);
        $views->delete('audit-' . str_repeat('8', 32));
    }

    public function testBookmarkSavePersistsOnlyStructuredFiltersForCurrentAdmin(): void
    {
        $results = $this->createStub(BookmarkSearchResultsInterface::class);
        $results->method('getItems')->willReturn([]);
        $management = $this->createStub(BookmarkManagementInterface::class);
        $management->method('loadByNamespace')->willReturn($results);
        $scope = $this->createMock(Scope::class);
        $scope->expects(self::once())->method('findGridStore')->with('0')->willReturn($this->store());
        $bookmark = $this->createMock(BookmarkInterface::class);
        $bookmark->expects(self::once())->method('setUserId')->with(7)->willReturnSelf();
        $bookmark->expects(self::once())->method('setNamespace')->with('kramkit_seo_metadata_grid')->willReturnSelf();
        $bookmark->expects(self::once())->method('setIdentifier')
            ->with(self::matchesRegularExpression('/^audit-[a-f0-9]{32}$/D'))->willReturnSelf();
        $bookmark->expects(self::once())->method('setCurrent')->with(false)->willReturnSelf();
        $bookmark->expects(self::once())->method('setTitle')->with('Categories')->willReturnSelf();
        $filters = ['store' => 0, 'mode' => 'editor', 'type' => 'category', 'issue' => '', 'field' => ''];
        $bookmark->expects(self::once())->method('setConfig')->with(json_encode(['filters' => $filters]))->willReturnSelf();
        $factory = $this->createMock(ObjectFactory::class);
        $factory->expects(self::once())->method('create')->with(BookmarkInterface::class, [])->willReturn($bookmark);
        $repository = $this->createMock(BookmarkRepositoryInterface::class);
        $repository->expects(self::once())->method('save')->with($bookmark)->willReturn($bookmark);
        $views = new SavedViews(
            $this->auth(), $management, $repository, $factory, $this->report($this->createStub(Source::class)), $scope
        );

        self::assertSame($filters, $views->save(' Categories ', [
            'store' => '0', 'q' => 'metadata', 'p' => '2', 'user_id' => 8, 'form_key' => 'test',
        ]));
    }

    private function auth(): Auth
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(7);
        $auth = $this->createStub(Auth::class);
        $auth->method('__call')->willReturnMap([['getUser', [], $user]]);
        return $auth;
    }

    private function bookmark(int $userId): BookmarkInterface
    {
        $bookmark = $this->createStub(BookmarkInterface::class);
        $bookmark->method('getUserId')->willReturn($userId);
        $bookmark->method('getNamespace')->willReturn('kramkit_seo_metadata_grid');
        $bookmark->method('getIdentifier')->willReturn('audit-' . str_repeat((string) $userId, 32));
        $bookmark->method('getTitle')->willReturn('My view');
        $bookmark->method('getConfig')->willReturn(['filters' => [
            'store' => 0, 'type' => 'cms', 'q' => 'Specific metadata', 'p' => 9, 'selected' => [3],
        ]]);
        return $bookmark;
    }

    private function report(Source $source): Report
    {
        return new Report($source, $this->createStub(Inspection::class));
    }

    private function store(): StoreInterface
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(0);
        return $store;
    }
}
