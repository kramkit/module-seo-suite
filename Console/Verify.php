<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Audit\Rendered;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Verify extends Command
{
    public function __construct(private readonly StoreManagerInterface $stores, private readonly Rendered $rendered)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:verify')
            ->setDescription('Verify rendered HTML for a public store path or a local XML sitemap')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Public path relative to the store base')
            ->addOption('sitemap', null, InputOption::VALUE_REQUIRED, 'Local XML urlset')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum URLs to check', '100')
            ->addOption('offset', null, InputOption::VALUE_REQUIRED, 'Skip this many URLs', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = $input->getOption('path');
        $file = $input->getOption('sitemap');
        $code = $input->getOption('store');
        $limit = $input->getOption('limit');
        $offset = $input->getOption('offset');
        if (
            !$code || ($path === null) === ($file === null) || !ctype_digit($limit)
            || $limit < 1 || $limit > 1000 || !ctype_digit($offset)
        ) {
            $output->writeln('Specify --store and either --path or --sitemap, with a limit of 1 to 1000.');
            return self::INVALID;
        }
        $store = $this->stores->getStore($code);
        if (!$store->getId() || !$store->getIsActive()) {
            $output->writeln('Specify an active storefront.');
            return self::INVALID;
        }
        $base = rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $store->isUrlSecure()), '/') . '/';
        $urls = $file !== null ? $this->rendered->locations($file) : [$base . ltrim($path, '/')];
        $batch = array_slice($urls, (int) $offset, (int) $limit);
        if (!$batch) {
            $output->writeln('No URLs selected.');
            return self::INVALID;
        }
        $status = self::SUCCESS;
        foreach ($batch as $index => $url) {
            if ($index > 0) {
                usleep(200000);
            }
            $problems = $this->rendered->check($base, $url);
            if ($problems) {
                $status = self::FAILURE;
            }
            $output->writeln(json_encode([
                'url' => $url, 'issues' => $problems, 'position' => $index + (int) $offset + 1, 'total' => count($urls)
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        }
        return $status;
    }
}
