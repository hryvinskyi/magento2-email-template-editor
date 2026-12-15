/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Which stylesheet the compiler reads back out of its iframe.
 *
 * The iframe holds the theme input and the stylesheet the bundle appends. Reading the theme
 * would store the raw theme and could let the output poll settle before the bundle produces CSS.
 *
 * The document is a hand-built stand-in; what a real bundle writes is not reproduced here.
 */
var harness = require('./harness'),
    test = harness.test,
    assertSame = harness.assertSame,
    assertTrue = harness.assertTrue,
    assertFalse = harness.assertFalse,
    compiler = harness.loadStubbedModule('email-editor/tailwind-compiler.js', {
        jquery: {},
        'Hryvinskyi_EmailTemplateEditor/js/email-editor/tailwind/class-names':
            harness.loadPureModule('email-editor/tailwind/class-names.js'),
        'Hryvinskyi_EmailTemplateEditor/js/email-editor/tailwind/attribute-value':
            harness.loadPureModule('email-editor/tailwind/attribute-value.js')
    }),
    HEAD = {id: '', parentNode: null};

/**
 * A document holding the given <style> elements
 *
 * @param {Array<Object>} styles
 * @return {Object}
 */
function documentWith(styles) {
    return {
        querySelectorAll: function () {
            return styles;
        }
    };
}

/**
 * The theme block the compiler writes
 *
 * @return {Object}
 */
function themeBlock() {
    return {id: 'ete-tw-theme', parentNode: HEAD, textContent: '@theme { --color-primary: red; } @layer x { .a{} }'};
}

test('only the stylesheet the bundle wrote is read back', function () {
    var bundle = {id: '', parentNode: HEAD, textContent: '@layer utilities { .m-2 { margin: .5rem; } }'};

    assertSame(
        compiler._extractCss(documentWith([themeBlock(), bundle])),
        '@layer utilities { .m-2 { margin: .5rem; } }',
        'extracted stylesheet'
    );
});

test('before the bundle has written anything there is no output, however Tailwind-like the rest looks', function () {
    var doc = documentWith([themeBlock()]);

    assertSame(compiler._extractCss(doc), '', 'extracted stylesheet');
    assertTrue(compiler._bundleStyleMissing(doc), 'bundle reported missing');
});

test('a bundle stylesheet that carries no familiar keyword is still read back whole', function () {
    var bundle = {id: '', parentNode: HEAD, textContent: '.border-t-3 { border-top-width: 3px; }'},
        doc = documentWith([themeBlock(), bundle]);

    assertSame(compiler._extractCss(doc), '.border-t-3 { border-top-width: 3px; }', 'extracted stylesheet');
    assertFalse(compiler._bundleStyleMissing(doc), 'bundle reported missing');
});
