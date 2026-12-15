<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Api;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;

/**
 * Finds the published override an email is sent with right now
 *
 * Emails are sent with what this answers, so anything that shows an administrator "the live
 * version" asks here rather than ranking publications by a rule of its own.
 *
 * @api
 */
interface LivePublicationResolverInterface
{
    /**
     * The published override that applies now, or null when the email is sent from its default
     *
     * Identifiers are tried most specific first: "<templateId>/<themeCode>" when a theme code is
     * given and the template id names no theme itself, then the template id. Stores are tried the
     * given store first, then All Store Views. An override whose availability window is open now
     * outranks every override that carries no window; one switched off, or whose window is closed,
     * never applies. Among equals the lowest id wins.
     *
     * @param string $templateId
     * @param int $storeId
     * @param string|null $themeCode
     * @return TemplateOverrideInterface|null
     */
    public function resolve(string $templateId, int $storeId, ?string $themeCode = null): ?TemplateOverrideInterface;
}
