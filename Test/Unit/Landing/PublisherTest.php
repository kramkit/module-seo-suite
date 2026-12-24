<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Landing;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Landing\Ownership;
use KramKit\SeoSuite\Model\Landing\Pages;
use KramKit\SeoSuite\Model\Landing\Profiles;
use KramKit\SeoSuite\Model\Landing\Publisher;
use KramKit\SeoSuite\Model\Page\Text;
use Magento\Cms\Model\Page;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\Website;
use PHPUnit\Framework\TestCase;

class PublisherTest extends TestCase
{
    private const PROFILE = '[{
        "key":"bicycles","type":"landing","name":"Bikes & gear","title":"{name}",
        "url_key":"bikes/{id}","h1":"{name} at {store}","meta_title":"Bikes at {website}",
        "sections":[{"heading":"Intro & uses","text":"Compare {name}"},{"text":"Browse {path}"},
            {"heading":"Details","text":"Third section"},{"text":"Fourth section"}]
    }]';

    private Pages $pages;
    private LockManagerInterface $lock;
    private Publisher $publisher;
    private Store $store;

    protected function setUp(): void
    {
        $this->pages = $this->createMock(Pages::class);
        $this->lock = $this->createMock(LockManagerInterface::class);
        $website = $this->createStub(Website::class);
        $website->method('getName')->willReturn('Main');
        $this->store = $this->createStub(Store::class);
        $this->store->method('getWebsite')->willReturn($website);
        $this->store->method('getId')->willReturn(3);
        $this->store->method('getName')->willReturn('Shop');
        $this->store->method('isActive')->willReturn(true);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $scope->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === 'kramkit_seo/landing_profiles/profiles' ? self::PROFILE : null
        );
        $profiles = new Profiles(new Text(), new TranslitUrl($scope), new Escaper());
        $this->publisher = new Publisher(new Config($scope), $profiles, new Ownership(), $this->pages, $this->lock);
    }

    public function testPreviewUsesConfiguredProfileAndEscapesAllFourSections(): void
    {
        $this->pages->expects(self::never())->method('save');
        $this->lock->expects(self::never())->method('lock');
        $plan = $this->publisher->run($this->store)['landing:bicycles'];
        self::assertSame('create', $plan['action']);
        self::assertNull($plan['page_id']);
        self::assertSame('bikes/bicycles', $plan['fields']['identifier']);
        self::assertSame('Bikes & gear at Shop', $plan['fields']['content_heading']);
        self::assertSame('Bikes at Main', $plan['fields']['meta_title']);
        self::assertFalse($plan['fields']['is_active']);
        self::assertStringContainsString('Intro &amp; uses', $plan['fields']['content']);
        self::assertSame(4, substr_count($plan['fields']['content'], '<section '));
        self::assertStringContainsString('Browse bikes/bicycles', $plan['fields']['content']);
    }

    public function testApplyCreatesDraftAndUnchangedRerunSkipsSave(): void
    {
        $this->lock->expects(self::exactly(2))->method('lock')->willReturn(true);
        $this->lock->expects(self::exactly(2))->method('unlock')->willReturn(true);
        $this->pages->expects(self::exactly(2))->method('transaction')->willReturnCallback(
            static fn (array $identifiers, array $ids, callable $work) => $work()
        );
        $saved = [];
        $this->pages->method('managed')->willReturnCallback(static function () use (&$saved): array {
            return $saved;
        });
        $this->pages->method('onlyAssignedTo')->willReturn(true);
        $this->pages->expects(self::once())->method('save')->willReturnCallback(function (?Page $page, int $storeId, array $fields) use (&$saved): int {
            self::assertNull($page);
            self::assertSame(3, $storeId);
            $saved[] = $this->page($fields);
            return 12;
        });

        $applied = $this->publisher->run($this->store, apply: true)['landing:bicycles'];
        self::assertSame(12, $applied['page_id']);
        self::assertSame('unchanged', $this->publisher->run($this->store, apply: true)['landing:bicycles']['action']);
    }

    public function testManualChangesToManagedPageStopThePlan(): void
    {
        $this->pages->expects(self::never())->method('save');
        $this->lock->expects(self::never())->method('lock');
        $fields = $this->publisher->run($this->store)['landing:bicycles']['fields'];
        $fields['meta_title'] = 'Written in Magento Admin';
        $this->pages->method('managed')->willReturn([$this->page($fields)]);
        $this->pages->method('onlyAssignedTo')->willReturn(true);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('edited or has conflicting ownership');
        $this->publisher->run($this->store);
    }

    public function testAnUnmanagedPageAtTheRequestedPathStopsThePlan(): void
    {
        $this->pages->expects(self::once())->method('matching')->willReturn([$this->page(['identifier' => 'bikes/bicycles'])]);
        $this->lock->expects(self::never())->method('lock');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The URL path bikes/bicycles is already in use.');
        $this->publisher->run($this->store);
    }

    public function testBrandProfileCanPublishAtItsOwnUrl(): void
    {
        $this->pages->expects(self::never())->method('save');
        $this->lock->expects(self::never())->method('lock');
        $plan = $this->publisher->run($this->store, '[{
            "key":"acme","type":"brand","name":"Acme","title":"{name}",
            "url_key":"brands/{id}","publish":true
        }]');
        self::assertSame('brands/acme', $plan['brand:acme']['fields']['identifier']);
        self::assertTrue($plan['brand:acme']['fields']['is_active']);
    }

    public function testSharedManagedPageStopsThePlan(): void
    {
        $this->pages->expects(self::never())->method('save');
        $this->lock->expects(self::never())->method('lock');
        $fields = $this->publisher->run($this->store)['landing:bicycles']['fields'];
        $this->pages->method('managed')->willReturn([$this->page($fields)]);
        $this->pages->method('onlyAssignedTo')->willReturn(false);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('edited or has conflicting ownership');
        $this->publisher->run($this->store);
    }

    public function testMoreThanFourSectionsAreRejected(): void
    {
        $this->pages->expects(self::never())->method('managed');
        $this->lock->expects(self::never())->method('lock');
        $rows = json_decode(self::PROFILE, true, flags: JSON_THROW_ON_ERROR);
        $rows[0]['sections'][] = ['text' => 'Fifth section'];
        $this->expectExceptionMessage('Specify up to four text sections');
        $this->publisher->run($this->store, json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private function page(array $fields): Page
    {
        $page = $this->createStub(Page::class);
        $page->method('getId')->willReturn(12);
        foreach ([
            'identifier' => 'getIdentifier', 'title' => 'getTitle', 'content_heading' => 'getContentHeading',
            'meta_title' => 'getMetaTitle', 'meta_description' => 'getMetaDescription', 'meta_keywords' => 'getMetaKeywords',
            'content' => 'getContent', 'page_layout' => 'getPageLayout', 'is_active' => 'isActive',
        ] as $field => $method) {
            if (array_key_exists($field, $fields)) {
                $page->method($method)->willReturn($fields[$field]);
            }
        }
        return $page;
    }
}
