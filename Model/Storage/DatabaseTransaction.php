<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Model\Storage;

use Magento\Framework\App\ResourceConnection;

/**
 * A transaction on the default connection, the one the module's tables are written on
 *
 * Inside a transaction already open the work joins it, and is committed when the outer one is.
 */
class DatabaseTransaction implements TransactionInterface
{
    /**
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * @inheritDoc
     */
    public function run(callable $work): mixed
    {
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();

        try {
            $result = $work();
            $connection->commit();
        } catch (\Throwable $failure) {
            $connection->rollBack();
            throw $failure;
        }

        return $result;
    }
}
