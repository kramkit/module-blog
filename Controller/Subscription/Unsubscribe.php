<?php
declare(strict_types=1);

namespace KramKit\Blog\Controller\Subscription;

class Unsubscribe extends TokenAction
{
    protected function path(): string
    {
        return 'unsubscribe';
    }

    protected function label(): string
    {
        return (string)__('Unsubscribe from article emails');
    }

    protected function apply(int $store, string $token): string
    {
        $this->consent->unsubscribe($store, $token);
        return (string)__('You will receive no more article emails for this subscription.');
    }
}
