<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

/**
 * Tells whether a template identifier names a template the editor lists
 *
 * The answer comes without building the template list: no override, legacy row or area is read.
 *
 * @api
 */
interface DeclaredTemplatesInterface
{
    /**
     * Whether the identifier is one of the templates the editor lists
     *
     * @param string $identifier Template identifier, compared exactly: case and theme suffix included
     * @return bool
     */
    public function isDeclared(string $identifier): bool;
}
