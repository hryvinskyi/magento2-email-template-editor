<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditor\Test\Integration;

use Magento\Config\Model\Config\Structure\Reader;
use Magento\Config\Model\Config\Source\Yesno;
use Magento\Framework\View\Result\PageFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/** @magentoAppArea adminhtml */
class StandaloneEditorTest extends TestCase
{
    public function testTheStandaloneEditorRendersOnlyItsBuiltInChildren(): void
    {
        $page = Bootstrap::getObjectManager()->get(PageFactory::class)->create();
        $page->addHandle('emaileditor_editor_index');
        $html = $page->getLayout()->getBlock('email.template.editor')->toHtml();

        self::assertMatchesRegularExpression('#<script type="text/x-magento-init">\s*(\{.*?\})\s*</script>#s', $html);
        preg_match('#<script type="text/x-magento-init">\s*(\{.*?\})\s*</script>#s', $html, $matches);
        $initialization = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        $editor = $initialization['*']['Magento_Ui/js/core/app']['components']['emailTemplateEditor'];

        $builtInAreas = [
            'templateSidebar', 'templateEditor', 'customCssEditor', 'customDataEditor', 'themeEditor',
            'previewPanel', 'schedulePanel', 'publishDialog', 'versionHistory', 'variableChooser',
            'variableInspector', 'draftManager', 'draftListPanel', 'moreMenu',
        ];
        self::assertEqualsCanonicalizing($builtInAreas, array_column($editor['children'], 'displayArea'));
    }

    public function testTheEditorSwitchJoinsAnExistingConfigurationTabAtEveryScope(): void
    {
        $converted = Bootstrap::getObjectManager()->get(Reader::class)->read('adminhtml');
        $system = $converted['config']['system'];

        self::assertArrayHasKey('hryvinskyi', $system['tabs']);
        self::assertArrayHasKey('hryvinskyi_email_editor', $system['sections']);
        $section = $system['sections']['hryvinskyi_email_editor'];
        $field = $section['children']['general']['children']['enabled'];

        self::assertSame('hryvinskyi', $section['tab']);
        self::assertSame('Hryvinskyi_EmailTemplateEditor::email_editor', $section['resource']);
        self::assertSame('hryvinskyi_email_editor/general', $field['path']);
        self::assertSame(Yesno::class, $field['source_model']);
        foreach ([$section, $section['children']['general'], $field] as $element) {
            self::assertSame('1', $element['showInDefault']);
            self::assertSame('1', $element['showInWebsite']);
            self::assertSame('1', $element['showInStore']);
        }
    }
}
