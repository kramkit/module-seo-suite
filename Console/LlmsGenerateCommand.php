<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Llms\Publisher;
use KramKit\SeoSuite\Model\Llms\Settings;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class LlmsGenerateCommand extends Command
{
    public function __construct(
        private readonly Publisher $publisher,
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores,
        private readonly State $state,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:llms:generate')
            ->setDescription('Publish the LLMS documents for enabled store views')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code or ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $selector = $input->getOption('store');
        $matched = $selector === null;
        $failed = false;
        foreach ($this->stores->getStores() as $store) {
            if (
                !$store->isActive() || ($selector !== null && !in_array($selector, [
                $store->getCode(), (string) $store->getId()
                ], true))
            ) {
                continue;
            }
            $matched = true;
            if (!$this->settings->enabled((int) $store->getId())) {
                if ($selector !== null) {
                    $output->writeln('<error>LLMS publication is disabled for this store view.</error>');
                    return self::INVALID;
                }
                continue;
            }
            try {
                $this->state->emulateAreaCode(Area::AREA_FRONTEND, $this->publisher->publish(...), [$store, true]);
                $output->writeln('Published LLMS documents for ' . $store->getCode(), OutputInterface::OUTPUT_RAW);
            } catch (\Throwable $error) {
                $this->logger->error('LLMS publication failed for a store view.', [
                    'store_id' => $store->getId(), 'exception' => $error,
                ]);
                $output->writeln('LLMS publication failed for ' . $store->getCode(), OutputInterface::OUTPUT_RAW);
                $failed = true;
            }
        }
        if (!$matched) {
            $output->writeln('<error>Unknown or inactive store view.</error>');
            return self::INVALID;
        }
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
