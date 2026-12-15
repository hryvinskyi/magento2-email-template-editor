<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Storage;

/**
 * Lets one publication at a time work on a template and store
 *
 * Version numbers are counted per template and store from the versions already stored, so two
 * publications there must not count at the same time. Every publication takes this lock first,
 * inside its transaction and before it reads anything, and holds it until the transaction ends.
 */
interface PublicationScopeLockInterface
{
    /**
     * Lock the template and store, waiting for a publication that holds them to finish
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return void
     */
    public function lockScope(string $templateIdentifier, int $storeId): void;

    /**
     * Lock the template and store an override belongs to; an unknown override locks nothing
     *
     * @param int $overrideId
     * @return void
     */
    public function lockScopeOf(int $overrideId): void;
}
