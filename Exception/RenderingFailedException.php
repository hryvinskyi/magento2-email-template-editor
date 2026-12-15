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
 * An email could not be rendered
 *
 * Its text is a general sentence for the administrator; what went wrong is in the log. A caller
 * that shows or sends an email must not treat this as one.
 */
class RenderingFailedException extends LocalizedException
{
}
