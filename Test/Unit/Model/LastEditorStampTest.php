<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsLockedOverrideWrites;
use PHPUnit\Framework\TestCase;

/**
 * An edit records who made it and when
 */
class LastEditorStampTest extends TestCase
{
    use RecordsLockedOverrideWrites;

    private const NOW = '2026-12-16 09:30:00';

    /**
     * The author becomes the last editor at the time of the edit; who created the row is kept
     *
     * @return void
     */
    public function testTheAuthorIsRecordedAsTheLastEditorAndTheCreatorIsKept(): void
    {
        $row = $this->storedOverride(5, [
            Override::CREATED_BY_USER_ID => 9,
            Override::CREATED_BY_USERNAME => 'taras',
            Override::LAST_EDITED_BY_USER_ID => 9,
            Override::LAST_EDITED_BY_USERNAME => 'taras',
        ]);

        $this->lastEditorStampAt(self::NOW)->stamp($row, ['id' => null, 'name' => 'Integration']);

        self::assertSame(
            [9, 'taras', null, 'Integration', self::NOW],
            [
                $row->getCreatedByUserId(),
                $row->getCreatedByUsername(),
                $row->getLastEditedByUserId(),
                $row->getLastEditedByUsername(),
                $row->getLastEditedAt(),
            ]
        );
    }

    /**
     * The author of a new override is recorded as the one who created it and as its last editor
     *
     * @return void
     */
    public function testTheAuthorOfANewOverrideIsRecordedAsItsCreatorAndLastEditor(): void
    {
        $row = $this->newOverride();

        $this->lastEditorStampAt(self::NOW)->stampNew($row, ['id' => 3, 'name' => 'olena']);

        self::assertSame(
            [3, 'olena', 3, 'olena', self::NOW],
            [
                $row->getCreatedByUserId(),
                $row->getCreatedByUsername(),
                $row->getLastEditedByUserId(),
                $row->getLastEditedByUsername(),
                $row->getLastEditedAt(),
            ]
        );
    }

    /**
     * An edit that names no author keeps the last editor recorded and only moves the time
     *
     * @return void
     */
    public function testAnEditWithoutAnAuthorKeepsTheLastEditorAndRecordsTheTime(): void
    {
        $row = $this->storedOverride(5, [
            Override::LAST_EDITED_BY_USER_ID => 9,
            Override::LAST_EDITED_BY_USERNAME => 'taras',
        ]);

        $this->lastEditorStampAt(self::NOW)->stamp($row, null);

        self::assertSame(
            [9, 'taras', self::NOW],
            [$row->getLastEditedByUserId(), $row->getLastEditedByUsername(), $row->getLastEditedAt()]
        );
    }
}
