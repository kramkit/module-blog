<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Subscription;

class Confirm extends TokenAction
{
    protected function path(): string
    {
        return 'confirm';
    }

    protected function label(): string
    {
        return (string)__('Confirm article subscription');
    }

    protected function apply(int $store, string $token): string
    {
        return $this->consent->confirm($store, $token)
            ? (string)__('You are subscribed to new article emails.')
            : (string)__('This confirmation link is unavailable. You can request a new email from the blog.');
    }
}
