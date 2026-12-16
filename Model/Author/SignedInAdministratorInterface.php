<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Author;

/**
 * The administrator the current request runs as, the author of what it changes
 */
interface SignedInAdministratorInterface
{
    /**
     * The administrator by account id and username
     *
     * @return array{id: int, name: string}|null Null when nobody is signed in, or the account lacks an id or a username
     */
    public function current(): ?array;
}
