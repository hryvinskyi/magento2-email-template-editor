<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Exception\DraftNotWritableException;
use Hryvinskyi\EmailTemplateEditor\Model\DraftLastEditor;
use Hryvinskyi\EmailTemplateEditor\Model\LastEditorStamp;
use Hryvinskyi\EmailTemplateEditor\Model\TemplateDraftSaver;
use Hryvinskyi\EmailTemplateEditor\Model\TemplateOverride;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsLockedOverrideWrites;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

/**
 * What a draft save stores, and where.
 *
 * The overrides are the module's real model; only the table behind the repository is a list.
 */
class TemplateDraftSaverTest extends TestCase
{
    use RecordsLockedOverrideWrites;

    private const TEMPLATE = 'design_email_footer_template';
    private const STORE = 4;

    /**
     * Entity ids of the rows the repository saved, in order
     *
     * @var list<int>
     */
    private array $saved = [];

    /**
     * The failure the repository's save throws in place of storing the row, as it does when the database fails
     *
     * @var CouldNotSaveException|null
     */
    private ?CouldNotSaveException $saveFailure = null;

    /**
     * Saver under test
     *
     * @var TemplateDraftSaver
     */
    private TemplateDraftSaver $saver;

    /**
     * @return void
     */
    protected function setUp(): void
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
                foreach ($this->rows as $row) {
                    if ($row->getTemplateIdentifier() === $identifier
                        && $row->getStoreId() === $storeId
                        && $row->getStatus() === Override::STATUS_DRAFT
                    ) {
                        return $row;
                    }
                }

