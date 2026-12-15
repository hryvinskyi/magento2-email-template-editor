<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Integration;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * The editor's comparison opens the template's own publication in use for a store view today
 *
 * A store view that inherits the All Store Views publication can publish its own version starting
 * tomorrow. Until tomorrow the inherited publication is the template's version in use, so that is
 * the one the administrator is shown.
 *
 * @magentoAppArea adminhtml
 */
class LivePublicationTest extends AbstractBackendController
{
    private const IDENTIFIER = 'customer_create_account_email_template';
    private const STORE_ID = 1;

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @var string
     */
    protected $uri = 'backend/emaileditor/template/livePublication';

    /**
     * @magentoDbIsolation enabled
     *
     * @return void
     */
    public function testAStoreViewPublicationStartingTomorrowLeavesTheInheritedEmailLiveToday(): void
    {
        $inherited = $this->givenPublication(0, null);
        $this->givenPublication(self::STORE_ID, date('Y-m-d H:i:s', time() + 2 * 86400));

        self::assertSame(['success' => true, 'entity_id' => $inherited], $this->ask(self::STORE_ID));
    }

    /**
     * A copy of the template made for a theme is a template of its own, never answered for this one
     *
     * The store view uses that theme; the editor still answers with the opened template's own
     * publication.
     *
     * @magentoDbIsolation enabled
     * @magentoConfigFixture default_store design/theme/theme_id Magento/blank
     *
     * @return void
     */
    public function testAPublicationOfTheTemplatesThemedCopyIsNotAnsweredForIt(): void
    {
        $own = $this->givenPublication(0, null);
        $this->givenPublication(0, null, self::IDENTIFIER . '/Magento/blank');

        self::assertSame(['success' => true, 'entity_id' => $own], $this->ask(self::STORE_ID));
    }

    /**
     * Store a switched-on publication of the template
     *
     * @param int $storeId
     * @param string|null $activeFrom
     * @param string $identifier
     * @return int
     */
    private function givenPublication(int $storeId, ?string $activeFrom, string $identifier = self::IDENTIFIER): int
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        self::assertInstanceOf(ResourceConnection::class, $resource);
        $connection = $resource->getConnection();
        $table = $resource->getTableName('hryvinskyi_email_template_override');
        $connection->insert($table, [
            Override::TEMPLATE_IDENTIFIER => $identifier,
            Override::TEMPLATE_CONTENT => '<p>Store ' . $storeId . '</p>',
            Override::STORE_ID => $storeId,
            Override::STATUS => Override::STATUS_PUBLISHED,
            Override::IS_ACTIVE => 1,
            Override::ACTIVE_FROM => $activeFrom,
        ]);

        $id = $connection->fetchOne($connection->select()->from($table, ['MAX(' . Override::ENTITY_ID . ')']));
        self::assertIsNumeric($id);

        return (int)$id;
    }

    /**
     * Ask which of the template's own publications the editor shows for the store view
     *
     * @param int $storeId
     * @return array<mixed>
     */
    private function ask(int $storeId): array
    {
        $this->getRequest()->setParams([
            'template_identifier' => self::IDENTIFIER,
            'store_id' => (string)$storeId,
        ]);
        $this->dispatch($this->uri);

        $response = $this->getResponse();
        self::assertInstanceOf(HttpResponse::class, $response);
        $answer = json_decode($response->getBody(), true);
        self::assertIsArray($answer);

        return $answer;
    }
}
