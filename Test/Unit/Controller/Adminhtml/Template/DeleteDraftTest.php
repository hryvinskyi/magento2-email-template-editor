<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Hryvinskyi\EmailTemplateEditor\Api\OverrideDeleterInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Template\DeleteDraft;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The delete the editor sends reaches the override it names, with the status the editor showed it in
 */
class DeleteDraftTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * Each status an override can be in, and a request that names none, which deletes a draft
     *
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function statuses(): array
    {
        return [
            'no status named' => [['entity_id' => '22'], 'draft'],
            'draft' => [['entity_id' => '22', 'status' => 'draft'], 'draft'],
            'published' => [['entity_id' => '22', 'status' => 'published'], 'published'],
            'scheduled' => [['entity_id' => '22', 'status' => 'scheduled'], 'scheduled'],
        ];
    }

    /**
     * @param array<string, string> $params
     * @param string $expectedStatus
     * @return void
     */
    #[DataProvider('statuses')]
    public function testTheNamedOverrideIsDeletedIfItIsStillInTheStatusTheEditorShowed(
        array $params,
        string $expectedStatus
    ): void {
        $deleter = $this->createMock(OverrideDeleterInterface::class);
        $deleter->expects(self::once())->method('delete')->with(22, $expectedStatus);

        $this->deleteWith($params, $deleter);

        self::assertSame(['success' => true, 'message' => 'Draft deleted successfully.'], $this->answer);
    }

    public function testAStatusNoOverrideCanBeInIsRefusedAndNothingIsDeleted(): void
    {
        $deleter = $this->createMock(OverrideDeleterInterface::class);
        $deleter->expects(self::never())->method('delete');

        $this->deleteWith(['entity_id' => '22', 'status' => 'archived'], $deleter);

        self::assertSame(
            ['success' => false, 'message' => 'An override cannot be "archived". Reload the template and try again.'],
            $this->answer
        );
    }

    public function testWithoutAnIdTheWorkingDraftOfTheNamedTemplateAndStoreViewIsDeleted(): void
    {
        $deleter = $this->createMock(OverrideDeleterInterface::class);
        $deleter->expects(self::once())->method('deleteWorkingDraft')->with('sales_email_order_template', 4);
        $deleter->expects(self::never())->method('delete');

        $this->deleteWith(['template_identifier' => 'sales_email_order_template', 'store_id' => '4'], $deleter);

        self::assertSame(['success' => true, 'message' => 'Draft deleted successfully.'], $this->answer);
    }

    /**
     * A draft the database refuses to delete is reported without the database's text
     *
     * @return void
     */
    public function testAFailedDeleteIsReportedWithoutItsDatabaseText(): void
    {
        $deleter = $this->createMock(OverrideDeleterInterface::class);
        $deleter->method('delete')->willThrowException($this->failedDelete());

        $this->deleteWith(['entity_id' => '5'], $deleter);

        self::assertSame(
            ['success' => false, 'message' => 'The draft could not be deleted. See the log for details.'],
            $this->answer
        );
    }

    /**
     * Run the controller
     *
     * @param array<string, string> $params
     * @param OverrideDeleterInterface $deleter
     * @return void
     */
    private function deleteWith(array $params, OverrideDeleterInterface $deleter): void
    {
        (new DeleteDraft($this->contextWith($params), $this->answeringJson(), $deleter, $this->wording()))->execute();
    }
}
