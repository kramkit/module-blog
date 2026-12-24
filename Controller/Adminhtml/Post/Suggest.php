<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Post;

use KramKit\Blog\Controller\Adminhtml\StudioAction;
use KramKit\Blog\Model\Adminhtml\Suggestions;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;

class Suggest extends StudioAction implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly Suggestions $suggestions,
        private readonly JsonFactory $jsonFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'private, no-store', true);
        $type = $this->requestString('type');
        if (!in_array($type, ['article', 'product'], true)) {
            return $result->setHttpResponseCode(400)->setData(['items' => []]);
        }
        if ($type === 'product' && !$this->_authorization->isAllowed('Magento_Catalog::products')) {
            return $result->setHttpResponseCode(403)->setData(['items' => []]);
        }
        $query = trim($this->requestString('q'));
        $values = $this->getRequest()->getParam('values', []);
        if (strlen($query) > 320 || !mb_check_encoding($query, 'UTF-8') || !is_array($values) || count($values) > 12) {
            return $result->setHttpResponseCode(400)->setData(['items' => []]);
        }
        foreach ($values as $value) {
            if (!is_string($value) || strlen($value) > 256 || !mb_check_encoding($value, 'UTF-8')) {
                return $result->setHttpResponseCode(400)->setData(['items' => []]);
            }
        }
        if (!$values && $query === '') {
            return $result->setData(['items' => []]);
        }
        $store = $this->requestString('store_id');
        $storeId = ctype_digit($store) ? (int) $store : 0;
        try {
            $items = $type === 'article'
                ? $this->suggestions->articles($query, $this->id(), $storeId, $values)
                : $this->suggestions->products($query, $storeId, $values);
        } catch (NoSuchEntityException) {
            return $result->setHttpResponseCode(400)->setData(['items' => []]);
        }
        return $result->setData(['items' => $items]);
    }
}
