<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Faq;

use KramKit\SeoSuite\Api\Data\Faq\QuestionInterface;

class QuestionData implements QuestionInterface
{
    public function __construct(private readonly array $row)
    {
    }

    public function getId(): int
    {
        return $this->row['question_id'];
    }

    public function getQuestion(): string
    {
        return $this->row['question'];
    }

    public function getAnswer(): string
    {
        return $this->row['answer'];
    }

    public function getBlockTitle(): string
    {
        return $this->row['group_title'];
    }
}
