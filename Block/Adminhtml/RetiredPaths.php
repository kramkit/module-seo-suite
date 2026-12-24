<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Block\Adminhtml;

use KramKit\SeoSuite\Controller\Adminhtml\Retired\Edit;
use KramKit\SeoSuite\Model\Link\RetiredPaths as Manager;
use Magento\Backend\Block\Template;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class RetiredPaths extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Manager $manager,
        private readonly StoreManagerInterface $stores,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function stores(): array
    {
        $names = [];
        foreach ($this->stores->getStores() as $store) {
            if ((int) $store->getId() > 0) {
                $names[(int) $store->getId()] = $store->getName() . ' [' . $store->getCode() . ']';
            }
        }
        return $names;
    }

    public function canEdit(): bool
    {
        return $this->_authorization->isAllowed(Edit::ADMIN_RESOURCE);
    }

    public function filters(): array
    {
        $request = $this->getRequest();
        $store = filter_var($request->getParam('store'), FILTER_VALIDATE_INT);
        $state = $request->getParam('state');
        $query = $request->getParam('q');
        $page = filter_var($request->getParam('p'), FILTER_VALIDATE_INT);
        return [
            'store' => isset($this->stores()[$store]) ? (int) $store : 0,
            'state' => in_array($state, ['enabled', 'disabled', 'expired'], true) ? $state : '',
            'q' => is_string($query) ? mb_substr(trim($query), 0, 100) : '',
            'p' => max(1, (int) $page),
        ];
    }

    public function listing(array $filters): array
    {
        return $this->manager->browse($filters['store'], $filters['state'], $filters['q'], $filters['p']);
    }

    public function record(): ?array
    {
        try {
            $scope = $this->filters()['store'];
            $source = $this->getRequest()->getParam('source');
            return is_string($source) ? $this->manager->record($scope, $source) : null;
        } catch (LocalizedException) {
            return null;
        }
    }
}
