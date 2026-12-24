<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Config;
use KramKit\SeoSuite\Model\Impact\Comparison;
use KramKit\SeoSuite\Model\Impact\Preview;
use KramKit\SeoSuite\Model\Impact\Scanner;
use KramKit\SeoSuite\Model\Impact\ScanStorage;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class RuleCheck extends Command
{
    private const FLAGS = ['noindex', 'canonical', 'blocked', 'overlap', ...Comparison::FIELDS];

    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly State $state,
        private readonly Preview $preview,
        private readonly Config $config,
        private readonly Scanner $scanner,
        private readonly ScanStorage $storage
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:rules:check')
            ->setDescription('Compare a local rule list with saved storefront rules without saving changes')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code')
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Local JSON array of proposed rules')
            ->addOption('duplicates', null, InputOption::VALUE_NONE,
                'Export every duplicate member for saved rules or --file across all page types')
            ->addOption('type', null, InputOption::VALUE_REQUIRED, 'product, category or cms', 'product')
            ->addOption('after', null, InputOption::VALUE_REQUIRED, 'Start after this entity ID', '0')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Page count from 1 to ' . Preview::MAX_BATCH, '50')
            ->addOption('fail-on', null, InputOption::VALUE_REQUIRED, implode(', ', self::FLAGS))
            ->addOption('details', null, InputOption::VALUE_NONE, 'Include metadata values and rule positions');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = (string) $input->getOption('file');
        $code = (string) $input->getOption('store');
        $type = (string) $input->getOption('type');
        $limit = filter_var($input->getOption('limit'), FILTER_VALIDATE_INT);
        $after = filter_var($input->getOption('after'), FILTER_VALIDATE_INT);
        $checks = $input->getOption('fail-on');
        $checks = $checks === null ? [] : array_unique(array_map('trim', explode(',', $checks)));
        if (
            $code === '' || !in_array($type, ['product', 'category', 'cms'], true)
            || !$limit || $limit < 1 || $limit > Preview::MAX_BATCH || $after === false || $after < 0
            || array_diff($checks, self::FLAGS)
        ) {
            $output->writeln('Check --store, --type, --limit, --after and --fail-on.');
            return self::INVALID;
        }
        $export = (bool) $input->getOption('duplicates');
        if ($export && ($input->hasParameterOption(['--type', '--limit', '--after', '--details'])
            || array_diff($checks, Comparison::FIELDS))) {
            $output->writeln('Use --duplicates without page options and with duplicate checks only.');
            return self::INVALID;
        }
        $draft = null;
        if (!$export || $input->getOption('file') !== null) {
            if ($file === '' || str_contains($file, '://') || !is_file($file) || !is_readable($file)) {
                $output->writeln('Supply a readable local rule list with --file.');
                return self::INVALID;
            }
            $draft = file_get_contents($file, false, null, 0, 65536);
            if (!is_string($draft) || strlen($draft) > 65535 || !str_starts_with(ltrim($draft), '[')) {
                $output->writeln('Use a JSON array up to 65535 bytes. Use [] to preview removal of all rules.');
                return self::INVALID;
            }
        }

        try {
            $store = $this->stores->getStore($code);
            $storeId = (int) $store->getId();
            $draft ??= $this->config->value('general/rules', $storeId);
            $result = $this->state->emulateAreaCode(
                Area::AREA_FRONTEND,
                fn () => $export
                    ? $this->scanner->complete($storeId, $draft, fn (array $scan) => $this->export($scan, $output))
                    : $this->preview->run($storeId, $type, '', $draft, $after, $limit)
            );
        } catch (LocalizedException $error) {
            $output->writeln($error->getMessage(), OutputInterface::OUTPUT_RAW);
            return self::INVALID;
        }

        $catalog = [
            'store' => $store->getCode(),
            'catalog_checked' => $result['checked'],
            'duplicate_totals' => $result['totals'],
            'catalog_failures' => [],
        ];
        foreach (Comparison::FIELDS as $field => $flag) {
            if ($result['totals'][$field]['groups'] && in_array($flag, $checks, true)) {
                $catalog['catalog_failures'][] = $flag;
            }
        }
        if ($export) {
            $this->line($output, ['summary' => $catalog]);
            return $catalog['catalog_failures'] || !$result['checked'] ? self::FAILURE : self::SUCCESS;
        }
        $failed = $changed = 0;
        $totals = array_fill_keys(self::FLAGS, 0);
        foreach ($result['rows'] as $row) {
            $changed += (int) (bool) $row['changes'];
            $failed += (int) (bool) array_intersect($checks, $row['warnings']);
            foreach ($row['warnings'] as $flag) {
                ++$totals[$flag];
            }
            if (!$input->getOption('details')) {
                unset($row['before'], $row['after'], $row['claims'], $row['blocked']);
            }
            $this->line($output, $row);
        }
        $this->line($output, ['summary' => $catalog + [
            'type' => $type, 'enabled' => $result['enabled'],
            'checked' => count($result['rows']), 'changed' => $changed, 'warnings' => $totals,
            'failed' => $failed, 'next' => $result['next'],
        ]]);
        return $failed || $catalog['catalog_failures'] || !$result['rows'] ? self::FAILURE : self::SUCCESS;
    }

    private function export(array $scan, OutputInterface $output): array
    {
        $scanId = (int) $scan['scan_id'];
        foreach ($this->storage->duplicates($scanId) as $row) {
            $this->line($output, $row);
        }
        return ['checked' => (int) $scan['checked'], 'totals' => $this->storage->totals($scanId)];
    }

    private function line(OutputInterface $output, array $row): void
    {
        $output->writeln(
            json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            OutputInterface::OUTPUT_RAW
        );
    }
}
