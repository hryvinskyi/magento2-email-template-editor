<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Author;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\DataObject;

/**
 * Reads the administrator from the admin session
 */
class AdminSessionAdministrator implements SignedInAdministratorInterface
{
    /**
     * @param AuthSession $authSession
     */
    public function __construct(
        private readonly AuthSession $authSession
    ) {
    }

    /**
     * @inheritDoc
     */
    public function current(): ?array
    {
        $user = $this->authSession->getUser();

        if (!$user instanceof DataObject) {
            return null;
        }

        $id = $user->getData('user_id');
        $name = $user->getData('username');

        return is_numeric($id) && is_string($name) ? ['id' => (int)$id, 'name' => $name] : null;
    }
}
