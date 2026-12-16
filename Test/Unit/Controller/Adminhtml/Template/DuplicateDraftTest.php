<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\DraftDuplicatorInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\DuplicateDraft;
use Hryvinskyi\EmailTemplateEditor\Model\Author\SignedInAdministratorInterface;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\TestCase;

/**
 * The copy the editor asks for is made of the override it names, in the name of the signed-in administrator
 */
class DuplicateDraftTest extends TestCase
{
    use AnswersFailedWrites;

    private const AUTHOR = ['id' => 7, 'name' => 'olena'];

    public function testTheNamedOverrideIsCopiedByTheSignedInAdministratorAndTheCopyIsAnswered(): void
    {
        $duplicator = $this->createMock(DraftDuplicatorInterface::class);
        $duplicator->expects(self::once())->method('duplicate')->with(5, self::AUTHOR)->willReturn(41);

        $this->duplicate($duplicator);

        self::assertSame(
            ['success' => true, 'entity_id' => 41, 'message' => 'Draft duplicated successfully.'],
            $this->answer
        );
    }

    /**
     * A copy the database refuses to store is reported without the database's text
     *
     * @return void
     */
    public function testAFailedCopyIsReportedWithoutItsDatabaseText(): void
    {
        $duplicator = $this->createMock(DraftDuplicatorInterface::class);
        $duplicator->method('duplicate')->willThrowException($this->failedSave());

        $this->duplicate($duplicator);

        self::assertSame(
            ['success' => false, 'message' => 'The draft could not be duplicated. See the log for details.'],
            $this->answer
        );
    }

    /**
     * Ask for a copy of override 5, signed in as administrator 7
     *
     * @param DraftDuplicatorInterface $duplicator
     * @return void
     */
    private function duplicate(DraftDuplicatorInterface $duplicator): void
    {
        $session = $this->createMock(SignedInAdministratorInterface::class);
        $session->method('current')->willReturn(['id' => 7, 'name' => 'olena']);

        (new DuplicateDraft(
            $this->contextWith(['entity_id' => '5']),
            $this->answeringJson(),
            $duplicator,
            $session,
            $this->wording()
        ))->execute();
    }
}
