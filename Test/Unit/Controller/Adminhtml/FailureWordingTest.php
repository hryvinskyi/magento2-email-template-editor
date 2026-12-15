<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml;

use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\FailureWording;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * What an administrator is told when an editor request fails
 *
 * A refusal is worded for the administrator and is passed on. A failure to store something
 * carries the database's own text, which tells the administrator nothing they can act on and
 * shows them the shop's internals, so they are told it failed and the text goes to the log.
 */
class FailureWordingTest extends TestCase
{
    /**
     * @return array<string, array{0: \Exception, 1: string, 2: bool}>
     */
    public static function failures(): array
    {
        return [
            'a refusal' => [
                new LocalizedException(__('Active From must be before Active To.')),
                'Active From must be before Active To.',
                false,
            ],
            'a failed save' => [
                new CouldNotSaveException(__('Could not save template version: SQLSTATE[HY000] lock wait')),
                'The template could not be published. See the log for details.',
                true,
            ],
            'a failed delete' => [
                new CouldNotDeleteException(__('Could not delete template override: SQLSTATE[HY000] lock wait')),
                'The template could not be published. See the log for details.',
                true,
            ],
            'anything else' => [
                new \RuntimeException('SQLSTATE[HY000] lock wait'),
                'The template could not be published. See the log for details.',
                true,
            ],
        ];
    }

    #[DataProvider('failures')]
    public function testTheAdministratorIsToldWhatTheyCanActOn(\Exception $failure, string $told, bool $logged): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($logged ? self::once() : self::never())->method('error');

        self::assertSame(
            $told,
            (new FailureWording($logger))->explain(
                $failure,
                __('The template could not be published. See the log for details.')
            )
        );
    }
}
