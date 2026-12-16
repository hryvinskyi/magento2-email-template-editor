<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Exception;

use Magento\Framework\Exception\LocalizedException;

/**
 * A write into a named draft was refused, and nothing was stored
 *
 * The draft is no longer the caller's to write: it stopped being a draft of that template in that store view, or
 * someone other than the author required as its last editor edited it. Its text is a sentence for whoever made the
 * write, telling them to read the template again. A write that failed (the database refused or lost it) is never
 * reported this way: it says nothing about the draft.
 *
 * @api
 */
class DraftNotWritableException extends LocalizedException
{
}
