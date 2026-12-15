/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

define([
    'uiComponent',
    'ko',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/parent-resolver'
], function (Component, ko, parentResolver) {
    'use strict';

    var PREVIEW_POLICY = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; " +
        "form-action 'none'; base-uri 'none'";

    return Component.extend({
        defaults: {
            template: 'Hryvinskyi_EmailTemplateEditor/email-editor/preview-panel',
            isMobile: false,
            isLoading: false,
            content: '',
            tracks: {
                isMobile: true,
                isLoading: true,
                content: true
            }
        },

        /**
         * Set viewport to desktop mode.
         */
        setDesktop: function () {
            this.isMobile = false;
        },

        /**
         * Set viewport to mobile mode.
         */
        setMobile: function () {
            this.isMobile = true;
        },

        /**
         * Show the loading overlay.
         */
        showLoading: function () {
            this.isLoading = true;
        },

        /**
         * Hide the loading overlay.
         */
        hideLoading: function () {
            this.isLoading = false;
        },

        /**
         * Set the preview HTML content.
         *
         * @param {string} html
         */
        setContent: function (html) {
            if (typeof html !== 'string' || html === '') {
                this.content = '';

                return;
            }

            // Parse without a browsing context, then install the policy before the email's
            // markup reaches the preview frame. The email may contain resolved sample data.
            var preview = document.implementation.createHTMLDocument(''),
                policy = preview.createElement('meta');

            preview.documentElement.innerHTML = html;
            preview.querySelectorAll('base, link, meta[http-equiv]').forEach(function (element) {
                element.remove();
            });
            // Fetch directives have no effect on navigation inside the frame by clicking a link.
            preview.querySelectorAll('a, area').forEach(function (link) {
                link.removeAttribute('href');
                link.removeAttribute('xlink:href');
                link.removeAttribute('ping');
            });

            policy.httpEquiv = 'Content-Security-Policy';
            policy.content = PREVIEW_POLICY;
            preview.head.prepend(policy);
            this.content = '<!DOCTYPE html>' + preview.documentElement.outerHTML;
        },

        /**
         * Trigger the parent component's renderPreview method if available.
         */
        refresh: function () {
            parentResolver.resolve(this, function (parent) {
                if (typeof parent.renderPreview === 'function') {
                    parent.renderPreview();
                }
            });
        },

        /**
         * Open the send test email dialog via the parent component.
         */
        sendTestEmail: function () {
            parentResolver.resolve(this, function (parent) {
                if (typeof parent.openSendTestEmailDialog === 'function') {
                    parent.openSendTestEmailDialog();
                }
            });
        }
    });
});
