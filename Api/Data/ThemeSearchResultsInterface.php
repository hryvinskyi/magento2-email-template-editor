<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * The themes a search found, with the criteria it ran with and how many themes match them
 *
 * A theme carries no extension attributes, so its list is typed here rather than as the extensible
 * items of the general search results.
 *
 * @api
 */
interface ThemeSearchResultsInterface extends SearchResultsInterface
{
    /**
     * The themes found
     *
     * @return ThemeInterface[]
     */
    public function getItems();

    /**
     * Set the themes found
     *
     * @param ThemeInterface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
