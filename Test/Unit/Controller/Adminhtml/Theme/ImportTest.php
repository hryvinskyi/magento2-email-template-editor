<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Theme;

use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeJsonValidatorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Controller\Adminhtml\Theme\Import;
use Hryvinskyi\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\AnswersFailedWrites;
use Magento\Framework\Filesystem\Io\File;
use PHPUnit\Framework\TestCase;

class ImportTest extends TestCase
{
    use AnswersFailedWrites;

    /**
     * An imported theme the database refuses to store is reported without the database's text
     *
     * @return void
     */
    public function testAFailedImportIsReportedWithoutItsDatabaseText(): void
    {
        $file = $this->createMock(File::class);
        $file->method('read')->with('/tmp/php-upload')->willReturn(':root{--brand:#000}');
        $file->method('getPathInfo')->willReturn(['filename' => 'spring']);
        $themes = $this->createMock(ThemeRepositoryInterface::class);
        $themes->method('save')->willThrowException($this->failedSave());
        $factory = $this->generatedFactory(ThemeInterfaceFactory::class);
        $factory->method('create')->willReturn($this->createMock(ThemeInterface::class));
        $validator = $this->createMock(ThemeJsonValidatorInterface::class);
        $validator->method('validate')->willReturn(true);
        $context = $this->contextWith([], ['import_file' => ['tmp_name' => '/tmp/php-upload', 'name' => 'spring.css']]);

        (new Import($context, $this->answeringJson(), $themes, $factory, $validator, $this->wording(), $file))
            ->execute();

        self::assertSame(
            ['success' => false, 'message' => 'The theme could not be imported. See the log for details.'],
            $this->answer
        );
    }
}
