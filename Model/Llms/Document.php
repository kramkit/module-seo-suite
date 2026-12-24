<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

enum Document: string
{
    case Index = 'llms.txt';
    case Full = 'llms-full.txt';
    case Manifest = '.well-known/llms-manifest.json';

    public function contentType(): string
    {
        return match ($this) {
            self::Manifest => 'application/json; charset=UTF-8',
            default => 'text/plain; charset=UTF-8',
        };
    }
}
