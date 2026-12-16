<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Storage;

/**
 * Runs a write of a template and store's overrides in one transaction that locks them before the write reads
 *
 * Inside the transaction the first reads of any table are the scope lock's own locking reads, so every plain
 * read the work makes sees what was committed while the lock waited. Under REPEATABLE READ the first plain
 * read of any table fixes the view of every later plain read, so one taken before the lock would leave a draft
 * published while the write waited still reading as a draft. The template and store of an override the write
 * starts from are therefore read before the transaction begins. They never change, so that answer still
 * holds once the lock is taken.
 *
 * Every writer of a template and store's overrides runs through here. A writer called inside another's
 * transaction joins it: the outer writer has already locked what the inner one locks again. A caller that
 * wraps a writer in a transaction of its own reads nothing, from any table, before it calls the writer.
 */
interface ScopeLockingTransactionInterface
{
    /**
     * Run the work in one transaction that first locks the template and store
     *
     * @template T
     * @param string $templateIdentifier
     * @param int $storeId
     * @param callable():T $work
     * @return T What the work returned
     */
    public function runOnScope(string $templateIdentifier, int $storeId, callable $work): mixed;

    /**
     * Run the work in one transaction that first locks the template and store of an override
     *
     * An override that does not exist locks nothing, and the work runs to refuse it as it does.
     *
     * @template T
     * @param int $overrideId
     * @param callable():T $work
     * @return T What the work returned
     */
    public function runOnScopeOf(int $overrideId, callable $work): mixed;

    /**
     * Run the work in one transaction that first locks a template and store and the template and store of an override
     *
     * The two are locked in the scope lock's one order. An override that does not exist adds nothing to lock.
     *
     * @template T
     * @param string $templateIdentifier
     * @param int $storeId
     * @param int $overrideId
     * @param callable():T $work
     * @return T What the work returned
     */
    public function runOnScopeAndScopeOf(
        string $templateIdentifier,
        int $storeId,
        int $overrideId,
        callable $work
    ): mixed;
}
