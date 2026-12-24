<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Api\Data\Faq;

interface QuestionInterface
{
    /** @return int */
    public function getId(): int;

    /** @return string */
    public function getQuestion(): string;

    /** @return string */
    public function getAnswer(): string;

    /** @return string */
    public function getBlockTitle(): string;
}
