<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\OverrideSwitchInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\ToggleActive;
use Hryvinskyi\EmailTemplateEditor\Model\Author\SignedInAdministratorInterface;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The switch the editor sends reaches the override in the state it names, in the name of the signed-in administrator,
 * and the answer reports the state the override was stored in
 */
class ToggleActiveTest extends TestCase
{
    use AnswersFailedWrites;

    private const AUTHOR = ['id' => 7, 'name' => 'olena'];

    /**
     * @return array<string, array{0: array<string, string>, 1: bool|null, 2: bool, 3: string}>
     */
    public static function requestedStates(): array
    {
        return [
            'off' => [['entity_id' => '22', 'is_active' => '0'], false, false, 'Override disabled.'],
            'on' => [['entity_id' => '22', 'is_active' => '1'], true, true, 'Override enabled.'],
            'no state named, so the stored one is turned around' => [
                ['entity_id' => '22'], null, true, 'Override enabled.',
            ],
        ];
    }

    /**
     * @param array<string, string> $params
     * @param bool|null $requested
     * @param bool $stored The state the switch stores the override in
     * @param string $message
     * @return void
     */
    #[DataProvider('requestedStates')]
    public function testTheOverrideIsSwitchedToTheStateTheRequestNames(
        array $params,
        ?bool $requested,
        bool $stored,
        string $message
    ): void {
        $switch = $this->createMock(OverrideSwitchInterface::class);
        $switch->expects(self::once())->method('switchTo')->with(22, $requested, self::AUTHOR)->willReturn($stored);

        $this->toggle($params, $switch);

        self::assertSame(['success' => true, 'is_active' => $stored, 'message' => $message], $this->answer);
    }

    public function testARequestNamingAStateThatIsNeitherOnNorOffChangesNothing(): void
    {
        $switch = $this->createMock(OverrideSwitchInterface::class);
        $switch->expects(self::never())->method('switchTo');

        $this->toggle(['entity_id' => '22', 'is_active' => 'yes'], $switch);

        self::assertSame(
            ['success' => false, 'message' => 'Say whether the override should be switched on or off.'],
            $this->answer
        );
    }

    public function testAFailedSaveIsReportedWithoutItsDatabaseText(): void
    {
        $switch = $this->createMock(OverrideSwitchInterface::class);
        $switch->method('switchTo')->willThrowException($this->failedSave());

        $this->toggle(['entity_id' => '22', 'is_active' => '1'], $switch);

        self::assertSame([
            'success' => false,
            'message' => 'The override could not be switched on or off. See the log for details.',
        ], $this->answer);
    }

    /**
     * Run the controller, signed in as administrator 7
     *
     * @param array<string, string> $params
     * @param OverrideSwitchInterface $switch
     * @return void
     */
    private function toggle(array $params, OverrideSwitchInterface $switch): void
    {
        $session = $this->createMock(SignedInAdministratorInterface::class);
        $session->method('current')->willReturn(['id' => 7, 'name' => 'olena']);

        (new ToggleActive(
            $this->contextWith($params),
            $this->answeringJson(),
            $switch,
            $session,
            $this->wording()
        ))->execute();
    }
}
