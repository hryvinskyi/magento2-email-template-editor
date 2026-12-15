/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

define([], function () {
    'use strict';

    function create(readContext, reportSubscriberError) {
        var revision = 0,
            previewRevision = 0,
            load = 0,
            phase = 'ready',
            subscribers = new Set();

        function snapshot() {
            var context = readContext();

            return Object.freeze(Object.assign(context, {
                revision: revision,
                loading: phase === 'loading' || phase === 'queued',
                ready: phase === 'ready' && !!context.templateIdentifier
            }));
        }

        function change(affectsPreview) {
            var context;

            revision++;
            if (affectsPreview !== false) {
                previewRevision++;
            }
            context = snapshot();
            subscribers.forEach(function (subscription) {
                try {
                    subscription(context);
                } catch (error) {
                    reportSubscriberError(error);
                }
            });
        }

        return {
            snapshot: snapshot,
            change: change,
            previewRevision: function () {
                return previewRevision;
            },
            generation: function () {
                return load;
            },
            canSelect: function () {
                return phase === 'ready' || phase === 'failed';
            },
            queueLoad: function () {
                phase = 'queued';
                change();
            },
            beginLoad: function () {
                phase = 'loading';
                load++;
                change();

                return load;
            },
            finishLoad: function (success) {
                phase = success ? 'ready' : 'failed';
                change();
            },
            subscribe: function (listener) {
                var deliver = function (context) {
                    listener(context);
                };

                subscribers.add(deliver);

                return {dispose: function () {
                    subscribers.delete(deliver);
                }};
            },
            dispose: function () {
                load++;
                phase = 'disposed';
                subscribers.clear();
            }
        };
    }

    return {create: create};
});
