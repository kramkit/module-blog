<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Action;

class Like extends Respond
{
    protected function respond(array $post): void
    {
        if ($this->settings->flag('engagement')) {
            $this->messages->addSuccessMessage($this->engagement->count($post['id'], true)
                ? __('Thanks for liking this article.') : __('You already liked this article.'));
        }
    }
}
