<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Preview;

/**
 * The theme CSS an email is rendered with: the tokens of the theme the editor shows, else of the store's default theme
 */
interface PreviewThemeCssInterface
{
    /**
     * The CSS of the theme that supplies the tokens of an email rendered for a store
     *
     * @param int $storeId
     * @param string|null $shownThemeJson The theme the editor shows, as theme JSON; null or blank when it shows none
     * @return string Empty when neither the editor nor the store has a theme
     */
    public function forStore(int $storeId, ?string $shownThemeJson): string;
}
