<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Llms\Document;
use KramKit\SeoSuite\Model\Llms\Inspection;
use KramKit\SeoSuite\Model\Llms\PublicationStorage;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class LlmsInspect extends Command
{
    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly Inspection $inspection,
        private readonly State $state,
        private readonly PublicationStorage $storage
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:llms:inspect')->setDescription('Check LLMS publication health, compare or export a store document')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Store view code')
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Public document name', 'llms.txt')
            ->addOption('export', null, InputOption::VALUE_NONE, 'Output the public document bytes')
            ->addOption('preview', null, InputOption::VALUE_NONE, 'Compare a draft build with the current publication')
            ->addOption('remove-legacy', null, InputOption::VALUE_NONE, 'Remove the verified obsolete snapshot for this store');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = Document::tryFrom((string) $input->getOption('file'));
        $preview = $input->getOption('preview');
        if (!$file || !$input->getOption('store') || ($preview && $input->getOption('export'))) {
            return self::INVALID;
        }
        $store = $this->stores->getStore($input->getOption('store'));
        if (!$store->getId() || !$store->getIsActive()) {
            return self::INVALID;
        }
        $report = $this->state->emulateAreaCode(Area::AREA_FRONTEND, $this->inspection->report(...), [$store, $file, $preview]);
        $public = in_array($report['status'], ['queued', 'published'], true);
        if ($input->getOption('remove-legacy')) {
            if (!$public || $preview || $input->getOption('export')) {
                return self::INVALID;
            }
            $report['removed_legacy'] = $this->storage->removeLegacy((int) $store->getId());
        }
        if ($input->getOption('export')) {
            if ($public) {
                $output->write($report['content'], false, OutputInterface::OUTPUT_RAW);
            }
        } else {
            unset($report['content']);
            $output->writeln(json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        }
        return $public || ($preview && $report['bytes']) ? self::SUCCESS : self::FAILURE;
    }
}
