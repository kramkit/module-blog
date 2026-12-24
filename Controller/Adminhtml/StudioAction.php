<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Adminhtml;

use Magento\Backend\App\Action;

abstract class StudioAction extends Action
{
    public const ADMIN_RESOURCE = 'KramKit_Blog::studio';

    protected function id(): int
    {
        return max(0, (int) $this->requestString('id'));
    }

    protected function requestString(string $name, string $default = ''): string
    {
        $value = $this->getRequest()->getParam($name, $default);
        return is_scalar($value) ? (string) $value : $default;
    }
}
