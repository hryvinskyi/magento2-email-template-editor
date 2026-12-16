<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Template;

use Hryvinskyi\EmailTemplateEditor\Model\Template\DeclaredTemplates;
use Hryvinskyi\EmailTemplateEditor\Model\Template\TemplateCatalogueInterface;
use PHPUnit\Framework\TestCase;

/**
 * Whether an identifier names a template the editor lists
 */
class DeclaredTemplatesTest extends TestCase
{
    /**
     * An identifier is declared only when it is, character for character, one the editor lists
     *
     * @dataProvider identifiers
     *
     * @param string $identifier
     * @param bool $declared
     * @return void
     */
    public function testAnIdentifierIsDeclaredOnlyWhenTheEditorListsItExactly(string $identifier, bool $declared): void
    {
        $catalogue = $this->createMock(TemplateCatalogueInterface::class);
        $catalogue->method('getTemplates')->willReturn([
            ['value' => 'sales_email_order_template', 'label' => 'New Order', 'group' => 'Sales'],
            ['value' => 'customer_password_reset_template', 'label' => 'Reset Password'],
        ]);

        self::assertSame($declared, (new DeclaredTemplates($catalogue))->isDeclared($identifier));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function identifiers(): array
    {
        return [
            'a listed template' => ['customer_password_reset_template', true],
            'a listed template in another case' => ['Sales_Email_Order_Template', false],
            'an unknown template' => ['not_a_registered_template', false],
        ];
    }
}
