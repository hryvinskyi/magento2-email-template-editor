<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Storage;

use Hryvinskyi\EmailTemplateEditor\Model\Storage\DatabaseTransaction;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\OverrideRowsScopeLock;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\OverrideScopeReader;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\ScopeLockingTransaction;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;

/**
 * Inside a write's transaction, the first reads of the override table are the scope's locking reads
 *
 * Under REPEATABLE READ the first plain read of a transaction fixes what every later plain read of it sees.
 * A plain read taken before the scope lock waits would hide what another writer committed meanwhile: a draft
 * published while the write waited would still be read as a draft. The template and store of the override a
 * write starts from are therefore read before the transaction begins (they never change), and inside it
 * nothing is read before the lock.
 */
class ScopeLockingTransactionTest extends TestCase
{
    /**
     * What the connection was asked to do, in order
     *
     * @var list<string>
     */
    private array $steps = [];

    /**
     * The conditions and locking flag of each select built, by object id
     *
     * @var array<int, array{conditions: list<string>, locking: bool}>
     */
    private array $selects = [];

    public function testTheScopeOfAnOverrideIsReadBeforeTheTransactionThatLocksItBegins(): void
    {
        $this->scopeTransaction(['template_identifier' => 'design_email_footer_template', 'store_id' => '4'])
            ->runOnScopeOf(22, fn () => $this->steps[] = 'work');

        self::assertSame(
            [
                'read entity_id = ? 22',
                'begin',
                'locking read template_identifier = ? design_email_footer_template, store_id = ? 4',
                'work',
                'commit',
            ],
            $this->steps
        );
    }

    public function testAnOverrideThatDoesNotExistLocksNothingAndTheWorkStillRuns(): void
    {
        $this->scopeTransaction(false)->runOnScopeOf(22, fn () => $this->steps[] = 'work');

        self::assertSame(['read entity_id = ? 22', 'begin', 'work', 'commit'], $this->steps);
    }

    public function testANamedScopeAndTheScopeOfAnOverrideAreLockedAfterTheOverrideIsReadOutsideTheTransaction(): void
    {
        $this->scopeTransaction(['template_identifier' => 'design_email_footer_template', 'store_id' => '0'])
            ->runOnScopeAndScopeOf('design_email_footer_template', 4, 22, fn () => $this->steps[] = 'work');

        self::assertSame(
            [
                'read entity_id = ? 22',
                'begin',
                'locking read template_identifier = ? design_email_footer_template, store_id = ? 0',
                'locking read template_identifier = ? design_email_footer_template, store_id = ? 4',
                'work',
                'commit',
            ],
            $this->steps
        );
    }

    public function testANamedScopeIsLockedBeforeTheWorkWithNothingReadBefore(): void
    {
        $this->scopeTransaction(false)
            ->runOnScope('design_email_footer_template', 4, fn () => $this->steps[] = 'work');

        self::assertSame(
            [
                'begin',
                'locking read template_identifier = ? design_email_footer_template, store_id = ? 4',
                'work',
                'commit',
            ],
            $this->steps
        );
    }

    /**
     * The module's transaction, lock and scope reader, all on one connection that records what it is asked
     *
     * @param array<string, string>|false $row The override's template and store, or false for none
     * @return ScopeLockingTransaction
     */
    private function scopeTransaction(array|false $row): ScopeLockingTransaction
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturnCallback(fn (): Select => $this->recordingSelect());
        $connection->method('beginTransaction')->willReturnCallback(
            function () use ($connection): AdapterInterface {
                $this->steps[] = 'begin';

                return $connection;
            }
        );
        $connection->method('commit')->willReturnCallback(
            function () use ($connection): AdapterInterface {
                $this->steps[] = 'commit';

                return $connection;
            }
        );
        $connection->method('fetchRow')->willReturnCallback(
            function (Select $select) use ($row): array|false {
                $this->recordRead($select);

                return $row;
            }
        );
        $connection->method('fetchCol')->willReturnCallback(
            function (Select $select): array {
                $this->recordRead($select);

                return [22];
            }
        );

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new ScopeLockingTransaction(
            new DatabaseTransaction($resource),
            new OverrideRowsScopeLock($resource),
            new OverrideScopeReader($resource)
        );
    }

    /**
     * A select that records its conditions and whether it locks what it reads
     *
     * @return Select
     */
    private function recordingSelect(): Select
    {
        $select = $this->createMock(Select::class);
        $key = spl_object_id($select);
        $this->selects[$key] = ['conditions' => [], 'locking' => false];
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnCallback(
            function (string $condition, mixed $value = null) use ($select, $key): Select {
                $this->selects[$key]['conditions'][] = $condition . ' ' . (is_scalar($value) ? $value : '');

                return $select;
            }
        );
        $select->method('forUpdate')->willReturnCallback(
            function (bool $flag = true) use ($select, $key): Select {
                $this->selects[$key]['locking'] = $flag;

                return $select;
            }
        );

        return $select;
    }

    /**
     * @param Select $select
     * @return void
     */
    private function recordRead(Select $select): void
    {
        $built = $this->selects[spl_object_id($select)];
        $this->steps[] = ($built['locking'] ? 'locking read ' : 'read ') . implode(', ', $built['conditions']);
    }
}
