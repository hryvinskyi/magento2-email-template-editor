<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

/**
 * The sidebar's tree of email templates and their overrides
 */
interface TemplateListLoaderInterface
{
    /**
     * Load the list of all available email templates grouped by module
     *
     * @param int $storeId
     * @return array<string, array<int, array{
     *     id: string,
     *     label: string,
     *     module: string,
     *     area: string,
     *     overrides: array<int, array<string, mixed>>
     * }>> Templates by module, each with the summaries of its overrides
     */
    public function loadTemplateList(int $storeId = 0): array;
}
