<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml\Term;

use KramKit\Blog\Controller\Adminhtml\WriteAction;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;

class Save extends WriteAction
{
    public const ADMIN_RESOURCE = 'KramKit_Blog::terms';

    public function execute(): Redirect
    {
        $id = $this->id();
        $term = [];
        try {
            $term = $this->fields->term($this->input('term'));
            $term['id'] = $id;
            if ($id) {
                $current = $this->studio->term($id);
                if (!$current || $current['kind'] !== $term['kind']) {
                    throw new LocalizedException(__('The term type cannot be changed after creation.'));
                }
            }
            $id = $this->studio->saveTerm($term);
            $this->persistor->clear('kramkit_blog_term_' . $this->id());
            $this->messageManager->addSuccessMessage(__('The term was saved.'));
        } catch (\Exception $error) {
            if ($term) {
                $this->persistor->set('kramkit_blog_term_' . $id, $term);
            }
            $this->failure($error);
        }
        $params = $id ? ['id' => $id] : ['kind' => $term['kind'] ?? 'category'];
        return $this->redirect('term/edit', $params);
    }
}
