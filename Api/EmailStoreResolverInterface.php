<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Magento\Framework\Exception\LocalizedException;

/**
 * The store view an email is rendered and sent as
 *
 * An email edited for All Store Views has no store of its own. It is rendered and sent as the
 * default store view, and everything that renders or sends asks here, so the body, the subject
 * and the sender all come from the same store.
 */
interface EmailStoreResolverInterface
{
    /**
     * The store view to render and send as
     *
     * @param int $storeId The chosen store view; 0 for All Store Views
     * @return int The chosen store view, or the default store view for All Store Views
     * @throws LocalizedException When All Store Views is asked for and the shop has no default
     *         store view
     */
    public function resolve(int $storeId): int;
}
