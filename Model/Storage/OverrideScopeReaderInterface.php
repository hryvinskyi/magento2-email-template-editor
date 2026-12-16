<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Storage;

/**
 * Names the template and store an override belongs to
 *
 * An override's template and store never change once it is stored, so the answer read at any moment
 * stays true. It is read without a lock, and is meant to be read before a write's transaction begins.
 */
interface OverrideScopeReaderInterface
{
    /**
     * The template and store of an override, or null for an override that does not exist
     *
     * @param int $overrideId
     * @return array{identifier: string, storeId: int}|null
     */
    public function scopeOf(int $overrideId): ?array;
}
