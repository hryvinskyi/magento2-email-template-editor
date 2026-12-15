/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

define([
    'jquery',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/tailwind/class-names',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/tailwind/attribute-value'
], function ($, classNames, attributeValue) {
    'use strict';

    /**
     * TailwindCSS CDN Compiler
     *
     * Runs the browser bundle against template class names in a hidden iframe.
     */
    return {
        /** @type {HTMLIFrameElement|null} */
        _iframe: null,

        /** @type {boolean} */
        _ready: false,

        /** @type {jQuery.Deferred|null} */
        _readyDeferred: null,

        /** @type {string} snapshot of the theme and class names last initialised with */
        _appliedThemeKey: '',

        /** @type {string} @theme CSS block awaiting (or driving) the current iframe */
        _themeCss: '',

        /** @type {boolean} true once the current iframe is known to have produced no usable output */
        _compileFailed: false,

        /** @type {number|null} handle of init()'s ready fallback timeout */
        _readyTimeout: null,

        /**
         * Extract runs currently polling the iframe.
         *
         * Two compiles for the same content share one iframe and therefore poll it side by
         * side, so runs are tracked individually rather than as a single handle.
         *
         * @type {Array<{deferred: jQuery.Deferred, interval: number|null}>}
         */
        _extractRuns: [],

        /**
         * The Tailwind v4 browser bundle the iframe loads, pinned to one release.
         *
         * The stylesheet it produces is stored with each override and sent to customers, so a
         * floating range would let a new upstream release change delivered emails with nothing
         * in this module changing. Moving to another release is a deliberate edit here.
         *
         * @type {string}
         */
        _CDN_SCRIPT_URL: 'https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4.3.3',

        /** @type {string} id of the <style> block this compiler writes the theme into */
        _THEME_STYLE_ID: 'ete-tw-theme',

        /** @type {number} cadence of the output poll, ms */
        _EXTRACT_POLL_MS: 80,

        /** @type {number} output polls before giving up (~1s at the poll cadence) */
        _EXTRACT_MAX_ATTEMPTS: 12,

        /** @type {number} output poll at which the structural failure check is evaluated */
        _EXTRACT_GRACE_TICK: 3,

        /**
         * Map of legacy JSON token sections to Tailwind v4 @theme namespace prefixes.
         * Used by setTheme() to auto-convert unmigrated stored themes on the fly.
         */
        _LEGACY_JSON_TO_V4_PREFIX: {
            colors: 'color',
            spacing: 'spacing',
            fontSize: 'text',
            fontFamily: 'font',
            fontWeight: 'font-weight',
            lineHeight: 'leading',
            letterSpacing: 'tracking',
            borderRadius: 'radius',
            boxShadow: 'shadow',
            opacity: 'opacity',
            maxWidth: 'container',
            zIndex: 'z'
        },

        /**
         * Convert a legacy JSON theme payload into a v4 @theme CSS block.
         *
         * @param {string} input
         * @returns {string} v4 @theme CSS, or the input unchanged when not legacy JSON
         * @private
         */
        _normalizeTheme: function (input) {
            var trimmed = (input || '').replace(/^\s+/, ''),
                data,
                tokens,
                section,
                prefix,
                bucket,
                name,
                lines = [];

            if (trimmed.charAt(0) !== '{') {
                return input;
            }

            try {
                data = JSON.parse(trimmed);
            } catch (e) {
                return input;
            }

            tokens = (data && data.tokens) || {};

            for (section in this._LEGACY_JSON_TO_V4_PREFIX) {
                if (!Object.prototype.hasOwnProperty.call(this._LEGACY_JSON_TO_V4_PREFIX, section)) {
                    continue;
                }

                bucket = tokens[section];
                if (!bucket || typeof bucket !== 'object') {
                    continue;
                }

                prefix = this._LEGACY_JSON_TO_V4_PREFIX[section];
                for (name in bucket) {
                    if (!Object.prototype.hasOwnProperty.call(bucket, name)) {
                        continue;
                    }
                    lines.push(
                        '  --' + prefix + '-' + String(name).replace(/[^a-zA-Z0-9_-]/g, '-') +
                        ': ' + String(bucket[name]).replace(/[;{}]/g, '') + ';'
                    );
                }
            }

            return lines.length ? '@theme {\n' + lines.join('\n') + '\n}' : '';
        },

        /**
         * Push the editor's theme into the compiler.
         *
         * The input is a Tailwind v4 CSS-first theme string (a `@theme { … }` block plus any
         * surrounding CSS). Legacy JSON themes from the pre-v4 storage shape are auto-
         * normalized to v4 CSS, so the editor renders correctly even before the storage
         * migration runs. The iframe is rebuilt on next compile() whenever the content
         * changes so Tailwind regenerates utility rules.
         *
         * @param {string} themeCss
         */
        setTheme: function (themeCss) {
            this._themeCss = this._normalizeTheme(themeCss == null ? '' : String(themeCss));
        },

        /**
         * Named character references already looked up, by name
         *
         * @type {Object<string, string|null>|null}
         */
        _namedReferences: null,

        /**
         * The text the browser gives a named character reference inside an attribute
         *
         * The browser's own table answers, read from an inert document that runs no script and
         * loads nothing. Only a run of letters and digits with an optional closing semicolon is
         * ever placed in the probe, so nothing else of the template is parsed as markup.
         *
         * @param {string} name reference name without its ampersand
         * @return {string|null} null for a name the browser does not know
         */
        _namedReference: function (name) {
            var probe,
                decoded;

            this._namedReferences = this._namedReferences || Object.create(null);

            if (!(name in this._namedReferences)) {
                decoded = null;

                if (/^[A-Za-z0-9]+;?$/.test(name)) {
                    probe = document.implementation.createHTMLDocument('').createElement('div');
                    probe.innerHTML = '<i title="&' + name + '"></i>';
                    decoded = probe.firstChild.getAttribute('title');
                    decoded = decoded === '&' + name ? null : decoded;
                }

                this._namedReferences[name] = decoded;
            }

            return this._namedReferences[name];
        },

        /**
         * Initialize the hidden iframe with TailwindCSS CDN
         *
         * @returns {jQuery.Deferred}
         */
        init: function () {
            if (this._readyDeferred) {
                return this._readyDeferred;
            }

            var self = this,
                deferred = $.Deferred(),
                themeCss = this._themeCss || '',
                classes = this._templateClasses || '',
                iframe,
                iframeDoc,
                theme,
                candidates,
                script;

            this._readyDeferred = deferred;
            this._appliedThemeKey = this._contentKey(themeCss, classes);
            // A fresh iframe is a fresh verdict, and this is the only place the verdict is
            // cleared. The ordering is load-bearing: compile() tears the old iframe down and
            // builds a new one, and the teardown settles whatever it abandons *before* this
            // runs - so an abandoned caller still sees that its empty string was an
            // abandonment rather than a template without utility classes, while the compile
            // that replaces it starts from a clean slate.
            this._compileFailed = false;

            iframe = this._iframe = document.createElement('iframe');
            // Tiny on-screen footprint with opacity:0 (instead of visibility:hidden) so the
            // browser doesn't throttle the v4 bundle's idle scheduler - hidden iframes can
            // skip requestIdleCallback ticks for many seconds, which is what was making
            // first-time compiles feel slow.
            iframe.style.cssText =
                'position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;border:none;opacity:0;pointer-events:none;';
            iframe.sandbox = 'allow-scripts allow-same-origin';
            document.body.appendChild(iframe);
            iframeDoc = iframe.contentDocument || iframe.contentWindow.document;

            // Tailwind can emit CSS URLs from class names and themes. Only the pinned script
            // and inline styles may load in this document, including during the first scan.
            iframeDoc.open();
            iframeDoc.write(
                '<!DOCTYPE html><html><head><meta http-equiv="Content-Security-Policy" ' +
                'content="default-src \'none\'; base-uri \'none\'; style-src \'unsafe-inline\'; script-src ' +
                this._CDN_SCRIPT_URL + '"></head><body></body></html>'
            );
            iframeDoc.close();

            theme = iframeDoc.createElement('style');
            theme.id = this._THEME_STYLE_ID;
            theme.type = 'text/tailwindcss';
            theme.textContent = themeCss;
            iframeDoc.head.appendChild(theme);

            // The bundle's first scan needs all candidates already present, including classes
            // from table fragments or attributes interleaved with template directives. They are
            // decoded as the class attribute they came from is, so each one names the class the
            // preview element carries, and set as a property, so no markup is ever parsed here.
            candidates = iframeDoc.createElement('div');
            candidates.hidden = true;
            candidates.className = attributeValue.decode(classes, this._namedReference.bind(this));
            iframeDoc.body.appendChild(candidates);

            script = iframeDoc.createElement('script');
            script.src = this._CDN_SCRIPT_URL;
            script.onload = markReady;
            script.onerror = function () {
                if (self._iframe !== iframe) {
                    return;
                }

                iframe.contentWindow._twLoadFailed = true;
                markReady();
            };
            this._readyTimeout = setTimeout(markReady, 5000);
            iframeDoc.head.appendChild(script);

            return deferred.promise();

            function markReady() {
                if (self._iframe !== iframe || self._ready) {
                    return;
                }

                self._clearReadyTimers();
                self._ready = true;
                deferred.resolve();
            }
        },

        /**
         * Stop init()'s fallback timeout when the bundle settles or the frame is discarded.
         *
         * @returns {void}
         * @private
         */
        _clearReadyTimers: function () {
            if (this._readyTimeout !== null) {
                clearTimeout(this._readyTimeout);
                this._readyTimeout = null;
            }
        },

        /**
         * Compile HTML content and return the extracted Tailwind CSS.
         *
         * The iframe is reused when the template's class names and theme CSS have not changed.
         *
         * Always resolves, and always with a string - '' when nothing could be generated. Use
         * hasCompileFailed() to tell an empty result that means "this template has no utility
         * classes" from one that means "nothing compiled it".
         *
         * @param {string} htmlContent
         * @returns {jQuery.Deferred} Resolves with the generated CSS string
         */
        compile: function (htmlContent) {
            var self = this,
                deferred = $.Deferred(),
                classes = classNames.collect(htmlContent || '').join(' '),
                desiredKey = this._contentKey(this._themeCss || '', classes);

            // Fast path: nothing changed since the last successful compile.
            if (this._ready && desiredKey === this._appliedThemeKey && typeof this._lastCss === 'string') {
                deferred.resolve(this._lastCss);

                return deferred.promise();
            }

            // Tear down and rebuild whenever either the theme or template content changed,
            // so v4 picks up new classes (`invert`, `!bg-primary`, ...) at script-load time.
            if (this._iframe && desiredKey !== this._appliedThemeKey) {
                this.destroy();
            }

            this._templateClasses = classes;

            this.init().done(function () {
                self._extractWithRetry(deferred);
            }).fail(function () {
                self._reportCompileFailure('the compiler iframe never became reachable');
                deferred.resolve('');
            });

            return deferred.promise();
        },

        /**
         * Whether the most recent compile produced no usable output.
         *
         * True when the browser bundle never ran - blocked, offline, or an unreachable host -
         * and true when a compile still in flight was abandoned because the iframe was rebuilt
         * underneath it. In both cases compile() still resolves with an empty string, so this
         * is the only way to tell "there was nothing to compile" from "nothing compiled it",
         * and a caller that persists the result should refuse to overwrite a good stored value
         * with an empty one while this is true.
         *
         * Failure is a property of the iframe and its script, not of an individual compile
         * call, which is why it is asked of the compiler rather than carried by the promise:
         * the resolved value stays a plain CSS string, so no existing caller has to change.
         *
         * @returns {boolean}
         */
        hasCompileFailed: function () {
            return this._compileFailed;
        },

        /**
         * Whether the iframe reported that the Tailwind bundle failed to load.
         *
         * The script element reports failures from network errors and content security policy.
         *
         * @returns {boolean}
         * @private
         */
        _bundleLoadErrored: function () {
            try {
                return !!(this._iframe &&
                    this._iframe.contentWindow &&
                    this._iframe.contentWindow._twLoadFailed);
            } catch (e) {
                return false;
            }
        },

        /**
         * Whether the bundle has appended no stylesheet of its own.
         *
         * The bundle's one observable side effect is that it creates a <style> element of its
         * own and appends it; the theme input carries an id and is excluded here.
         *
         * The CSS text is deliberately not consulted. A theme may itself contain a nested
         * `@layer`, which reads exactly like compiled output, so a content-based test would
         * report success on precisely the themes most likely to be in use.
         *
         * @param {Document} iframeDoc
         * @returns {boolean}
         * @private
         */
        _bundleStyleMissing: function (iframeDoc) {
            return this._bundleStyles(iframeDoc).length === 0;
        },

        /**
         * The <style> elements the bundle appended, and nothing else
         *
         * The theme block is an input to the bundle and is excluded from output.
         *
         * @param {Document} iframeDoc
         * @returns {Array<HTMLStyleElement>}
         * @private
         */
        _bundleStyles: function (iframeDoc) {
            var styles = iframeDoc.querySelectorAll('style'),
                found = [],
                i;

            for (i = 0; i < styles.length; i++) {
                if (styles[i].id !== this._THEME_STYLE_ID) {
                    found.push(styles[i]);
                }
            }

            return found;
        },

        /**
         * Record that the current iframe produced no usable output, and say so once.
         *
         * Only the first report against a given iframe is logged, and the flag is cleared when
         * a new iframe is built, so a lasting outage warns once per compile instead of once per
         * poll. No user-facing message is raised from here: a preview that renders unstyled is
         * already visible, and messaging belongs to the component that owns the screen.
         *
         * @param {string} reason What was observed
         * @returns {void}
         * @private
         */
        _reportCompileFailure: function (reason) {
            var alreadyReported = this._compileFailed;

            this._compileFailed = true;

            if (!alreadyReported && window.console && typeof window.console.warn === 'function') {
                window.console.warn(
                    'TailwindCSS compile produced no output: ' + reason + '. The browser bundle at ' +
                    this._CDN_SCRIPT_URL + ' did not run - check that the host is reachable and ' +
                    'permitted by the admin content security policy. Utility classes will be missing ' +
                    'from the preview and from any CSS stored for this template.'
                );
            }
        },

        /**
         * Poll the iframe for Tailwind output and resolve once utility rules appear.
         *
         * v4's first output frame can race the ready signal: the bundle marks itself
         * ready immediately but may take another tick to write compiled CSS into the
         * document. Polling avoids both the false-empty extract and a worst-case fixed
         * sleep that's longer than necessary.
         *
         * A script load error settles immediately. The stylesheet must appear by the grace
         * tick so a bundle that loads but cannot generate output fails before polling expires.
         *
         * Exhaustion itself is deliberately *not* treated as failure: after a full budget with
         * the bundle present, an empty extract is genuinely ambiguous, and claiming failure
         * there would freeze the stored CSS of a template that really has no utility classes.
         *
         * @param {jQuery.Deferred} deferred Resolved with the extracted CSS, or '' if there is none
         * @returns {void}
         * @private
         */
        _extractWithRetry: function (deferred) {
            var self = this,
                started = 0,
                run = {deferred: deferred, interval: null};

            this._extractRuns.push(run);

            if (this._bundleLoadErrored()) {
                this._reportCompileFailure('the bundle script reported a load error');
                this._settleExtractRun(run, '');

                return;
            }

            run.interval = setInterval(function () {
                started++;

                try {
                    var iframeDoc = self._iframe.contentDocument || self._iframe.contentWindow.document,
                        css,
                        hasUtilities;

                    if (self._bundleLoadErrored()) {
                        self._reportCompileFailure('the bundle script reported a load error');
                        self._settleExtractRun(run, '');

                        return;
                    }

                    if (started === self._EXTRACT_GRACE_TICK && self._bundleStyleMissing(iframeDoc)) {
                        self._reportCompileFailure('the bundle appended no stylesheet of its own');
                        self._settleExtractRun(run, '');

                        return;
                    }

                    css = self._extractCss(iframeDoc);
                    hasUtilities = css && (
                        css.indexOf('@layer utilities') !== -1 ||
                        css.indexOf('@layer') !== -1 ||
                        /\.[\w\\!-]+\s*\{/.test(css)
                    );

                    if (hasUtilities || started >= self._EXTRACT_MAX_ATTEMPTS) {
                        self._lastCss = css || '';
                        self._settleExtractRun(run, self._lastCss);
                    }
                } catch (e) {
                    self._reportCompileFailure('the compiler iframe became unreadable');
                    self._settleExtractRun(run, '');
                }
            }, this._EXTRACT_POLL_MS);
        },

        /**
         * Stop one extract run's polling, forget it, and hand its caller the CSS it produced.
         *
         * Runs are settled by identity because several can poll the same iframe at once -
         * otherwise one run would clear another's timer and resolve another caller's promise
         * while its own was left pending forever.
         *
         * The last known-good CSS is not touched here on the failure paths: leaving it unset
         * keeps compile()'s fast path from handing out an empty result as though it were a
         * successful compile of the same content.
         *
         * @param {{deferred: jQuery.Deferred, interval: number|null}} run
         * @param {string} css CSS to resolve with, '' when the compile produced none
         * @returns {void}
         * @private
         */
        _settleExtractRun: function (run, css) {
            var index = this._extractRuns.indexOf(run);

            if (run.interval !== null) {
                clearInterval(run.interval);
                run.interval = null;
            }

            if (index !== -1) {
                this._extractRuns.splice(index, 1);
            }

            run.deferred.resolve(css);
        },

        /**
         * Identify what an iframe was built from, so an unchanged compile can reuse it
         *
         * @param {string} themeCss
         * @param {string} classes
         * @returns {string}
         * @private
         */
        _contentKey: function (themeCss, classes) {
            return JSON.stringify([themeCss, classes]);
        },

        /**
         * Extract the generated Tailwind CSS from the iframe document
         *
         * Only what the bundle wrote counts. Reading every <style> that looked like Tailwind
         * would pick up the raw theme when it has a nested `@layer`, settling the output poll
         * before the bundle had produced anything.
         *
         * @param {Document} iframeDoc
         * @returns {string}
         * @private
         */
        _extractCss: function (iframeDoc) {
            var styles = this._bundleStyles(iframeDoc),
                css = '',
                i;

            for (i = 0; i < styles.length; i++) {
                css += (styles[i].textContent || '') + '\n';
            }

            return css.trim();
        },

        /**
         * Destroy the iframe, stop its timers and settle everything still waiting on it.
         *
         * This runs from compile() on changes to the theme or class names, not only when the editor closes,
         * so abandoning a caller here is routine. Two rules follow from that.
         *
         * Every timer must be cleared: they close over the compiler, not over one document, so
         * a survivor would go on to poll the iframe that replaced this one and write its
         * partially generated stylesheet into the shared cache, which the fast path would then
         * hand out indefinitely.
         *
         * And every pending promise must be settled, because the poll that was cleared is the
         * only thing that would ever have resolved it - a caller left waiting waits forever,
         * and a preview keeps its loading overlay up until its own request completes. The
         * failure flag is raised before anything is settled: those handlers run synchronously
         * from here, and the empty string an abandoned caller receives is not a template
         * without utility classes.
         */
        destroy: function () {
            var pendingReady = this._readyDeferred,
                abandoned = this._extractRuns,
                i;

            this._clearReadyTimers();

            if (this._iframe && this._iframe.parentNode) {
                this._iframe.parentNode.removeChild(this._iframe);
            }

            this._iframe = null;
            this._ready = false;
            this._readyDeferred = null;
            this._appliedThemeKey = '';
            this._lastCss = null;
            this._extractRuns = [];

            if (abandoned.length || (pendingReady && pendingReady.state() === 'pending')) {
                this._compileFailed = true;
            }

            for (i = 0; i < abandoned.length; i++) {
                this._settleExtractRun(abandoned[i], '');
            }

            if (pendingReady && pendingReady.state() === 'pending') {
                pendingReady.reject();
            }
        }
    };
});
