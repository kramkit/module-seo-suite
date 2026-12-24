<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Sitemap;

use Generator;
use Magento\Framework\Exception\LocalizedException;
use XMLWriter;

final class XmlParts
{
    /** @param iterable<string> $entries @return Generator<int, resource> */
    public static function split(
        iterable $entries,
        ?string $stylesheetInstruction,
        int $maxUrls = RichXml::MAX_URLS,
        int $maxBytes = RichXml::MAX_BYTES
    ): Generator {
        $writer = self::start('urlset', $stylesheetInstruction);
        $writer->writeAttribute('xmlns:xhtml', 'http://www.w3.org/1999/xhtml');
        $writer->writeAttribute('xmlns:image', 'http://www.google.com/schemas/sitemap-image/1.1');
        $writer->writeAttribute('xmlns:video', 'http://www.google.com/schemas/sitemap-video/1.1');
        $writer->text('');
        $header = $writer->outputMemory();
        $footer = "</urlset>\n";
        $overhead = strlen($header) + strlen($footer);
        $file = null;
        $count = 0;
        $bytes = $overhead;
        try {
            foreach ($entries as $entry) {
                $length = strlen($entry);
                if ($length + $overhead > $maxBytes) {
                    self::limitExceeded();
                }
                if ($file !== null && ($count >= $maxUrls || $bytes + $length > $maxBytes)) {
                    self::write($file, $footer);
                    yield $file;
                    fclose($file);
                    $file = null;
                    $count = 0;
                    $bytes = $overhead;
                }
                if ($file === null) {
                    $file = self::temporaryFile();
                    self::write($file, $header);
                }
                self::write($file, $entry);
                ++$count;
                $bytes += $length;
            }
            if ($file === null) {
                throw new LocalizedException(__('The rich export has no sitemap URLs.'));
            }
            self::write($file, $footer);
            yield $file;
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
        }
    }

    /** @param list<string> $locations @param resource $output */
    public static function index(array $locations, ?string $stylesheetInstruction, $output): void
    {
        if ($locations === [] || count($locations) > RichXml::MAX_URLS) {
            self::limitExceeded();
        }
        $writer = self::start('sitemapindex', $stylesheetInstruction);
        $bytes = 0;
        foreach ($locations as $location) {
            $writer->startElement('sitemap');
            $writer->writeElement('loc', $location);
            $writer->endElement();
            self::indexChunk($writer, $output, $bytes);
        }
        $writer->endElement();
        $writer->endDocument();
        self::indexChunk($writer, $output, $bytes);
    }

    /** @param resource $output */
    private static function indexChunk(XMLWriter $writer, $output, int &$bytes): void
    {
        $chunk = $writer->outputMemory();
        $bytes += strlen($chunk);
        if ($bytes > RichXml::MAX_BYTES) {
            self::limitExceeded();
        }
        self::write($output, $chunk);
    }

    private static function start(string $root, ?string $stylesheetInstruction): XMLWriter
    {
        $writer = new XMLWriter();
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        if ($stylesheetInstruction !== null) {
            $writer->writePi('xml-stylesheet', $stylesheetInstruction);
        }
        $writer->startElement($root);
        $writer->writeAttribute('xmlns', XmlDocumentValidator::NAMESPACE_URI);
        return $writer;
    }

    /** @param resource $file */
    private static function write($file, string $text): void
    {
        if (fwrite($file, $text) !== strlen($text)) {
            self::limitExceeded();
        }
    }

    /** @return resource */
    public static function temporaryFile()
    {
        $file = tmpfile();
        if ($file === false) {
            throw new LocalizedException(__('Could not create a temporary XML export.'));
        }
        return $file;
    }

    private static function limitExceeded(): never
    {
        throw new LocalizedException(__('The XML export could not be written within the sitemap file limits.'));
    }
}