                return null;
            }
        );
        $repository->method('save')->willReturnCallback(
            function (Override $override): Override {
                if ($this->saveFailure !== null) {
                    throw $this->saveFailure;
                }
                self::assertInstanceOf(TemplateOverride::class, $override);
                $id = $override->getEntityId() ?? (max([0, ...array_keys($this->rows)]) + 1);
                $override->setData(Override::ENTITY_ID, $id);
                $this->rows[$id] = $override;
                $this->saved[] = $id;

                return $override;
            }
        );

        $factory = $this->createMock(TemplateOverrideInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(fn (): Override => $this->newOverride());

        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtDate')->willReturn('2026-10-13 10:00:00');

        $this->saver = new TemplateDraftSaver(
            $repository,
            $factory,
            new LastEditorStamp($dateTime),
            $this->recordingScopeTransaction(),
            new DraftLastEditor()
        );
    }

    /**
     * A field the save leaves out keeps what is stored; one sent empty clears it
     *
     * @return void
     */
    public function testAnAbsentFieldKeepsItsValueAndAnEmptyOneClearsIt(): void
    {
        $draft = $this->stored(7, Override::STATUS_DRAFT, ['tailwind_css' => '.border-t-3{}', 'theme_id' => 3]);
        $draft->setCustomCss('.old{}');

        $this->saver->save(
            self::TEMPLATE,
            self::STORE,
            '<p>new</p>',
            [Override::CUSTOM_CSS => ''],
            7,
            false,
            false,
            null
        );

        self::assertSame('.border-t-3{}', $this->rows[7]->getTailwindCss());
        self::assertSame(3, $this->rows[7]->getThemeId());
        self::assertNull($this->rows[7]->getCustomCss());
        self::assertSame('<p>new</p>', $this->rows[7]->getTemplateContent());
    }

    /**
     * An edit aimed at the published override goes to the working draft; the live row is untouched
     *
     * @return void
     */
    public function testAnEditAimedAtThePublishedOverrideIsForkedIntoTheWorkingDraft(): void
    {
        $this->stored(5, Override::STATUS_PUBLISHED, ['template_content' => '<p>live</p>']);
        $this->stored(9, Override::STATUS_DRAFT, ['template_content' => '<p>draft</p>']);

        $result = $this->saver->save(self::TEMPLATE, self::STORE, '<p>edit</p>', [], 5, false, false, null);

        self::assertSame(['entity_id' => 9, 'forked' => true], $result);
        self::assertSame('<p>live</p>', $this->rows[5]->getTemplateContent());
        self::assertSame('<p>edit</p>', $this->rows[9]->getTemplateContent());
    }

    /**
     * A new draft forked from the published override starts from its styles and schedule
     *
     * @return void
     */
    public function testANewDraftForkedFromThePublishedOverrideStartsWithItsFields(): void
    {
        $this->stored(5, Override::STATUS_PUBLISHED, [
            'template_content' => '<p>live</p>',
            'tailwind_css' => '.live{}',
            'theme_id' => 2,
            'active_from' => '2026-11-01 00:00:00',
        ]);

        $result = $this->saver->save(
            self::TEMPLATE,
            self::STORE,
            '<p>edit</p>',
            [Override::CUSTOM_CSS => '.mine{}'],
            5,
            false,
            false,
            null
        );

        $draft = $this->rows[$result['entity_id']];
        self::assertTrue($result['forked']);
        self::assertNotSame(5, $result['entity_id']);
        self::assertSame(Override::STATUS_DRAFT, $draft->getStatus());
        self::assertSame('.live{}', $draft->getTailwindCss());
        self::assertSame(2, $draft->getThemeId());
        self::assertSame('2026-11-01 00:00:00', $draft->getActiveFrom());
        self::assertSame('.mine{}', $draft->getCustomCss());
    }

    /**
     * Publishing the open override writes it in place, as the step before its publish
     *
     * @return void
     */
    public function testAPublishWritesThePublishedOverrideInPlace(): void
    {
        $this->stored(5, Override::STATUS_PUBLISHED, ['template_content' => '<p>live</p>']);

        $result = $this->saver->save(self::TEMPLATE, self::STORE, '<p>edit</p>', [], 5, false, true, null);

        self::assertSame(['entity_id' => 5, 'forked' => false], $result);
        self::assertSame('<p>edit</p>', $this->rows[5]->getTemplateContent());
    }

    /**
     * A save of an open override locks before it reads the row it decides about
     *
     * A publication of the same template and store may commit while the save waits. Reading the
     * row only after the lock is what keeps the save from writing back the status the row had
     * before that publication, which would turn the new publication back into a draft.
     *
     * @return void
     */
    public function testASaveOfAnOpenOverrideLocksBeforeItReadsTheRow(): void
    {
        $this->stored(5, Override::STATUS_DRAFT, ['template_content' => '<p>draft</p>']);

        $this->saver->save(self::TEMPLATE, self::STORE, '<p>edit</p>', [], 5, false, false, null);

        self::assertSame(
            ['begin', 'lock ' . self::TEMPLATE . ' in ' . self::STORE . ' and the scope of 5', 'read 5', 'commit'],
            $this->steps
        );
    }

    /**
     * @dataProvider scheduledSaveIntents
     *
     * @param bool $publishIntent
     * @return void
     */
    public function testAnEditAimedAtAScheduledOverrideLeavesItUntouched(bool $publishIntent): void
    {
        $this->stored(6, Override::STATUS_SCHEDULED, ['template_content' => '<p>later</p>']);

        $result = $this->saver->save(self::TEMPLATE, self::STORE, '<p>edit</p>', [], 6, false, $publishIntent, null);

        self::assertSame('<p>later</p>', $this->rows[6]->getTemplateContent());
        self::assertTrue($result['forked']);
        self::assertSame(Override::STATUS_DRAFT, $this->rows[$result['entity_id']]->getStatus());
        self::assertSame('<p>edit</p>', $this->rows[$result['entity_id']]->getTemplateContent());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function scheduledSaveIntents(): array
    {
        return [
            'draft save' => [false],
            'save before publish' => [true],
        ];
    }

    public function testAnInheritedGlobalDraftSeedsADraftInTheSelectedStore(): void
    {
        $this->stored(6, Override::STATUS_DRAFT, [
            Override::STORE_ID => 0,
            Override::TEMPLATE_CONTENT => '<p>global</p>',
            Override::TEMPLATE_SUBJECT => 'Inherited subject',
        ]);

        $result = $this->saver->save(self::TEMPLATE, self::STORE, '<p>edit</p>', [], 6, false, false, null);

        self::assertSame('<p>global</p>', $this->rows[6]->getTemplateContent());
        self::assertTrue($result['forked']);
        $draft = $this->rows[$result['entity_id']];
        self::assertSame(self::STORE, $draft->getStoreId());
        self::assertSame(Override::STATUS_DRAFT, $draft->getStatus());
        self::assertSame('<p>edit</p>', $draft->getTemplateContent());
        self::assertSame('Inherited subject', $draft->getTemplateSubject());
    }

    public function testPublishingInAStoreDoesNotTargetTheInheritedPublishedOverride(): void
    {
        $this->stored(6, Override::STATUS_PUBLISHED, [
            Override::STORE_ID => 0,
            Override::TEMPLATE_CONTENT => '<p>global</p>',
        ]);
        $this->stored(9, Override::STATUS_DRAFT, [Override::TEMPLATE_CONTENT => '<p>draft</p>']);

        $result = $this->saver->save(self::TEMPLATE, self::STORE, '<p>edit</p>', [], 6, false, true, null);

        self::assertSame('<p>global</p>', $this->rows[6]->getTemplateContent());
        self::assertSame(['entity_id' => 9, 'forked' => true], $result);
        self::assertSame('<p>edit</p>', $this->rows[9]->getTemplateContent());
    }

    /**
     * @dataProvider unrelatedOverrides
     *
     * @param array<string, mixed> $scope
     * @return void
     */
    public function testTheSaveRefusesAnOverrideFromAnotherTemplateOrStore(array $scope): void
    {
        $row = $this->stored(6, Override::STATUS_DRAFT, $scope + [Override::TEMPLATE_CONTENT => '<p>other</p>']);

        $this->expectException(LocalizedException::class);
        try {
            $this->saver->save(self::TEMPLATE, self::STORE, '<p>edit</p>', [], 6, false, false, null);
        } finally {
            self::assertSame('<p>other</p>', $row->getTemplateContent());
        }
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unrelatedOverrides(): array
    {
        return [
            'different template' => [[Override::TEMPLATE_IDENTIFIER => 'another_template']],
            'different store' => [[Override::STORE_ID => self::STORE + 1]],
        ];
    }

    /**
     * Without an override open, the save goes to the working draft, made if there is none
     *
     * @return void
     */
    public function testWithoutAnOpenOverrideTheWorkingDraftIsCreated(): void
    {
        $result = $this->saver->save(self::TEMPLATE, self::STORE, '<p>a</p>', [], null, false, false, null);

        $draft = $this->rows[$result['entity_id']];
        self::assertSame(self::TEMPLATE, $draft->getTemplateIdentifier());
        self::assertSame(self::STORE, $draft->getStoreId());
        self::assertSame(Override::STATUS_DRAFT, $draft->getStatus());
    }

    /**
     * Asking for a new draft never reuses the working one
     *
     * @return void
     */
    public function testForceNewStartsAnotherDraft(): void
    {
        $this->stored(9, Override::STATUS_DRAFT, ['template_content' => '<p>draft</p>']);

        $result = $this->saver->save(self::TEMPLATE, self::STORE, '<p>b</p>', [], 9, true, false, null);

        self::assertNotSame(9, $result['entity_id']);
        self::assertSame('<p>draft</p>', $this->rows[9]->getTemplateContent());
    }

    /**
     * A draft name is only ever given, never taken away by a save that sent none
     *
     * @return void
     */
    public function testADraftNameIsKeptWhenTheSaveSendsNoneOrAnEmptyOne(): void
    {
        $this->stored(9, Override::STATUS_DRAFT, ['draft_name' => 'Black Friday']);

        $this->saver->save(
            self::TEMPLATE,
            self::STORE,
            '<p>a</p>',
            [Override::DRAFT_NAME => ''],
            9,
            false,
            false,
            null
        );

        self::assertSame('Black Friday', $this->rows[9]->getDraftName());
    }

    /**
     * Choosing a provider other than custom drops the custom sample data
     *
     * @return void
     */
    public function testChoosingAnotherProviderDropsCustomSampleData(): void
    {
        $this->stored(9, Override::STATUS_DRAFT, ['sample_provider_code' => 'custom', 'custom_variables' => '{}']);

        $this->saver->save(
            self::TEMPLATE,
            self::STORE,
            '<p>a</p>',
            [Override::SAMPLE_PROVIDER_CODE => 'mock'],
            9,
            false,
            false,
            null
        );

        self::assertSame('mock', $this->rows[9]->getSampleProviderCode());
        self::assertNull($this->rows[9]->getCustomVariables());
    }

    /**
     * The creator is recorded once, the last editor every time
     *
     * @return void
     */
    public function testTheCreatorIsRecordedOnceAndTheEditorEveryTime(): void
    {
        $result = $this->saver->save(
            self::TEMPLATE,
            self::STORE,
            '<p>a</p>',
            [],
            null,
            false,
            false,
            ['id' => 1, 'name' => 'anna']
        );
        $this->saver->save(
            self::TEMPLATE,
            self::STORE,
            '<p>b</p>',
            [],
            $result['entity_id'],
            false,
            false,
            ['id' => 2, 'name' => 'ben']
        );

        $draft = $this->rows[$result['entity_id']];
        self::assertSame(1, $draft->getCreatedByUserId());
        self::assertSame('anna', $draft->getCreatedByUsername());
        self::assertSame(2, $draft->getLastEditedByUserId());
        self::assertSame('ben', $draft->getLastEditedByUsername());
        self::assertSame('2026-10-13 10:00:00', $draft->getLastEditedAt());
    }

    /**
     * An author who is no administrator, such as an integration, is recorded by name with no admin id
     *
     * @return void
     */
    public function testAnAuthorWithoutAnAdminIdIsRecordedByName(): void
    {
        $result = $this->saver->save(
            self::TEMPLATE,
            self::STORE,
            '<p>a</p>',
            [],
            null,
            false,
            false,
            ['id' => null, 'name' => 'Store Copywriter (integration)']
        );

        $draft = $this->rows[$result['entity_id']];
        self::assertSame('Store Copywriter (integration)', $draft->getCreatedByUsername());
        self::assertSame('Store Copywriter (integration)', $draft->getLastEditedByUsername());
        self::assertNull($draft->getCreatedByUserId());
        self::assertNull($draft->getLastEditedByUserId());
    }

    /**
     * An edit forked into a working draft that already exists keeps that draft's own fields
     *
     * Only a draft the fork creates starts from the fields of the override the edit was aimed at;
     * a working draft the administrator already shaped is not overwritten by them.
     *
     * @return void
     */
    public function testAnEditForkedIntoAnExistingWorkingDraftKeepsThatDraftsFields(): void
    {
        $this->stored(5, Override::STATUS_PUBLISHED, [
            Override::TEMPLATE_SUBJECT => 'Published subject',
            Override::CUSTOM_CSS => '.live{}',
        ]);
        $this->stored(9, Override::STATUS_DRAFT, [
            Override::TEMPLATE_SUBJECT => 'Draft subject',
            Override::CUSTOM_CSS => '.draft{}',
        ]);

        $this->saver->save(self::TEMPLATE, self::STORE, '<p>edit</p>', [], 5, false, false, null);

        self::assertSame('Draft subject', $this->rows[9]->getTemplateSubject());
        self::assertSame('.draft{}', $this->rows[9]->getCustomCss());
    }

    /**
     * A write into a named draft changes that row only, and records the writer as its last editor
     *
     * The creator stays the account that made the draft; a field the write leaves out keeps its value.
     *
     * @return void
     */
    public function testAWriteIntoANamedDraftWritesThatRowAndRecordsItsLastEditor(): void
    {
        $this->stored(7, Override::STATUS_DRAFT, [
            Override::TEMPLATE_CONTENT => '<p>old</p>',
            Override::TAILWIND_CSS => '.kept{}',
            Override::CREATED_BY_USER_ID => 1,
            Override::CREATED_BY_USERNAME => 'anna',
        ]);
        $this->stored(9, Override::STATUS_DRAFT, [Override::TEMPLATE_CONTENT => '<p>working</p>']);

        $id = $this->saver->writeInto(
            self::TEMPLATE,
            self::STORE,
            7,
            '<p>new</p>',
            [Override::CUSTOM_CSS => '.mine{}'],
            ['id' => null, 'name' => 'Store Copywriter (integration)']
        );

        self::assertSame(7, $id);
        self::assertSame([7], $this->saved);
        $draft = $this->rows[7];
        self::assertSame('<p>new</p>', $draft->getTemplateContent());
        self::assertSame('.mine{}', $draft->getCustomCss());
        self::assertSame('.kept{}', $draft->getTailwindCss());
        self::assertSame(1, $draft->getCreatedByUserId());
        self::assertSame('anna', $draft->getCreatedByUsername());
        self::assertNull($draft->getLastEditedByUserId());
        self::assertSame('Store Copywriter (integration)', $draft->getLastEditedByUsername());
        self::assertSame('2026-10-13 10:00:00', $draft->getLastEditedAt());
    }

    /**
     * A write into a named draft locks the template's scope and the row's scope before it reads the row
     *
     * A publication of that draft may commit while the write waits. Reading the row only after both
     * locks is what lets the write see it published and refuse, instead of writing into live content.
     *
     * @return void
     */
    public function testAWriteIntoANamedDraftLocksBeforeItReadsTheRow(): void
    {
        $this->stored(7, Override::STATUS_DRAFT, [Override::TEMPLATE_CONTENT => '<p>draft</p>']);

        $this->saver->writeInto(self::TEMPLATE, self::STORE, 7, '<p>edit</p>', [], null);

        self::assertSame(
            ['begin', 'lock ' . self::TEMPLATE . ' in ' . self::STORE . ' and the scope of 7', 'read 7', 'commit'],
            $this->steps
        );
    }

    /**
     * A write into a row that is no longer a draft of that template and store view writes nothing
     *
     * It neither changes the row nor forks the edit into the store view's working draft: the caller is
     * told to read the template again.
     *
     * @dataProvider rowsThatAreNoLongerTheNamedDraft
     *
     * @param string|null $status Status of the row, or null when there is no row
     * @param array<string, mixed> $scope
     * @return void
     */
    public function testAWriteIntoARowThatIsNoLongerTheNamedDraftWritesNothing(?string $status, array $scope): void
    {
        if ($status !== null) {
            $this->stored(7, $status, $scope + [Override::TEMPLATE_CONTENT => '<p>kept</p>']);
        }
        $this->stored(9, Override::STATUS_DRAFT, [Override::TEMPLATE_CONTENT => '<p>working</p>']);

        try {
            $this->saver->writeInto(self::TEMPLATE, self::STORE, 7, '<p>edit</p>', [], null);
            self::fail('The write into a row that is no longer the named draft was accepted.');
        } catch (LocalizedException $refusal) {
            self::assertInstanceOf(DraftNotWritableException::class, $refusal);
            self::assertSame(
                'Draft 7 is no longer a draft of this template in this store view. Read the template again.',
                $refusal->getMessage()
            );
        }

        self::assertSame([], $this->saved);
    }

    /**
     * @return array<string, array{string|null, array<string, mixed>}>
     */
    public static function rowsThatAreNoLongerTheNamedDraft(): array
    {
        return [
            'published meanwhile' => [Override::STATUS_PUBLISHED, []],
            'scheduled meanwhile' => [Override::STATUS_SCHEDULED, []],
            'a draft of another template' => [
                Override::STATUS_DRAFT,
                [Override::TEMPLATE_IDENTIFIER => 'another_template'],
            ],
            'a draft of All Store Views' => [Override::STATUS_DRAFT, [Override::STORE_ID => 0]],
            'deleted meanwhile' => [null, []],
        ];
    }

    /**
     * A write that requires the author to be the draft's last editor is made while they are
     *
     * A write without that requirement is made whoever edited the draft last, as the test of a write into a named
     * draft shows. Which authors count as the last editor is the editor's published rule, and its cases are proven
     * where that rule is written.
     *
     * @return void
     */
    public function testAWriteThatRequiresTheAuthorAsLastEditorIsMadeWhileTheyAre(): void
    {
        $this->stored(7, Override::STATUS_DRAFT, [
            Override::TEMPLATE_CONTENT => '<p>old</p>',
            Override::LAST_EDITED_BY_USER_ID => 3,
            Override::LAST_EDITED_BY_USERNAME => 'jane.doe (client)',
        ]);

        $this->saver->writeInto(
            self::TEMPLATE,
            self::STORE,
            7,
            '<p>new</p>',
            [],
            ['id' => 3, 'name' => 'jane.doe (client)'],
            true
        );

        self::assertSame([7], $this->saved);
        self::assertSame('<p>new</p>', $this->rows[7]->getTemplateContent());
    }

    /**
     * A write that requires the author to be the draft's last editor writes nothing once someone else edited it
     *
     * The last editor is read from the row under the locks, so an edit that commits while the write waits is seen and
     * kept: the caller is told to read the template again. Here the same admin id saved the draft under another name.
     *
     * @return void
     */
    public function testAWriteThatRequiresTheAuthorAsLastEditorIsRefusedOnceSomeoneElseEditedTheDraft(): void
    {
        $this->stored(7, Override::STATUS_DRAFT, [
            Override::TEMPLATE_CONTENT => '<p>theirs</p>',
            Override::LAST_EDITED_BY_USER_ID => 3,
            Override::LAST_EDITED_BY_USERNAME => 'jane.doe',
        ]);

        try {
            $this->saver->writeInto(
                self::TEMPLATE,
                self::STORE,
                7,
                '<p>edit</p>',
                [],
                ['id' => 3, 'name' => 'jane.doe (client)'],
                true
            );
            self::fail('The write into a draft someone else edited last was accepted.');
        } catch (LocalizedException $refusal) {
            self::assertInstanceOf(DraftNotWritableException::class, $refusal);
            self::assertSame(
                'Draft 7 was edited by someone else since it was read. Read the template again.',
                $refusal->getMessage()
            );
        }

        self::assertSame([], $this->saved);
        self::assertSame('<p>theirs</p>', $this->rows[7]->getTemplateContent());
        self::assertSame(
            ['begin', 'lock ' . self::TEMPLATE . ' in ' . self::STORE . ' and the scope of 7', 'read 7'],
            $this->steps
        );
    }

    /**
     * A write into a named draft that fails while it is stored reaches the caller as it failed, not as a refusal
     *
     * A refusal says the draft stopped being the caller's to write; a failed write (the database lost the connection or
     * chose the transaction as a deadlock victim) says nothing about the draft, and a caller that set the draft aside
     * for it would leave it behind for no reason.
     *
     * @return void
     */
    public function testAWriteIntoANamedDraftThatFailsReachesTheCallerAsItFailed(): void
    {
        $this->stored(7, Override::STATUS_DRAFT, [
            Override::TEMPLATE_CONTENT => '<p>old</p>',
            Override::LAST_EDITED_BY_USER_ID => 3,
            Override::LAST_EDITED_BY_USERNAME => 'jane.doe (client)',
        ]);
        $this->saveFailure = new CouldNotSaveException(__('Could not save template override: %1', 'Deadlock found'));

        try {
            $this->saver->writeInto(
                self::TEMPLATE,
                self::STORE,
                7,
                '<p>new</p>',
                [],
                ['id' => 3, 'name' => 'jane.doe (client)'],
                true
            );
            self::fail('The write that failed was reported as made.');
        } catch (LocalizedException $failure) {
            self::assertSame($this->saveFailure, $failure);
        }
    }

    /**
     * Store a row with the given status and fields
     *
     * @param int $id
     * @param string $status
     * @param array<string, mixed> $data
     * @return Override
     */
    private function stored(int $id, string $status, array $data): Override
    {
        return $this->storedOverride($id, $data + [
            Override::TEMPLATE_IDENTIFIER => self::TEMPLATE,
            Override::STORE_ID => self::STORE,
            Override::STATUS => $status,
        ]);
    }
}
