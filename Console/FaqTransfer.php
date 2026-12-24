<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Faq\Transfer;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class FaqTransfer extends Command
{
    public function __construct(
        private readonly Scope $scope,
        private readonly Transfer $transfer,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:faq:transfer')
            ->setDescription('Preview or import a FAQ CSV, or export active question and answer pairs')
            ->addArgument('operation', InputArgument::REQUIRED, 'import or export')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code/ID, or 0 for default scope')
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Local CSV to import')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Write the reviewed CSV import to Magento');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        try {
            $selector = $input->getOption('store');
            $store = $selector === '0' ? 0 : (is_string($selector) ? $this->scope->find($selector)?->getId() : null);
            if ($store === null) {
                throw new LocalizedException(__('Select an active FAQ store view or default scope 0.'));
            }
            $operation = $input->getArgument('operation');
            $file = $input->getOption('file');
            $apply = $input->getOption('apply');
            if ($operation === 'export' && !$apply && $file === null) {
                foreach ($this->transfer->export((int) $store) as $row) {
                    $output->write($row, false, OutputInterface::OUTPUT_RAW);
                }
                return self::SUCCESS;
            }
            if ($operation !== 'import' || !is_string($file)) {
                throw new LocalizedException(__('Use import with --file, or export to stdout.'));
            }

            $rows = $this->transfer->read($file);
            if (!$apply) {
                $output->writeln(sprintf('Validated %d FAQ pairs in %d block(s). Run with --apply to import.',
                    count($rows), count(array_unique(array_column($rows, 'block_name')))));
                return self::SUCCESS;
            }

            $result = $this->transfer->apply((int) $store, $rows);
            $output->writeln(sprintf(
                '%d FAQ block(s), %d entries and %d pairs created.',
                $result['blocks'],
                $result['entries'],
                $result['pairs']
            ));
            return self::SUCCESS;
        } catch (LocalizedException $error) {
            $errorOutput->writeln('<error>' . OutputFormatter::escape($error->getMessage()) . '</error>');
        } catch (Throwable $error) {
            $this->logger->error('FAQ CSV transfer failed.', ['exception' => $error]);
            $errorOutput->writeln('<error>The FAQ CSV transfer could not be completed.</error>');
        }
        return self::FAILURE;
    }
}
