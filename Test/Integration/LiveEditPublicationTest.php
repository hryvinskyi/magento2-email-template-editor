<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Integration;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateEditPublisherInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\ResourceConnection\ConnectionFactory;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\UserFactory;

/**
 * An edit saved straight onto the published email is stored and versioned by one request
 *
 * Two administrators can confirm edits of the same live email one after the other, and the
 * second save can land before the first administrator's browser has asked for anything else.
 * Each version therefore has to be written from the content its own request stored, under the
 * administrator who sent it, and never from whatever the row holds when a later request arrives.
 *
 * The tests that need a second administrator's transaction hold it open on a second database
 * connection and make this one give up waiting after a second. PHP runs one request at a time
 * here, so two publications cannot actually race: what is shown instead is that a publication
 * waits for the lock every publication of the same template and store takes, and that nothing it
 * wrote survives when it cannot go on.
 *
 * @magentoAppArea adminhtml
 */
class LiveEditPublicationTest extends AbstractBackendController
{
    private const IDENTIFIER = 'customer_create_account_email_template';

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_EmailTemplateEditor::editor';

    /**
     * @var string
     */
    protected $uri = 'backend/emaileditor/template/saveDraft';

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_POST;

    /**
     * Whether the test commits for real, so its rows are removed again once it ends
     *
     * @var bool
     */
    private bool $commits = false;

    /**
     * Another administrator's transaction, held open while this connection works
     *
     * @var AdapterInterface|null
     */
    private ?AdapterInterface $otherAdministrator = null;

    /**
     * How long this connection waited for a lock before the test shortened it
     *
     * @var string|null
     */
    private ?string $lockWait = null;

    protected function tearDown(): void
    {
        if ($this->otherAdministrator !== null) {
            $this->otherAdministrator->rollBack();
            $this->otherAdministrator = null;
        }

        if ($this->lockWait !== null) {
            $this->connection()->query('SET SESSION innodb_lock_wait_timeout = ' . (int)$this->lockWait);
        }

        if ($this->commits) {
            $connection = $this->connection();
            $connection->delete($this->table('hryvinskyi_email_template_override'), [
                'template_identifier = ?' => self::IDENTIFIER,
            ]);
            $connection->delete($this->table('hryvinskyi_email_template_version'), [
                'template_identifier = ?' => self::IDENTIFIER,
            ]);
        }

        parent::tearDown();
    }

    /**
     * @magentoDbIsolation enabled
     * @magentoDataFixture Magento/User/_files/user_with_role.php
     *
     * @return void
     */
    public function testEachLiveEditIsVersionedWithItsOwnContentUnderItsOwnAuthor(): void
    {
        $liveId = $this->givenLiveEmail();

        $first = $this->saveLiveEdit($liveId, '<p>Written by the first administrator</p>', 'First change');
        $this->signIn('adminUser');
        $second = $this->saveLiveEdit($liveId, '<p>Written by the second administrator</p>', 'Second change');

        self::assertSame([true, true], [$first['success'] ?? null, $second['success'] ?? null]);
        self::assertSame(
            [
                ['<p>Written by the first administrator</p>', 'First change', 'user'],
                ['<p>Written by the second administrator</p>', 'Second change', 'adminUser'],
            ],
            $this->versions()
        );
        self::assertSame('<p>Written by the second administrator</p>', $this->liveContent($liveId));
    }

