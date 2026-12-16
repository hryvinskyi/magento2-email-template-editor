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
 * Reads an override's template and store from the override table
 */
class OverrideScopeReader implements OverrideScopeReaderInterface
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
    public function scopeOf(int $overrideId): ?array
    {
        $connection = $this->resource->getConnection();
        $scope = $connection->fetchRow(
            $connection->select()
                ->from(
                    $this->resource->getTableName(self::TABLE),
                    [Override::TEMPLATE_IDENTIFIER, Override::STORE_ID]
                )
                ->where(Override::ENTITY_ID . ' = ?', $overrideId)
        );

        $identifier = is_array($scope) ? $scope[Override::TEMPLATE_IDENTIFIER] ?? null : null;
        $storeId = is_array($scope) ? $scope[Override::STORE_ID] ?? null : null;

        return is_string($identifier) && is_numeric($storeId)
            ? ['identifier' => $identifier, 'storeId' => (int)$storeId]
            : null;
    }
}
