<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Magento\Framework\Exception\LocalizedException;

/**
 * Sends the email the editor is showing to one address, as a test
 *
 * The email is rendered the way the preview renders it - the same sample data, variables and
 * stylesheets - and goes out through the store's own mail pipeline from its general contact.
 */
interface TestEmailSenderInterface
{
    /**
     * Render the given template and send it to the recipient
     *
     * @param string $recipient Address the test goes to
     * @param string $templateIdentifier Template the content belongs to; empty when it has none
     * @param int $storeId Store view to render and send for; 0 sends as the default store view
     * @param string $content Template body
     * @param string $subject Template subject; empty sends a general one
     * @param array{provider_code:string,entity_id:string|null,custom_variables:string|null} $sampleData
     *        The sample data source, the record it reads and the variables typed over it
     * @param array{custom_css:string|null,tailwind_css:string|null,theme_css:string|null} $styles
     *        The template's own sheet, its compiled utilities and the theme it is shown with
     * @return void
     * @throws LocalizedException When the address is not one or there is nothing to send, when the
     *         email could not be rendered, and when it cannot be sent; nothing is sent then
     */
    public function send(
        string $recipient,
        string $templateIdentifier,
        int $storeId,
        string $content,
        string $subject,
        array $sampleData,
        array $styles
    ): void;
}