    /**
     * Publishing a draft versions the content its own request sent, under the administrator who sent it
     *
     * @magentoDbIsolation enabled
     * @magentoDataFixture Magento/User/_files/user_with_role.php
     *
     * @return void
     */
    public function testPublishingADraftVersionsTheContentItsRequestSentUnderItsSender(): void
    {
        $draft = $this->givenOverride(Override::STATUS_DRAFT, '<p>Draft as stored before</p>');
        $this->signIn('adminUser');

        $answer = $this->post($this->uri, [
            'template_identifier' => self::IDENTIFIER,
            'store_id' => '0',
            'entity_id' => (string)$draft,
            'template_content' => '<p>Draft as sent</p>',
            'publish_now' => '1',
            'version_comment' => 'Spring copy',
        ]);

        self::assertSame([true, $draft], [$answer['success'] ?? null, $answer['entity_id'] ?? null]);
        self::assertSame([['<p>Draft as sent</p>', 'Spring copy', 'adminUser']], $this->versions());
        self::assertSame(Override::STATUS_PUBLISHED, $this->storedStatus($draft));
    }

    /**
     * An edit published for a named author is versioned and stamped under that author, whoever the session holds
     *
     * @magentoDbIsolation enabled
     *
     * @return void
     */
    public function testAnEditPublishedForANamedAuthorIsVersionedAndStampedUnderThatAuthor(): void
    {
        $liveId = $this->givenLiveEmail();
        $publisher = $this->_objectManager->get(TemplateEditPublisherInterface::class);
        self::assertInstanceOf(TemplateEditPublisherInterface::class, $publisher);

        $published = $publisher->publishEdit(
            self::IDENTIFIER,
            0,
            '<p>Written by the operator</p>',
            [],
            $liveId,
            false,
            'Operator change',
            ['id' => 41, 'name' => 'operator']
        );

        self::assertSame([['<p>Written by the operator</p>', 'Operator change', 'operator']], $this->versions());
        $editor = $this->connection()->fetchRow(
            $this->connection()->select()
                ->from(
                    $this->table('hryvinskyi_email_template_override'),
                    [Override::LAST_EDITED_BY_USER_ID, Override::LAST_EDITED_BY_USERNAME]
                )
                ->where(Override::ENTITY_ID . ' = ?', $published['entity_id'])
        );
        self::assertSame(['41', 'operator'], array_values((array)$editor));
    }

    /**
     * @magentoDbIsolation disabled
     *
     * @return void
     */
    public function testALiveEditThatCannotBePublishedLeavesTheLiveEmailAsItWas(): void
    {
        $this->commits = true;
        $liveId = $this->givenLiveEmail();

        $answer = $this->saveLiveEdit($liveId, '<p>Never sent</p>', 'Refused change', [
            Override::ACTIVE_FROM => '2031-02-01 00:00:00',
            Override::ACTIVE_TO => '2031-01-01 00:00:00',
        ]);

        self::assertFalse($answer['success'] ?? null);
        self::assertSame('<p>Live email</p>', $this->liveContent($liveId));
        self::assertSame([], $this->versions());
    }

    /**
     * A version that cannot be written takes the live change down with it
     *
     * The version insert is made to fail for real: another transaction holds the place in the
     * version index this one has to write into, and this connection stops waiting for it. The
     * administrator reads the version repository's own sentence, which names what failed and carries
     * none of the driver's text.
     *
     * @magentoDbIsolation disabled
     *
     * @return void
     */
    public function testALiveEditWhoseVersionCannotBeSavedLeavesTheLiveEmailAsItWas(): void
    {
        $this->commits = true;
        $liveId = $this->givenLiveEmail();
        $this->otherAdministratorHolds(
            $this->connection()->select()
                ->from($this->table('hryvinskyi_email_template_version'), ['version_id'])
                ->where('template_identifier = ?', self::IDENTIFIER)
                ->where('store_id = ?', 0)
        );

        $answer = $this->saveLiveEdit($liveId, '<p>Never versioned</p>', 'Unrecorded change');

        self::assertSame(
            [false, 'The email template version could not be saved. See the log for details.'],
            [$answer['success'] ?? null, $answer['message'] ?? null]
        );
        self::assertSame('<p>Live email</p>', $this->liveContent($liveId));
        self::assertSame([], $this->versions());
    }

