<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Source;

use KramKit\Blog\Model\Designs;
use Magento\Framework\Data\OptionSourceInterface;

class Design implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        $options = [];
        foreach (Designs::all() as $key => $design) {
            $options[] = ['value' => $key, 'label' => $design['label']];
        }
        return $options;
    }
}
