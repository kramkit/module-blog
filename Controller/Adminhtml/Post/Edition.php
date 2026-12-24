<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Post;

use KramKit\Blog\Controller\Adminhtml\WriteAction;
use KramKit\Blog\Model\Adminhtml\Fields;
use KramKit\Blog\Model\Editions;
use KramKit\Blog\Model\Studio;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Edition extends WriteAction
{
    public function __construct(
        Context $context,
        Studio $studio,
        Fields $fields,
        DataPersistorInterface $persistor,
        Session $authSession,
        LoggerInterface $logger,
        private readonly Editions $editions
    ) {
        parent::__construct($context, $studio, $fields, $persistor, $authSession, $logger);
    }

    public function execute(): Redirect
    {
        $id = $this->id();
        try {
            $input = $this->input('edition');
            $version = $this->positive($input, 'version');
            $operation = $input['operation'] ?? null;
            if ($operation === 'create') {
                $id = $this->editions->create(
                    $id,
                    $version,
                    $this->positive($input, 'target'),
                    $this->_authorization->isAllowed('KramKit_Blog::publish'),
                    $this->actor()
                );
                $this->messageManager->addSuccessMessage(__('The store view edition was created as a draft.'));
            } elseif ($operation === 'switch') {
                $this->requireResource('publish');
                if (($input['confirm'] ?? null) !== '1') {
                    throw new LocalizedException(__('Confirm the store view coverage change before publishing.'));
                }
                $this->editions->publishAndSwitch(
                    $id,
                    $version,
                    $this->positive($input, 'source'),
                    $this->positive($input, 'source_version'),
                    $this->actor()
                );
                $this->messageManager->addSuccessMessage(__('The edition was published and now covers its store view.'));
            } else {
                throw new LocalizedException(__('Choose a store view edition action.'));
            }
        } catch (\Exception $error) {
            $this->failure($error);
        }
        return $this->redirect('post/edit', $id ? ['id' => $id] : []);
    }

    private function positive(array $input, string $key): int
    {
        $value = $input[$key] ?? null;
        if ((!is_string($value) && !is_int($value)) || !ctype_digit((string)$value) || (int)$value < 1
            || (int)$value > 4294967295
        ) {
            throw new LocalizedException(__('Select an edition or reload the current article and try again.'));
        }
        return (int)$value;
    }
}
