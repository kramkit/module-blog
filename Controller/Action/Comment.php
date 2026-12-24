<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Action;

class Comment extends Respond
{
    protected function respond(array $post): void
    {
        if ($this->field('website') !== '' || !$this->settings->flag('comments') || !$post['allow_comments']) {
            return;
        }
        $this->engagement->checkComment();
        $this->discussion->submit($post['id'], $this->reader->store(), (int)$this->field('parent_id'),
            $this->field('name'), $this->field('body'));
        $this->messages->addSuccessMessage(__('Thank you. Your comment is awaiting review.'));
    }
}
