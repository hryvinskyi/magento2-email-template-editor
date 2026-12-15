<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Integration;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/** @magentoAppArea adminhtml */
class WorkingDraftTest extends TestCase
{
    /**
     * @magentoDbIsolation enabled
     *
     * @return void
     */
    public function testImplicitSelectionUsesTheLatestActiveDraftAndExplicitSelectionKeepsItsDraft(): void
    {
        $connection = $this->connection();
        $table = $this->table();
        $identifier = 'customer_create_account_email_template';
        $ids = [];

        foreach (['Earlier active' => 1, 'Latest active' => 1, 'Inactive' => 0] as $content => $active) {
            $connection->insert($table, [
                Override::TEMPLATE_IDENTIFIER => $identifier,
                Override::TEMPLATE_CONTENT => $content,
                Override::STORE_ID => 0,
                Override::STATUS => Override::STATUS_DRAFT,
                Override::IS_ACTIVE => $active,
            ]);
            $ids[$content] = $this->lastId($table);
        }

        $loader = $this->loader();

        self::assertSame(
            $ids['Earlier active'],
            $loader->loadTemplate($identifier, 0, $ids['Earlier active'])['entity_id']
        );
        self::assertSame($ids['Latest active'], $loader->loadTemplate($identifier)['entity_id']);
    }

    /**
     * @magentoDbIsolation enabled
     *
     * @return void
     */
    public function testAPublishedTemplateWithOnlyAnInactiveDraftHasNoWorkingDraft(): void
    {
        $connection = $this->connection();
        $table = $this->table();
        $identifier = 'customer_create_account_email_template';

        $connection->insert($table, [
            Override::TEMPLATE_IDENTIFIER => $identifier,
            Override::TEMPLATE_CONTENT => '<p>Inactive draft</p>',
            Override::STORE_ID => 0,
            Override::STATUS => Override::STATUS_DRAFT,
            Override::IS_ACTIVE => 0,
        ]);
        $connection->insert($table, [
            Override::TEMPLATE_IDENTIFIER => $identifier,
            Override::TEMPLATE_CONTENT => '<p>Live email</p>',
            Override::STORE_ID => 0,
            Override::STATUS => Override::STATUS_PUBLISHED,
            Override::IS_ACTIVE => 1,
        ]);
        $publishedId = $this->lastId($table);
        $template = $this->loader()->loadTemplate($identifier, 0, $publishedId);

        self::assertTrue($template['has_published']);
        self::assertFalse($template['has_draft']);
    }

    /**
     * A copy of the template made for the store view's theme stays out of the template's screen
     *
     * The copy is a template of its own: the opened template shows no publication, and what it
     * opens is what it saves, under its own identifier.
     *
     * @magentoDbIsolation enabled
     * @magentoConfigFixture default_store design/theme/theme_id Magento/blank
     *
     * @return void
     */
    public function testAThemedCopyStaysOutOfTheTemplateItCopies(): void
    {
        $connection = $this->connection();
        $table = $this->table();
        $identifier = 'customer_create_account_email_template';
        $connection->insert($table, [
            Override::TEMPLATE_IDENTIFIER => $identifier . '/Magento/blank',
            Override::TEMPLATE_CONTENT => '<p>Themed live email</p>',
            Override::STORE_ID => 0,
            Override::STATUS => Override::STATUS_PUBLISHED,
            Override::IS_ACTIVE => 1,
        ]);

        $opened = $this->loader()->loadTemplate($identifier, 1);
        self::assertNull($opened['published']);
        $entityId = $opened['entity_id'];
        self::assertTrue($entityId === null || is_int($entityId));

        $saved = $this->saver()->save($identifier, 1, '<p>Edited</p>', [], $entityId, false, false, null);
        $row = $connection->fetchRow(
            $connection->select()->from($table)->where(Override::ENTITY_ID . ' = ?', $saved['entity_id'])
        );

        self::assertIsArray($row);
        self::assertSame(
            [$identifier, '<p>Edited</p>', Override::STATUS_DRAFT],
            [$row[Override::TEMPLATE_IDENTIFIER], $row[Override::TEMPLATE_CONTENT], $row[Override::STATUS]]
        );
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
     * The id of the row inserted last into the table
     *
     * @param string $table
     * @return int
     */
    private function lastId(string $table): int
    {
        $connection = $this->connection();
        $id = $connection->fetchOne(
            $connection->select()->from($table, ['MAX(' . Override::ENTITY_ID . ')'])
        );
        self::assertIsNumeric($id);

        return (int)$id;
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

    /**
     * @return TemplateLoaderInterface
     */
    private function loader(): TemplateLoaderInterface
    {
        $loader = Bootstrap::getObjectManager()->get(TemplateLoaderInterface::class);
        self::assertInstanceOf(TemplateLoaderInterface::class, $loader);

        return $loader;
    }

    /**
     * @return TemplateDraftSaverInterface
     */
    private function saver(): TemplateDraftSaverInterface
    {
        $saver = Bootstrap::getObjectManager()->get(TemplateDraftSaverInterface::class);
        self::assertInstanceOf(TemplateDraftSaverInterface::class, $saver);

        return $saver;
    }
}
