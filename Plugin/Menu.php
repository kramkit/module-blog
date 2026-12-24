<?php
declare(strict_types=1);

namespace KramKit\Blog\Plugin;

use KramKit\Blog\Model\Links;
use KramKit\Blog\Model\Settings;
use Magento\Framework\Data\Tree\Node;
use Magento\Theme\Block\Html\Topmenu;

class Menu
{
    public function __construct(private readonly Links $links, private readonly Settings $settings)
    {
    }

    public function beforeGetHtml(Topmenu $subject): void
    {
        $this->append($subject->getMenu());
    }

    public function afterGetMenuTree(object $subject, Node $result): Node
    {
        $this->append($result);
        return $result;
    }

    private function append(Node $root): void
    {
        if (!$this->settings->enabled() || !$this->settings->value('general/menu')
            || $root->getChildren()->searchById('kramkit-blog')) {
            return;
        }
        $root->addChild(new Node([
            'id' => 'kramkit-blog', 'name' => $this->settings->title(), 'url' => $this->links->home(),
            'is_active' => false, 'is_parent_active' => true, 'is_category' => false, 'path' => ''
        ], 'id', $root->getTree(), $root));
    }
}
