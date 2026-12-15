/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the compiler frame is handed: the template's class candidates, decoded as the browser
 * decodes the class attribute they came from, and never the template's markup.
 *
 * The document is a stand-in. Its text decoding follows the browser's rules for element text, and
 * its attribute decoding answers named references from a two-entry table; neither reproduces
 * anything else a browser does.
 */
var harness = require('./harness'),
    createDeferred = require('./magento-stub').createDeferred,
    NAMED = {copy: '©', 'copy;': '©'};

/**
 * A detached element whose markup is read the way a browser reads element text
 *
 * @return {Object}
 */
function textDecoder() {
    return {
        set innerHTML(text) {
            this.value = text.replace(/&copy;?/g, '©').replace(/&#45;/g, '-').replace(/&#32;/g, ' ');
        }
    };
}

/**
 * An inert document whose elements read one reference out of a title attribute
 *
 * @return {Object}
 */
function inertDocument() {
    return {
        createElement: function () {
            return {
                set innerHTML(html) {
                    var reference = /^<i title="&([A-Za-z0-9]+;?)"><\/i>$/.exec(html),
                        decoded;

                    harness.assertTrue(reference !== null, 'only a reference name reaches the parser');
                    decoded = Object.prototype.hasOwnProperty.call(NAMED, reference[1])
                        ? NAMED[reference[1]]
                        : '&' + reference[1];
                    this.firstChild = {
                        getAttribute: function () {
                            return decoded;
                        }
                    };
                }
            };
        }
    };
}

harness.test('the compiler frame receives the class candidates the element carries, without the markup', function () {
    var written = '',
        candidateClasses = '',
        frameDocument = {
            head: {appendChild: function () {}},
            body: {appendChild: function (element) { candidateClasses = element.className; }},
            createElement: function () { return {}; },
            open: function () {},
            write: function (html) { written += html; },
            close: function () {}
        },
        frame = {contentDocument: frameDocument, contentWindow: {}, style: {}},
        compiler = harness.loadStubbedModule('email-editor/tailwind-compiler.js', {
            jquery: {Deferred: createDeferred},
            'Hryvinskyi_EmailTemplateEditor/js/email-editor/tailwind/class-names':
                harness.loadPureModule('email-editor/tailwind/class-names.js'),
            'Hryvinskyi_EmailTemplateEditor/js/email-editor/tailwind/attribute-value':
                harness.loadPureModule('email-editor/tailwind/attribute-value.js')
        }, {
            document: {
                body: {appendChild: function () {}},
                implementation: {
                    createHTMLDocument: inertDocument
                },
                createElement: function (tag) {
                    return tag === 'textarea' ? textDecoder() : frame;
                }
            },
            window: {location: {origin: 'https://store.example'}},
            setTimeout: function () {}
        }),
        candidates;

    compiler.compile(
        '<td class="before:content-[\'x&copy=1\'] p&#45;4&#32;font-bold [&<span]:hidden" ' +
        'onclick="markPreview()">Sample text</td>'
    );
    candidates = candidateClasses.split(' ');

    harness.assertFalse(written.includes('markPreview()'), 'template event attributes stay out of the compiler frame');
    harness.assertTrue(candidates.includes('before:content-[\'x&copy=1\']'),
        'a legacy reference before an equals sign stays as the element carries it');
    harness.assertTrue(candidates.includes('p-4'), 'a numeric reference is decoded');
    harness.assertTrue(candidates.includes('font-bold'), 'an encoded space separates utilities');
});
