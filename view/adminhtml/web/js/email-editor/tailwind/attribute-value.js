/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The text a browser stores for an attribute value written in a template.
 *
 * Single charter: decode the character references of an attribute value the way the HTML parser
 * does inside an attribute, so that a class name read from template source is the class name the
 * element carries. Inside an attribute a named reference written without its semicolon is left as
 * written when an equals sign or a letter or digit follows it - `&copy=1` stays `&copy=1` there,
 * while in element text it would become `©=1`.
 *
 * The table of named references belongs to the browser, so it is asked for rather than copied
 * here: `named` answers the text a reference name stands for, or null for a name it does not know.
 * It is only ever asked about a run of letters and digits, with or without a closing semicolon.
 */
define([], function () {
    'use strict';

    /**
     * What the parser puts in place of a numeric reference to 0x80-0x9F, where the table differs
     *
     * @type {Object<number, number>}
     */
    var LEGACY_ENCODING = {
            0x80: 0x20AC, 0x82: 0x201A, 0x83: 0x0192, 0x84: 0x201E, 0x85: 0x2026, 0x86: 0x2020,
            0x87: 0x2021, 0x88: 0x02C6, 0x89: 0x2030, 0x8A: 0x0160, 0x8B: 0x2039, 0x8C: 0x0152,
            0x8E: 0x017D, 0x91: 0x2018, 0x92: 0x2019, 0x93: 0x201C, 0x94: 0x201D, 0x95: 0x2022,
            0x96: 0x2013, 0x97: 0x2014, 0x98: 0x02DC, 0x99: 0x2122, 0x9A: 0x0161, 0x9B: 0x203A,
            0x9C: 0x0153, 0x9E: 0x017E, 0x9F: 0x0178
        },

        /**
         * The highest code point; a reference to anything above it stands for U+FFFD
         *
         * @type {number}
         */
        MAX_CODE_POINT = 0x10FFFF,

        REPLACEMENT = '�';

    /**
     * The character a numeric reference stands for
     *
     * @param {number} code
     * @return {string}
     */
    function fromNumber(code) {
        if (code === 0 || code > MAX_CODE_POINT || (code >= 0xD800 && code <= 0xDFFF)) {
            return REPLACEMENT;
        }

        return String.fromCodePoint(Object.prototype.hasOwnProperty.call(LEGACY_ENCODING, code)
            ? LEGACY_ENCODING[code]
            : code);
    }

    /**
     * Read the numeric reference whose `&#` is at `start`
     *
     * @param {string} value
     * @param {number} start
     * @return {{text: string, end: number}|null} null when no digit follows, which is no reference
     */
    function numeric(value, start) {
        var hex = value[start + 2] === 'x' || value[start + 2] === 'X',
            digits = hex ? /^[0-9A-Fa-f]+/ : /^[0-9]+/,
            from = start + (hex ? 3 : 2),
            run = digits.exec(value.slice(from)),
            code = 0,
            index,
            end;

        if (run === null) {
            return null;
        }

        for (index = 0; index < run[0].length && code <= MAX_CODE_POINT; index++) {
            code = code * (hex ? 16 : 10) + parseInt(run[0][index], 16);
        }

        end = from + run[0].length;

        return {text: fromNumber(code), end: value[end] === ';' ? end + 1 : end};
    }

    /**
     * Read the named reference whose `&` is at `start`, by the rules for attribute values
     *
     * The longest name the browser knows wins. Without its semicolon it is kept as written when
     * an equals sign, a letter or a digit comes next.
     *
     * @param {string} value
     * @param {number} start
     * @param {function(string): (string|null)} named
     * @return {{text: string, end: number}|null} null when nothing is decoded
     */
    function namedReference(value, start, named) {
        var run = /^[A-Za-z0-9]+/.exec(value.slice(start + 1)),
            name,
            length,
            text,
            next;

        if (run === null) {
            return null;
        }

        name = run[0] + (value[start + 1 + run[0].length] === ';' ? ';' : '');

        for (length = name.length; length > 0; length--) {
            text = named(name.slice(0, length));

            if (text !== null) {
                next = value[start + 1 + length] || '';

                if (name[length - 1] !== ';' && /[=A-Za-z0-9]/.test(next)) {
                    return null;
                }

                return {text: text, end: start + 1 + length};
            }
        }

        return null;
    }

    return {
        /**
         * The value the browser stores for this attribute text
         *
         * @param {string} value attribute value as written, quotes removed
         * @param {function(string): (string|null)} named the browser's named references
         * @return {string}
         */
        decode: function (value, named) {
            var decoded = '',
                position = 0,
                ampersand,
                reference;

            while ((ampersand = value.indexOf('&', position)) !== -1) {
                reference = value[ampersand + 1] === '#'
                    ? numeric(value, ampersand)
                    : namedReference(value, ampersand, named);

                if (reference === null) {
                    decoded += value.slice(position, ampersand + 1);
                    position = ampersand + 1;
                } else {
                    decoded += value.slice(position, ampersand) + reference.text;
                    position = reference.end;
                }
            }

            return decoded + value.slice(position);
        }
    };
});
