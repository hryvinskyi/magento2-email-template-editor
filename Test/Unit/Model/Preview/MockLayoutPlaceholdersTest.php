<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model\Preview;

use Hryvinskyi\EmailTemplateEditor\Model\Preview\MockLayoutPlaceholders;
use Hryvinskyi\EmailTemplateEditor\Model\Preview\PreviewPlaceholder;
use Magento\Framework\Escaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MockLayoutPlaceholdersTest extends TestCase
{
    /**
     * Every layout directive the template filter would run becomes a labelled placeholder
     *
     * The filter reads a directive's name as the letters after the opening braces, in any case, and ends the
     * directive at its first closing double brace, so the placeholder must catch the same text, and its label must
     * never carry a directive of its own.
     *
     * @param string $content
     * @param string $label
     * @return void
     */
    #[DataProvider('layoutDirectives')]
    public function testALayoutDirectiveBecomesAPlaceholder(string $content, string $label): void
    {
        $html = $this->placeholders()->replace($content);

        $this->assertStringContainsString($label . ' requires real data to render', $html);
        $this->assertDoesNotMatchRegularExpression('/\{\{\s*layout/i', $html);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function layoutDirectives(): array
    {
        return [
            'a handle' => [
                '<div>{{layout handle="sales_email_order_items" order_id=$order_id area="frontend"}}</div>',
                'sales_email_order_items',
            ],
            'a closing brace inside a parameter' => [
                '<div>{{layout handle="sales_email_order_items" order_id="1" note="}"}}</div>',
                'sales_email_order_items',
            ],
            'a layout directive inside the handle' => [
                '<div>{{layout handle="{{layout handle=sales_email_order_items order_id=5 area=frontend "}}}}</div>',
                'layout block',
            ],
            'the name in upper case' => [
                '<div>{{LAYOUT handle="sales_email_order_items" order_id="1"}}</div>',
                'sales_email_order_items',
            ],
            'an underscore after the name' => [
                '<div>{{layout_x=1 handle="sales_email_order_items" order_id="1"}}</div>',
                'sales_email_order_items',
            ],
            'a digit after the name' => [
                '<div>{{layout2 handle="sales_email_order_items" order_id="1"}}</div>',
                'sales_email_order_items',
            ],
        ];
    }

    /**
     * A directive whose name only starts with "layout" is another directive, and stays as written
     *
     * @return void
     */
    public function testALongerDirectiveNameIsLeftAsWritten(): void
    {
        $html = $this->placeholders()->replace('<p>{{layouts handle="x"}}</p>{{layout handle="y"}}');

        $this->assertStringContainsString('{{layouts handle="x"}}', $html);
        $this->assertStringContainsString('y requires real data to render', $html);
    }

    /**
     * When the match run fails, nothing of the content is handed on, so no directive in it runs
     *
     * @return void
     */
    public function testAFailedMatchRunRefusesTheContent(): void
    {
        $jit = ini_get('pcre.jit');
        $limit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');

        try {
            $this->expectException(\RuntimeException::class);
            $this->placeholders()->replace(
                '<div>{{layout handle="sales_email_order_items" order_id="1" ' . str_repeat('x', 200) . '}}</div>'
            );
        } finally {
            ini_set('pcre.jit', (string)$jit);
            ini_set('pcre.backtrack_limit', (string)$limit);
        }
    }

    /**
     * @return MockLayoutPlaceholders
     */
    private function placeholders(): MockLayoutPlaceholders
    {
        return new MockLayoutPlaceholders(new PreviewPlaceholder(new Escaper()));
    }
}
