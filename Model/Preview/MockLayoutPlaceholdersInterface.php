<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Preview;

/**
 * Shows the layout blocks of a preview with invented data as placeholders, since a layout block needs real records
 */
interface MockLayoutPlaceholdersInterface
{
    /**
     * Replace every `{{layout}}` directive the email template filter would run in the text with a labelled placeholder
     *
     * Only the text given is changed. A stored template the text includes, such as the store's email header, is
     * filtered as it is stored, its own directives included.
     *
     * @param string $content The text of the template before the filter runs
     * @return string
     * @throws \RuntimeException When the text cannot be searched, so that none of it is rendered
     */
    public function replace(string $content): string;
}
