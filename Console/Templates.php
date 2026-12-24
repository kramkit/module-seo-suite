<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Bulk\Job;
use KramKit\SeoSuite\Model\Bulk\Manifest;
use KramKit\SeoSuite\Model\Bulk\PlanCsv;
use KramKit\SeoSuite\Model\Bulk\Selection;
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

class Templates extends Command
{
    public function __construct(
        private readonly Scope $scope,
        private readonly Job $job,
        private readonly Manifest $manifest,
        private readonly Selection $selection,
        private readonly PlanCsv $csv,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:templates')
            ->setDescription('Preview, apply, or restore store view SEO template updates')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code or ID')
            ->addOption('type', null, InputOption::VALUE_REQUIRED, 'Entity type (product, category, cms, or home)')
            ->addOption('ids', null, InputOption::VALUE_REQUIRED, 'Comma-separated entity IDs')
            ->addOption('attribute-set', null, InputOption::VALUE_REQUIRED, 'Product attribute-set ID')
            ->addOption('fill-only', null, InputOption::VALUE_NONE, 'Preview changes to empty saved values only')
            ->addOption('allow-shared-cms', null, InputOption::VALUE_NONE, 'Include content changes to shared CMS pages')
            ->addOption('plan', null, InputOption::VALUE_REQUIRED, 'JSON plan path')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Persist the previously reviewed plan')
            ->addOption('restore', null, InputOption::VALUE_NONE, 'Restore values recorded before the plan was applied');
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
            $planPath = $input->getOption('plan');
            $apply = $input->getOption('apply');
            $restore = $input->getOption('restore');
            if ($apply || $restore) {
                if (
                    ($apply && $restore) || !is_string($planPath)
                    || $input->getOption('type') !== null || $input->getOption('ids') !== null
                    || $input->getOption('attribute-set') !== null || $input->getOption('fill-only')
                    || $input->getOption('allow-shared-cms')
                ) {
                    throw new LocalizedException(__('Use --apply or --restore with --store and a previously saved --plan.'));
                }
                $result = $this->job->apply($store, $this->manifest->load($planPath), $restore);
                $output->writeln(sprintf('%d changed, %d already up to date.', $result['changed'], $result['unchanged']));
                if (!$result['refreshed']) {
                    $error->writeln('The values were saved, but cache refresh failed.');
                    return self::FAILURE;
                }
                return self::SUCCESS;
            }

            $filters = $this->selection->parse(
                $input->getOption('type'),
                $input->getOption('ids'),
                $input->getOption('attribute-set')
            );
            $result = $this->job->preview(
                $store,
                $filters['type'],
                $filters['ids'],
                $filters['attribute_set'],
                $input->getOption('fill-only'),
                allowSharedCms: $input->getOption('allow-shared-cms')
            );
            if (is_string($planPath)) {
                $this->manifest->save($planPath, $result['plan']);
            }
            foreach ($this->csv->lines($result['plan']) as $line) {
                $output->write($line, false, OutputInterface::OUTPUT_RAW);
            }
            if ($result['more']) {
                $error->writeln('The preview contains the first 1000 changes. Use filters to review other entities.');
            }

            return self::SUCCESS;
        } catch (LocalizedException $exception) {
            $error->writeln('<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>');
            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->logger->error('SEO template operation failed.', ['exception' => $exception]);
            $error->writeln('<error>The SEO template operation could not be completed.</error>');
            return self::FAILURE;
        }
    }
}
