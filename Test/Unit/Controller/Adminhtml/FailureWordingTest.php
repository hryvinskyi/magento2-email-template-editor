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
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * What an administrator is told when an editor request fails
 *
 * A refusal is worded for the administrator and is passed on. So is a repository's failure to save
 * or delete: the repository has logged it already and words it without the database's text, so it is
 * shown as it is and not logged a second time. A failure of the file system, a path it refused
 * included, names the server's paths, and anything else may carry the driver's text; neither tells
 * the administrator anything they can act on, so they are told it failed and the text goes to the
 * log. A value a field refused is the administrator's own, and its reason is passed on.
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
            'a save a repository has logged' => [
                new CouldNotSaveException(
                    __('The email template version could not be saved. See the log for details.')
                ),
                'The email template version could not be saved. See the log for details.',
                false,
            ],
            'a delete a repository has logged' => [
                new CouldNotDeleteException(
                    __('The email template override could not be deleted. See the log for details.')
                ),
                'The email template override could not be deleted. See the log for details.',
                false,
            ],
            'a file the server could not read or write' => [
                new FileSystemException(__('The file "/var/www/html/var/export/theme.css" cannot be written.')),
                'The template could not be published. See the log for details.',
                true,
            ],
            'a path the file system refused' => [
                new ValidatorException(new Phrase(
                    'Path "%1" cannot be used with directory "%2"',
                    ['/etc/passwd', '/var/www/html/var/']
                )),
                'The template could not be published. See the log for details.',
                true,
            ],
            'a file name the file system denies' => [
                new ValidatorException(new Phrase('"%1" is not a valid file path', ['/var/www/html/pub/.htaccess'])),
                'The template could not be published. See the log for details.',
                true,
            ],
            'a value a configuration field refused' => [
                new ValidatorException(__('The sender email is not a valid email address.')),
                'The sender email is not a valid email address.',
                false,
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
