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
 * Stores the editor's content and publishes it as one change
 *
 * The content is stored the way a draft save stores it, then published, and the version that
 * records the publication is written from that same content, under the author the caller passes,
 * who is also recorded as the override's last editor. Without an author the version records none,
 * and the override keeps the last editor it has.
 * Either everything is written or nothing is: a publication that fails leaves the stored rows as
 * they were. Another save of the same row waits for this change to finish, so it can never put its
 * content into this change's version.
 *
 * @api
 */
interface TemplateEditPublisherInterface
{
    /**
     * Store the content and publish it
     *
     * @param string $templateIdentifier Template the content belongs to
     * @param int $storeId Store scope of the change
     * @param string $templateContent Template body; never empty
     * @param array<string,string> $fields Other fields the request carried, keyed by the column
     *        names TemplateOverrideInterface declares; an absent field keeps its value
     * @param int|null $entityId Override the editor has open; null starts from the working draft
     * @param bool $forceNew Whether to start a new draft rather than reuse the working one
     * @param string|null $versionComment Comment recorded with the version
     * @param array{id:int,name:string}|null $author Administrator making the change
     * @return array{entity_id:int,forked:bool,is_active:bool} The published override, whether the
     *         content was moved to the working draft before publishing, and whether the published
     *         override is switched on
     * @throws LocalizedException When the content cannot be stored or published; nothing is written
     */
    public function publishEdit(
        string $templateIdentifier,
        int $storeId,
        string $templateContent,
        array $fields,
        ?int $entityId,
        bool $forceNew,
        ?string $versionComment,
        ?array $author
    ): array;
}
