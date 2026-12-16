<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Storage;

/**
 * Lets one writer at a time work on a template and store
 *
 * Version numbers are counted per template and store from the versions already stored, and a write
 * decides from the rows it reads, so two writers there must not work at the same time. Every writer
 * takes this lock first, inside its transaction and before it reads anything, and holds it until the
 * transaction ends.
 */
interface PublicationScopeLockInterface
{
    /**
     * Lock each template and store, waiting for a writer that holds one of them to finish
     *
     * They are locked in one order whatever order they are named in: by store id, then by template
     * identifier. Two writers that take the same two, each naming first the one the other names second,
     * then wait for one another instead of each holding what the other needs.
     *
     * @param list<array{identifier: string, storeId: int}> $scopes
     * @return void
     */
    public function lockScopes(array $scopes): void;
}
