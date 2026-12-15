<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Model\Template\TemplateCatalogue;
use Magento\Email\Model\Template\Config as EmailConfig;
use PHPUnit\Framework\MockObject\MockObject;

class TemplateCatalogueTest extends TemplateListTestCase
{
    /**
     * @var MockObject
     * @phpstan-var EmailConfig&MockObject
     */
    private MockObject $emailConfig;
    /**
     * @var TemplateCatalogue
     */
    private TemplateCatalogue $catalogue;

    protected function setUp(): void
    {
        $this->emailConfig = $this->createMock(EmailConfig::class);
        $this->catalogue = new TemplateCatalogue($this->emailConfig);
    }

    public function testTheTemplateListIsReadOnceAndItsLabelsAreReused(): void
    {
        $this->emailConfig->expects(self::once())
            ->method('getAvailableTemplates')
            ->willReturn($this->availableTemplates());

        $this->catalogue->getTemplates();

        self::assertSame(
            ['New Order', 'Reset Password'],
            [$this->catalogue->getLabel(self::TEMPLATE_ID), $this->catalogue->getLabel(self::OTHER_TEMPLATE_ID)]
        );
    }

    public function testAnUnknownIdentifierLabelsAsItself(): void
    {
        $this->emailConfig->method('getAvailableTemplates')->willReturn($this->availableTemplates());

        self::assertSame('not_a_registered_template', $this->catalogue->getLabel('not_a_registered_template'));
    }

    public function testResetStateDropsTheMemoisedTemplateList(): void
    {
        $this->emailConfig->expects(self::exactly(2))
            ->method('getAvailableTemplates')
            ->willReturn($this->availableTemplates());

        $this->catalogue->getTemplates();
        $this->catalogue->_resetState();
        $this->catalogue->getTemplates();
    }
}
