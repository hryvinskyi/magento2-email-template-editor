<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * The override table a publication or a schedule change writes into, and what the write did, in order
 *
 * Each row's columns are kept apart from the entity handed to the code under test, and the entity writes
 * through to them, so the table shows what a write left behind. The repository answers the undated-slot
 * question against the table, as the real one does against the database: switched off or not.
 */
trait RecordsPublicationTable
{
    private const IDENTIFIER = 'sales_email_order_template';
    private const STORE_ID = 3;

    /**
     * What the write did, in order: the transaction, the lock, the reads and the saves
     *
     * @var string[]
     */
    private array $steps = [];

    /**
     * Entity id to that row's stored columns
     *
     * @var array<int, array<string, mixed>>
     */
    private array $rows = [];

    /**
     * Entity id to the entity handed to the code under test for that row
     *
     * @var array<int, TemplateOverrideInterface&MockObject>
     */
    private array $entities = [];

    /**
     * A repository over the table that records each read and each save
     *
     * @return TemplateOverrideRepositoryInterface&MockObject
     */
    private function overrideTable(): TemplateOverrideRepositoryInterface&MockObject
    {
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);

        $repository->method('getById')->willReturnCallback(
            function (int $entityId): TemplateOverrideInterface {
                $this->steps[] = 'read ' . $entityId;

                return $this->entities[$entityId];
            }
        );
        $repository->method('getUndatedPublishedRegardlessOfState')->willReturnCallback(
            fn (string $identifier, int $storeId): ?TemplateOverrideInterface
                => $this->slotOccupant($identifier, $storeId)
        );
        $repository->method('delete')->willReturnCallback(
            function (TemplateOverrideInterface $override): bool {
                unset($this->rows[(int)$override->getEntityId()]);

                return true;
            }
        );
        $repository->method('save')->willReturnCallback(
            function (TemplateOverrideInterface $override): TemplateOverrideInterface {
                $this->steps[] = 'save ' . $override->getEntityId();

                return $override;
            }
        );

        return $repository;
    }

    /**
     * A transaction that records where it begins, the override whose template and store it locks first, and where
     * it commits
     *
     * @return ScopeLockingTransactionInterface
     */
    private function recordingScopeTransaction(): ScopeLockingTransactionInterface
    {
        $scopeTransaction = $this->createMock(ScopeLockingTransactionInterface::class);
        $scopeTransaction->method('runOnScopeOf')->willReturnCallback(
            function (int $entityId, callable $work): mixed {
                $this->steps[] = 'begin';
                $this->steps[] = 'lock scope of ' . $entityId;
                $result = $work();
                $this->steps[] = 'commit';

                return $result;
            }
        );

        return $scopeTransaction;
    }

    /**
     * Add a row to the table and build the entity the code under test sees for it
     *
     * @param int $entityId
     * @param string $status
     * @param bool $isActive
     * @param string $identifier
     * @param string|null $activeFrom
     * @return void
     */
    private function givenRow(
        int $entityId,
        string $status,
        bool $isActive = true,
        string $identifier = self::IDENTIFIER,
        ?string $activeFrom = null
    ): void {
        $this->rows[$entityId] = [
            TemplateOverrideInterface::STATUS => $status,
            TemplateOverrideInterface::IS_ACTIVE => $isActive,
            TemplateOverrideInterface::TEMPLATE_IDENTIFIER => $identifier,
            TemplateOverrideInterface::STORE_ID => self::STORE_ID,
            TemplateOverrideInterface::ACTIVE_FROM => $activeFrom,
            TemplateOverrideInterface::ACTIVE_TO => null,
        ];

        $this->entities[$entityId] = $this->entityFor($entityId);
    }

    /**
     * Build the entity for one row, writing through to the stored columns
     *
     * @param int $entityId
     * @return TemplateOverrideInterface&MockObject
     */
    private function entityFor(int $entityId): TemplateOverrideInterface&MockObject
    {
        $entity = $this->createMock(TemplateOverrideInterface::class);
        $entity->method('getEntityId')->willReturn($entityId);

        $getters = [
            'getStatus' => TemplateOverrideInterface::STATUS,
            'getIsActive' => TemplateOverrideInterface::IS_ACTIVE,
            'getTemplateIdentifier' => TemplateOverrideInterface::TEMPLATE_IDENTIFIER,
            'getStoreId' => TemplateOverrideInterface::STORE_ID,
            'getActiveFrom' => TemplateOverrideInterface::ACTIVE_FROM,
            'getActiveTo' => TemplateOverrideInterface::ACTIVE_TO,
        ];

        foreach ($getters as $getter => $column) {
            $entity->method($getter)->willReturnCallback(
                fn () => $this->rows[$entityId][$column] ?? null
            );
        }

        $setters = [
            'setStatus' => TemplateOverrideInterface::STATUS,
            'setActiveFrom' => TemplateOverrideInterface::ACTIVE_FROM,
            'setActiveTo' => TemplateOverrideInterface::ACTIVE_TO,
            'setLastEditedByUserId' => TemplateOverrideInterface::LAST_EDITED_BY_USER_ID,
            'setLastEditedByUsername' => TemplateOverrideInterface::LAST_EDITED_BY_USERNAME,
        ];

        foreach ($setters as $setter => $column) {
            $entity->method($setter)->willReturnCallback(
                function ($value) use ($entityId, $column, $entity): TemplateOverrideInterface {
                    $this->rows[$entityId][$column] = $value;

                    return $entity;
                }
            );
        }

        return $entity;
    }

    /**
     * The row holding the undated slot of a template and store, switched on or not
     *
     * @param string $identifier
     * @param int $storeId
     * @return TemplateOverrideInterface|null
     */
    private function slotOccupant(string $identifier, int $storeId): ?TemplateOverrideInterface
    {
        foreach ($this->undatedPublishedRows() as $entityId => $row) {
            if ($row[TemplateOverrideInterface::TEMPLATE_IDENTIFIER] === $identifier
                && $row[TemplateOverrideInterface::STORE_ID] === $storeId
            ) {
                return $this->entities[$entityId];
            }
        }

        return null;
    }

    /**
     * The rows currently holding an undated slot, switched on or not
     *
     * @return array<int, array<string, mixed>>
     */
    private function undatedPublishedRows(): array
    {
        return array_filter(
            $this->rows,
            static fn (array $row): bool
                => $row[TemplateOverrideInterface::STATUS] === TemplateOverrideInterface::STATUS_PUBLISHED
                && $row[TemplateOverrideInterface::ACTIVE_FROM] === null
                && $row[TemplateOverrideInterface::ACTIVE_TO] === null
        );
    }
}
