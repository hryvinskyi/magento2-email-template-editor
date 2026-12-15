<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\DataObject;

/**
 * Reads the administrator making a change from the admin session
 */
trait NamesTheSignedInAuthor
{
    /**
     * The administrator signed in to the session, if one is and the session names them fully
     *
     * @param AuthSession $session
     * @return array{id: int, name: string}|null
     */
    private function authorIn(AuthSession $session): ?array
    {
        $user = $session->getUser();

        if (!$user instanceof DataObject) {
            return null;
        }

        $id = $user->getData('user_id');
        $name = $user->getData('username');

        return is_numeric($id) && is_string($name) ? ['id' => (int)$id, 'name' => $name] : null;
    }
}
