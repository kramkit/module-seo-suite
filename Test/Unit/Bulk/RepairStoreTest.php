<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Bulk;

use KramKit\SeoSuite\Model\Bulk\RepairStore;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

final class RepairStoreTest extends TestCase
{
    private function runState(string $status, string $phase): array
    {
        return [
            'status' => $status, 'items' => 1137, 'applied' => 80, 'restored' => 40, 'checked' => 300,
            'context' => ['phase' => $phase, 'catalog' => 2300, 'cursor' => 238, 'section' => 1, 'hash' => 'abc'],
        ];
    }

    public function testVerificationRestartsAtCatalogOrigin(): void
    {
        foreach ([['preview', 'preview', 'apply'], ['paused', 'verifying', 'resume']] as [$status, $phase, $op]) {
            $next = RepairStore::requested($this->runState($status, $phase), $op);
            self::assertSame('verifying', $next['status']);
            self::assertSame(0, $next['checked']);
            self::assertSame(0, $next['context']['section']);
            self::assertSame(0, $next['context']['cursor']);
            self::assertSame('', $next['context']['hash']);
        }
    }

    public function testPartialRestoreOnlyCountsCommittedPages(): void
    {
        $next = RepairStore::requested($this->runState('failed', 'restoring'), 'restore');
        self::assertSame(120, $next['context']['total']);
        self::assertSame(40, $next['checked']);
        self::assertSame('restoring', $next['status']);
    }

    public function testInProgressRestoreCannotSwitchBackToApply(): void
    {
        $this->expectException(LocalizedException::class);
        RepairStore::requested($this->runState('paused', 'restoring'), 'resume');
    }

    public function testRepeatedApplyIsRejected(): void
    {
        $this->expectException(LocalizedException::class);
        RepairStore::requested($this->runState('applied', 'applied'), 'apply');
    }

    public function testEmptyPreviewCannotBeApplied(): void
    {
        $run = $this->runState('preview', 'preview');
        $run['items'] = 0;
        $this->expectException(LocalizedException::class);
        RepairStore::requested($run, 'apply');
    }

    public function testDamagedPayloadIsRejected(): void
    {
        $payload = RepairStore::encode(['before' => 'Café']);
        $this->expectException(LocalizedException::class);
        RepairStore::decode(['payload' => $payload . ' ', 'checksum' => hash('sha256', $payload)]);
    }
}
