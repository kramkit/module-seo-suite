<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Test\Unit\Bulk;

use KramKit\SeoSuite\Model\Bulk\FailureNotification;
use KramKit\SeoSuite\Model\Config;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Mail\TransportInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class FailureNotificationTest extends TestCase
{
    #[DataProvider('senders')]
    public function testUsesScopedSenderRecipientAndOnlyStoreDetails(string $sender, string $expected): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::once())->method('sendMessage');
        $mail = $this->createMock(TransportBuilder::class);
        $mail->expects(self::once())->method('setTemplateIdentifier')->with('kramkit_seo_template_job_error')->willReturnSelf();
        $mail->expects(self::once())->method('setTemplateOptions')->with([
            'area' => Area::AREA_FRONTEND, 'store' => 4,
        ])->willReturnSelf();
        $mail->expects(self::once())->method('setTemplateVars')->with([
            'store_name' => 'Fixture Store', 'store_id' => 4,
        ])->willReturnSelf();
        $mail->expects(self::once())->method('setFromByScope')->with($expected, 4)->willReturnSelf();
        $mail->expects(self::once())->method('addTo')->with('ops@example.test')->willReturnSelf();
        $mail->expects(self::once())->method('getTransport')->willReturn($transport);

        $notification = new FailureNotification($this->config(true, 'ops@example.test', $sender), $mail, new NullLogger());
        $notification->send($this->store());
    }

    public static function senders(): array
    {
        return [['support', 'support'], ['', 'general']];
    }

    public function testDisabledOrInvalidRecipientDoesNotBuildAnEmail(): void
    {
        $mail = $this->createMock(TransportBuilder::class);
        $mail->expects(self::never())->method('setTemplateIdentifier');
        $mail->expects(self::never())->method('getTransport');

        (new FailureNotification($this->config(false, 'ops@example.test'), $mail, new NullLogger()))->send($this->store());
        (new FailureNotification($this->config(true, 'invalid-address'), $mail, new NullLogger()))->send($this->store());
    }

    private function config(bool $enabled, string $recipient, string $sender = 'support'): Config
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(
            static function (string $path, string $type, int $store) use ($enabled): bool {
                self::assertSame('kramkit_seo/bulk_notifications/enabled', $path);
                self::assertSame(ScopeInterface::SCOPE_STORE, $type);
                self::assertSame(4, $store);
                return $enabled;
            }
        );
        $scope->method('getValue')->willReturnCallback(
            static function (string $path, string $type, int $store) use ($recipient, $sender): string {
                self::assertSame(ScopeInterface::SCOPE_STORE, $type);
                self::assertSame(4, $store);
                return match ($path) {
                    'kramkit_seo/bulk_notifications/recipient' => $recipient,
                    'kramkit_seo/bulk_notifications/sender' => $sender,
                };
            }
        );
        return new Config($scope);
    }

    private function store(): Store
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(4);
        $store->method('getName')->willReturn('Fixture Store');
        return $store;
    }
}
