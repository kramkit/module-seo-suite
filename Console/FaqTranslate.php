<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Faq\Fields;
use KramKit\SeoSuite\Model\Faq\Management;
use KramKit\SeoSuite\Model\Faq\Translation;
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

class FaqTranslate extends Command
{
    public function __construct(
        private readonly Scope $scope,
        private readonly Management $management,
        private readonly Translation $translations,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:faq:translate')
            ->setDescription('Preview or request a batch of reviewable FAQ translation drafts')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Target active store view code or ID')
            ->addOption('kind', null, InputOption::VALUE_REQUIRED, 'group, question or answer')
            ->addOption('ids', null, InputOption::VALUE_REQUIRED, 'Up to 25 comma-separated FAQ IDs')
            ->addOption('request', null, InputOption::VALUE_NONE, 'Explicitly send translations to the configured provider')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'New local file for the resulting JSON Lines drafts');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        try {
            $selector = $input->getOption('store');
            $store = is_string($selector) ? $this->scope->find($selector) : null;
            $kind = $input->getOption('kind');
            $value = $input->getOption('ids');
            if (!$store instanceof Store || $kind !== Management::kind($kind) || !is_string($value)) {
                throw new LocalizedException(__('Choose a target store, FAQ record type and record IDs.'));
            }
            $ids = array_values(array_unique(array_map(
                static fn (string $id): int => Fields::id(trim($id)),
                explode(',', $value)
            )));
            if (count($ids) > 25) {
                throw new LocalizedException(__('Select up to 25 FAQ records for translation.'));
            }

            foreach ($ids as $id) {
                $record = $this->management->find($kind, $id);
                if ($record === false || !in_array((int) $record['store_id'], [0, (int) $store->getId()], true)) {
                    throw new LocalizedException(__('FAQ record %1 is missing or restricted to another store view.', $id));
                }
            }
            $destination = $input->getOption('output');
            if (!$input->getOption('request')) {
                if ($destination !== null) {
                    throw new LocalizedException(__('Use --output only when explicitly requesting FAQ drafts.'));
                }
                $output->writeln(sprintf('Validated %d %s record(s) for store ID %d.', count($ids), $kind, $store->getId()));
                return self::SUCCESS;
            }
            if (!is_string($destination) || !$this->translations->enabled((int) $store->getId())) {
                throw new LocalizedException(__('Enable FAQ translation drafts and specify a new --output file.'));
            }

            return $this->writeDrafts($store, $kind, $ids, $destination, $output);
        } catch (LocalizedException $error) {
            $errors->writeln('<error>' . OutputFormatter::escape($error->getMessage()) . '</error>');
        } catch (Throwable $error) {
            $this->logger->error('FAQ translation batch failed.', ['exception' => $error]);
            $errors->writeln('<error>The FAQ translation batch could not be completed.</error>');
        }
        return self::FAILURE;
    }

    private function writeDrafts(Store $store, string $kind, array $ids, string $destination, OutputInterface $output): int
    {
        $mask = umask(0077);
        try {
            $file = @fopen($destination, 'x');
        } finally {
            umask($mask);
        }
        if ($file === false) {
            throw new LocalizedException(__('Create FAQ drafts at a new writable file path.'));
        }

        $completed = 0;
        try {
            foreach ($ids as $id) {
                try {
                    $row = ['status' => 'ready'] + $this->translations->draft($store, $kind, $id);
                    ++$completed;
                } catch (Throwable $error) {
                    $this->logger->error('FAQ translation draft failed.', ['kind' => $kind, 'id' => $id, 'exception' => $error]);
                    $row = ['status' => 'failed', 'kind' => $kind, 'id' => $id, 'store_id' => (int) $store->getId()];
                }

                $line = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n";
                if (fwrite($file, $line) !== strlen($line) || !fflush($file)) {
                    throw new LocalizedException(__('Could not write the current FAQ translation draft.'));
                }
            }
        } finally {
            fclose($file);
        }

        $output->writeln(sprintf('%d FAQ draft(s) saved, %d failed.', $completed, count($ids) - $completed));
        return $completed === count($ids) ? self::SUCCESS : self::FAILURE;
    }
}
