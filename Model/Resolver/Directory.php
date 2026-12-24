<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Resolver;

use KramKit\SeoSuite\Model\Faq\Questions;
use KramKit\SeoSuite\Model\Llms\Discovery;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class Directory implements ResolverInterface
{
    public function __construct(private readonly Questions $questions, private readonly Discovery $documents)
    {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $id = (int) $context->getExtensionAttributes()->getStore()->getId();
        if ($field->getName() === 'kramkitSeoDocuments') {
            return $id > 0 ? $this->documents->urls($id) : [];
        }
        $page = $args['page'] ?? 1;
        $group = $args['group'] ?? 0;
        $search = trim($args['search'] ?? '');
        if ($page < 1 || $page > 10000 || $group < 0 || mb_strlen($search) > 100) {
            throw new GraphQlInputException(__('Invalid FAQ search parameters.'));
        }
        return $this->questions->landing($id, $search, $group, $page);
    }
}
