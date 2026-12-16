<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Integration;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\OverrideDeleterInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * A write that waited for another writer of the template and store reads what that writer committed
 *
 * Under REPEATABLE READ the first plain read of a transaction fixes what all its later plain reads see. A
 * write that read the override table before it waited for the scope lock would go on reading the rows as
 * they were before the wait. The other writer here is a second process: it holds the scope, publishes the
 * draft, and commits while this process waits for the lock. A request in this process cannot do that, since
 * it would wait for the lock before it could commit.
 *
 * @magentoDbIsolation disabled
 * @magentoAppArea adminhtml
 */
class WriteAfterScopeLockTest extends TestCase
{
    private const IDENTIFIER = 'customer_create_account_email_no_password_template';

    /**
     * The process of the other writer
     *
     * Its script locks every override of the template in All Store Views, says so, waits two seconds, then
     * publishes the override and commits.
     */
    private const OTHER_WRITER = <<<'PHP'
        [$host, $port] = array_pad(explode(':', (string)getenv('SCOPE_DB_HOST'), 2), 2, '3306');
        $db = new PDO(
            'mysql:host=' . $host . ';port=' . $port . ';dbname=' . getenv('SCOPE_DB_NAME'),
            (string)getenv('SCOPE_DB_USER'),
            (string)getenv('SCOPE_DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $table = (string)getenv('SCOPE_TABLE');
        $db->beginTransaction();
        $lock = $db->prepare(
            'SELECT entity_id FROM ' . $table . ' WHERE template_identifier = ? AND store_id = 0 FOR UPDATE'
        );
        $lock->execute([getenv('SCOPE_IDENTIFIER')]);
        $lock->fetchAll();
        fwrite(STDOUT, "locked\n");
        fflush(STDOUT);
        sleep(2);
        $db->prepare('UPDATE ' . $table . " SET status = 'published' WHERE entity_id = ?")
            ->execute([(int)getenv('SCOPE_OVERRIDE_ID')]);
        $db->commit();
        PHP;

    protected function tearDown(): void
    {
        $this->connection()->delete($this->table(), ['template_identifier = ?' => self::IDENTIFIER]);

        parent::tearDown();
    }

    public function testADraftPublishedWhileTheDeleteWaitedIsReadAsPublishedAndKept(): void
    {
        $draftId = $this->givenDraft();
        $deleter = $this->deleter();
        $otherWriter = $this->otherWriterPublishes($draftId);

        try {
            $deleter->delete($draftId, Override::STATUS_DRAFT);
            $refusal = null;
        } catch (LocalizedException $exception) {
            $refusal = $exception->getMessage();
        } finally {
            $exit = $this->finished($otherWriter);
        }

        self::assertSame(0, $exit, 'The other writer did not publish the draft.');
        self::assertSame(
            [
                'Override ' . $draftId . ' has changed since the template was loaded, so it was not deleted.'
                    . ' Reload the template and try again.',
                Override::STATUS_PUBLISHED,
            ],
            [$refusal, $this->storedStatus($draftId)]
        );
    }

    /**
     * Start the other writer and return once it holds the template and store
     *
     * @param int $draftId
     * @return array{process: resource, output: resource, errors: resource}
     */
    private function otherWriterPublishes(int $draftId): array
    {
        $deployment = Bootstrap::getObjectManager()->get(DeploymentConfig::class);
        self::assertInstanceOf(DeploymentConfig::class, $deployment);
        $config = $deployment->get('db/connection/default');
        self::assertIsArray($config);
        $setting = static fn (string $key): string => is_string($config[$key] ?? null) ? $config[$key] : '';

        $process = proc_open(
            [PHP_BINARY, '-r', self::OTHER_WRITER],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            getenv() + [
                'SCOPE_DB_HOST' => $setting('host'),
                'SCOPE_DB_NAME' => $setting('dbname'),
                'SCOPE_DB_USER' => $setting('username'),
                'SCOPE_DB_PASSWORD' => $setting('password'),
                'SCOPE_TABLE' => $this->table(),
                'SCOPE_IDENTIFIER' => self::IDENTIFIER,
                'SCOPE_OVERRIDE_ID' => (string)$draftId,
            ]
        );
        self::assertIsResource($process);

        if (fgets($pipes[1]) !== "locked\n") {
            self::fail('The other writer could not lock the template: ' . stream_get_contents($pipes[2]));
        }

        return ['process' => $process, 'output' => $pipes[1], 'errors' => $pipes[2]];
    }

    /**
     * Wait for the other writer to end, and return its exit code
     *
     * @param array{process: resource, output: resource, errors: resource} $otherWriter
     * @return int
     */
    private function finished(array $otherWriter): int
    {
        fclose($otherWriter['output']);
        fclose($otherWriter['errors']);

        return proc_close($otherWriter['process']);
    }

    /**
     * Store a draft of the template for All Store Views
     *
     * @return int
     */
    private function givenDraft(): int
    {
        $connection = $this->connection();
        $connection->insert($this->table(), [
            Override::TEMPLATE_IDENTIFIER => self::IDENTIFIER,
            Override::TEMPLATE_CONTENT => '<p>Draft</p>',
            Override::STORE_ID => 0,
            Override::STATUS => Override::STATUS_DRAFT,
            Override::IS_ACTIVE => 1,
        ]);

        $id = $connection->fetchOne(
            $connection->select()->from($this->table(), ['MAX(' . Override::ENTITY_ID . ')'])
        );
        self::assertIsNumeric($id);

        return (int)$id;
    }

    /**
     * The status an override is stored with now, or null when it is stored no more
     *
     * @param int $entityId
     * @return string|null
     */
    private function storedStatus(int $entityId): ?string
    {
        $connection = $this->connection();
        $statuses = $connection->fetchCol(
            $connection->select()
                ->from($this->table(), [Override::STATUS])
                ->where(Override::ENTITY_ID . ' = ?', $entityId)
        );

        return isset($statuses[0]) && is_string($statuses[0]) ? $statuses[0] : null;
    }

    /**
     * @return OverrideDeleterInterface
     */
    private function deleter(): OverrideDeleterInterface
    {
        $deleter = Bootstrap::getObjectManager()->get(OverrideDeleterInterface::class);
        self::assertInstanceOf(OverrideDeleterInterface::class, $deleter);

        return $deleter;
    }

    /**
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resource()->getConnection();
    }

    /**
     * @return string
     */
    private function table(): string
    {
        return $this->resource()->getTableName('hryvinskyi_email_template_override');
    }

    /**
     * @return ResourceConnection
     */
    private function resource(): ResourceConnection
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        self::assertInstanceOf(ResourceConnection::class, $resource);

        return $resource;
    }
}
