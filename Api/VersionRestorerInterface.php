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
 * Brings a saved version of a template back as its working draft
 *
 * The version never goes live by being restored: it becomes the draft of its template and store
 * view, which is published like any other.
 */
interface VersionRestorerInterface
{
    /**
     * Copy a version into its template's working draft, making the draft when there is none
     *
     * @param int $versionId Version to restore
     * @param array{id:int,name:string}|null $author Administrator restoring it
     * @return array{entity_id:int,version_number:int,content:string,subject:string|null} The draft
     *         the version became, with the content and subject it now holds
     * @throws LocalizedException When the version does not exist, names no template, or the draft
     *         cannot be stored
     */
    public function restore(int $versionId, ?array $author): array;
}
