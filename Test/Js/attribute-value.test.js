/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The text a browser stores for a quoted attribute value.
 *
 * Inside an attribute the HTML parser decodes character references by rules of its own: a named
 * reference written without its semicolon is left as written when an equals sign or a letter or
 * digit follows it. A class candidate decoded any other way names a class the element does not
 * carry, and the stylesheet compiled for it matches nothing in the email.
 *
 * The named references here are a stand-in for the browser's table; the rules around them are the
 * module's own.
 */
var harness = require('./harness'),
    test = harness.test,
    assertSame = harness.assertSame,
    attributeValue = harness.loadPureModule('email-editor/tailwind/attribute-value.js'),
    NAMED = {copy: '©', 'copy;': '©', 'amp;': '&', 'not;': '¬', not: '¬'};

/**
 * The browser's answer for a named reference, as the stand-in table holds it
 *
 * @param {string} name
 * @return {string|null}
 */
function named(name) {
    return Object.prototype.hasOwnProperty.call(NAMED, name) ? NAMED[name] : null;
}

[
    ['a legacy reference followed by an equals sign stays as written', "before:content-['x&copy=1']",
        "before:content-['x&copy=1']"],
    ['a legacy reference followed by a letter stays as written', 'a&notin', 'a&notin'],
    ['a legacy reference followed by anything else is decoded', '&copy-1', '©-1'],
    ['a reference closed by its semicolon is decoded whatever follows', '&copy;=1', '©=1'],
    ['a name the browser does not know stays as written', '&nosuch;', '&nosuch;'],
    ['a numeric reference is decoded with or without its semicolon', 'p&#45;4&#x2d;x', 'p-4-x'],
    ['a code point the legacy encoding table replaces is replaced', '&#128;', '€'],
    ['a code point the legacy encoding table leaves alone is kept', '&#129;', '\u0081'],
    ['a null code point becomes the replacement character', '&#0;', '�'],
    ['a surrogate code point becomes the replacement character', '&#xD800;', '�'],
    ['a code point beyond Unicode becomes the replacement character', '&#x110000;', '�'],
    ['an ampersand that starts no reference stays as written', '[&_p]:m-0 &#x; &', '[&_p]:m-0 &#x; &']
].forEach(function (row) {
    test(row[0], function () {
        assertSame(attributeValue.decode(row[1], named), row[2], 'decoded value');
    });
});
