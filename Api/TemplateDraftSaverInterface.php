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
 * Stores what the editor holds as a draft of a template
 *
 * A field the request omits keeps its stored value. A field sent empty clears the value where
 * the field permits it. The selected store is the write scope. A save aimed at an inherited
 * or scheduled override goes to the working draft in that scope. A published override can
 * be edited in place only as the first step of publishing it in its own scope.
 *
 * @api
 */
interface TemplateDraftSaverInterface
{
    /**
     * Save the editor's content as a draft
     *
     * @param string $templateIdentifier Template the content belongs to
     * @param int $storeId Store scope of the draft
     * @param string $templateContent Template body; never empty
     * @param array<string,string> $fields Other fields the request carried, keyed by the column
     *        names TemplateOverrideInterface declares; an absent field keeps its value, an empty
     *        one clears it
     * @param int|null $entityId Override the editor has open; null saves into the working draft
     * @param bool $forceNew Whether to start a new draft rather than reuse the working one
     * @param bool $publishIntent Whether the save is the first step of publishing the override it names
     * @param array{id:int|null,name:string}|null $author Account making the change, recorded as the
     *        draft's creator when the save creates it and as its last editor every time: an
     *        administrator by their admin id and username, an account that is no administrator
     *        (an integration) by its name with id null; null records no author
     * @return array{entity_id:int,forked:bool} The written override ID and whether the save was
     *         redirected from the named override to the working draft
     * @throws LocalizedException When the named override is unavailable for the template or store,
     *         or the save fails
     */
    public function save(
        string $templateIdentifier,
        int $storeId,
        string $templateContent,
        array $fields,
        ?int $entityId,
        bool $forceNew,
        bool $publishIntent,
        ?array $author
    ): array;
}
