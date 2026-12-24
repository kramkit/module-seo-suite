<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Console;

use KramKit\SeoSuite\Model\Sitemap\Publication;
use KramKit\SeoSuite\Model\Sitemap\RichXml;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class RichSitemapCommand extends Command
{
    public function __construct(
        private readonly RichXml $exporter,
        private readonly Publication $publication,
        private readonly StoreManagerInterface $stores,
        private readonly State $appState,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:seo:sitemap:export')
            ->setDescription('Export, publish or validate the rich XML sitemap for an active store view')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Active store view code or ID')
            ->addOption('publish', null, InputOption::VALUE_NONE, 'Publish a validated sitemap to the configured Magento filesystem')
            ->addOption('validate', null, InputOption::VALUE_NONE, 'Validate the published sitemap and show its URL');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $selector = $input->getOption('store');
        $error = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        if (!is_string($selector) || $selector === '') {
            $error->writeln('<error>Specify the store view using --store.</error>');
            return self::INVALID;
        }

        $publish = $input->getOption('publish');
        $validate = $input->getOption('validate');
        if ($publish && $validate) {
            $error->writeln((string) __('Choose either --publish or --validate.'), OutputInterface::OUTPUT_RAW);
            return self::INVALID;
        }

        $stream = null;
        try {
            $store = $this->stores->getStore(ctype_digit($selector) ? (int) $selector : $selector);
            if ((int) $store->getId() <= 0) {
                throw new LocalizedException(__('Specify an active storefront store view.'));
            }
            if ($publish) {
                $url = $this->appState->emulateAreaCode(Area::AREA_FRONTEND, $this->publication->publish(...), [$store, true]);
                $output->writeln((string) __('Published rich XML sitemap at %1.', $url), OutputInterface::OUTPUT_RAW);
                return self::SUCCESS;
            }
            if ($validate) {
                $result = $this->publication->validatePublished($store);
                $output->writeln((string) __('Validated %1 sitemap URLs at %2.', $result['urls'], $result['url']), OutputInterface::OUTPUT_RAW);
                return self::SUCCESS;
            }

            $stream = tmpfile();
            if ($stream === false) {
                throw new LocalizedException(__('Could not create a temporary XML export.'));
            }
            $this->appState->emulateAreaCode(Area::AREA_FRONTEND, $this->exporter->export(...), [$store, $stream]);
            rewind($stream);
            while (!feof($stream)) {
                $chunk = fread($stream, 65536);
                if ($chunk === false) {
                    throw new LocalizedException(__('The completed sitemap file could not be read.'));
                }
                $output->write($chunk, false, OutputInterface::OUTPUT_RAW);
            }
            return self::SUCCESS;
        } catch (LocalizedException $exception) {
            $error->writeln($exception->getMessage(), OutputInterface::OUTPUT_RAW);
            return self::FAILURE;
        } catch (\Throwable $exception) {
            $this->logger->error('Rich sitemap export failed.', ['exception' => $exception]);
            $error->writeln('<error>The rich XML sitemap could not be exported.</error>');
            return self::FAILURE;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
