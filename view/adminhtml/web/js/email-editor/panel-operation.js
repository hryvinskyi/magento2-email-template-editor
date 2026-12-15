/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

define([], function () {
    'use strict';

    function result(status, context, details) {
        return Object.assign({success: status === 'success', status: status, context: context}, details);
    }

    function guard(context, revision, writable, allowUnloaded) {
        if (context.revision !== revision) {
            return 'superseded';
        }

        if (!context.ready && !allowUnloaded) {
            return 'not_ready';
        }

        return writable && context.readOnly ? 'read_only' : null;
    }

    function transportStatus(status) {
        return {abort: 'cancelled', timeout: 'timeout'}[status] || 'failure';
    }

    function create(deferred, snapshot, cleanup) {
        var pending = true;

        return {
            promise: deferred.promise(),
            pending: function () {
                return pending;
            },
            finish: function (status, details) {
                if (!pending) {
                    return;
                }

                pending = false;
                if (cleanup) {
                    cleanup();
                }
                deferred.resolve(result(status, snapshot(), details));
            }
        };
    }

    return {create: create, guard: guard, result: result, transportStatus: transportStatus};
});
