<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Unit\Model;

use Hryvinskyi\EmailTemplateEditor\Api\CustomVariableMergerInterface;
use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderInterface;
use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderPoolInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Model\EditorContentRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the editor shows is rendered from the sample data the administrator chose, with the
 * variables they typed over it and the stylesheets the editor holds
 */
class EditorContentRendererTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function sampleDataSources(): array
    {
        return [
            'the invented sample, whose layout blocks are shown as placeholders' => ['mock', true],
            'a record of the shop, whose layout blocks are rendered' => ['order', false],
        ];
    }

    /**
     * The chosen source's variables, with the typed ones merged over them, render body and subject
     *
     * @param string $providerCode
     * @param bool $placeholders
     * @return void
     */
    #[DataProvider('sampleDataSources')]
    public function testTheChosenSampleDataRendersTheBodyAndSubjectWithTheEditorsStyles(
        string $providerCode,
        bool $placeholders
    ): void {
        $provider = $this->createMock(SampleDataProviderInterface::class);
        $provider->method('getVariables')
            ->with('sales_email_order_template', 3, '000000012')
            ->willReturn(['order' => 'sample']);
        $providers = $this->createMock(SampleDataProviderPoolInterface::class);
        $providers->expects(self::once())->method('getProvider')->with($providerCode)->willReturn($provider);

        $merger = $this->createMock(CustomVariableMergerInterface::class);
        $merger->method('merge')
            ->with(['order' => 'sample'], '{"customer_name":"Ann"}')
            ->willReturn(['order' => 'sample', 'customer_name' => 'Ann']);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects(self::once())->method('render')
            ->with(
                '<p>{{var customer_name}}</p>',
                ['order' => 'sample', 'customer_name' => 'Ann'],
                3,
                'p { margin: 0; }',
                '.p-4 { padding: 1rem; }',
                'sales_email_order_template',
                $placeholders,
                '@theme { --color-primary: #131ccf; }'
            )
            ->willReturn('<p>Ann</p>');
        $renderer->method('renderPlain')
            ->with('For {{var customer_name}}', ['order' => 'sample', 'customer_name' => 'Ann'], 3)
            ->willReturn('For Ann');

        $rendered = (new EditorContentRenderer($renderer, $providers, $merger))->render(
            'sales_email_order_template',
            3,
            '<p>{{var customer_name}}</p>',
            'For {{var customer_name}}',
            [
                'provider_code' => $providerCode,
                'entity_id' => '000000012',
                'custom_variables' => '{"customer_name":"Ann"}',
            ],
            [
                'custom_css' => 'p { margin: 0; }',
                'tailwind_css' => '.p-4 { padding: 1rem; }',
                'theme_css' => '@theme { --color-primary: #131ccf; }',
            ]
        );

        self::assertSame(['body' => '<p>Ann</p>', 'subject' => 'For Ann'], $rendered);
    }
}
