<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\DraftRenamerInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\RenameDraft;
use Hryvinskyi\EmailTemplateEditor\Model\Author\SignedInAdministratorInterface;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

class RenameDraftTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * The draft and name the request carries are renamed in the name of the signed-in administrator
     *
     * @return void
     */
    public function testTheDraftIsRenamedByTheSignedInAdministrator(): void
    {
        $renamer = $this->createMock(DraftRenamerInterface::class);
        $renamer->expects(self::once())->method('rename')->with(5, 'Spring', ['id' => 7, 'name' => 'olena']);

        $this->rename($renamer);

        self::assertSame(['success' => true, 'message' => 'Draft renamed successfully.'], $this->answer);
    }

    /**
     * A rename the database refuses is reported without the database's text
     *
     * @return void
     */
    public function testAFailedRenameIsReportedWithoutItsDatabaseText(): void
    {
        $renamer = $this->createMock(DraftRenamerInterface::class);
        $renamer->method('rename')->willThrowException($this->failedSave());

        $this->rename($renamer);

        self::assertSame(
            ['success' => false, 'message' => 'The draft could not be renamed. See the log for details.'],
            $this->answer
        );
    }

    /**
     * Ask the controller to name draft 5 "Spring", signed in as administrator 7
     *
     * @param DraftRenamerInterface $renamer
     * @return void
     */
    private function rename(DraftRenamerInterface $renamer): void
    {
        $session = $this->createMock(SignedInAdministratorInterface::class);
        $session->method('current')->willReturn(['id' => 7, 'name' => 'olena']);

        (new RenameDraft(
            $this->contextWith(['entity_id' => '5', 'draft_name' => 'Spring']),
            $this->answeringJson(),
            $renamer,
            $session,
            $this->wording()
        ))->execute();
    }
}
