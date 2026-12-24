<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Post;

use KramKit\Blog\Controller\Adminhtml\StudioAction;
use KramKit\Blog\Model\Merchandising\Matches;
use KramKit\Blog\Model\Studio;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\{Json, JsonFactory};
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Psr\Log\LoggerInterface;

class SuggestProducts extends StudioAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly FormKeyValidator $formKey,
        private readonly Studio $studio,
        private readonly Matches $matches,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('Magento_Catalog::products');
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'private, no-store', true);
        if (!$this->formKey->validate($this->getRequest())) {
            return $result->setHttpResponseCode(400)->setData(['message' => (string)__('Refresh the editor and try again.')]);
        }
        if ($this->id()) {
            $current = $this->studio->post($this->id());
            if (!$current || ($current['status'] === 'published' && !$this->_authorization->isAllowed('KramKit_Blog::publish'))) {
                return $result->setHttpResponseCode(403)->setData(['message' => (string)__('Your role cannot edit this article.')]);
            }
        }
        $request = $this->getRequest();
        $article = [];
        foreach (['title' => 1020, 'excerpt' => 20000, 'body' => 2097152] as $field => $maxBytes) {
            $value = $request->getPostValue($field, '');
            if (!is_string($value) || strlen($value) > $maxBytes || !mb_check_encoding($value, 'UTF-8')) {
                return $result->setHttpResponseCode(400)->setData(['message' => (string)__('Check the article text and try again.')]);
            }
            $article[$field] = $value;
        }
        $skus = $request->getPostValue('skus', []);
        $selected = $request->getPostValue('store_ids', []);
        $storeId = $request->getPostValue('store_id', '');
        if (!is_string($storeId) || !ctype_digit($storeId) || !is_array($selected) || count($selected) > 1000
            || !is_array($skus) || count($skus) > 1000) {
            return $result->setHttpResponseCode(400)->setData(['message' => (string)__('Check the store selection and product SKUs.')]);
        }
        foreach ($selected as $value) {
            if (!is_string($value) || !ctype_digit($value)) {
                return $result->setHttpResponseCode(400)->setData(['message' => (string)__('Choose an article store view.')]);
            }
        }
        foreach ($skus as $sku) {
            if (!is_string($sku) || strlen($sku) > 256 || !mb_check_encoding($sku, 'UTF-8') || mb_strlen($sku) > 64) {
                return $result->setHttpResponseCode(400)->setData(['message' => (string)__('Enter valid product SKUs before requesting suggestions.')]);
            }
        }
        $storeId = (int)$storeId;
        if (!in_array($storeId, $this->matches->storeIds(array_map('intval', $selected)), true)
            || !$this->matches->available($storeId)) {
            return $result->setHttpResponseCode(400)->setData([
                'message' => (string)__('Choose an active article store view with linked products enabled.'),
            ]);
        }
        $article['skus'] = $skus;
        try {
            return $result->setData(['items' => $this->matches->preview($article, $storeId)]);
        } catch (\Exception $error) {
            $this->logger->warning('Blog product suggestions could not be calculated.', ['exception' => $error]);
            return $result->setHttpResponseCode(500)->setData([
                'message' => (string)__('Product suggestions are unavailable. Try again.'),
            ]);
        }
    }
}
