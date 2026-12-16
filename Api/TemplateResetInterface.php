<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Magento\Framework\Exception\CouldNotDeleteException;

/**
 * Puts a template back to the content Magento ships, in one store view
 *
 * Every override of the template and store view is removed, together or not at all: drafts, scheduled
 * overrides, and every published one, dated or not, switched on or off. The overrides of other templates and
 * store views are left as they are. They are looked up only once no other write of the template and store view
 * can run, so an override written meanwhile is removed with the rest.
 *
 * @api
 */
interface TemplateResetInterface
{
    /**
     * Remove every override of a template in a store view
     *
     * A template and store view with no override is left as it is.
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return void
     * @throws CouldNotDeleteException When a row cannot be deleted; nothing is deleted then
     */
    public function reset(string $templateIdentifier, int $storeId): void;
}
