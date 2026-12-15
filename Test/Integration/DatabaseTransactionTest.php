<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Integration;

use Hryvinskyi\EmailTemplateEditor\Model\ResourceModel\TemplateOverride as OverrideResource;
use Hryvinskyi\EmailTemplateEditor\Model\Storage\TransactionInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Work that Magento asks to finish after a commit is finished only when the module's transaction commits
 *
 * A model save registers such work (its commit callback) while the transaction is still open: what
 * it does, such as cleaning a cache or telling an indexer, must happen once the change is stored,
 * and never for a change that was rolled back.
 *
 * @magentoDbIsolation disabled
 * @magentoAppArea adminhtml
 */
class DatabaseTransactionTest extends TestCase
{
    /**
     * What the registered work has done so far
     *
     * @var string[]
     */
    private array $done = [];

    public function testWorkRegisteredInsideRunsOnceTheTransactionCommits(): void
    {
        $this->transaction()->run(function (): void {
            $this->registerAfterCommit('stored');
            $this->done[] = 'still open';
        });

        self::assertSame(['still open', 'stored'], $this->done);
    }

    public function testWorkRegisteredInsideIsDroppedWhenTheTransactionRollsBack(): void
    {
        try {
            $this->transaction()->run(function (): void {
                $this->registerAfterCommit('rolled back');
                $this->failTheWork();
            });
        } catch (\RuntimeException) {
            $this->done[] = 'failed';
        }

        // A later commit made straight on the connection runs whatever work is still registered.
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        self::assertInstanceOf(ResourceConnection::class, $resource);
        $connection = $resource->getConnection();
        $connection->beginTransaction();
        $this->done[] = 'next transaction';
        $connection->commit();

        self::assertSame(['failed', 'next transaction'], $this->done);
    }

    /**
     * Register work the way a model save does, through the module's resource model
     *
     * @param string $what
     * @return void
     */
    private function registerAfterCommit(string $what): void
    {
        $resource = Bootstrap::getObjectManager()->get(OverrideResource::class);
        self::assertInstanceOf(OverrideResource::class, $resource);
        $resource->addCommitCallback(function () use ($what): void {
            $this->done[] = $what;
        });
    }

    /**
     * @return TransactionInterface
     */
    private function transaction(): TransactionInterface
    {
        $transaction = Bootstrap::getObjectManager()->get(TransactionInterface::class);
        self::assertInstanceOf(TransactionInterface::class, $transaction);

        return $transaction;
    }

    /**
     * Fail the work the way a failed save does
     *
     * @return void
     * @throws \RuntimeException Always
     */
    private function failTheWork(): void
    {
        throw new \RuntimeException('The work failed.');
    }
}
