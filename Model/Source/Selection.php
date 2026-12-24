<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Selection implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        $options = [
            ['value' => 'latest', 'label' => __('Latest')],
            ['value' => 'popular', 'label' => __('Popular')],
            ['value' => 'featured', 'label' => __('Featured only')],
            ['value' => 'path', 'label' => __('Reading path')]
        ];
        foreach (\KramKit\Blog\Model\Widget\Type::cases() as $type) {
            $options[] = ['value' => $type->value, 'label' => $type->title()];
        }
        return $options;
    }
}
