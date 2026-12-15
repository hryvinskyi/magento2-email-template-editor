<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Template;

/**
 * Reads the template file Magento ships for an email
 */
interface DefaultTemplateReaderInterface
{
    /**
     * The default content, subject, styles, declared variables and type of a template
     *
     * A template that cannot be read gives empty text, so the editor still opens.
     *
     * @param string $identifier
     * @param int $storeId Store view whose design theme picks the file
     * @param string $area
     * @return array{content: string, subject: string, styles: string, variables: string, type: int}
     */
    public function read(string $identifier, int $storeId, string $area): array;
}