    /**
     * Publishing a live edit waits for every other publication of the same template and store
     *
     * Version numbers are counted per template and store, so two publications there must never
     * count at the same time. The other administrator holds a draft of the same template and store
     * that this publication never writes, and this one still has to wait for it.
     *
     * @magentoDbIsolation disabled
     *
     * @return void
     */
    public function testALiveEditWaitsForAnyPublicationOfTheSameTemplateAndStore(): void
    {
        $this->commits = true;
        $liveId = $this->givenLiveEmail();
        $otherDraft = $this->givenOverride(Override::STATUS_DRAFT, '<p>Another draft</p>');
        $this->otherAdministratorHolds($this->overrideRow($otherDraft));

        $answer = $this->saveLiveEdit($liveId, '<p>Waited for</p>', 'Waiting change');

        self::assertFalse($answer['success'] ?? null);
        self::assertSame('<p>Live email</p>', $this->liveContent($liveId));
        self::assertSame([], $this->versions());
    }

    /**
     * Publishing a draft waits for every other publication of the same template and store
     *
     * @magentoDbIsolation disabled
     *
     * @return void
     */
    public function testPublishingADraftWaitsForAnyPublicationOfTheSameTemplateAndStore(): void
    {
        $this->commits = true;
        $draft = $this->givenOverride(Override::STATUS_DRAFT, '<p>Draft to publish</p>');
        $otherDraft = $this->givenOverride(Override::STATUS_DRAFT, '<p>Another draft</p>');
        $this->otherAdministratorHolds($this->overrideRow($otherDraft));

        $answer = $this->post('backend/emaileditor/template/publish', [
            'entity_id' => (string)$draft,
            'version_comment' => 'Waiting publication',
        ]);

        self::assertFalse($answer['success'] ?? null);
        self::assertSame(Override::STATUS_DRAFT, $this->storedStatus($draft));
        self::assertSame([], $this->versions());
    }

    /**
     * Store the published email both administrators edit
     *
     * @return int
     */
    private function givenLiveEmail(): int
    {
        return $this->givenOverride(Override::STATUS_PUBLISHED, '<p>Live email</p>');
    }

    /**
     * Store an override of the template for All Store Views
     *
     * @param string $status
     * @param string $content
     * @return int
     */
    private function givenOverride(string $status, string $content): int
    {
        $connection = $this->connection();
        $table = $this->table('hryvinskyi_email_template_override');
        $connection->insert($table, [
            Override::TEMPLATE_IDENTIFIER => self::IDENTIFIER,
            Override::TEMPLATE_CONTENT => $content,
            Override::STORE_ID => 0,
            Override::STATUS => $status,
            Override::IS_ACTIVE => 1,
        ]);
        $id = $connection->fetchOne($connection->select()->from($table, ['MAX(' . Override::ENTITY_ID . ')']));
        self::assertIsNumeric($id);

        return (int)$id;
    }

    /**
     * The query that locks one override row
     *
     * @param int $entityId
     * @return Select
     */
    private function overrideRow(int $entityId): Select
    {
        return $this->connection()->select()
            ->from($this->table('hryvinskyi_email_template_override'), [Override::ENTITY_ID])
            ->where(Override::ENTITY_ID . ' = ?', $entityId);
    }

    /**
     * Have another administrator's open transaction lock what the query reads
     *
     * This connection then gives up on a lock after one second instead of waiting the server's
     * default, and its previous setting comes back once the test ends.
     *
     * @param Select $query
     * @return void
     */
    private function otherAdministratorHolds(Select $query): void
    {
        $deployment = $this->_objectManager->get(DeploymentConfig::class);
        self::assertInstanceOf(DeploymentConfig::class, $deployment);
        $config = $deployment->get('db/connection/default');
        self::assertIsArray($config);
        $factory = $this->_objectManager->get(ConnectionFactory::class);
        self::assertInstanceOf(ConnectionFactory::class, $factory);

        $other = $factory->create($config);
        $other->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $other->beginTransaction();
        $this->otherAdministrator = $other;
        $other->fetchCol($query->forUpdate(true));

        $wait = $this->connection()->fetchOne('SELECT @@SESSION.innodb_lock_wait_timeout');
        self::assertIsNumeric($wait);
        $this->lockWait = (string)$wait;
        $this->connection()->query('SET SESSION innodb_lock_wait_timeout = 1');
    }

