<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Storage;

use Hryvinskyi\EmailTemplateEditor\Model\Storage\OverrideRowsScopeLock;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Two scopes of a write are locked in one order, whichever of them the write names first
 *
 * Writers of a template and store start some from a row and some from the scope's name, and a write
 * between two store views locks both. When two writers take the same two scopes in opposite roles and
 * each locks its own first, each holds the scope the other waits for: a deadlock. Both therefore lock by
 * store view, then by template, and every lock is a locking read of the whole scope.
 */
class OverrideRowsScopeLockTest extends TestCase
{
    /**
     * The reads the lock ran, in order, each with its conditions and whether it locked what it read
     *
     * @var list<string>
     */
    private array $reads = [];

    /**
     * The conditions and locking flag of each select built, by object id
     *
     * @var array<int, array{conditions: list<string>, locking: bool}>
     */
    private array $selects = [];

    /**
     * Two scopes in either order, and two templates of one store view
     *
     * @return array<string, array{0: list<array{identifier: string, storeId: int}>, 1: list<string>}>
     */
    public static function twoScopes(): array
    {
        $footer = 'design_email_footer_template';
        $allStoreViews = 'locking read template_identifier = ? design_email_footer_template, store_id = ? 0';
        $storeView = 'locking read template_identifier = ? design_email_footer_template, store_id = ? 4';

        return [
            'a store view, then All Store Views' => [
                [['identifier' => $footer, 'storeId' => 4], ['identifier' => $footer, 'storeId' => 0]],
                [$allStoreViews, $storeView],
            ],
            'All Store Views, then a store view' => [
                [['identifier' => $footer, 'storeId' => 0], ['identifier' => $footer, 'storeId' => 4]],
                [$allStoreViews, $storeView],
            ],
            'two templates of one store view' => [
                [
                    ['identifier' => 'design_email_header_template', 'storeId' => 4],
                    ['identifier' => $footer, 'storeId' => 4],
                ],
                [$storeView, 'locking read template_identifier = ? design_email_header_template, store_id = ? 4'],
            ],
        ];
    }

    /**
     * @param list<array{identifier: string, storeId: int}> $scopes
     * @param list<string> $lockingReads
     * @return void
     */
    #[DataProvider('twoScopes')]
    public function testTwoScopesAreLockedByStoreViewThenByTemplateWhicheverIsNamedFirst(
        array $scopes,
        array $lockingReads
    ): void {
        $this->lock()->lockScopes($scopes);

        self::assertSame($lockingReads, $this->reads);
    }

    /**
     * The lock over a table whose every read is recorded
     *
     * @return OverrideRowsScopeLock
     */
    private function lock(): OverrideRowsScopeLock
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturnCallback(fn (): Select => $this->recordingSelect());
        $connection->method('fetchCol')->willReturnCallback(
            function (Select $select): array {
                $this->recordRead($select);

                return [22];
            }
        );

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new OverrideRowsScopeLock($resource);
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
        $this->reads[] = ($built['locking'] ? 'locking read ' : 'read ') . implode(', ', $built['conditions']);
    }
}
