<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

/**
 * Reads a field of a Magento email template as text
 *
 * A template's fields are declared as text but hold nothing until they are stored, so whatever a
 * getter returns is checked here rather than trusted.
 */
trait ReadsTemplateText
{
    /**
     * A template field read as text, or null when it holds none
     *
     * @param mixed $value
     * @return string|null
     */
    private function text(mixed $value): ?string
    {
        return is_scalar($value) ? (string)$value : null;
    }
}
