<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Setup\Patch\Data;

use KramKit\SeoSuite\Model\Source\Exclusions;
use KramKit\SeoSuite\Model\Source\Robots;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class SeoAttributes implements DataPatchInterface
{
    public function __construct(
        private readonly EavSetupFactory $factory,
        private readonly ModuleDataSetupInterface $setup
    ) {
    }

    public function apply(): self
    {
        $eav = $this->factory->create(['setup' => $this->setup]);
        $fields = [
            'heading' => ['label' => 'SEO Heading (H1)'],
            'canonical' => ['label' => 'Canonical URL'],
            'robots' => ['label' => 'Meta Robots', 'input' => 'select', 'source' => Robots::class],
            'exclude' => [
                'label' => 'Exclude From', 'input' => 'multiselect', 'source' => Exclusions::class,
                'backend' => ArrayBackend::class
            ]
        ];
        foreach ([Product::ENTITY, Category::ENTITY] as $entity) {
            $position = 0;
            foreach ($fields as $name => $definition) {
                $eav->addAttribute($entity, 'kramkit_seo_' . $name, $definition + [
                    'type' => 'varchar', 'input' => 'text', 'global' => ScopedAttributeInterface::SCOPE_STORE,
                    'group' => 'KramKit SEO Suite', 'required' => false, 'visible' => true, 'user_defined' => true,
                    'visible_on_front' => false, 'searchable' => false, 'filterable' => false,
                    'used_in_product_listing' => false, 'sort_order' => ++$position * 10
                ]);
            }
        }
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
