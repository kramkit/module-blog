<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller;

use KramKit\Blog\Model\Settings;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Framework\Url;

class Router implements RouterInterface
{
    public function __construct(private readonly Settings $settings, private readonly ActionFactory $actions)
    {
    }

    public function match(RequestInterface $request)
    {
        $path = trim($request->getPathInfo(), '/');
        $root = $this->settings->root();
        if (($path !== $root && !str_starts_with($path, $root . '/')) || !$this->settings->enabled()) {
            return null;
        }
        $request->setModuleName('kkblog')->setRouteName('kkblog')->setControllerName('index')->setActionName('index');
        $request->setControllerModule('KramKit_Blog');
        $request->setAlias(Url::REWRITE_REQUEST_PATH_ALIAS, $path);
        return $this->actions->create(Index\Index::class);
    }
}
