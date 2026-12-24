<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Bulk;

use KramKit\SeoSuite\Cron\Templates;
use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Bulk\FailureNotification;
use KramKit\SeoSuite\Model\Bulk\Job;
use KramKit\SeoSuite\Model\Bulk\Manifest;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class CronNotificationTest extends TestCase
{
    public function testOnlyEnabledFailedJobsRequestANotification(): void
    {
        $stores = [];
        foreach (range(1, 5) as $id) {
            $store = $this->createStub(Store::class);
            $store->method('getId')->willReturn($id);
            $stores[] = $store;
        }
        $scope = $this->createStub(Scope::class);
        $scope->method('active')->willReturn($stores);
        $job = $this->createMock(Job::class);
        $job->method('scheduledEnabled')->willReturnCallback(static fn (Store $store): bool => $store->getId() !== 1);
        $job->expects(self::exactly(3))->method('preview')->willReturnCallback(static function (Store $store): array {
            if ($store->getId() === 4) {
                throw new RuntimeException('Fixture preview failed');
            }
            return ['plan' => ['rows' => $store->getId() === 3 ? [] : [['id' => 55]]], 'more' => false];
        });
        $job->expects(self::once())->method('apply')->with($stores[4], ['rows' => [['id' => 55]]])
            ->willReturn(['changed' => 1, 'refreshed' => false]);
        $lock = $this->createStub(LockManagerInterface::class);
        $lock->method('lock')->willReturnCallback(static fn (string $key): bool => !str_ends_with($key, '_2'));

        $directory = $this->createStub(WriteInterface::class);
        $directory->method('getAbsolutePath')->willReturn('/unused/fixture.json');
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($directory);
        $manifest = $this->createMock(Manifest::class);
        $manifest->expects(self::once())->method('save')->with('/unused/fixture.json', ['rows' => [['id' => 55]]]);

        $notified = [];
        $notification = $this->createMock(FailureNotification::class);
        $notification->expects(self::exactly(2))->method('send')->willReturnCallback(
            static function (Store $store) use (&$notified): void {
                $notified[] = $store->getId();
            }
        );
        (new Templates($scope, $job, $manifest, $filesystem, $lock, new NullLogger(), $notification))->execute();

        self::assertSame([4, 5], $notified);
    }
}
