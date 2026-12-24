<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Faq;

use KramKit\SeoSuite\Model\Faq\Management;
use KramKit\SeoSuite\Model\Faq\Storage;
use KramKit\SeoSuite\Model\Faq\Transfer;
use Magento\Framework\Lock\LockManagerInterface;
use PHPUnit\Framework\TestCase;

final class TransferTest extends TestCase
{
    public function testRoundTripsSafeSpreadsheetEscapingWithoutChangingTheText(): void
    {
        $storage = $this->createMock(Storage::class);
        $storage->expects(self::never())->method('db');
        $transfer = new Transfer(
            $storage,
            $this->createStub(Management::class),
            $this->createStub(LockManagerInterface::class)
        );
        $path = tempnam(sys_get_temp_dir(), 'faq-csv-');
        $file = fopen($path, 'w');
        try {
            fputcsv($file, ['block_name', 'question', 'answer', 'sort_order', 'encoding'], ',', '"', '');
            fputcsv($file, [
                Transfer::escapeCell("'Sale"), Transfer::escapeCell('=PRICE'),
                Transfer::escapeCell("First café line\nSecond line"), 15, 'kramkit-v1',
            ], ',', '"', '');
            fclose($file);

            self::assertSame([[
                'block_name' => "'Sale", 'question' => '=PRICE',
                'answer' => "First café line\nSecond line", 'sort_order' => 15,
            ]], $transfer->read($path));
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
            unlink($path);
        }
    }
}
