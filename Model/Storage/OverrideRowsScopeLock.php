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
 * new override of that template and store would be written. The reads are locking reads, so they
 * take no snapshot: what the publication reads after the lock is what was committed before it.
 * A template and store with no override yet can only be locked by that gap, which two
 * publications may hold at once; the second of them to write is then refused by the database as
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
    public function lockScope(string $templateIdentifier, int $storeId): void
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

    /**
     * @inheritDoc
     */
    public function lockScopeOf(int $overrideId): void
    {
        $connection = $this->resource->getConnection();
        $scope = $connection->fetchRow(
            $connection->select()
                ->from(
                    $this->resource->getTableName(self::TABLE),
                    [Override::TEMPLATE_IDENTIFIER, Override::STORE_ID]
                )
                ->where(Override::ENTITY_ID . ' = ?', $overrideId)
                ->forUpdate(true)
        );

        $identifier = is_array($scope) ? $scope[Override::TEMPLATE_IDENTIFIER] ?? null : null;
        $storeId = is_array($scope) ? $scope[Override::STORE_ID] ?? null : null;

        if (is_string($identifier) && is_numeric($storeId)) {
            $this->lockScope($identifier, (int)$storeId);
        }
    }
}
