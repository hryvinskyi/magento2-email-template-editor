/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

define([
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/panel-operation'
], function (operation) {
    'use strict';

    function summarizeTemplates(groups) {
        return Object.values(groups).filter(Array.isArray).flat().filter(function (row) {
            return row && typeof row.id === 'string';
        }).map(function (row) {
            var overrides = row.overrides && typeof row.overrides === 'object' ? Object.values(row.overrides) : [];

            return {
                id: row.id,
                label: typeof row.label === 'string' ? row.label : row.id,
                module: typeof row.module === 'string' ? row.module : '',
                overrides: overrides.filter(Boolean).map(function (override) {
                    var summary = {};

                    if (typeof override.status === 'string') {
                        summary.status = override.status;
                    }
                    if (typeof override.source === 'string') {
                        summary.source = override.source;
                    }

                    return summary;
                })
            };
        });
    }

    function create(state, editor) {
        function syncResult(status, details) {
            return operation.result(status, state.snapshot(), details);
        }

        function settle(status, details) {
            var reply = operation.create(editor.defer(), state.snapshot);

            reply.finish(status, details);

            return reply.promise;
        }

        function request(revision, send, project, allowSelection) {
            var reply = operation.create(editor.defer(), state.snapshot),
                refusal = check();

            function check() {
                return operation.guard(state.snapshot(), revision, false, allowSelection && state.canSelect());
            }

            if (refusal) {
                reply.finish(refusal);

                return reply.promise;
            }

            send().done(function (response) {
                var stale = check(),
                    details = !stale && response && response.success === true ? project(response) : null;

                reply.finish(stale || (details ? 'success' : 'failure'), details);
            }).fail(function (xhr, status) {
                reply.finish(check() || operation.transportStatus(status));
            });

            return reply.promise;
        }

        return Object.freeze({
            getContext: state.snapshot,
            subscribe: state.subscribe,
            readBuffers: function (revision) {
                var refusal = operation.guard(state.snapshot(), revision, false);

                return refusal ? syncResult(refusal) : syncResult('success', {buffers: editor.readBuffers()});
            },
            writeBuffers: function (patch, revision) {
                var refusal = operation.guard(state.snapshot(), revision, true) ||
                    (editor.isDestructiveBusy() ? 'busy' : null);

                if (refusal) {
                    return syncResult(refusal);
                }

                if (!patch || typeof patch !== 'object' || Object.keys(patch).some(function (key) {
                    return ['content', 'subject', 'customCss'].indexOf(key) === -1 || typeof patch[key] !== 'string';
                })) {
                    return syncResult('invalid');
                }

                return syncResult('success', {buffers: editor.writeBuffers(patch)});
            },
            editWorkingDraft: function (revision) {
                return editor.navigate(state.snapshot().templateIdentifier, revision, true);
            },
            selectTemplate: function (identifier, revision) {
                return editor.navigate(identifier, revision, false);
            },
            listVariables: function (revision) {
                return request(revision, editor.loadVariables, function (response) {
                    return Array.isArray(response.groups) ? {groups: response.groups} : null;
                });
            },
            listTemplates: function (revision) {
                return request(revision, editor.loadTemplates, function (response) {
                    var groups = response.templates;

                    if (!groups || typeof groups !== 'object') {
                        return null;
                    }

                    return {templates: summarizeTemplates(groups)};
                }, true);
            },
            getDefaultSource: function (revision) {
                var refusal = operation.guard(state.snapshot(), revision, false);

                return refusal ? settle(refusal) : settle('success', {source: editor.defaultSource()});
            },
            preview: function (revision) {
                var refusal = operation.guard(state.snapshot(), revision, false);

                return refusal ? settle(refusal) : editor.preview(revision);
            },
            save: function (revision, signal) {
                var refusal = operation.guard(state.snapshot(), revision, true);

                return refusal ? settle(refusal) : editor.save(revision, signal);
            }
        });
    }

    return {create: create};
});
