<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Model\LastEditorStamp;
use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\TemplateOverride as TemplateOverrideResource;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransactionInterface;
use Hryvinskyi\EmailTemplateEditor\Model\TemplateOverride;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Framework\Stdlib\DateTime\DateTime;

/**
 * Overrides stored in a list, and the order in which a write took its transaction, its locks, its reads and its save
 *
 * The overrides are the module's real model; only the table behind the repository is a list.
 */
trait RecordsLockedOverrideWrites
{
    /**
     * Stored overrides by entity id
     *
     * @var array<int, Override>
     */
    private array $rows = [];

    /**
     * What the write did, in order
     *
     * @var list<string>
     */
    private array $steps = [];

    /**
     * A transaction that records where it begins, what it locks first, and where it commits
     *
     * @return ScopeLockingTransactionInterface
     */
    private function recordingScopeTransaction(): ScopeLockingTransactionInterface
    {
        $scopeTransaction = $this->createMock(ScopeLockingTransactionInterface::class);
        $scopeTransaction->method('runOnScope')->willReturnCallback(
            fn (string $identifier, int $storeId, callable $work): mixed
                => $this->lockedFirst('lock ' . $identifier . ' in ' . $storeId, $work)
        );
        $scopeTransaction->method('runOnScopeOf')->willReturnCallback(
            fn (int $overrideId, callable $work): mixed => $this->lockedFirst('lock scope of ' . $overrideId, $work)
        );
        $scopeTransaction->method('runOnScopeAndScopeOf')->willReturnCallback(
            fn (string $identifier, int $storeId, int $overrideId, callable $work): mixed => $this->lockedFirst(
                'lock ' . $identifier . ' in ' . $storeId . ' and the scope of ' . $overrideId,
                $work
            )
        );

        return $scopeTransaction;
    }

    /**
     * Record the transaction around the work and the lock it took before it
     *
     * @param string $lock
     * @param callable $work
     * @return mixed
     */
    private function lockedFirst(string $lock, callable $work): mixed
    {
        $this->steps[] = 'begin';
        $this->steps[] = $lock;
        $result = $work();
        $this->steps[] = 'commit';

        return $result;
    }

    /**
     * A repository over the stored overrides that records each read, each save and each delete
     *
     * The overrides of a template and store are read as the repository reads them: in any status when no status is
     * named, and only in the listed statuses otherwise. An override saved without an id is stored under the next
     * free one.
     *
     * @return TemplateOverrideRepositoryInterface
     */
    private function overrideRows(): TemplateOverrideRepositoryInterface
    {
        $repository = $this->createMock(TemplateOverrideRepositoryInterface::class);
        $repository->method('getById')->willReturnCallback(
            function (int $id): Override {
                $this->steps[] = 'read ' . $id;

                return $this->rows[$id]
                    ?? throw new NoSuchEntityException(__('Template override with ID "%1" does not exist.', $id));
            }
        );
        $repository->method('getDraft')->willReturnCallback(
            function (string $identifier, int $storeId): ?Override {
                $this->steps[] = 'read the working draft of ' . $identifier . ' in ' . $storeId;

                return $this->storedWith($identifier, $storeId, Override::STATUS_DRAFT);
            }
        );
        $repository->method('getOverridesForIdentifiers')->willReturnCallback(
            function (array $identifiers, array $storeIds, array $statuses = []): array {
                $this->steps[] = 'read every override of ' . implode(', ', array_filter($identifiers, 'is_string'))
                    . ' in ' . implode(', ', array_filter($storeIds, 'is_int'));

                $found = [];

                foreach ($this->rows as $row) {
                    if (in_array($row->getTemplateIdentifier(), $identifiers, true)
                        && in_array($row->getStoreId(), $storeIds, true)
                        && ($statuses === [] || in_array($row->getStatus(), $statuses, true))
                    ) {
                        $found[(string)$row->getTemplateIdentifier()][] = $row;
                    }
                }

                return $found;
            }
        );
        $repository->method('save')->willReturnCallback(
            function (Override $override): Override {
                if ($override->getEntityId() === null && $override instanceof TemplateOverride) {
                    $override->setId($this->rows === [] ? 1 : max(array_keys($this->rows)) + 1);
                }

                $this->steps[] = 'save ' . $override->getEntityId();
                $this->rows[(int)$override->getEntityId()] = $override;

                return $override;
            }
        );
        $repository->method('delete')->willReturnCallback(
            function (Override $override): bool {
                $this->steps[] = 'delete ' . $override->getEntityId();
                unset($this->rows[(int)$override->getEntityId()]);

                return true;
            }
        );

        return $repository;
    }

    /**
     * The stored override of a template and store in a status, the newest when there are several
     *
     * @param string $identifier
     * @param int $storeId
     * @param string $status
     * @return Override|null
     */
    private function storedWith(string $identifier, int $storeId, string $status): ?Override
    {
        $found = null;

        foreach ($this->rows as $row) {
            if ($row->getTemplateIdentifier() === $identifier
                && $row->getStoreId() === $storeId
                && $row->getStatus() === $status
            ) {
                $found = $row;
            }
        }

        return $found;
    }

    /**
     * Store an override of a template in store view 4
     *
     * @param int $id
     * @param array<string, mixed> $data
     * @return Override
     */
    private function storedOverride(int $id, array $data): Override
    {
        $row = $this->newOverride();
        $row->addData($data + [
            Override::ENTITY_ID => $id,
            Override::TEMPLATE_IDENTIFIER => 'design_email_footer_template',
            Override::STORE_ID => 4,
            Override::STATUS => Override::STATUS_DRAFT,
        ]);
        $this->rows[$id] = $row;

        return $row;
    }

    /**
     * A new instance of the module's override model
     *
     * @return TemplateOverride
     */
    private function newOverride(): TemplateOverride
    {
        $resource = $this->createMock(TemplateOverrideResource::class);
        $resource->method('getIdFieldName')->willReturn(Override::ENTITY_ID);

        return new TemplateOverride($this->createMock(Context::class), $this->createMock(Registry::class), $resource);
    }

    /**
     * The module's last-editor stamp, on a clock that reads the given time
     *
     * @param string $now
     * @return LastEditorStamp
     */
    private function lastEditorStampAt(string $now): LastEditorStamp
    {
        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtDate')->willReturn($now);

        return new LastEditorStamp($dateTime);
    }
}
