<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Editor;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;

/**
 * Picks the publication the editor shows beside a template
 */
interface EditorPublicationResolverInterface
{
    /**
     * The template's own live publication for the store view, else its newest switched-off one
     *
     * Only rows of this identifier are considered; a copy made for a theme is another template.
     * A publication whose window starts later or has ended on the store view's clock is neither,
     * and is not returned.
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return TemplateOverrideInterface|null
     */
    public function resolve(string $templateIdentifier, int $storeId): ?TemplateOverrideInterface;
}
