<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Faq;

class Landing extends Accordion
{
    private ?array $results = null;

    public function entries(): array
    {
        return $this->page()['questions'];
    }

    public function page(): array
    {
        return $this->results ??= $this->questions->landing(
            $this->storeId(),
            $this->search(),
            $this->group(),
            $this->pageNumber()
        );
    }

    public function askUrl(array $rows = []): string
    {
        return $this->feature('submissions') ? $this->getUrl('kramkitseo/faq/ask', ['_nosid' => true]) : '';
    }

    public function groups(): array
    {
        return $this->questions->landingGroups($this->storeId());
    }

    public function search(): string
    {
        $search = $this->getRequest()->getParam('q');
        return is_string($search) && $this->feature('search') ? mb_substr(trim($search), 0, 100) : '';
    }

    public function group(): int
    {
        return $this->number('group', 0);
    }

    public function pageNumber(): int
    {
        return $this->number('p', 1);
    }

    public function pageUrl(int $page): string
    {
        return $this->getUrl('kramkitseo/faq/index', [
            '_nosid' => true, '_query' => ['p' => $page, 'q' => $this->search(), 'group' => $this->group()],
        ]);
    }

    private function number(string $key, int $default): int
    {
        $number = filter_var($this->getRequest()->getParam($key), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 4294967295],
        ]);
        return $number !== false ? $number : $default;
    }
}
