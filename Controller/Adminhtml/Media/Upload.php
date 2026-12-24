<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Media;

use KramKit\Blog\Controller\Adminhtml\StudioAction;
use KramKit\Blog\Model\Adminhtml\ImageUpload;
use KramKit\Blog\Model\Links;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Upload extends StudioAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly ImageUpload $upload,
        private readonly Links $links,
        private readonly JsonFactory $jsonFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        try {
            $path = $this->upload->upload();
            return $result->setData(['path' => $path, 'url' => $this->links->image($path)]);
        } catch (LocalizedException $error) {
            $message = $error->getMessage();
        } catch (\Exception $error) {
            $this->logger->warning('Blog image upload failed.', ['exception' => $error]);
            $message = (string) __('The image could not be uploaded. Check the file and try again.');
        }
        return $result->setHttpResponseCode(400)->setData(['message' => $message]);
    }
}
