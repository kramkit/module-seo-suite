<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Llms\Metrics;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class LlmsStatsCommand extends Command
{
    public function __construct(
        private readonly Metrics $metrics,
        private readonly StoreManagerInterface $stores
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:llms:stats')
            ->setDescription('Read aggregate LLMS document requests for a store view')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code or ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $code = $input->getOption('store');
        if (!is_string($code) || $code === '') {
            $output->writeln('<error>Specify the store view using --store.</error>');
            return self::INVALID;
        }
        try {
            $store = $this->stores->getStore(ctype_digit($code) ? (int) $code : $code);
        } catch (NoSuchEntityException) {
            $output->writeln('<error>Unknown store view.</error>');
            return self::INVALID;
        }
        if ((int) $store->getId() <= 0 || !$store->isActive()) {
            $output->writeln('<error>Specify an active storefront store view.</error>');
            return self::INVALID;
        }

        $output->writeln(json_encode((object) $this->metrics->get((int) $store->getId()), JSON_THROW_ON_ERROR
            | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        return self::SUCCESS;
    }
}
