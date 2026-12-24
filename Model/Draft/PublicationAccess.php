<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Draft;

use Magento\Framework\AuthorizationInterface;

final class PublicationAccess
{
    public static function allows(AuthorizationInterface $authorization, array $draft): bool
    {
        $type = $draft['entity_type'];
        $field = $draft['field'];
        if (!Editorial::supports($type, $field) || !$authorization->isAllowed('KramKit_SeoSuite::edit')) {
            return false;
        }
        if (!in_array($field, ['description', 'short_description'], true)) {
            return true;
        }

        return $authorization->isAllowed(
            $type === 'product' ? 'Magento_Catalog::products' : 'Magento_Catalog::categories'
        );
    }
}