    /**
     * Send the request the editor sends when an administrator confirms an edit of the live email
     *
     * @param int $liveId
     * @param string $content
     * @param string $comment
     * @param array<string, string> $fields
     * @return array<mixed>
     */
    private function saveLiveEdit(int $liveId, string $content, string $comment, array $fields = []): array
    {
        return $this->post($this->uri, [
            'template_identifier' => self::IDENTIFIER,
            'store_id' => '0',
            'entity_id' => (string)$liveId,
            'template_content' => $content,
            'publish_now' => '1',
            'version_comment' => $comment,
        ] + $fields);
    }

    /**
     * Send an editor request and read its answer
     *
     * @param string $uri
     * @param array<string, string> $values
     * @return array<mixed>
     */
    private function post(string $uri, array $values): array
    {
        $this->resetRequest();
        $request = $this->getRequest();
        self::assertInstanceOf(HttpRequest::class, $request);
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setPostValue($values);
        $this->dispatch($uri);

        $response = $this->getResponse();
        self::assertInstanceOf(HttpResponse::class, $response);
        $answer = json_decode($response->getBody(), true);
        self::assertIsArray($answer);

        return $answer;
    }

    /**
     * Make the named administrator the one whose requests follow
     *
     * @param string $username
     * @return void
     */
    private function signIn(string $username): void
    {
        $users = $this->_objectManager->get(UserFactory::class);
        self::assertInstanceOf(UserFactory::class, $users);
        $user = $users->create();
        $user->loadByUsername($username);
        self::assertNotNull($user->getId());
        $this->_session->setUser($user);
    }

    /**
     * Content, comment and author of every version of the template, oldest first
     *
     * @return array<int, array<int, mixed>>
     */
    private function versions(): array
    {
        $connection = $this->connection();
        $select = $connection->select()
            ->from(
                $this->table('hryvinskyi_email_template_version'),
                ['template_content', 'version_comment', 'admin_username']
            )
            ->where('template_identifier = ?', self::IDENTIFIER)
            ->order('version_number ASC');

        $versions = [];

        foreach ($connection->fetchAll($select) as $row) {
            self::assertIsArray($row);
            $versions[] = array_values($row);
        }

        return $versions;
    }

    /**
     * What the published row holds now
     *
     * @param int $liveId
     * @return string
     */
    private function liveContent(int $liveId): string
    {
        $connection = $this->connection();

        $content = $connection->fetchOne(
            $connection->select()
                ->from($this->table('hryvinskyi_email_template_override'), [Override::TEMPLATE_CONTENT])
                ->where(Override::ENTITY_ID . ' = ?', $liveId)
        );

        return $content;
    }

    /**
     * The status an override is stored with now
     *
     * @param int $entityId
     * @return string
     */
    private function storedStatus(int $entityId): string
    {
        $connection = $this->connection();

        return $connection->fetchOne(
            $connection->select()
                ->from($this->table('hryvinskyi_email_template_override'), [Override::STATUS])
                ->where(Override::ENTITY_ID . ' = ?', $entityId)
        );
    }

    /**
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resourceConnection()->getConnection();
    }

    /**
     * @param string $name
     * @return string
     */
    private function table(string $name): string
    {
        return $this->resourceConnection()->getTableName($name);
    }

    /**
     * @return ResourceConnection
     */
    private function resourceConnection(): ResourceConnection
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        self::assertInstanceOf(ResourceConnection::class, $resource);

        return $resource;
    }
}
