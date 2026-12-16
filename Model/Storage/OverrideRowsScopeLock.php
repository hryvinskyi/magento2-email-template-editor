<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Storage;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Magento\Framework\App\ResourceConnection;

/**
 * Locks a template and store through its override rows
 *
 * Every override of the template and store is read for update, which also locks the gap where a
 * new override of that template and store would be written. These locking reads take no snapshot,
 * and nothing in the transaction may read any table without a lock before them: under REPEATABLE READ
 * the first plain read of any table fixes what every later plain read sees, so only when the lock comes
 * first does the writer read, after it, what was committed while it waited. A caller that wraps a
 * writer in a transaction of its own reads nothing, from any table, before it calls the writer.
 * A template and store with no override yet can only be locked by that gap, which two
 * writers may hold at once; the second of them to write is then refused by the database as
 * a deadlock, rather than both going on.
 */
class OverrideRowsScopeLock implements PublicationScopeLockInterface
{
    private const TABLE = 'hryvinskyi_email_template_override';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * @inheritDoc
     */
    public function lockScopes(array $scopes): void
    {
        usort(
            $scopes,
            static fn (array $one, array $other): int
                => [$one['storeId'], $one['identifier']] <=> [$other['storeId'], $other['identifier']]
        );

        foreach ($scopes as $scope) {
            $this->lockScope($scope['identifier'], $scope['storeId']);
        }
    }

    /**
     * Read every override of the template and store for update
     *
     * @param string $templateIdentifier
     * @param int $storeId
     * @return void
     */
    private function lockScope(string $templateIdentifier, int $storeId): void
    {
        $connection = $this->resource->getConnection();
        $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), [Override::ENTITY_ID])
                ->where(Override::TEMPLATE_IDENTIFIER . ' = ?', $templateIdentifier)
                ->where(Override::STORE_ID . ' = ?', $storeId)
                ->forUpdate(true)
        );
    }
}
