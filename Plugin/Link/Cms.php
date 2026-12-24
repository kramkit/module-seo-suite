<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Plugin\Link;

use KramKit\SeoSuite\Model\Link\Crosslinks;
use Magento\Cms\Block\Page;
use Magento\Cms\Model\Page as PageModel;
use Magento\Framework\View\Element\AbstractBlock;

final class Cms
{
    private int $excludedPages = 0;

    public function __construct(private readonly Crosslinks $links)
    {
    }

    public function aroundToHtml(AbstractBlock $subject, callable $proceed): mixed
    {
        if ($this->excludedPages !== 0) {
            return $proceed();
        }

        $page = $subject instanceof Page ? $subject->getPage() : null;
        if ($page instanceof PageModel && $this->links->isExcluded($page->getData('kramkit_seo_exclude'))) {
            ++$this->excludedPages;
            try {
                return $proceed();
            } finally {
                --$this->excludedPages;
            }
        }

        $html = $proceed();
        return is_string($html) ? $this->links->apply(
            $html,
            $subject instanceof Page ? 'cms:page' : 'cms:block',
            $page instanceof PageModel ? $page : null,
            $subject->getNameInLayout() === 'kramkit.seo.content'
        ) : $html;
    }
}
