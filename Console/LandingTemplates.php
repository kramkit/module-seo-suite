<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Landing\Profiles;
use KramKit\SeoSuite\Model\Landing\Publisher;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class LandingTemplates extends Command
{
    public function __construct(
        private readonly Scope $scope,
        private readonly Publisher $publisher,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:landing-templates')
            ->setDescription('Preview or apply store view landing and brand CMS profiles')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code or ID')
            ->addOption('profile', null, InputOption::VALUE_REQUIRED, 'Local JSON file overriding the configured profiles')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Save the planned CMS pages');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $error = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        try {
            $selector = $input->getOption('store');
            $store = is_string($selector) ? $this->scope->find($selector) : null;
            if (!$store instanceof Store) {
                throw new LocalizedException(__('Select an active storefront store view with --store.'));
            }
            $profile = $input->getOption('profile');
            $report = $this->publisher->run($store, is_string($profile) ? $this->read($profile) : null, (bool) $input->getOption('apply'));
            $output->writeln(json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                OutputInterface::OUTPUT_RAW);
            return self::SUCCESS;
        } catch (LocalizedException $exception) {
            $error->writeln('<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>');
            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->logger->error('Landing profile operation failed.', ['exception' => $exception]);
            $error->writeln('<error>' . __('The landing profile operation could not be completed.') . '</error>');
            return self::FAILURE;
        }
    }

    private function read(string $file): string
    {
        $path = realpath($file);
        if ($path === false || !is_file($path) || !is_readable($path)) {
            throw new LocalizedException(__('Provide a readable local JSON file for the landing profiles.'));
        }
        $json = file_get_contents($path, false, null, 0, Profiles::MAX_BYTES + 1);
        if ($json === false) {
            throw new LocalizedException(__('Provide a readable local JSON file for the landing profiles.'));
        }
        return $json;
    }
}
