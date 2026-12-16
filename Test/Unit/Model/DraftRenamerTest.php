<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Model\DraftRenamer;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsLockedOverrideWrites;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

/**
 * A rename is an edit of the draft, made on the row as it stands once nobody else can write it
 */
class DraftRenamerTest extends TestCase
{
    use RecordsLockedOverrideWrites;

    private const AUTHOR = ['id' => 5, 'name' => 'olena'];

    private const NOW = '2026-12-16 09:30:00';

    /**
     * The scope of the row is locked before the row is read
     *
     * A body written into the draft while the rename waits is then part of the row the rename reads,
     * so saving the renamed row never puts the old body back.
     *
     * @return void
     */
    public function testARenameLocksTheScopeOfTheRowBeforeItReadsIt(): void
    {
        $this->storedOverride(7, [Override::DRAFT_NAME => 'Winter']);

        $this->renamer()->rename(7, 'Spring', self::AUTHOR);

        self::assertSame(['begin', 'lock scope of 7', 'read 7', 'save 7', 'commit'], $this->steps);
    }

    /**
     * The renamed draft records the administrator who renamed it as its last editor
     *
     * @return void
     */
    public function testARenameRecordsItsAuthorAsTheDraftsLastEditor(): void
    {
        $this->storedOverride(7, [
            Override::DRAFT_NAME => 'Winter',
            Override::LAST_EDITED_BY_USER_ID => 9,
            Override::LAST_EDITED_BY_USERNAME => 'taras',
        ]);

        $this->renamer()->rename(7, 'Spring', self::AUTHOR);

        $row = $this->rows[7];
        self::assertSame(
            ['Spring', 5, 'olena', self::NOW],
            [
                $row->getDraftName(),
                $row->getLastEditedByUserId(),
                $row->getLastEditedByUsername(),
                $row->getLastEditedAt(),
            ]
        );
    }

    /**
     * A draft's name is never taken away: an empty one is refused and nothing is written
     *
     * @return void
     */
    public function testAnEmptyNameIsRefusedAndNothingIsWritten(): void
    {
        $this->storedOverride(7, [Override::DRAFT_NAME => 'Winter']);

        try {
            $this->renamer()->rename(7, '', self::AUTHOR);
            self::fail('An empty name was accepted.');
        } catch (LocalizedException $refusal) {
            self::assertSame('Draft name is required.', $refusal->getMessage());
        }

        self::assertSame([], $this->steps);
        self::assertSame('Winter', $this->rows[7]->getDraftName());
    }

    /**
     * The renamer over the stored overrides
     *
     * @return DraftRenamer
     */
    private function renamer(): DraftRenamer
    {
        return new DraftRenamer(
            $this->overrideRows(),
            $this->recordingScopeTransaction(),
            $this->lastEditorStampAt(self::NOW)
        );
    }
}
