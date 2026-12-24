<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Source;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Route extends Value
{
    public function beforeSave()
    {
        $route = trim((string)$this->getValue());
        if (!preg_match('/^[a-z][a-z0-9-]{0,62}$/D', $route)
            || in_array($route, ['kkblog', 'cms', 'admin', 'customer', 'catalog', 'checkout', 'rest', 'graphql'], true)
        ) {
            throw new LocalizedException(__('Choose a unique blog URL key using lowercase letters, digits and hyphens.'));
        }
        $this->setValue($route);
        return parent::beforeSave();
    }
}
