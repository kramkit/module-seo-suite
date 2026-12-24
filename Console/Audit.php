<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use Generator;
use KramKit\SeoSuite\Model\Audit\Inspection;
use KramKit\SeoSuite\Model\Audit\Scope;
use KramKit\SeoSuite\Model\Audit\Source;
use Magento\Store\Api\Data\StoreInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class Audit extends Command
{
    public function __construct(
        private readonly Scope $scope,
        private readonly Source $source,
        private readonly Inspection $inspection,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:audit')
            ->setDescription('Audit saved SEO metadata across storefront store views')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code or ID')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format (text or json)', 'text');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $format = $input->getOption('format');
        if (!in_array($format, ['text', 'json'], true)) {
            $this->error($output, 'Use --format=text or --format=json.');
            return self::INVALID;
        }

        try {
            $selector = $input->getOption('store');
            $store = $selector === null ? null : $this->scope->find($selector);
            if ($selector !== null && $store === null) {
                $this->error($output, 'Unknown or inactive storefront store view.');
                return self::INVALID;
            }
            $stores = $store === null ? $this->scope->active() : [$store];

            $findings = $this->findings($stores);
            if ($format === 'json') {
                $this->writeJson($output, $findings);
            } else {
                $this->writeText($output, $findings, count($stores));
            }
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->logger->error('Could not complete the SEO audit.', ['exception' => $exception]);
            $this->error($output, 'The SEO audit could not be completed.');
            return self::FAILURE;
        }
    }

    /** @param list<StoreInterface> $stores */
    private function findings(array $stores): Generator
    {
        foreach ($stores as $store) {
            $scope = ['store_id' => (int) $store->getId(), 'store_code' => (string) $store->getCode()];
            foreach ($this->inspection->inspect($this->source->read($store), $scope['store_id']) as $finding) {
                yield $scope + $finding;
            }
        }
    }

    private function writeJson(OutputInterface $output, iterable $findings): void
    {
        $report = tmpfile();
        if ($report === false) {
            throw new RuntimeException('Could not open a temporary JSON report stream.');
        }

        try {
            $this->writeToStream($report, '[');
            $first = true;
            foreach ($findings as $finding) {
                $line = json_encode($finding, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
                $this->writeToStream($report, ($first ? "\n  " : ",\n  ") . $line);
                $first = false;
            }
            $this->writeToStream($report, ($first ? '' : "\n") . "]\n");

            rewind($report);
            while (($line = fgets($report)) !== false) {
                $output->write($line, false, OutputInterface::OUTPUT_RAW);
            }
        } finally {
            fclose($report);
        }
    }

    /** @param resource $stream */
    private function writeToStream($stream, string $data): void
    {
        if (fwrite($stream, $data) !== strlen($data)) {
            throw new RuntimeException('Could not write the temporary JSON report.');
        }
    }

    private function writeText(OutputInterface $output, iterable $findings, int $storeCount): void
    {
        $count = 0;
        foreach ($findings as $finding) {
            $output->writeln($this->formatFinding($finding), OutputInterface::OUTPUT_RAW);
            ++$count;
        }

        $output->writeln(sprintf('%d finding(s) across %d store view(s).', $count, $storeCount));
    }

    /** @param array<string, int|string> $row */
    private function formatFinding(array $row): string
    {
        $storeCode = preg_replace('/[^a-zA-Z0-9_-]/', '?', (string) $row['store_code']);
        $line = sprintf(
            '%s [%d] %s #%d %s %s',
            $storeCode,
            $row['store_id'],
            $row['entity_type'],
            $row['entity_id'],
            $row['field'],
            $row['issue']
        );
        if (isset($row['length'])) {
            $line .= sprintf(' (%d characters, expected %d–%d)', $row['length'], $row['minimum'], $row['maximum']);
        }
        if (isset($row['first_entity_id'])) {
            $line .= sprintf(' (matches %s #%d)', $row['first_entity_type'], $row['first_entity_id']);
        }

        return $line;
    }

    private function error(OutputInterface $output, string $message): void
    {
        $error = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $error->writeln('<error>' . $message . '</error>');
    }
}
