<?php
declare(strict_types=1);

namespace KramKit\Blog\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;

class VisualContent extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly CollectionFactory $blocks,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** Include every scoped variant of the linked identifier, even on large installations. */
    public function choices(array $article): array
    {
        $identifier = trim((string)($article['visual_block'] ?? ''));
        $result = ['suggestions' => [], 'linked' => []];
        if (!$this->getAuthorization()->isAllowed('Magento_Cms::block')) {
            return $result;
        }
        foreach (['suggestions', 'linked'] as $group) {
            if ($group === 'linked' && $identifier === '') {
                continue;
            }
            $collection = $this->blocks->create();
            $collection->addFieldToSelect(['identifier', 'title', 'is_active'])->setOrder('title', 'ASC');
            if ($group === 'linked') {
                $collection->addFieldToFilter('identifier', $identifier);
            } else {
                $collection->addFieldToFilter('is_active', 1)
                    ->addFieldToFilter('identifier', ['neq' => '0'])->setPageSize(100);
            }
            foreach ($collection as $item) {
                $result[$group][(int)$item->getId()] = $item->getData();
            }
        }
        return $result;
    }
}
