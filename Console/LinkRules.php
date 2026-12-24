<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Link\RuleCsv;
use Magento\Config\Model\Config\Reader\Source\Deployed\SettingChecker;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class LinkRules extends Command
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $stores,
        private readonly RuleCsv $csv,
        private readonly WriterInterface $writer,
        private readonly SettingChecker $settings,
        private readonly TypeListInterface $cache
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:links')
            ->setDescription('Validate, import or export SEO link rules for a store view')
            ->addArgument('operation', InputArgument::REQUIRED, 'validate, import or export')
            ->addArgument('type', InputArgument::REQUIRED, 'redirects, keywords, advanced_redirects or advanced_keywords')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code')
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Local CSV file to validate or import')
            ->addOption('replace', null, InputOption::VALUE_NONE, 'Replace the selected rule set for the store');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $operation = (string) $input->getArgument('operation');
        $type = (string) $input->getArgument('type');
        $storeCode = $input->getOption('store');
        if (!in_array($operation, ['validate', 'import', 'export'], true) || !is_string($storeCode) || $storeCode === '') {
            $this->error($output, 'Select validate, import or export and an explicit store view code.');
            return self::INVALID;
        }

        try {
            $store = $this->stores->getStore($storeCode);
            $storeId = (int) $store->getId();
            if ($storeId <= 0 || !$store->getIsActive() || $store->getCode() !== $storeCode) {
                throw new LocalizedException(__('Select an active storefront store view by code.'));
            }

            $path = 'links/' . $type;
            if ($operation === 'export') {
                $this->export($type, $this->config->value($path, $storeId), $output);
                return self::SUCCESS;
            }

            $file = $input->getOption('file');
            $value = $this->readFile($type, $file);
            if ($operation === 'validate') {
                $output->writeln('The CSV is valid.');
                return self::SUCCESS;
            }
            if (!$input->getOption('replace')) {
                throw new LocalizedException(__('Use --replace to replace the selected store rule set.'));
            }

            $path = Config::PREFIX . $path;
            if ($this->settings->isReadOnly($path, ScopeInterface::SCOPE_STORES, $storeCode)) {
                throw new LocalizedException(__('The selected rule set is locked by deployment configuration.'));
            }

            $this->writer->save($path, $value, ScopeInterface::SCOPE_STORES, $storeId);
            $this->cache->cleanType('config');
            $this->cache->cleanType('full_page');
            $output->writeln('The store rule set has been replaced.');
            return self::SUCCESS;
        } catch (LocalizedException $exception) {
            $this->error($output, $exception->getMessage());
            return self::INVALID;
        } catch (\Throwable) {
            $this->error($output, 'The link rule operation did not complete.');
            return self::FAILURE;
        }
    }

    private function readFile(string $type, mixed $file): string
    {
        if (!is_string($file) || str_contains($file, '://') || !is_file($file)) {
            throw new LocalizedException(__('Supply a readable local CSV file with --file.'));
        }

        $stream = @fopen($file, 'rb');
        if ($stream === false) {
            throw new LocalizedException(__('Unable to open the CSV file.'));
        }
        try {
            return $this->csv->read($type, $stream);
        } finally {
            fclose($stream);
        }
    }

    private function export(string $type, string $value, OutputInterface $output): void
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new LocalizedException(__('Unable to open the CSV output buffer.'));
        }
        try {
            $this->csv->write($type, $value, $stream);
            rewind($stream);
            $output->write(stream_get_contents($stream), false, OutputInterface::OUTPUT_RAW);
        } finally {
            fclose($stream);
        }
    }

    private function error(OutputInterface $output, string $message): void
    {
        $target = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $target->writeln($message, OutputInterface::OUTPUT_RAW);
    }
}
