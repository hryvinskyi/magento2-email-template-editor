<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Hryvinskyi\EmailTemplateEditor\Exception\RenderingFailedException;
use Magento\Framework\Exception\LocalizedException;

/**
 * Renders the email the editor holds, the way the editor shows it
 *
 * The variables come from the sample data source the administrator chose, with the ones they typed
 * merged over them, and the body is styled with the stylesheets the editor holds. The preview and
 * the test email both render through here, so what is sent is what was shown.
 */
interface EditorContentRendererInterface
{
    /**
     * Render the body and subject of the editor's email
     *
     * @param string $templateIdentifier Template the content belongs to; empty when it has none
     * @param int $storeId Store view to render for; 0 renders as the default store view
     * @param string $content Template body
     * @param string $subject Template subject; empty renders none
     * @param array{provider_code:string,entity_id:string|null,custom_variables:string|null} $sampleData
     *        The sample data source, the record it reads and the variables typed over it
     * @param array{custom_css:string|null,tailwind_css:string|null,theme_css:string|null} $styles
     *        The template's own sheet, its compiled utilities and the theme it is shown with
     * @return array{body:string,subject:string}
     * @throws RenderingFailedException When the email could not be rendered
     * @throws LocalizedException When the sample data cannot be read
     */
    public function render(
        string $templateIdentifier,
        int $storeId,
        string $content,
        string $subject,
        array $sampleData,
        array $styles
    ): array;
}
