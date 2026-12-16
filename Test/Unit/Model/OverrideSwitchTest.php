<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Model\OverrideSwitch;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Fixture\RecordsLockedOverrideWrites;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Switching an override on or off puts it in the state asked for, on the row as it stands once nobody else can write it
 *
 * The switch the editor shows can be out of date with the row it acts on - a publication replaces the row behind
 * it - so the caller names the state it wants. Turning the stored state around instead would switch a row off when
 * the administrator asked for it to be on.
 */
class OverrideSwitchTest extends TestCase
{
    use RecordsLockedOverrideWrites;

    private const AUTHOR = ['id' => 5, 'name' => 'olena'];

    private const NOW = '2026-12-16 09:30:00';

    /**
     * @return array<string, array{0: bool, 1: bool}>
     */
    public static function requestedStates(): array
    {
        return [
            'an override already off is asked to be off' => [false, false],
            'an override already on is asked to be on' => [true, true],
        ];
    }

    #[DataProvider('requestedStates')]
    public function testTheOverrideEndsInTheRequestedStateWhateverItWasBefore(bool $stored, bool $requested): void
    {
        $this->storedOverride(22, [Override::IS_ACTIVE => $stored ? 1 : 0]);

        $state = $this->switch()->switchTo(22, $requested, self::AUTHOR);

        self::assertSame([$requested, $requested], [$state, $this->rows[22]->getIsActive()]);
    }

    /**
     * A call that names no state turns the stored one around
     *
     * @return void
     */
    public function testACallThatNamesNoStateTurnsTheStoredOneAround(): void
    {
        $this->storedOverride(22, [Override::IS_ACTIVE => 1]);

        $state = $this->switch()->switchTo(22, null, self::AUTHOR);

        self::assertSame([false, false], [$state, $this->rows[22]->getIsActive()]);
    }

    /**
     * The scope of the row is locked before the row is read
     *
     * An edit written into the row while the switch waits is then part of the row the switch reads, so
     * saving the switched row never puts the edit back.
     *
     * @return void
     */
    public function testASwitchLocksTheScopeOfTheRowBeforeItReadsIt(): void
    {
        $this->storedOverride(22, [Override::IS_ACTIVE => 0]);

        $this->switch()->switchTo(22, true, self::AUTHOR);

        self::assertSame(['begin', 'lock scope of 22', 'read 22', 'save 22', 'commit'], $this->steps);
    }

    /**
     * The switched override records the administrator who switched it as its last editor
     *
     * @return void
     */
    public function testASwitchRecordsItsAuthorAsTheLastEditor(): void
    {
        $this->storedOverride(22, [
            Override::IS_ACTIVE => 0,
            Override::LAST_EDITED_BY_USER_ID => 9,
            Override::LAST_EDITED_BY_USERNAME => 'taras',
        ]);

        $this->switch()->switchTo(22, true, self::AUTHOR);

        $row = $this->rows[22];
        self::assertSame(
            [5, 'olena', self::NOW],
            [$row->getLastEditedByUserId(), $row->getLastEditedByUsername(), $row->getLastEditedAt()]
        );
    }

    /**
     * The switch over the stored overrides
     *
     * @return OverrideSwitch
     */
    private function switch(): OverrideSwitch
    {
        return new OverrideSwitch(
            $this->overrideRows(),
            $this->recordingScopeTransaction(),
            $this->lastEditorStampAt(self::NOW)
        );
    }
}
