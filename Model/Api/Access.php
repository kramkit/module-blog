<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Api;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Webapi\Exception;

class Access
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UserContextInterface $user
    ) {
    }

    public function requireResource(string $resource): void
    {
        if (!in_array($this->user->getUserType(), [
            UserContextInterface::USER_TYPE_ADMIN,
            UserContextInterface::USER_TYPE_INTEGRATION
        ], true) || !$this->authorization->isAllowed('KramKit_Blog::' . $resource)) {
            throw new Exception(__('Your role does not allow this action.'), 0, Exception::HTTP_FORBIDDEN);
        }
    }

    public function requirePublishing(?array $current, ?array $proposed = null): void
    {
        if (($current['status'] ?? '') === 'published' || ($proposed['status'] ?? '') === 'published') {
            $this->requireResource('publish');
        }
    }

    public function actor(): string
    {
        $type = $this->user->getUserType() === UserContextInterface::USER_TYPE_ADMIN ? 'admin' : 'integration';
        return $type . ':' . (int)$this->user->getUserId();
    }
}
