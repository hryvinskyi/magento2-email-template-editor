/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

define([
    'uiComponent',
    'ko',
    'jquery',
    'uiRegistry',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/tailwind-compiler',
    'Magento_Ui/js/modal/alert',
    'mage/translate',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/tailwind/compile-wait',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/custom-data-skeleton',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/draft-payload',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/html-text',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/panel-state',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/panel-operation',
    'Hryvinskyi_EmailTemplateEditor/js/email-editor/editor-panels'
], function (
    Component,
    ko,
    $,
    registry,
    tailwindCompiler,
    uiAlert,
    $t,
    compileWait,
    customDataSkeleton,
    draftPayload,
    htmlText,
    panelState,
    panelOperation,
    editorPanels
) {
    'use strict';

    var menuActions = new Map([
        ['previewInNewTab', 'previewInNewTab'],
        ['openVersionHistory', 'openVersionHistory'],
        ['deleteDraft', 'discardDraft'],
        ['resetTemplate', 'resetTemplate']
    ]);

    return Component.extend({
        defaults: {
            template: 'Hryvinskyi_EmailTemplateEditor/email-editor/email-editor',
            urls: {},
            formKey: '',
            storeId: 0,
            stores: [],
            selectedTemplate: '',
            selectedLegacyId: null,
            isEnabled: true
        },

        /** @type {number|null} */
        _previewDebounceTimer: null,

        /** @type {number|null} */
        _entitySearchTimer: null,

        /** @type {jQuery.jqXHR|null} Entity search request currently in flight, if any */
        _entitySearchXhr: null,

        /** @type {number|null} Timer that delays revealing the busy indicator */
        _busyIndicatorTimer: null,

        /** @type {number|null} Timer that hides the editor-panel scrollbar again after scrolling */
        _panelLeftScrollTimer: null,

        /**
         * Milliseconds a request must stay in flight before the busy indicator is shown.
         *
         * Short enough that a genuinely slow round trip is reported long before the user
         * starts wondering, long enough that the fast majority of requests never make the
         * toolbar flash. Judgement, not a measurement.
         *
         * @type {number}
         */
        _busyIndicatorDelay: 200,

        /** @type {string} */
        _lastTailwindCss: '',

        /** @type {string|null} Theme+content the remembered compile was asked for, null before the first one */
        _compileKey: null,

        /** @type {jQuery.Promise|null} The compile started for `_compileKey` */
        _compilePromise: null,

        /**
         * The template content `_lastTailwindCss` was compiled for, null when no compile has
         * answered since the template was loaded.
         *
         * The stylesheet restored from the stored override is deliberately not counted: it was
         * produced by whichever compiler stored it, possibly one that missed classes, so only a
         * compile run here may vouch for the content it is saved beside.
         *
         * @type {string|null}
         */
        _tailwindCssContent: null,

        /**
         * Milliseconds a persisting action waits before saying the Tailwind compile is slow.
         *
         * A warm compile costs a few hundred milliseconds, so this is reached only when the
         * bundle is still loading or the compiler is wedged. The action keeps waiting; the
         * status bar only tells the user why nothing has happened yet.
         *
         * @type {number}
         */
        _compileWaitTimeout: 2000,

        /**
         * Milliseconds after which a persisting action gives up on the Tailwind compile.
         *
         * Past the compiler's own bounds - its ready fallback and its output polling settle
         * every compile within a few seconds - so this is reached only by a compile that will
         * never answer. Giving up stores nothing and leaves the draft dirty: going ahead would
         * store the stylesheet of an earlier revision beside this content and report it clean.
         *
         * @type {number}
         */
        _compileGiveUpTimeout: 15000,

        /** @type {Object} */
        _providerEntitySelectionMap: {},

        /** @type {string|null} */
        _currentEntityId: null,

        /** @type {number|null} */
        _currentOverrideStoreId: null,

        /** @type {string|null} */
        _customDataIdentifier: null,

        /** @type {boolean} */
        _suppressChangeEvents: false,

        /** @type {boolean} True while a draft-save request is on its way to the server */
        _saveDraftInFlight: false,

        /** @type {boolean} Whether the current selection's template buffers have arrived. */
        _hasLoadedBuffers: true,

        /** @type {Array<jQuery.jqXHR>} */
        _pendingRequests: [],

        /** @type {number} Deadline for editor panel requests in milliseconds. */
        _operationRequestTimeout: 30000,

        /** @type {number} Monotonic generation guarding entity search results against stale responses */
        _entitySearchToken: 0,

        /** @type {string} */
        _storeStorageKey: 'hryvinskyi_email_editor_store_id',

        /**
         * Initialize the email editor orchestrator, create observables,
         * child components, subscriptions, and load initial data.
         *
         * @return {Object}
         */
        initialize: function () {
            this._super();
            this._pendingRequests = [];
            this._confirmedRequests = new Set();

            this.observe([
                'isInitialLoading',
                'busyCount',
                'busyIndicatorArmed',
                'currentTemplateId',
                'currentTemplateStatus',
                'hasDraft',
                'hasPublished',
                'isOverrideActive',
                'subject',
                'statusText',
                'statusCssClass',
                'statusBarText',
                'showDraftBadge',
                'showDraftActions',
                'showScheduleBadge',
                'showExpiredBadge',
                'publicationWindow',
                'publicationActiveTo',
                'tailwindCssOutput',
                'showCustomData',
                'selectedProvider',
                'providers',
                'dataSourceLabel',
                'showEntitySearch',
                'entitySearchQuery',
                'entityResults',
                'selectedEntityId',
                'sidebarCollapsed',
                'templateCollapsed',
                'cssCollapsed',
                'themeCollapsed',
                'tailwindCollapsed',
                'scheduleCollapsed',
                'customDataCollapsed',
                'storeId',
                'showEditScheduleModal',
                'editScheduleFrom',
                'editScheduleTo',
                'editScheduleOverrideLabel',
                'viewingDefault',
                'isLegacySeed',
                'legacyLabel'
            ]);

            this.isInitialLoading(true);
            this.busyCount(0);
            this.busyIndicatorArmed(false);
            this.currentTemplateId('');
            this.currentTemplateStatus('');
            this.hasDraft(false);
            this.hasPublished(false);
            this.isOverrideActive(true);
            this.subject('');
            this.statusText('READY');
            this.statusCssClass('ete-status ete-status-ready');
            this.statusBarText('Editor initialized');
            this.showDraftBadge(false);
            this.showDraftActions(false);
            this.showScheduleBadge(false);
            this.showExpiredBadge(false);
            this.publicationWindow(null);
            this.publicationActiveTo('');
            this.tailwindCssOutput('No Tailwind CSS generated yet.');
            this.showCustomData(false);
            this.selectedProvider('mock');
            this.providers([]);
            this.dataSourceLabel('Data Source');
            this.showEntitySearch(false);
            this.entitySearchQuery('');
            this.entityResults([]);
            this.selectedEntityId('');
            this.sidebarCollapsed(false);
            this.templateCollapsed(false);
            this.cssCollapsed(true);
            this.themeCollapsed(true);
            this.tailwindCollapsed(true);
            this.scheduleCollapsed(true);
            this.customDataCollapsed(false);
            this.showEditScheduleModal(false);
            this.editScheduleFrom('');
            this.editScheduleTo('');
            this.editScheduleOverrideLabel('');
            this.viewingDefault(false);
            this.isLegacySeed(false);
            this.legacyLabel('');

            // Editing is locked while the published version is shown alongside an
            // existing working draft: edits here would otherwise fork into and overwrite
            // that draft, so the editor is switched to read-only until the user returns
            // to the draft via "Back to draft".
            var self = this;

            this.isReadOnly = ko.computed(this._isReadOnlyVersion, this);

            this.isReadOnly.subscribe(function () {
                self.applyReadOnlyState();
            });

            // "Is anything in flight" is derived from the number of tracked requests, never
            // toggled per call site: a request finishing while others are still running must
            // not be able to switch the indicator off while work continues.
            this.isBusy = ko.computed(function () {
                return self.busyCount() > 0;
            });

            this.isBusy.subscribe(function (busy) {
                self._updateBusyIndicator(busy);
            });

            // The full-screen overlay already speaks for the very first load, so the toolbar
            // stays quiet until it is gone rather than saying the same thing twice.
            this.showBusyIndicator = ko.computed(function () {
                return self.busyIndicatorArmed() && !self.isInitialLoading();
            });

            this._editScheduleEntityId = null;

            this.observe([
                'confirmModalVisible',
                'confirmModalTitle',
                'confirmModalMessage',
                'confirmModalDetail',
                'confirmModalAction',
                'confirmModalType',
                'confirmModalNotice',
                'sendTestEmailVisible',
                'sendTestEmailAddress',
                'sendTestEmailFeedback',
                'sendTestEmailHasError',
                'sendTestEmailSending'
            ]);

            this.sendTestEmailVisible(false);
            this.sendTestEmailAddress('');
            this.sendTestEmailFeedback('');
            this.sendTestEmailHasError(false);
            this.sendTestEmailSending(false);

            this.confirmModalVisible(false);
            this.confirmModalTitle('');
            this.confirmModalMessage('');
            this.confirmModalDetail('');
            this.confirmModalAction('');
            this.confirmModalType('danger');
            this.confirmModalNotice('');
            this._confirmCallback = null;

            this._restoreStoreId();
            this._initSubscriptions();
            this._initKeyboardShortcuts();
            this._loadInitialData();

            return this;
        },

        /**
         * Subscribe to child component events and observable changes
         * to wire up inter-component communication.
         */
        _initSubscriptions: function () {
            var self = this;

            registry.get(this.name + '.templateSidebar', function (sidebar) {
                self.templateSidebar = sidebar;

                sidebar.on('templateSelect', function (identifier) {
                    self._queueSidebarSelection(identifier, null, null, true);
                });

                sidebar.on('overrideSelect', function (data) {
                    if (data.override.source === 'legacy') {
                        self._queueSidebarSelection(
                            data.template.id,
                            null,
                            parseInt(data.override.legacy_id, 10),
                            false
                        );

                        return;
                    }

                    self._queueSidebarSelection(
                        data.template.id,
                        data.override.entity_id,
                        null,
                        false
                    );
                });

                sidebar.on('createDraft', function (identifier) {
                    self.createNewDraft(identifier);
                });

                sidebar.on('editSchedule', function (data) {
                    self.openEditScheduleModal(data.override, data.template);
                });

                sidebar.on('confirmAction', function (params) {
                    self.showConfirm(params);
                });
            });

            registry.get(this.name + '.templateEditor', function (editor) {
                self.templateEditor = editor;

                editor.on('contentChange', function () {
                    self.onContentChange();
                });

                // Sync the editor with the current read-only state in case it
                // finished wiring up after the state was already set.
                self.applyReadOnlyState();
            });

            registry.get(this.name + '.customCssEditor', function (cssEditor) {
                self.customCssEditor = cssEditor;
                self.applyReadOnlyState();

                self.cssCollapsed.subscribe(function (collapsed) {
                    if (!collapsed) {
                        setTimeout(function () {
                            cssEditor.refresh();
                        }, 50);
                    }
                });
            });

            registry.get(this.name + '.customDataEditor', function (dataEditor) {
                self.customDataEditor = dataEditor;

                dataEditor.on('customDataChange', function () {
                    self.onCustomDataChange();
                });

                self.showCustomData.subscribe(function (visible) {
                    if (visible) {
                        setTimeout(function () {
                            dataEditor.refresh();
                        }, 50);
                    }
                });

                self.customDataCollapsed.subscribe(function (collapsed) {
                    if (!collapsed) {
                        setTimeout(function () {
                            dataEditor.refresh();
                        }, 50);
                    }
                });
            });

            registry.get(this.name + '.themeEditor', function (themeEditor) {
                self.themeEditor = themeEditor;

                self.themeCollapsed.subscribe(function (collapsed) {
                    if (!collapsed) {
                        setTimeout(function () {
                            themeEditor.refresh();
                        }, 50);
                    }
                });

                // Namespaced so destroy() can take it off again: an anonymous handler on
                // body outlives the component, and a second editor instance would then
                // render one preview per teardown that ever happened.
                $('body').on('themeChange.eteEditor', function () {
                    self._touchPanelRevision();
                    self.schedulePreview();
                });
            });

            registry.get(this.name + '.previewPanel', function (preview) {
                self.previewPanel = preview;
            });

            registry.get(this.name + '.schedulePanel', function (schedule) {
                self.schedulePanel = schedule;

                schedule.on('scheduleChange', function (data) {
                    self.changePanelSchedule(data);
                });
            });

            registry.get(this.name + '.publishDialog', function (dialog) {
                self.publishDialog = dialog;
            });

            registry.get(this.name + '.versionHistory', function (history) {
                self.versionHistory = history;

                history.on('historyPreviewStart', function () {
                    if (self.previewPanel) {
                        self.previewPanel.showLoading();
                    }
                });

                history.on('historyPreview', function (res) {
                    if (self.previewPanel) {
                        self.previewPanel.hideLoading();

                        if (res.success) {
                            self.previewPanel.setContent(res.html);
                        }
                    }
                });

                history.on('historyRestore', function (res) {
                    if (res.success) {
                        if (res.content !== undefined && self.templateEditor) {
                            self.templateEditor.setValue(res.content);
                        }

                        if (res.subject !== undefined) {
                            self.subject(res.subject || '');
                        }

                        self.currentTemplateStatus('draft');
                        self.hasDraft(true);
                        self._currentEntityId = res.entity_id || self._currentEntityId;
                        self.updateBadges();
                        self.setStatus('modified', 'REVERTED');
                        self._touchPanelRevision();

                        if (self.templateSidebar) {
                            self.templateSidebar.refresh();
                        }

                        self.schedulePreview();

                        setTimeout(function () {
                            self.setStatus('ready');
                        }, 2000);
                    }
                });

                history.on('historyClose', function () {
                    self.renderPreview();
                });

                history.on('confirmAction', function (params) {
                    self.showConfirm(params);
                });
            });

            registry.get(this.name + '.variableChooser', function (chooser) {
                self.variableChooser = chooser;

                chooser.on('insertVariable', function (variableValue) {
                    if (self.templateEditor) {
                        self.templateEditor.insertAtCursor(variableValue);
                    }
                });
            });

            registry.get(this.name + '.draftManager', function (manager) {
                self.draftManager = manager;
                // The draft manager calls back into the editor to auto-save and to
                // resolve the saved-status label; without this reference both no-op.
                manager.parentComponent = self;
            });

            registry.get(this.name + '.draftListPanel', function (draftList) {
                self.draftListPanel = draftList;

                draftList.on('draftSelect', function (draftData) {
                    self.loadTemplate(
                        self.currentTemplateId(),
                        draftData.entity_id
                    );
                });

                draftList.on('draftCreate', function () {
                    self.createNewDraft(self.currentTemplateId());
                });

                draftList.on('confirmAction', function (params) {
                    self.showConfirm(params);
                });
            });

            registry.get(this.name + '.moreMenu', function (menu) {
                self.moreMenu = menu;

                menu.on('menuAction', function (action) {
                    var method = menuActions.get(action);

                    if (method) {
                        self[method]();
                    }
                });
            });

            this.subject.subscribe(function () {
                if (!self._suppressChangeEvents) {
                    self.onContentChange();
                }
            });

            this.selectedProvider.subscribe(function () {
                self._updateProviderUI();

                if (!self._suppressChangeEvents) {
                    self._touchPanelRevision();
                    self.schedulePreview();
                }
            });

            this.entitySearchQuery.subscribe(function (query) {
                self.selectedEntityId('');

                if (self._entitySearchTimer) {
                    clearTimeout(self._entitySearchTimer);
                }

                self._entitySearchTimer = setTimeout(function () {
                    self.searchEntities(query);
                }, 400);
            });

            this.storeId.subscribe(function () {
                // Remember the chosen store view so it is preselected after a reload.
                self._persistStoreId();

                // Store-view scope decides which override (and which themed default) applies,
                // so reload the open template and rebuild the tree for the new store. Both fall
                // back to the default scope server-side; loadTemplate re-previews.
                //
                // Order matters: loading a template begins by aborting everything in flight, and
                // the tree's own request is in flight once it is tracked - so issuing it first
                // would have it cancelled by the reload that follows, leaving the previous
                // store's tree on screen.
                if (self.currentTemplateId()) {
                    if (!self.viewingDefault()) {
                        self._currentEntityId = null;
                    }
                    self.reloadTemplate();
                } else {
                    self._touchPanelRevision();
                }

                if (self.templateSidebar) {
                    self.templateSidebar.load(self.getEffectiveStoreId());
                }
            });
        },

        /**
         * Retire the outgoing panel revision as soon as the sidebar requests a selection.
         */
        _queueSidebarSelection: function (identifier, entityId, legacyId, viewingDefault) {
            var self = this;

            clearTimeout(this._sidebarLoadTimer);
            this._sidebarLoadTimer = setTimeout(function () {
                self.loadTemplate(identifier, entityId, legacyId, viewingDefault);
            }, 300);
            this._getPanelState().queueLoad();
            this._retirePanelOperations('superseded');
        },

        _isCurrentSelection: function (generation, storeId) {
            return !this._sidebarLoadTimer && this._getPanelState().generation() === generation
                && this.getEffectiveStoreId() === storeId;
        },

        _isReadOnlyVersion: function () {
            var status = this.currentTemplateStatus();

            return this.viewingDefault() || status === 'scheduled' || (status === 'published' && this.hasDraft());
        },

        /**
         * Bind global keyboard shortcuts for the editor.
         */
        _initKeyboardShortcuts: function () {
            var self = this;

            this._keyboardHandler = function (e) {
                var tag = (e.target.tagName || '').toLowerCase(),
                    isInput = tag === 'input' || tag === 'textarea' || tag === 'select',
                    isCtrl = e.ctrlKey || e.metaKey;

                // Escape — close any open modal/panel
                if (e.key === 'Escape') {
                    if (self.confirmModalVisible()) {
                        self.cancelConfirm();
                        e.preventDefault();

                        return;
                    }

                    if (self.sendTestEmailVisible()) {
                        self.closeSendTestEmailDialog();
                        e.preventDefault();

                        return;
                    }

                    if (self.publishDialog && self.publishDialog.isVisible()) {
                        self.publishDialog.close();
                        e.preventDefault();

                        return;
                    }

                    if (self.versionHistory && self.versionHistory.isVisible()) {
                        self.versionHistory.close();
                        e.preventDefault();

                        return;
                    }

                    if (self.showEditScheduleModal()) {
                        self.closeEditScheduleModal();
                        e.preventDefault();

                        return;
                    }

                    if (self.variableChooser && self.variableChooser.isOpen && self.variableChooser.isOpen()) {
                        self.variableChooser.close();
                        e.preventDefault();

                        return;
                    }

                    if (self.moreMenu && self.moreMenu.isOpen()) {
                        self.moreMenu.close();
                        e.preventDefault();

                        return;
                    }

                    return;
                }

                // Ctrl+S — Save Draft
                if (isCtrl && e.key === 's' && !e.shiftKey) {
                    e.preventDefault();

                    if (self.currentTemplateId()) {
                        self.saveDraft();
                    }

                    return;
                }

                // Ctrl+Shift+P — Publish
                if (isCtrl && e.shiftKey && (e.key === 'p' || e.key === 'P')) {
                    e.preventDefault();

                    if (self.currentTemplateId()) {
                        self.openPublishDialog();
                    }

                    return;
                }

                // Ctrl+Shift+E — Send Test Email
                if (isCtrl && e.shiftKey && (e.key === 'e' || e.key === 'E')) {
                    e.preventDefault();

                    if (self.currentTemplateId()) {
                        self.openSendTestEmailDialog();
                    }

                    return;
                }

                // Ctrl+Enter — Refresh Preview (works even in inputs)
                if (isCtrl && e.key === 'Enter') {
                    e.preventDefault();
                    self.renderPreview();

                    return;
                }

                // Ctrl+Shift+H — Version History
                if (isCtrl && e.shiftKey && (e.key === 'h' || e.key === 'H')) {
                    e.preventDefault();
                    self.openVersionHistory();

                    return;
                }

            };

            $(document).on('keydown.eteShortcuts', this._keyboardHandler);
        },

        /**
         * Load initial data: sidebar templates and sample data providers.
         */
        _loadInitialData: function () {
            var self = this;

            this.loadSampleDataProviders();
            tailwindCompiler.init();

            registry.get(this.name + '.templateSidebar', function (sidebar) {
                sidebar.load(self.getEffectiveStoreId()).done(function () {
                    self.isInitialLoading(false);

                    if (!self.selectedTemplate) {
                        return;
                    }

                    var legacyId = parseInt(self.selectedLegacyId, 10) || null;

                    if (legacyId) {
                        // Redirected here from Magento's legacy "Transactional Emails"
                        // edit page: open the legacy row's content as the seed instead
                        // of taking the default-view branch (which would show the
                        // bundled file content and hide the customisation).
                        sidebar.activeId(self.selectedTemplate);
                        sidebar.activeLegacyId(legacyId);
                        self.viewingDefault(false);
                        self.loadTemplate(self.selectedTemplate, null, legacyId);

                        return;
                    }

                    sidebar.select(self.selectedTemplate);
                }).fail(function () {
                    self.isInitialLoading(false);
                });
            });
        },

        /**
         * Set stored schedule dates and the server's verdict for them, resolving the panel via
         * registry if needed.
         *
         * @param {string} from
         * @param {string} to
         * @param {string|null} verdict 'open', 'starts_later', 'ended', or null for no dates
         * @param {string|null} judgedAt Y-m-d H:i:s on the store view's clock the verdict was judged at
         */
        _setScheduleDates: function (from, to, verdict, judgedAt) {
            var self = this;

            if (this.schedulePanel) {
                this.schedulePanel.setDates(from, to);
                this.schedulePanel.setWindow(verdict, judgedAt);

                return;
            }

            registry.get(this.name + '.schedulePanel', function (panel) {
                self.schedulePanel = panel;
                panel.setDates(from, to);
                panel.setWindow(verdict, judgedAt);
            });
        },

        /**
         * Set the status indicator text and CSS class.
         *
         * @param {string} status
         * @param {string} [text]
         */
        setStatus: function (status, text) {
            this.statusCssClass('ete-status ete-status-' + status);
            this.statusText(text || status.toUpperCase());
        },

        /**
         * Update the draft, schedule, and expired badges based on current state.
         *
         * Close draft and Discard act on the row on screen, so they are offered whenever that row
         * is a stored draft — also one opened by its id that is not the working draft, about which
         * hasDraft() says nothing.
         *
         * SCHEDULED and EXPIRED show the server's verdict for the stored dates, judged on the store
         * view's clock that its emails are sent on, never the browser's.
         */
        updateBadges: function () {
            var verdict = this.publicationWindow();

            this.showDraftBadge(
                this.currentTemplateStatus() === 'draft' || this.hasDraft()
            );
            this.showDraftActions(this.currentTemplateStatus() === 'draft' && Number(this._currentEntityId) > 0);
            this.showScheduleBadge(verdict === 'starts_later');
            this.showExpiredBadge(verdict === 'ended');
        },

        /**
         * Get the effective store ID from the store view observable.
         *
         * @return {number}
         */
        getEffectiveStoreId: function () {
            return parseInt(this.storeId(), 10) || 0;
        },

        /**
         * Reveal the editor-panel scrollbar briefly while scrolling.
         *
         * The bar is hidden by default and otherwise only appears on hover; the class is
         * dropped after a short idle window so it fades back out once scrolling stops.
         *
         * @param {Object} data
         * @param {Event} event
         * @return {boolean}
         */
        handlePanelLeftScroll: function (data, event) {
            var el = event.currentTarget;

            el.classList.add('ete-scrolling');

            if (this._panelLeftScrollTimer) {
                clearTimeout(this._panelLeftScrollTimer);
            }

            this._panelLeftScrollTimer = setTimeout(function () {
                el.classList.remove('ete-scrolling');
            }, 800);

            return true;
        },

        /**
         * Restore the last used store view from local storage.
         *
         * An explicit store passed in the URL (reflected as a non-zero initial
         * value) always wins; otherwise the remembered store is preselected,
         * provided it still exists in the current store list. The effective
         * store is then persisted so URL-driven selections are remembered too.
         */
        _restoreStoreId: function () {
            var saved = this._readStoredStoreId();

            if (this.getEffectiveStoreId() === 0 && saved !== null && this._storeExists(saved)) {
                this.storeId(saved);
            }

            this._persistStoreId();
        },

        /**
         * Read the persisted store ID from local storage.
         *
         * @return {number|null}
         */
        _readStoredStoreId: function () {
            try {
                var raw = window.localStorage.getItem(this._storeStorageKey),
                    value;

                if (raw === null || raw === '') {
                    return null;
                }

                value = parseInt(raw, 10);

                return isNaN(value) ? null : value;
            } catch (e) {
                return null;
            }
        },

        /**
         * Persist the current effective store ID to local storage.
         */
        _persistStoreId: function () {
            try {
                window.localStorage.setItem(this._storeStorageKey, String(this.getEffectiveStoreId()));
            } catch (e) {
                // Local storage unavailable (private mode / disabled) — ignore.
            }
        },

        /**
         * Check whether a store ID exists in the available store list.
         *
         * @param {number} storeId
         * @return {boolean}
         */
        _storeExists: function (storeId) {
            return (this.stores || []).some(function (store) {
                return parseInt(store.id, 10) === storeId;
            });
        },

        /**
         * Perform an AJAX request with form_key and store_id injected.
         *
         * @param {string} url
         * @param {Object} [data]
         * @param {string} [method]
         * @return {jQuery.Deferred}
         */
        _ajax: function (url, data, method, timeout) {
            data = data || {};
            data.form_key = this.formKey;
            data.store_id = this.getEffectiveStoreId();

            return this.trackRequest($.ajax({
                url: url,
                type: method || 'GET',
                data: data,
                dataType: 'json',
                cache: false,
                timeout: timeout
            }));
        },

        /**
         * Register an in-flight request with the editor.
         *
         * This is how a child component makes its requests visible to the editor: build the
         * `$.ajax` call as usual, hand the resulting jqXHR here, and keep chaining
         * `.done()`/`.fail()` on what comes back. A registered request counts towards the
         * busy indicator and is reachable by the editor's cancellation sweep; an
         * unregistered one is invisible to both.
         *
         * The argument is returned as-is — never a wrapper, never a new deferred — so the
         * caller's chaining, `.abort()` and `readyState` all keep working on the real object.
         *
         * Named `trackRequest` rather than `track` because the UI component base class
         * already owns `track()` for declaring tracked (accessor-backed) properties, and
         * shadowing it would quietly break any property declared that way.
         *
         * @param {jQuery.jqXHR} [xhr] - Request to register; anything without a promise
         *                               interface is handed straight back untouched.
         * @return {jQuery.jqXHR|*} The very object that was passed in.
         */
        trackRequest: function (xhr) {
            var self = this;

            if (!xhr || typeof xhr.always !== 'function') {
                return xhr;
            }

            this._pendingRequests.push(xhr);
            this.busyCount(this.busyCount() + 1);
            if (this._confirming) {
                this._confirmedRequests.add(xhr);
                xhr.always(function () {
                    self._confirmedRequests.delete(xhr);
                });
            }

            xhr.always(function () {
                var idx = self._pendingRequests.indexOf(xhr);

                if (idx !== -1) {
                    self._pendingRequests.splice(idx, 1);
                }

                self.busyCount(Math.max(0, self.busyCount() - 1));
            });

            return xhr;
        },

        /**
         * Abort the in-flight requests that only served the template being left.
         *
         * A draft save, a publication and a request the administrator confirmed (a discard, a
         * reset) change what is stored, so they are left to finish: their answers still refresh
         * the sidebar, and only touch the editor when it shows the same template.
         */
        _abortPendingRequests: function () {
            var save = this._draftSaveRequest,
                publication = this._publicationRequest,
                confirmed = this._confirmedRequests,
                pending = this._pendingRequests;

            function keeps(xhr) {
                return xhr === save || xhr === publication || confirmed.has(xhr);
            }

            this._pendingRequests = pending.filter(keeps);

            pending.forEach(function (xhr) {
                if (xhr && !keeps(xhr) && xhr.readyState !== 4) {
                    xhr.abort();
                }
            });
        },

        /**
         * Arm or disarm the toolbar busy indicator as work starts and stops.
         *
         * Nearly every interaction in the editor fires a request and most of them answer
         * quickly, so the indicator is only revealed once work has been outstanding long
         * enough to be worth reporting; a burst of fast requests leaves the toolbar still.
         * Hiding is immediate — as soon as nothing is in flight, nothing is claimed.
         *
         * @param {boolean} busy
         */
        _updateBusyIndicator: function (busy) {
            var self = this;

            this._clearBusyIndicatorTimer();

            if (!busy) {
                this.busyIndicatorArmed(false);

                return;
            }

            this._busyIndicatorTimer = setTimeout(function () {
                self._busyIndicatorTimer = null;

                if (self.isBusy()) {
                    self.busyIndicatorArmed(true);
                }
            }, this._busyIndicatorDelay);
        },

        /**
         * Cancel a pending reveal of the busy indicator, if one is scheduled.
         */
        _clearBusyIndicatorTimer: function () {
            if (this._busyIndicatorTimer) {
                clearTimeout(this._busyIndicatorTimer);
                this._busyIndicatorTimer = null;
            }
        },

        /**
         * Load the list of available sample data providers from the server
         * and populate the providers observable, then resolve which provider is
         * selected for this template.
         *
         * @param {string} [templateIdentifier]
         * @param {string} [preferredProvider] - Provider to restore (the override's saved
         *        provider); falls back to the primary provider when absent or unavailable.
         * @return {jQuery.Deferred}
         */
        loadSampleDataProviders: function (templateIdentifier, preferredProvider, loadGeneration) {
            var self = this,
                state = this._getPanelState(),
                generation = loadGeneration === undefined ? state.generation() : loadGeneration,
                outcome = $.Deferred(),
                data = {};

            if (templateIdentifier) {
                data.template_identifier = templateIdentifier;
            }

            this._ajax(this.urls.sampleDataLoadList, data, 'GET', this._operationRequestTimeout).done(function (res) {
                var items = [];

                if (state.generation() !== generation) {
                    outcome.reject(null, 'abort');

                    return;
                }

                if (!res || res.success !== true || !Array.isArray(res.providers)) {
                    outcome.reject(null, 'error');

                    return;
                }

                self._providerEntitySelectionMap = {};
                res.providers.forEach(function (provider) {
                    items.push({
                        code: provider.code,
                        label: provider.label
                    });
                    self._providerEntitySelectionMap[provider.code] = provider.supports_entity_search || false;
                });

                if (res.data_source_label) {
                    self.dataSourceLabel(res.data_source_label);
                }

                items.push({code: 'custom', label: 'Custom Data'});
                self._providerEntitySelectionMap['custom'] = false;

                self.providers(items);
                self._applyProviderSelection(items, preferredProvider);
                outcome.resolve();
            }).fail(function (xhr, status) {
                outcome.reject(xhr, status);
            });

            return outcome.promise();
        },

        /**
         * Pick the active sample-data provider for the freshly loaded provider list:
         * the override's saved provider when it is still offered, otherwise the primary
         * (first) provider. The change is made without triggering a preview render — the
         * caller renders once afterwards with the final provider — while keeping the
         * dependent provider UI (custom-data / entity-search visibility) in sync.
         *
         * @param {Array<{code: string, label: string}>} items
         * @param {string} [preferredProvider]
         */
        _applyProviderSelection: function (items, preferredProvider) {
            var codes = items.map(function (item) {
                    return item.code;
                }),
                target = '',
                prevSuppress;

            if (preferredProvider && codes.indexOf(preferredProvider) !== -1) {
                target = preferredProvider;
            } else if (items.length > 0) {
                target = items[0].code;
            }

            if (this.selectedProvider() === target) {
                // Value unchanged, so the subscribe will not fire — sync the UI directly.
                this._updateProviderUI();

                return;
            }

            prevSuppress = this._suppressChangeEvents;
            this._suppressChangeEvents = true;
            this.selectedProvider(target);
            this._suppressChangeEvents = prevSuppress;
        },

        /**
         * Update the entity search visibility and custom data visibility
         * based on the currently selected provider.
         */
        _updateProviderUI: function () {
            var providerCode = this.selectedProvider() || '',
                requiresEntity = this._providerEntitySelectionMap[providerCode] || false,
                isCustom = providerCode === 'custom';

            this.showEntitySearch(requiresEntity);
            this.showCustomData(isCustom);

            if (!requiresEntity) {
                this.selectedEntityId('');
                this.entitySearchQuery('');
                this.entityResults([]);
            }
        },

        /**
         * Search for entities matching the given query for the selected provider.
         *
         * @param {string} query
         */
        searchEntities: function (query) {
            var self = this,
                providerCode = this.selectedProvider() || '',
                token;

            // Typing keeps superseding the search: drop whatever is still in flight so the
            // browser is not holding a connection open for a query nobody is waiting for.
            if (this._entitySearchXhr && this._entitySearchXhr.readyState !== 4) {
                this._entitySearchXhr.abort();
            }

            this._entitySearchXhr = null;

            if (!query || query.length < 2) {
                this.entityResults([]);

                return;
            }

            // Aborting is best effort — a response already on the wire still arrives. The
            // generation below is what actually guarantees that only the newest search may
            // write the dropdown, so results can never lag behind the text in the box.
            token = ++this._entitySearchToken;

            this._entitySearchXhr = this._ajax(this.urls.sampleDataSearchEntities, {
                provider_code: providerCode,
                query: query
            }).done(function (res) {
                if (token !== self._entitySearchToken) {
                    return;
                }

                if (res.success && res.results && res.results.length > 0) {
                    self.entityResults(res.results);
                } else {
                    self.entityResults([{
                        id: '',
                        label: $t('No results found')
                    }]);
                }
            }).fail(function (xhr, textStatus) {
                // A search we cancelled ourselves is not a failure the user should hear
                // about — the search that replaced it owns the dropdown now.
                if (textStatus === 'abort' || token !== self._entitySearchToken) {
                    return;
                }

                self.entityResults([{
                    id: '',
                    label: $t('Search failed. Please try again.')
                }]);
            });
        },

        /**
         * Select an entity from the search results and trigger a preview.
         *
         * @param {Object} entityData
         */
        selectEntity: function (entityData) {
            if (!entityData.id) {
                this.entityResults([]);

                return;
            }

            this.selectedEntityId(String(entityData.id));
            this.entitySearchQuery(entityData.label);
            this.entityResults([]);
            this.renderPreview();
        },

        /**
         * Load a template by its identifier, optionally loading a specific draft.
         *
         * When `legacyId` is supplied and no managed override exists yet for the
         * identifier, the server seeds the editor from the legacy email_template
         * row's stored content and returns is_legacy_seed=true so the seed banner
         * can be shown.
         *
         * @param {string} identifier
         * @param {string|number} [entityId]
         * @param {string|number} [legacyId]
         * @param {boolean} [defaultView]
         */
        loadTemplate: function (identifier, entityId, legacyId, defaultView) {
            var self = this,
                state = this._getPanelState(),
                isDefault = defaultView === undefined ? this.viewingDefault() : defaultView,
                storeId = this.getEffectiveStoreId(),
                outcome = $.Deferred(),
                requestData,
                generation;

            if (!identifier) {
                return $.Deferred().reject();
            }

            clearTimeout(this._sidebarLoadTimer);
            this._sidebarLoadTimer = null;
            this._hasLoadedBuffers = false;

            // Disarm the auto-save before anything identifies the editor with the
            // incoming template. The identifier and entity id change on the next lines
            // but the content is only replaced when the response lands, so an auto-save
            // firing in between would post the outgoing template's body under the
            // incoming template's identifier. Waiting for success is too late.
            if (this.draftManager) {
                this.draftManager.markClean();
            }

            this.setStatus('saving', 'LOADING');
            this.currentTemplateId(identifier);
            this._currentEntityId = entityId || null;
            this._legacyId = legacyId || null;
            this.viewingDefault(isDefault);
            generation = state.beginLoad();
            this._retirePanelOperations('superseded');
            this._abortPendingRequests();

            this.publicationWindow(null);
            this.publicationActiveTo('');
            this._setScheduleDates('', '', null, null);

            requestData = {
                template_identifier: identifier
            };

            if (entityId) {
                requestData.entity_id = entityId;
            }

            if (legacyId) {
                requestData.legacy_id = legacyId;
            }

            if (isDefault) {
                requestData.default_only = 1;
            }

            function isCurrentLoad() {
                return self._isCurrentSelection(generation, storeId);
            }

            this._ajax(this.urls.load, requestData, 'GET', this._operationRequestTimeout).done(function (res) {
                if (!isCurrentLoad()) {
                    outcome.reject(null, 'abort');

                    return;
                }

                if (res && res.success && res.template) {
                    // Restore the data source this override was saved with (empty in the
                    // read-only default view, where the primary provider always applies).
                    var savedProvider = isDefault ? '' : (res.template.sample_provider_code || '');
                    var savedCustomVars = isDefault ? '' : (res.template.custom_variables || '');

                    self._suppressChangeEvents = true;

                    var loadedContent = isDefault
                        ? (res.template.default_content || '')
                        : (res.template.content || '');

                    if (self.templateEditor) {
                        self.templateEditor.setValue(loadedContent);
                    }

                    self.subject(
                        isDefault
                            ? (res.template.default_subject || '')
                            : (res.template.subject || '')
                    );

                    if (self.customCssEditor) {
                        self.customCssEditor.setValue(isDefault ? '' : (res.template.custom_css || ''));
                    }

                    if (self.customDataEditor) {
                        if (savedProvider === 'custom' && savedCustomVars !== '') {
                            // This override was saved with the custom provider: restore the
                            // exact sample-data JSON it was saved/published with.
                            self.customDataEditor.setValue(savedCustomVars);
                        } else {
                            // Preserve entered sample values only when staying on the same
                            // template; a different template is rebuilt from its own variables.
                            var previousCustomData = self._customDataIdentifier === identifier
                                ? self.customDataEditor.getValue()
                                : '';

                            self.customDataEditor.setValue(
                                customDataSkeleton.build(loadedContent, previousCustomData)
                            );
                        }

                        self._customDataIdentifier = identifier;
                    }

                    self.currentTemplateStatus(res.template.status || '');
                    self.hasDraft(res.template.has_draft || false);
                    self.hasPublished(res.template.has_published || false);
                    // Seeded-from-legacy mode: the editor is showing the contents of a
                    // Magento legacy email_template row that has not yet been migrated
                    // into a managed override. The save flow naturally promotes it on
                    // first Save Draft / Publish; until then the seed banner is shown.
                    self.isLegacySeed(!isDefault && !!res.template.is_legacy_seed);
                    self.legacyLabel(isDefault ? '' : (res.template.legacy_label || ''));
                    self._publishedEntityId = res.template.published
                        ? res.template.published.entity_id
                        : null;
                    self.isOverrideActive(
                        res.template.published
                            ? res.template.published.is_active !== false
                            : true
                    );
                    self._currentEntityId = isDefault ? null : (res.template.entity_id || null);
                    self._defaultSource = {
                        content: res.template.default_content || '',
                        subject: res.template.default_subject || ''
                    };
                    // Store of the override actually shown (may be 0/default via fallback);
                    // version history is scoped to this, not the selected store view.
                    self._currentOverrideStoreId = res.template.store_id !== undefined
                        ? parseInt(res.template.store_id, 10)
                        : self.getEffectiveStoreId();

                    self._restoreStoredTailwindCss(isDefault ? '' : (res.template.tailwind_css || ''));

                    self._suppressChangeEvents = false;

                    self.publicationWindow(isDefault ? null : (res.template.window || null));
                    self.publicationActiveTo(isDefault ? '' : (res.template.active_to || ''));
                    self._setScheduleDates(
                        isDefault ? '' : (res.template.active_from || ''),
                        isDefault ? '' : (res.template.active_to || ''),
                        self.publicationWindow(),
                        isDefault ? null : (res.template.window_now || null)
                    );

                    if (self.draftListPanel && res.template.drafts) {
                        self.draftListPanel.setDrafts(res.template.drafts);

                        if (self._currentEntityId) {
                            self.draftListPanel.activeDraftId(self._currentEntityId);
                        }
                    }

                    self.updateBadges();
                    self.setStatus('ready');

                    if (self.draftManager) {
                        self.draftManager.markClean();
                    }
                    self._hasLoadedBuffers = true;

                    self.statusBarText(
                        isDefault
                            ? 'Default template: ' + identifier
                            : 'Template loaded: ' + identifier
                    );
                    // Resolve this template/override's provider (saved or primary) before
                    // rendering, so the preview is produced once with the correct data
                    // source instead of briefly showing the previously selected one.
                    self.loadSampleDataProviders(identifier, savedProvider, generation).done(function () {
                        if (!isCurrentLoad()) {
                            outcome.reject(null, 'abort');

                            return;
                        }

                        state.finishLoad(true);
                        if (self.draftManager && self.draftManager.isDirty()) {
                            self.draftManager.reschedule();
                        }
                        if (!self._previewOperation) {
                            self.renderPreview();
                        }
                        outcome.resolve(res);
                    }).fail(function (xhr, status) {
                        if (isCurrentLoad()) {
                            state.finishLoad(false);
                            self.setStatus('error', 'ERROR');
                            self.statusBarText($t('Failed to load sample data providers. Reload the template before saving.'));
                        }
                        outcome.reject(xhr, status);
                    });
                } else {
                    state.finishLoad(false);
                    self.setStatus('error', 'ERROR');
                    self.statusBarText('Failed to load template');
                    outcome.resolve(res);
                }
            }).fail(function (xhr, status) {
                if (isCurrentLoad()) {
                    state.finishLoad(false);
                    self.setStatus('error', 'ERROR');
                    self.statusBarText('Failed to load template');
                }
                outcome.reject(xhr, status);
            });

            return outcome.promise();
        },

        /**
         * Start the Tailwind state of a freshly loaded template from what was stored with it.
         *
         * Every load replaces the stylesheet, an empty one included: a template stored without
         * Tailwind CSS must not inherit the previous template's, or the next save would store
         * one template's styles under another's name.
         *
         * Every load also forgets the remembered compile. The stored stylesheet now in place is
         * not the answer of that compile, and a later request for the same theme and content
         * would otherwise be handed the remembered promise - long settled, so its handler never
         * runs again - and leave the stored stylesheet standing in for a compile that never
         * happened. Reload is exactly that case: same content, stored CSS put back over the
         * compiled one, and saved again as it was.
         *
         * @param {string} storedCss the override's stored Tailwind CSS, '' when it has none
         * @return {void}
         * @private
         */
        _restoreStoredTailwindCss: function (storedCss) {
            this._compileKey = null;
            this._compilePromise = null;
            this._tailwindCssContent = null;
            this._lastTailwindCss = storedCss;
            this.tailwindCssOutput(storedCss);
        },

        /**
         * Ensure Tailwind CSS has been compiled for exactly this content, and hand back
         * the promise that carries it.
         *
         * The stored Tailwind CSS is not a field the editor happens to know, it is a
         * function of the template content it is stored beside. Asking for a compile of
         * the content about to be used is therefore the only way to be sure the two
         * belong together; reading whatever the last render happened to produce is right
         * only by coincidence, and the coincidence fails exactly on the paths that have no
         * debounce in front of them.
         *
         * Keyed on theme plus content, which is what the compiler keys its own cache on,
         * so a render and a save asking for the same revision share a single compile
         * instead of tearing each other's iframe down, and so asking again for content
         * that has not changed costs nothing.
         *
         * The single assignment of the last known Tailwind CSS lives here, so there is one
         * place where "the CSS the editor believes in" can change and one rule for when it
         * may: the answer has to be for the content currently being asked about, and it has
         * to come from a compiler that actually compiled something.
         *
         * @param {string} content - Template HTML to compile utility classes for.
         * @return {jQuery.Promise} Resolves with the CSS string for `content`.
         */
        _compileTailwind: function (content) {
            var self = this,
                html = content || '',
                themeCss = this.themeEditor ? this.themeEditor.getThemeCss() : '',
                key,
                promise;

            // Push the theme before the key is built: this is the only place the editor's
            // theme reaches the compiler, and a compile started without it would be keyed
            // on one theme and generated from another.
            if (this.themeEditor) {
                tailwindCompiler.setTheme(themeCss);
            }

            key = themeCss + '\0' + html;

            if (this._compileKey === key && this._compilePromise) {
                return this._compilePromise;
            }

            this._compileKey = key;

            promise = tailwindCompiler.compile(html);
            this._compilePromise = promise;

            promise.done(function (css) {
                // Defensive about the type as well as the value: this is the last point at
                // which anything other than a string can be stopped from reaching a stored
                // stylesheet and, from there, a delivered email.
                var twString = typeof css === 'string' ? css : '';

                if (self._compilePromise !== promise) {
                    return;
                }

                // An empty result from a compiler that failed is not a template without
                // utility classes - it is no answer at all. Overwriting a good stylesheet
                // with it would persist the blank into the next save, so the last known-good
                // value is kept instead and the next successful compile replaces it.
                if (typeof tailwindCompiler.hasCompileFailed === 'function'
                    && tailwindCompiler.hasCompileFailed()) {
                    self._compilePromise = null;

                    return;
                }

                self._tailwindCssContent = html;

                if (twString !== self._lastTailwindCss) {
                    self._lastTailwindCss = twString;
                    self.tailwindCssOutput(twString);
                }
            });

            return promise;
        },

        /**
         * Run `callback` once the Tailwind compile for `content` has answered, or `onGiveUp`
         * if it never does.
         *
         * A compile that has already produced this content's CSS answers synchronously, so
         * the common case gains no tick and no delay. A compile that fails answers too,
         * because a failure is an answer. A slow compile is waited for, with the status bar
         * saying why nothing has happened yet. Only a compile that never answers reaches the
         * ceiling, and then the action does not go ahead: carrying on would store or send the
         * stylesheet of an earlier revision as though it belonged to this one.
         *
         * @param {string} content - Template HTML the caller is about to persist or send.
         * @param {Function} callback - Invoked with whether the compiler produced usable output.
         * @param {Function} [onGiveUp] - Invoked instead when the compile never answers.
         * @param {Function} [isCurrent] - Whether this operation still owns the status bar.
         * @return {Function} Cancels the wait.
         */
        _withCompiledCss: function (content, callback, onGiveUp, isCurrent) {
            var self = this,
                promise = this._compileTailwind(content);

            return compileWait.wait(
                function (answered) {
                    if (promise && typeof promise.always === 'function') {
                        promise.always(answered);
                    } else {
                        answered();
                    }
                },
                {slowAfter: this._compileWaitTimeout, giveUpAfter: this._compileGiveUpTimeout},
                {
                    set: function (handler, delay) {
                        return setTimeout(handler, delay);
                    },
                    clear: function (handle) {
                        clearTimeout(handle);
                    }
                },
                {
                    slow: function () {
                        if (!isCurrent || isCurrent()) {
                            self.statusBarText($t('Waiting for the Tailwind styles to finish compiling...'));
                        }
                    },
                    answered: function () {
                        callback(!tailwindCompiler.hasCompileFailed());
                    },
                    gaveUp: function () {
                        if ((!isCurrent || isCurrent()) && window.console && typeof window.console.warn === 'function') {
                            window.console.warn(
                                '[EmailTemplateEditor] Tailwind compile did not finish within ' +
                                self._compileGiveUpTimeout + 'ms; nothing was saved or sent.'
                            );
                        }

                        if (typeof onGiveUp === 'function') {
                            onGiveUp();
                        }
                    }
                }
            );
        },

        /**
         * Render the current editor buffers through the shared compiler and preview endpoint.
         *
         * @param {number} [expectedRevision]
         * @return {jQuery.Promise}
         */
        renderPreview: function (expectedRevision) {
            var self = this,
                state = this._getPanelState(),
                context = state.snapshot(),
                revision = expectedRevision === undefined ? context.revision : expectedRevision,
                previewRevision = state.previewRevision(),
                refusal = panelOperation.guard(context, revision, false),
                content = this.templateEditor ? this.templateEditor.getValue() : '',
                cancelCompile,
                xhr,
                reply;

            if (refusal || !content) {
                reply = panelOperation.create($.Deferred(), state.snapshot);
                reply.finish(refusal || 'empty');

                return reply.promise;
            }

            clearTimeout(this._previewDebounceTimer);
            this._previewDebounceTimer = null;
            this._cancelPreview('superseded');
            reply = panelOperation.create($.Deferred(), state.snapshot, function () {
                self._previewOperation = null;
                if (cancelCompile) {
                    cancelCompile();
                }
                if (xhr && xhr.readyState !== 4) {
                    xhr.abort();
                }
                if (self.previewPanel) {
                    self.previewPanel.hideLoading();
                }
            });
            this._previewOperation = reply;

            if (this.previewPanel) {
                this.previewPanel.showLoading();
            }

            function isCurrent() {
                return reply.pending() && state.previewRevision() === previewRevision && state.snapshot().ready;
            }

            cancelCompile = this._withCompiledCss(content, function (compiled) {
                if (!isCurrent()) {
                    reply.finish('superseded');

                    return;
                }

                if (!compiled) {
                    reply.finish('failure');

                    return;
                }

                xhr = self._sendPreviewRequest(content, isCurrent);
                xhr.done(function (response) {
                    if (!isCurrent()) {
                        reply.finish('superseded');

                        return;
                    }

                    if (response && response.success === true && typeof response.html === 'string') {
                        reply.finish('success', {html: response.html});
                    } else {
                        reply.finish('failure');
                    }
                }).fail(function (xhr, status) {
                    reply.finish(isCurrent() ? panelOperation.transportStatus(status) : 'superseded');
                });
            }, function () {
                reply.finish(isCurrent() ? 'timeout' : 'superseded');
            }, isCurrent);

            return reply.promise;
        },

        /**
         * Send one preview request and update the pane only while its buffers are current.
         *
         * @param {string} content
         * @param {Function} [isCurrent]
         * @return {jQuery.jqXHR}
         */
        _sendPreviewRequest: function (content, isCurrent) {
            var self = this,
                canRender = isCurrent || function () { return true; },
                providerCode = this.selectedProvider() || 'mock',
                data = {
                    template_content: content,
                    theme_css: this.themeEditor ? this.themeEditor.getThemeCss() : '',
                    custom_css: this.customCssEditor ? this.customCssEditor.getValue() : '',
                    tailwind_css: this._lastTailwindCss || '',
                    provider_code: providerCode,
                    template_identifier: this.currentTemplateId(),
                    entity_id: this.selectedEntityId()
                };

            if (providerCode === 'custom') {
                data.custom_variables = this.customDataEditor ? this.customDataEditor.getValue() : '';
            }

            return this._ajax(this.urls.preview, data, 'POST', this._operationRequestTimeout).done(function (res) {
                if (!canRender() || !self.previewPanel) {
                    return;
                }

                if (res && res.success === true && typeof res.html === 'string') {
                    self.previewPanel.setContent(res.html);
                } else {
                    self.previewPanel.setContent(
                        '<div style="color:#eb5202;padding:20px;">' + htmlText.escape($t('Error:')) + ' ' +
                        htmlText.escape(res && res.message || $t('Unknown error')) + '</div>'
                    );
                }
            }).fail(function (xhr, textStatus) {
                if (textStatus !== 'abort' && canRender() && self.previewPanel) {
                    self.previewPanel.setContent(
                        '<div style="color:#eb5202;padding:20px;">' +
                        htmlText.escape($t('Failed to render preview.')) + '</div>'
                    );
                }
            });
        },

        _cancelPreview: function (status) {
            if (this._previewOperation) {
                this._previewOperation.finish(status);
            }
        },

        /**
         * Schedule a debounced preview render after 800ms.
         */
        schedulePreview: function () {
            var self = this;

            if (this._previewDebounceTimer) {
                clearTimeout(this._previewDebounceTimer);
            }

            this._previewDebounceTimer = setTimeout(function () {
                self.renderPreview();
            }, 800);
        },

        /**
         * Handle content changes from template editor, CSS editor, or subject field.
         */
        onContentChange: function () {
            // Once the buffers arrive, record edits even while their sample data is loading.
            if (this._suppressChangeEvents || this.isReadOnly() || !this._hasLoadedBuffers || !this.currentTemplateId()) {
                return;
            }

            this.setStatus('modified');

            if (this.draftManager) {
                this.draftManager.markDirty();
            }

            this._touchPanelRevision();
            this.schedulePreview();
        },

        /**
         * Propagate the current read-only state to the editors so a read-only
         * version (e.g. the published view) cannot be edited.
         */
        applyReadOnlyState: function () {
            var readOnly = this.isReadOnly();

            if (this.templateEditor && typeof this.templateEditor.setReadOnly === 'function') {
                this.templateEditor.setReadOnly(readOnly);
            }

            if (this.customCssEditor && typeof this.customCssEditor.setReadOnly === 'function') {
                this.customCssEditor.setReadOnly(readOnly);
            }
        },

        /**
         * Handle changes to the custom data JSON editor.
         *
         * Custom data is preview-only sample data, so editing it re-renders the
         * preview but does not mark the template as modified.
         */
        onCustomDataChange: function () {
            if (this._suppressChangeEvents) {
                return;
            }

            this._touchPanelRevision();
            this.schedulePreview();
        },

        /**
         * Read the revision a save may claim to have stored, given what its CSS was compiled for.
         *
         * Waiting for the compile opens a window in which the user can keep typing. When
         * that happens the payload carries the newer content while the stylesheet beside it
         * was compiled for the older one — the pair is already mismatched by the time it is
         * built, and there is nothing this save can do about it.
         *
         * What it can do is refuse to claim the revision. Reporting one would match, disarm
         * the pending auto-save, and leave the mismatched pair stored until the next
         * keystroke; withholding it leaves that auto-save armed, so a matching pair is
         * written one interval later. The draft manager treats an undeterminable revision as
         * "save again" for exactly this reason.
         *
         * Must still be read on the line directly above `getSaveData()` — see below.
         *
         * @param {string} compiledContent - The content the awaited compile was asked for.
         * @return {number|undefined} The current revision, or undefined when the payload has
         *                            already moved past the stylesheet compiled for it.
         */
        _generationForCompiledContent: function (compiledContent) {
            var current = this.templateEditor ? this.templateEditor.getValue() : '';

            if (current !== compiledContent) {
                return undefined;
            }

            return this._captureDirtyGeneration();
        },

        /**
         * Read the revision of the editor that the payload about to be built belongs to.
         *
         * The value is handed back to the draft manager once the request has succeeded,
         * so that it only reports the editor clean if no edit has arrived meanwhile.
         *
         * This must be read in the same synchronous step as `getSaveData()`, on the line
         * directly above it, and nothing may ever be inserted between the two: read the
         * revision earlier than the content and the save reports clean for a revision it
         * did not send, so the editor keeps saving the same state again; read it later
         * and it reports clean for an edit that was never sent, cancelling that edit's
         * auto-save and losing it.
         *
         * @return {number|undefined} The current revision, or undefined while there is no
         *                            draft manager to be clean about.
         */
        _captureDirtyGeneration: function () {
            return this.draftManager ? this.draftManager.getGeneration() : undefined;
        },

        /**
         * Collect the current state of all editors into a single data object for saving.
         *
         * The server keeps a stored value for a field left out and clears one sent empty, so
         * the theme and the Tailwind CSS are carried only when they are known - see
         * draft-payload for why an empty placeholder would wipe them.
         *
         * @return {Object}
         */
        getSaveData: function () {
            var dates = this.schedulePanel
                    ? this.schedulePanel.getDates()
                    : {active_from: '', active_to: ''},
                providerCode = this.selectedProvider() || '',
                data = {
                    template_identifier: this.currentTemplateId(),
                    template_content: this.templateEditor
                        ? this.templateEditor.getValue()
                        : '',
                    template_subject: this.subject(),
                    custom_css: this.customCssEditor
                        ? this.customCssEditor.getValue()
                        : '',
                    active_from: dates.active_from,
                    active_to: dates.active_to,
                    entity_id: this._currentEntityId || '',
                    provider_code: providerCode
                };

            // Persist the custom sample-data JSON only for the custom provider, mirroring
            // how the server stores it (cleared for any other provider).
            if (providerCode === 'custom') {
                data.custom_variables = this.customDataEditor ? this.customDataEditor.getValue() : '';
            }

            draftPayload.withThemeId(data, this.themeEditor ? this.themeEditor.getCurrentThemeId() : null);
            draftPayload.withTailwindCss(data, this._lastTailwindCss, this._tailwindCssContent);

            return data;
        },

        autoSaveDraft: function () {
            if (!this.draftManager.isDirty() || this._postedDraftGeneration === this._captureDirtyGeneration()) {
                return;
            }

            if (this._saveDraftInFlight || this._isDestructiveBusy() || this._isConfirmationOpen()) {
                this.draftManager.reschedule();

                return;
            }

            this.saveDraft();
        },

        /**
         * Store an editor revision as a draft. The same operation serves the toolbar, autosave
         * and editor panels.
         *
         * @param {boolean} [asNew]
         * @param {number} [expectedRevision]
         * @param {AbortSignal} [signal]
         * @return {jQuery.Promise}
         */
        saveDraft: function (asNew, expectedRevision, signal) {
            var self = this,
                state = this._getPanelState(),
                context = state.snapshot(),
                revision = expectedRevision === undefined ? context.revision : expectedRevision,
                refusal = panelOperation.guard(context, revision, true),
                load = state.generation(),
                content,
                cancelCompile,
                reply;

            refusal = refusal || (signal && signal.aborted ? 'cancelled' : null);
            if (refusal || this._saveDraftInFlight || this._isDestructiveBusy() || this._isConfirmationOpen()) {
                reply = panelOperation.create($.Deferred(), state.snapshot);
                reply.finish(refusal || 'busy');

                return reply.promise;
            }

            content = this.templateEditor ? this.templateEditor.getValue() : '';
            this._saveDraftInFlight = true;
            reply = panelOperation.create($.Deferred(), state.snapshot, function () {
                self._saveOperation = null;
                stopListening();
                if (cancelCompile) {
                    cancelCompile();
                }
                if (!self._draftSaveRequest) {
                    self._saveDraftInFlight = false;
                }
            });
            this._saveOperation = reply;
            if (signal) {
                signal.addEventListener('abort', onAbort, {once: true});
            }
            this.setStatus('saving', 'SAVING DRAFT');

            function onAbort() {
                self.setStatus(self.draftManager && self.draftManager.isDirty() ? 'modified' : 'ready');
                reply.finish('cancelled');
            }

            function stopListening() {
                if (signal) {
                    signal.removeEventListener('abort', onAbort);
                }
            }

            function sameLoad() {
                var selection = state.snapshot();

                return !self._sidebarLoadTimer && state.generation() === load && selection.storeId === context.storeId
                    && selection.templateIdentifier === context.templateIdentifier
                    && selection.overrideId === context.overrideId && selection.legacyId === context.legacyId
                    && selection.viewingDefault === context.viewingDefault;
            }

            function isCurrent() {
                return sameLoad() && reply.pending() && !panelOperation.guard(state.snapshot(), revision, true);
            }

            cancelCompile = this._withCompiledCss(content, function (compiled) {
                var generation,
                    data,
                    localDraft,
                    xhr;

                if (!isCurrent()) {
                    reply.finish('superseded');

                    return;
                }

                if (!compiled) {
                    self._showDraftSaveError($t('The Tailwind styles could not be compiled.'));
                    reply.finish('failure');

                    return;
                }

                generation = self._generationForCompiledContent(content);
                data = self.getSaveData();
                data.status = 'draft';
                localDraft = asNew || self.currentTemplateStatus() === 'published' || self._isInheritedOverride();

                if (localDraft) {
                    delete data.entity_id;
                }

                if (!isCurrent()) {
                    reply.finish('superseded');

                    return;
                }

                stopListening();
                self._postedDraftGeneration = generation;
                xhr = self._ajax(self.urls.saveDraft, data, 'POST', self._operationRequestTimeout);
                self._draftSaveRequest = xhr;

                function release() {
                    if (self._draftSaveRequest === xhr) {
                        self._draftSaveRequest = null;
                        self._saveDraftInFlight = false;
                    }
                }

                xhr.done(function (response) {
                    var current = isCurrent();

                    release();
                    if (!sameLoad()) {
                        // The sidebar lists every template, so it shows the saved draft even
                        // when the editor has moved on to another one.
                        if (response && response.success === true) {
                            self._refreshSidebar();
                        }

                        reply.finish('superseded');

                        return;
                    }

                    if (response && response.success === true) {
                        self._applyDraftSave(response, generation, localDraft, current);
                        reply.finish(current ? 'success' : 'superseded');
                    } else {
                        if (current) {
                            self._showDraftSaveError(response && response.message);
                        }
                        reply.finish(current ? 'failure' : 'superseded');
                    }
                }).fail(function (request, status) {
                    var current = isCurrent();

                    release();
                    if (current && status !== 'abort') {
                        self._showDraftSaveError($t('A network error occurred while saving the draft. Please try again.'));
                    }
                    reply.finish(current ? panelOperation.transportStatus(status) : 'superseded');
                });
            }, function () {
                if (!isCurrent()) {
                    reply.finish('superseded');

                    return;
                }

                self.setStatus('modified');
                self.statusBarText(
                    $t('The draft was not saved because the Tailwind styles did not finish compiling. It will be saved again shortly.')
                );
                if (self.draftManager) {
                    self.draftManager.reschedule();
                }
                reply.finish('timeout');
            }, isCurrent);

            return reply.promise;
        },

        _isInheritedOverride: function () {
            return this._currentEntityId && this._currentOverrideStoreId !== null
                && this._currentOverrideStoreId !== this.getEffectiveStoreId();
        },

        _applyDraftSave: function (response, generation, localDraft, current) {
            var self = this,
                entityId = response.entity_id || this._currentEntityId,
                identityChanged = this._currentEntityId !== entityId || !this.hasDraft(),
                state = this._getPanelState(),
                revision;

            this.currentTemplateStatus('draft');
            this.hasDraft(true);
            if (!this._currentEntityId || localDraft) {
                this._currentOverrideStoreId = this.getEffectiveStoreId();
            }
            this._currentEntityId = entityId;
            this.updateBadges();

            if (this.templateSidebar) {
                if ((localDraft || response.forked === true) && response.entity_id) {
                    this.templateSidebar.activeOverrideId(response.entity_id);
                    this.templateSidebar.expandTemplate(this.currentTemplateId());
                }
                this.templateSidebar.markDraft(this.currentTemplateId(), true);
            }

            if (this.draftManager && current) {
                this.draftManager.markClean(generation);
                this.draftManager.updateSavedTime();
            }

            if (this.draftListPanel && response.drafts) {
                this.draftListPanel.setDrafts(response.drafts);
            }

            if (current) {
                this.setStatus('ready', 'DRAFT SAVED');
                this.statusBarText($t('Draft saved'));
            }

            if (identityChanged) {
                // The new ID changes panel context but leaves the rendered buffers intact.
                state.change(false);
            }

            if (current) {
                revision = state.snapshot().revision;
                clearTimeout(this._savedStatusTimer);
                this._savedStatusTimer = setTimeout(function () {
                    if (state.snapshot().revision === revision && !self._saveDraftInFlight) {
                        self.setStatus('ready');
                    }
                }, 2000);
            }
        },

        _showDraftSaveError: function (message) {
            var detail = message || $t('An error occurred while saving the draft.');

            this.setStatus('error', 'ERROR');
            this.statusBarText(detail);
            uiAlert({title: $t('Save Failed'), content: htmlText.escape(detail)});
        },

        /**
         * Create a new draft for the given template identifier.
         * Loads the template first, then saves as a brand-new draft with force_new flag.
         *
         * @param {string} identifier
         */
        createNewDraft: function (identifier) {
            var self = this;

            this.loadTemplate(identifier).done(function (res) {
                if (!res || !res.success) {
                    return;
                }

                if (res.template.default_content !== undefined && self.templateEditor) {
                    self.templateEditor.setValue(res.template.default_content || '');
                }

                if (res.template.default_subject !== undefined) {
                    self.subject(res.template.default_subject || '');
                }

                self.setStatus('saving', 'CREATING DRAFT');

                // The content on screen was just replaced with the template's default, so
                // the CSS restored from the previous override describes something that is
                // no longer there. Compiling the content that is actually about to be
                // stored is what makes the two match.
                var defaultContent = self.templateEditor ? self.templateEditor.getValue() : '';

                self._withCompiledCss(
                    defaultContent,
                    function () {
                        if (self.currentTemplateId() !== identifier) {
                            return;
                        }

                        // Revision and payload are read together, on adjacent lines, and
                        // nothing may be placed between them — see _captureDirtyGeneration.
                        var generation = self._generationForCompiledContent(defaultContent);
                        var data = self.getSaveData();

                        data.status = 'draft';
                        data.force_new = 1;
                        data.draft_name = res.template.label || identifier;
                        delete data.entity_id;

                        self._sendNewDraftSave(data, generation, identifier);
                    },
                    function () {
                        self.setStatus('error', 'ERROR');
                        self.statusBarText(
                            $t('The new draft was not created because the Tailwind styles did not finish compiling. Please try again.')
                        );
                    }
                );
            });
        },

        /**
         * Send the create-a-new-draft request and apply its outcome to the editor.
         *
         * @param {Object} data - Payload already built by getSaveData().
         * @param {number|undefined} generation - Revision the payload was read at.
         * @param {string} identifier - Template the new draft belongs to.
         * @return {void}
         * @private
         */
        _sendNewDraftSave: function (data, generation, identifier) {
            var self = this;

            this._ajax(this.urls.saveDraft, data, 'POST').done(function (saveRes) {
                if (saveRes.success) {
                    // The new draft is a real editable override, not the read-only
                    // default that was on screen, so leave default-view mode; otherwise
                    // the toolbar keeps hiding the draft actions (Publish/Discard) until
                    // the draft is manually re-selected in the sidebar.
                    self.viewingDefault(false);
                    self.currentTemplateStatus('draft');
                    self.hasDraft(true);
                    self._currentEntityId = saveRes.entity_id;
                    self.updateBadges();
                    self.setStatus('ready', 'DRAFT CREATED');
                    self._touchPanelRevision();

                    if (self.templateSidebar) {
                        self.templateSidebar.refresh().done(function () {
                            self.templateSidebar.activeOverrideId(saveRes.entity_id);
                            self.templateSidebar.expandTemplate(identifier);
                        });
                    }

                    if (self.draftManager) {
                        self.draftManager.markClean(generation);
                        self.draftManager.updateSavedTime();
                    }

                    self.statusBarText('New draft created');

                    setTimeout(function () {
                        self.setStatus('ready');
                    }, 2000);
                } else {
                    self.setStatus('error', 'ERROR');
                    self.statusBarText(saveRes.message || 'Failed to create draft');
                }
            }).fail(function (xhr, textStatus) {
                // Aborted by a template switch rather than failed — the editor has
                // already moved on, so leave its status to the load that replaced us.
                if (textStatus === 'abort') {
                    return;
                }

                self.setStatus('error', 'ERROR');
                self.statusBarText('Failed to create draft');
            });
        },

        /**
         * Publish the current template: store what is on screen and publish it, in one request.
         *
         * @param {string} [comment]
         * @param {number} [approvedRevision]
         */
        publishTemplate: function (comment, approvedRevision) {
            var self = this,
                state = this._getPanelState(),
                context = state.snapshot(),
                revision = approvedRevision === undefined ? context.revision : approvedRevision,
                load = state.generation(),
                content;

            if (this._saveDraftInFlight || this._isDestructiveBusy() || !isApproved()) {
                return;
            }

            function sameSelection() {
                return self._isCurrentSelection(load, context.storeId);
            }

            function isApproved() {
                return sameSelection() && !panelOperation.guard(state.snapshot(), revision, true);
            }

            content = this.templateEditor ? this.templateEditor.getValue() : '';
            this._publishing = true;
            this.setStatus('saving', 'PUBLISHING');

            // Of every path that stores Tailwind CSS this is the one whose result is put
            // in front of customers, so it is the one that may least afford to guess.
            this._withCompiledCss(content, function () {
                var data,
                    generation;

                if (!isApproved()) {
                    self._publishing = false;
                    if (sameSelection()) {
                        self._showChangedPublish();
                    }

                    return;
                }

                self._warnIfPublishingStaleStyles();

                // Revision and payload are read together, on adjacent lines, and nothing may
                // be placed between them — see _captureDirtyGeneration. This path holds the
                // revision across two sequential round trips, so it is the one where an edit
                // is most likely to arrive before the editor is declared clean.
                generation = self._generationForCompiledContent(content);
                data = self.getSaveData();
                data.status = 'draft';

                self._sendPublish(data, generation, comment, sameSelection);
            }, function () {
                self._publishing = false;
                if (!sameSelection()) {
                    return;
                }

                self.setStatus('error', 'ERROR');
                self.statusBarText($t('Not published: the Tailwind styles did not finish compiling'));
                uiAlert({
                    title: $t('Styles Are Still Compiling'),
                    content: $t('The Tailwind styles for this template did not finish compiling, so nothing was published. Check that the editor can reach the Tailwind script, then publish again.')
                });
            }, isApproved);
        },

        _showChangedPublish: function () {
            this.setStatus(this.draftManager && this.draftManager.isDirty() ? 'modified' : 'ready');
            this.statusBarText($t('The template changed. Review it and confirm publication again.'));
        },

        /**
         * Tell the user, without stopping them, that the styles about to be published
         * could not be regenerated.
         *
         * The compiler could not produce a stylesheet for the current content, so what is
         * being published is the last one it managed to produce - correct for an earlier
         * revision of the template, and possibly missing utility classes added since.
         * Refusing to publish over this would strand an administrator whose only problem
         * is an unreachable script, and the previous stylesheet is usually still right, so
         * the publish goes ahead and the risk is stated plainly instead.
         *
         * @return {void}
         * @private
         */
        _warnIfPublishingStaleStyles: function () {
            if (typeof tailwindCompiler.hasCompileFailed !== 'function'
                || !tailwindCompiler.hasCompileFailed()) {
                return;
            }

            this.statusBarText($t('Publishing with the previously generated Tailwind CSS'));

            uiAlert({
                title: $t('Styles Could Not Be Regenerated'),
                content: $t('The Tailwind styles could not be regenerated, so the last stylesheet that was generated successfully is being published instead. Utility classes added since then will have no styles in the delivered email. Check that the editor can reach the Tailwind script, then publish again.')
            });
        },

        /**
         * Store the payload and publish it, with one request.
         *
         * The request carries the content, the order to publish it and the version comment, so
         * the server records the version from the content this request stored, under the
         * administrator who sent it. A save of the same row by someone else cannot slip in
         * between a save and a later publication by id. The server decides whether the content
         * is written onto the row on screen or into a draft that is then published.
         *
         * @param {Object} data - Payload already built by getSaveData().
         * @param {number|undefined} generation - Revision the payload was read at.
         * @param {string} [comment] - Version comment recorded with the publish.
         * @param {Function} sameSelection
         * @return {void}
         * @private
         */
        _sendPublish: function (data, generation, comment, sameSelection) {
            var self = this,
                request;

            data.publish_now = 1;
            data.version_comment = comment || '';
            request = this._ajax(this.urls.saveDraft, data, 'POST', this._operationRequestTimeout);

            // A submitted publication must finish recording its version even after navigation.
            this._publicationRequest = request;
            request.always(function () {
                if (self._publicationRequest === request) {
                    self._publicationRequest = null;
                }
            });
            this._awaitPublication(request, generation, sameSelection);
        },

        /**
         * Show the outcome of a publication request, if the editor still shows what it published.
         *
         * The answer names the row that is live now and whether it is switched on, so the switch
         * in the toolbar acts on that row as it is, not on the publication it replaced.
         *
         * @param {Object} request
         * @param {number|undefined} generation - Revision the published content was read at.
         * @param {Function} sameSelection
         * @return {void}
         * @private
         */
        _awaitPublication: function (request, generation, sameSelection) {
            var self = this;

            request.done(function (res) {
                // The sidebar lists every template, so it shows the publication even when the
                // editor has moved on to another one.
                if (res && res.success) {
                    self._refreshSidebar();
                }

                if (!sameSelection()) {
                    return;
                }

                if (res && res.success) {
                    self.currentTemplateStatus('published');
                    self.hasDraft(false);
                    self.hasPublished(true);
                    self.isOverrideActive(res.is_active !== false);
                    self._currentEntityId = res.entity_id || null;
                    self._publishedEntityId = self._currentEntityId;
                    self._currentOverrideStoreId = self.getEffectiveStoreId();
                    self.publicationWindow(res.window || null);

                    if (self.schedulePanel) {
                        self.publicationActiveTo(self.schedulePanel.getDates().active_to);
                        self.schedulePanel.setWindow(self.publicationWindow(), res.window_now || null);
                    }

                    self.updateBadges();
                    self.setStatus('ready', 'PUBLISHED');
                    self._touchPanelRevision();

                    if (self.draftManager) {
                        self.draftManager.markClean(generation);
                    }

                    self.statusBarText('Template published successfully');

                    setTimeout(function () {
                        if (sameSelection() && (!self.draftManager || !self.draftManager.isDirty())) {
                            self.setStatus('ready');
                        }
                    }, 2000);
                } else {
                    self.setStatus('error', 'ERROR');
                    self.statusBarText(res && res.message || 'Publish failed');
                    uiAlert({
                        title: $.mage.__('Publish Failed'),
                        content: htmlText.escape(
                            res && res.message || $.mage.__('An error occurred while publishing the template.')
                        )
                    });
                }
            }).fail(function (xhr, textStatus) {
                // Aborted by a template switch rather than failed — the editor has
                // already left this template, so say nothing about it.
                if (textStatus === 'abort' || !sameSelection()) {
                    return;
                }

                self.setStatus('error', 'ERROR');
                self.statusBarText('Failed to publish template');
                uiAlert({
                    title: $.mage.__('Publish Failed'),
                    content: $.mage.__('A network error occurred while publishing the template. Please try again.')
                });
            }).always(function () {
                self._publishing = false;
            });
        },

        /**
         * Discard the current draft after user confirmation.
         */
        discardDraft: function () {
            var self = this,
                state = this._getPanelState(),
                context = state.snapshot(),
                generation = state.generation();

            if (!context.ready || context.templateStatus !== 'draft' || !context.overrideId) {
                return;
            }

            this.showConfirm({
                title: $.mage.__('Discard Draft'),
                message: $.mage.__('Are you sure you want to discard this draft? The published version will remain active.'),
                detail: context.templateIdentifier,
                actionLabel: $.mage.__('Discard'),
                type: 'danger',
                onConfirm: function () {
                    self.setStatus('saving', 'DISCARDING');

                    self._ajax(self.urls.deleteDraft, {
                        template_identifier: context.templateIdentifier,
                        entity_id: context.overrideId
                    }, 'POST', self._operationRequestTimeout).done(function (res) {
                        // The draft is gone whichever template is on screen now, so the sidebar
                        // must stop listing it; the editor itself is only updated for this one.
                        if (res.success) {
                            self._refreshSidebar();
                        }

                        if (!self._isCurrentSelection(generation, context.storeId)) {
                            return;
                        }

                        if (res.success) {
                            self.hasDraft(false);
                            self._currentEntityId = null;
                            self.statusBarText('Draft discarded');
                            self.loadTemplate(context.templateIdentifier);
                        } else {
                            self.setStatus('error', 'ERROR');
                            self.statusBarText(res.message || 'Failed to discard draft');
                        }
                    }).fail(function (xhr, status) {
                        if (status === 'abort' || !self._isCurrentSelection(generation, context.storeId)) {
                            return;
                        }

                        self.setStatus('error', 'ERROR');
                        self.statusBarText('Failed to discard draft');
                    });
                }
            });
        },

        /**
         * Reset the template to the Magento default after user confirmation.
         */
        resetTemplate: function () {
            var self = this,
                state = this._getPanelState(),
                context = state.snapshot(),
                generation = state.generation();

            if (!context.ready) {
                return;
            }

            this.showConfirm({
                title: $.mage.__('Reset to Default'),
                message: $.mage.__('This will permanently remove all customizations for this template and revert to the Magento default. This cannot be undone.'),
                detail: context.templateIdentifier,
                actionLabel: $.mage.__('Reset to Default'),
                type: 'danger',
                onConfirm: function () {
                    self.setStatus('saving', 'RESETTING');

                    self._ajax(self.urls.reset, {
                        template_identifier: context.templateIdentifier
                    }, 'POST', self._operationRequestTimeout).done(function (res) {
                        // The overrides are gone whichever template is on screen now; see discardDraft.
                        if (res.success) {
                            self._refreshSidebar();
                        }

                        if (!self._isCurrentSelection(generation, context.storeId)) {
                            return;
                        }

                        if (res.success) {
                            self.currentTemplateStatus('');
                            self.hasDraft(false);
                            self.hasPublished(false);
                            self._currentEntityId = null;

                            if (self.schedulePanel) {
                                self.schedulePanel.clearDates();
                            }

                            self.updateBadges();
                            self.statusBarText('Template reset to default');
                            self.loadTemplate(context.templateIdentifier);
                        } else {
                            self.setStatus('error', 'ERROR');
                            self.statusBarText(res.message || 'Failed to reset template');
                        }
                    }).fail(function (xhr, status) {
                        if (status === 'abort' || !self._isCurrentSelection(generation, context.storeId)) {
                            return;
                        }

                        self.setStatus('error', 'ERROR');
                        self.statusBarText('Failed to reset template');
                    });
                }
            });
        },

        /**
         * Reload the sidebar's list of templates and overrides, when there is a sidebar.
         *
         * @return {void}
         * @private
         */
        _refreshSidebar: function () {
            if (this.templateSidebar) {
                this.templateSidebar.refresh();
            }
        },

        /**
         * Close the current draft and reload the template without draft context.
         */
        closeDraft: function () {
            this._currentEntityId = null;
            this.loadTemplate(this.currentTemplateId());
        },

        /**
         * Open the edit schedule modal for a published override from the sidebar.
         *
         * @param {Object} overrideData
         * @param {Object} templateData
         */
        openEditScheduleModal: function (overrideData, templateData) {
            this._editScheduleEntityId = overrideData.entity_id;
            this.editScheduleFrom(overrideData.active_from || '');
            this.editScheduleTo(overrideData.active_to || '');
            this.editScheduleOverrideLabel(overrideData.label || templateData.label || '');
            this.showEditScheduleModal(true);
            this._initEditScheduleCalendars();
        },

        /**
         * Close the edit schedule modal.
         */
        closeEditScheduleModal: function () {
            this.showEditScheduleModal(false);
            this._editScheduleEntityId = null;
        },

        /**
         * Store the dates the schedule panel was given, on the row whose dates it shows
         *
         * With no such row nothing is sent, and the administrator is told why. While another
         * template opens, or after it failed to, the row known is the one of the template opened
         * before, so nothing is sent then either.
         *
         * @param {{active_from: string, active_to: string}} data
         */
        changePanelSchedule: function (data) {
            var panel = this._getPanelState().snapshot(),
                entityId = this._scheduleEntityId(),
                reason = null;

            if (panel.loading) {
                reason = $t('The template is still opening. Change its dates once it has opened.');
            } else if (!panel.ready) {
                reason = $t('The template did not open, so its dates cannot be changed. Open it again first.');
            } else if (entityId === null) {
                reason = this.viewingDefault()
                    ? $t('The default template has no publication dates. Open the template\'s draft or published version to change them.')
                    : $t('This template has no published version, so it has no publication dates to change. Publish it first.');
            }

            if (reason !== null) {
                uiAlert({title: $t('Dates Not Changed'), content: reason});

                return;
            }

            this._editScheduleEntityId = entityId;
            this.editScheduleFrom(data.active_from || '');
            this.editScheduleTo(data.active_to || '');
            this.applyEditSchedule();
        },

        /**
         * Apply the schedule from the edit schedule modal and save via AJAX.
         */
        applyEditSchedule: function () {
            var self = this,
                $modal = $('.ete-edit-schedule-modal:visible'),
                fromVal = $modal.find('.ete-edit-schedule-from').val(),
                toVal = $modal.find('.ete-edit-schedule-to').val(),
                fromTime, toTime;

            if (fromVal !== undefined) {
                this.editScheduleFrom(fromVal);
            }

            if (toVal !== undefined) {
                this.editScheduleTo(toVal);
            }

            if (this.editScheduleFrom() && this.editScheduleTo()) {
                fromTime = new Date(this.editScheduleFrom().replace(' ', 'T')).getTime();
                toTime = new Date(this.editScheduleTo().replace(' ', 'T')).getTime();

                if (fromTime >= toTime) {
                    uiAlert({
                        title: $.mage.__('Invalid Date Range'),
                        content: $.mage.__('Active From must be before Active To.')
                    });

                    return;
                }
            }

            this.showEditScheduleModal(false);
            this.setStatus('saving', 'UPDATING SCHEDULE');

            this._ajax(this.urls.updateSchedule, {
                entity_id: this._editScheduleEntityId,
                active_from: this.editScheduleFrom(),
                active_to: this.editScheduleTo()
            }, 'POST').done(function (res) {
                if (res.success) {
                    self.setStatus('ready', 'SCHEDULE UPDATED');
                    self.statusBarText('Schedule updated successfully');

                    if (self.templateSidebar) {
                        self.templateSidebar.refresh();
                    }

                    // The panel and the notice take the new dates only when they show the row that
                    // was changed; a change made from the sidebar to another row leaves them alone.
                    if (self._describesScheduledRow(self._editScheduleEntityId)) {
                        self.publicationWindow(res.window || null);
                        self.publicationActiveTo(res.active_to || '');
                        self._setScheduleDates(
                            res.active_from || '',
                            res.active_to || '',
                            self.publicationWindow(),
                            res.window_now || null
                        );
                        self.updateBadges();
                    }

                    self._editScheduleEntityId = null;

                    setTimeout(function () {
                        self.setStatus('ready');
                    }, 2000);
                } else {
                    self.setStatus('error', 'ERROR');
                    self.statusBarText(res.message || 'Failed to update schedule');
                    uiAlert({
                        title: $.mage.__('Schedule Update Failed'),
                        content: htmlText.escape(res.message || $.mage.__('Failed to update schedule.'))
                    });
                    self._editScheduleEntityId = null;
                }
            }).fail(function () {
                self.setStatus('error', 'ERROR');
                self.statusBarText('Failed to update schedule');
                uiAlert({
                    title: $.mage.__('Error'),
                    content: $.mage.__('Failed to update schedule. Please try again.')
                });
                self._editScheduleEntityId = null;
            });
        },

        /**
         * Remove the schedule from the edit schedule modal and save via AJAX.
         */
        removeEditSchedule: function () {
            this.editScheduleFrom('');
            this.editScheduleTo('');

            var $modal = $('.ete-edit-schedule-modal:visible');

            $modal.find('.ete-edit-schedule-from').val('');
            $modal.find('.ete-edit-schedule-to').val('');
            this.applyEditSchedule();
        },

        /**
         * Initialize calendar widgets on the edit schedule modal inputs.
         */
        _initEditScheduleCalendars: function () {
            var self = this;

            setTimeout(function () {
                var $fromInput = $('.ete-edit-schedule-from:visible'),
                    $toInput = $('.ete-edit-schedule-to:visible'),
                    calendarOpts = {
                        dateFormat: 'yyyy-MM-dd',
                        timeFormat: 'HH:mm:ss',
                        showsTime: true,
                        changeMonth: true,
                        changeYear: true
                    };

                if ($fromInput.length && !$fromInput.data('calendarInitialized')) {
                    $fromInput.calendar(calendarOpts);
                    $fromInput.data('calendarInitialized', true);

                    $fromInput.on('change', function () {
                        self.editScheduleFrom($(this).val());
                    });
                }

                if ($toInput.length && !$toInput.data('calendarInitialized')) {
                    $toInput.calendar(calendarOpts);
                    $toInput.data('calendarInitialized', true);

                    $toInput.on('change', function () {
                        self.editScheduleTo($(this).val());
                    });
                }
            }, 150);
        },

        /**
         * Open the publish dialog with the current template name and store view.
         */
        /**
         * Show a styled confirmation dialog.
         *
         * @param {Object} params
         * @param {string} params.title
         * @param {string} params.message
         * @param {string} [params.detail]
         * @param {string} [params.actionLabel]
         * @param {string} [params.type]
         * @param {Function} params.onConfirm
         */
        showConfirm: function (params) {
            this.confirmModalTitle(params.title || '');
            this.confirmModalMessage(params.message || '');
            this.confirmModalDetail(params.detail || '');
            this.confirmModalAction(params.actionLabel || $.mage.__('Confirm'));
            this.confirmModalType(params.type || 'danger');
            this.confirmModalNotice('');
            this._confirmCallback = params.onConfirm || null;
            this._confirmRevision = this._getPanelState().snapshot().revision;
            this.confirmModalVisible(true);
        },

        /**
         * Accept the confirmation and execute the callback.
         */
        /**
         * Run the confirmed action, or keep the dialog open and say why it cannot run yet.
         *
         * An action confirmed for a template that changed since the dialog opened is not run: the
         * dialog stays, says so, and the next confirmation, given after the change, runs it.
         */
        acceptConfirm: function () {
            var cb = this._confirmCallback,
                current = this._getPanelState().snapshot().revision;

            if (this._saveDraftInFlight || this._isDestructiveBusy()) {
                this.confirmModalNotice($t('Wait until the current operation finishes, then confirm again.'));

                return;
            }

            if (current !== this._confirmRevision) {
                this._confirmRevision = current;
                this.confirmModalNotice($t('The template changed. Review it and confirm again.'));

                return;
            }

            this._confirming = true;
            this.cancelConfirm();

            try {
                if (typeof cb === 'function') {
                    cb();
                }
            } finally {
                this._confirming = false;
            }
        },

        /**
         * Cancel the confirmation dialog.
         */
        cancelConfirm: function () {
            this.confirmModalVisible(false);
            this.confirmModalNotice('');
            this._confirmCallback = null;
            this._confirmRevision = null;
        },

        /**
         * Open the send test email dialog.
         */
        openSendTestEmailDialog: function () {
            this.sendTestEmailFeedback('');
            this.sendTestEmailHasError(false);
            this.sendTestEmailSending(false);
            this.sendTestEmailVisible(true);
        },

        /**
         * Close the send test email dialog.
         */
        closeSendTestEmailDialog: function () {
            this.sendTestEmailVisible(false);
            this.sendTestEmailFeedback('');
            this.sendTestEmailHasError(false);
            this.sendTestEmailSending(false);
        },

        /**
         * Handle Enter key in the test email input.
         *
         * @param {Object} data
         * @param {Event} event
         * @return {boolean}
         */
        sendTestEmailKeydown: function (data, event) {
            if (event.key === 'Enter') {
                this.sendTestEmail();

                return false;
            }

            return true;
        },

        /**
         * Send the test email via AJAX.
         */
        sendTestEmail: function () {
            var self = this,
                email = (this.sendTestEmailAddress() || '').trim(),
                content,
                data;

            if (!email) {
                this.sendTestEmailFeedback($.mage.__('Please enter an email address.'));
                this.sendTestEmailHasError(true);

                return;
            }

            content = this.templateEditor ? this.templateEditor.getValue() : '';

            if (!content) {
                this.sendTestEmailFeedback($.mage.__('No template content to send.'));
                this.sendTestEmailHasError(true);

                return;
            }

            this.sendTestEmailSending(true);
            this.sendTestEmailFeedback('');
            this.sendTestEmailHasError(false);

            // The whole payload is read here, in one step with the content, so the message
            // that arrives describes a single state of the editor. Only the Tailwind CSS is
            // filled in afterwards, because it is the one field that has to be computed.
            data = {
                recipient_email: email,
                template_content: content,
                template_subject: this.subject() || '',
                template_identifier: this.currentTemplateId(),
                custom_css: this.customCssEditor ? this.customCssEditor.getValue() : '',
                theme_css: this.themeEditor ? this.themeEditor.getThemeCss() : '',
                tailwind_css: '',
                provider_code: this.selectedProvider() || 'mock',
                entity_id: this.selectedEntityId ? this.selectedEntityId() : ''
            };

            if ((this.selectedProvider() || 'mock') === 'custom') {
                data.custom_variables = this.customDataEditor ? this.customDataEditor.getValue() : '';
            }

            // This is the message an administrator judges a template by before publishing
            // it, so it is the worst possible place to be shown styles from an older
            // revision: the wrong observation is the one that gets acted on.
            this._withCompiledCss(content, function () {
                data.tailwind_css = self._lastTailwindCss || '';

                self._ajax(self.urls.sendTestEmail, data, 'POST').done(function (res) {
                    self.sendTestEmailSending(false);

                    if (res.success) {
                        self.sendTestEmailFeedback(res.message || $.mage.__('Test email sent successfully.'));
                        self.sendTestEmailHasError(false);
                        self.statusBarText(res.message || 'Test email sent');
                    } else {
                        self.sendTestEmailFeedback(res.message || $.mage.__('Failed to send test email.'));
                        self.sendTestEmailHasError(true);
                    }
                }).fail(function () {
                    self.sendTestEmailSending(false);
                    self.sendTestEmailFeedback($.mage.__('Network error. Please try again.'));
                    self.sendTestEmailHasError(true);
                });
            }, function () {
                self.sendTestEmailSending(false);
                self.sendTestEmailFeedback(
                    $t('The test email was not sent because the Tailwind styles did not finish compiling. Please try again.')
                );
                self.sendTestEmailHasError(true);
            });
        },

        /**
         * Toggle the is_active flag on the current published override.
         */
        toggleActiveOverride: function () {
            var self = this,
                published = this._getPublishedEntityId();

            if (!published) {
                return;
            }

            // The request names the state wanted, so it means the same whatever the stored state is.
            this._ajax(this.urls.toggleActive, {
                entity_id: published,
                is_active: this.isOverrideActive() ? 0 : 1
            }, 'POST').done(function (res) {
                if (res.success) {
                    self.isOverrideActive(res.is_active);
                    self.statusBarText(res.message || '');

                    if (self.templateSidebar) {
                        self.templateSidebar.refresh();
                    }
                }
            });
        },

        /**
         * Get the entity_id of the published override for the current template.
         *
         * @return {number|null}
         */
        _getPublishedEntityId: function () {
            return this._publishedEntityId || null;
        },

        /**
         * The row whose publication dates the schedule panel and the notice describe
         *
         * A published version on screen describes its own dates; any other row describes those of
         * the template's published version, the way the server chooses the dates it loads. The
         * default template describes no publication, and neither does a template never published.
         * Until a template has opened, the ids known are those of the one opened before, so none.
         *
         * @return {number|string|null}
         */
        _scheduleEntityId: function () {
            if (this.viewingDefault() || !this._getPanelState().snapshot().ready) {
                return null;
            }

            return (this.currentTemplateStatus() === 'published'
                ? this._currentEntityId
                : this._publishedEntityId) || null;
        },

        /**
         * Whether the schedule panel and the notice describe the given row
         *
         * @param {number|string|null} entityId
         * @return {boolean}
         */
        _describesScheduledRow: function (entityId) {
            var described = this._scheduleEntityId();

            return described !== null && String(described) === String(entityId);
        },

        /**
         * The notice over a draft: what this template's own publication is, and what publishing does
         *
         * A copy of the template made for a theme is another template, so the notice says nothing
         * about what an email is sent with. Read inside a binding, it follows the observables it reads.
         *
         * A publication without dates replaces only the undated version of its scope. A switched-on
         * version whose dates include today outranks every undated one, so while the server judges
         * its dates open a publication without dates waits until they end — and, when the version
         * has no end date, until its dates are changed or it is switched off.
         *
         * @return {string}
         */
        draftNoticeText: function () {
            if (!this.hasPublished()) {
                return $t('This is a draft — your changes are saved but not published yet. Publish this draft to make it this template\'s published version.');
            }

            if (!this.isOverrideActive()) {
                return $t('You are editing a draft — these changes are not live yet. This template\'s published version is switched off. Publish this draft to replace it.');
            }

            if (this.publicationWindow() !== 'open') {
                return $t('You are editing a draft — these changes are not live yet. This template\'s published version is still switched on. Publish this draft to replace it.');
            }

            return this.publicationActiveTo()
                ? $t('You are editing a draft — these changes are not live yet. This template\'s published version is switched on for dates that include today. Published without dates, this draft takes effect only after those dates end.')
                : $t('You are editing a draft — these changes are not live yet. This template\'s published version is switched on from a start date with no end date. Published without dates, this draft takes effect only after that version\'s dates are changed or it is switched off.');
        },

        /**
         * The notice over a published version while a newer draft exists: whether it is switched on
         *
         * The version shown may be a switched-off one, which sends nothing.
         *
         * @return {string}
         */
        liveNoticeText: function () {
            return this.isOverrideActive()
                ? $t('You are viewing the published version, which is switched on. Your unpublished draft has newer changes that are not live yet.')
                : $t('You are viewing the published version, which is switched off. Your unpublished draft has newer changes that are not published yet.');
        },

        /**
         * Load and display the published version of the current template
         * so the user can compare it against the draft they are editing.
         *
         * The server names this template's own published version for the selected store view: the
         * one in use today, else the newest switched-off one. The one published last may not be in
         * use yet, and an inherited All Store Views publication may be the one that is.
         */
        viewPublishedVersion: function () {
            var self = this,
                identifier = this.currentTemplateId(),
                generation = this._getPanelState().generation(),
                storeId = this.getEffectiveStoreId(),
                unavailable = $t('The published version could not be found. Please try again.');

            if (!identifier || !this._getPublishedEntityId()) {
                return;
            }

            this._ajax(this.urls.livePublication, {
                template_identifier: identifier
            }, 'GET', this._operationRequestTimeout).done(function (res) {
                if (!self._isCurrentSelection(generation, storeId)) {
                    return;
                }

                if (!res || !res.success) {
                    self.statusBarText(unavailable);

                    return;
                }

                if (!res.entity_id) {
                    self.statusBarText($t('This template has no published version for this store view right now.'));

                    return;
                }

                self.loadTemplate(identifier, res.entity_id, null, false);
            }).fail(function (xhr, textStatus) {
                if (textStatus !== 'abort' && self._isCurrentSelection(generation, storeId)) {
                    self.statusBarText(unavailable);
                }
            });
        },

        /**
         * Switch from the published version back to editing the working draft.
         */
        editWorkingDraft: function () {
            var self = this,
                outcome = $.Deferred(),
                expectsDraft = this.hasDraft(),
                unavailable = $t('There is no active draft for this template.');

            if (!this.currentTemplateId()) {
                this.statusBarText(unavailable);

                return outcome.resolve({success: false}).promise();
            }

            this.loadTemplate(this.currentTemplateId(), null, null, false).done(function (response) {
                if (expectsDraft && response && response.success && response.template
                    && response.template.status === 'published') {
                    self.statusBarText(unavailable);
                    outcome.resolve({success: false});

                    return;
                }

                outcome.resolve(response);
            }).fail(outcome.reject);

            return outcome.promise();
        },

        openPublishDialog: function () {
            var self = this,
                context = this._getPanelState().snapshot(),
                dates = this.schedulePanel
                    ? this.schedulePanel.getDates()
                    : {active_from: '', active_to: ''},
                summary = this._computeChangesSummary(),
                storeName = this._getCurrentStoreName(),
                refusal;

            refusal = this._publishRefusal(context);

            if (refusal) {
                this.statusBarText(refusal);

                return;
            }

            if (this.publishDialog) {
                this.publishDialog.open({
                    activeFrom: dates.active_from,
                    activeTo: dates.active_to,
                    changesSummary: summary,
                    targetStore: storeName,
                    templateName: context.templateIdentifier,
                    onPublish: function (comment, scheduleFrom, scheduleTo) {
                        if (self._getPanelState().snapshot().revision !== context.revision) {
                            self._showChangedPublish();

                            return;
                        }

                        if (self.schedulePanel && (scheduleFrom || scheduleTo)) {
                            self.schedulePanel.setDates(scheduleFrom, scheduleTo);
                        } else if (self.schedulePanel && !scheduleFrom && !scheduleTo) {
                            self.schedulePanel.clearDates();
                        }

                        self.updateBadges();
                        self.publishTemplate(comment, context.revision);
                    }
                });
            }
        },

        /**
         * Why publishing cannot start now, or an empty string when it can.
         *
         * @param {Object} context - Snapshot of the panel state.
         * @return {string}
         * @private
         */
        _publishRefusal: function (context) {
            var reasons = {
                    not_ready: $t('Wait until the template has loaded, then publish.'),
                    read_only: $t('This version cannot be published. Go back to the draft to publish your changes.')
                },
                guarded = panelOperation.guard(context, context.revision, true);

            if (this._saveDraftInFlight) {
                return $t('Wait until the draft is saved, then publish.');
            }

            if (this._isDestructiveBusy()) {
                return $t('Wait until the current operation finishes, then publish.');
            }

            return guarded ? reasons[guarded] || '' : '';
        },

        /**
         * Compute a summary of changes for the publish dialog.
         *
         * @return {Array}
         */
        _computeChangesSummary: function () {
            var changes = [],
                content = this.templateEditor ? this.templateEditor.getValue() : '',
                subject = this.subject() || '',
                css = this.customCssEditor ? this.customCssEditor.getValue() : '',
                themeId = this.themeEditor ? this.themeEditor.getCurrentThemeId() : '';

            if (content) {
                changes.push({
                    type: 'template',
                    icon: '&#9998;',
                    label: $.mage.__('Template HTML'),
                    detail: content.length + ' ' + $.mage.__('characters')
                });
            }

            if (subject) {
                changes.push({
                    type: 'subject',
                    icon: '&#9993;',
                    label: $.mage.__('Subject Line'),
                    detail: '"' + (subject.length > 50 ? subject.substring(0, 50) + '...' : subject) + '"'
                });
            }

            if (css && css.trim()) {
                changes.push({
                    type: 'css',
                    icon: '&#127912;',
                    label: $.mage.__('Custom CSS'),
                    detail: css.trim().split('\n').length + ' ' + $.mage.__('lines')
                });
            }

            if (themeId) {
                changes.push({
                    type: 'theme',
                    icon: '&#9726;',
                    label: $.mage.__('Theme Applied'),
                    detail: ''
                });
            }

            if (this._lastTailwindCss) {
                changes.push({
                    type: 'tailwind',
                    icon: '&#9729;',
                    label: $.mage.__('Tailwind CSS'),
                    detail: $.mage.__('auto-generated')
                });
            }

            return changes;
        },

        /**
         * The store views this editor knows about, for a child component.
         *
         * Same reason as the name below: the list is this component's own configuration and is not
         * published into the global configuration object, so a child that reads it from there is
         * left with nothing and renders a control with no choices in it.
         *
         * @return {Array.<{id: number, name: string}>}
         */
        getStores: function () {
            var stores = this.stores || [];

            return (typeof stores === 'function' ? stores() : stores) || [];
        },

        /**
         * Get the name of the currently selected store view, for a child component.
         *
         * The store list is part of this component's own configuration and reaches no other
         * component: the page publishes only urls, the form key and the store id into the global
         * configuration object, so a child that reads the list from there gets an empty array and
         * quietly has no name for any store at all.
         *
         * @return {string}
         */
        getCurrentStoreName: function () {
            return this._getCurrentStoreName();
        },

        /**
         * Get the name of the currently selected store view.
         *
         * @return {string}
         */
        _getCurrentStoreName: function () {
            var storeId = this.getEffectiveStoreId(),
                stores = this.stores || [],
                i;

            if (typeof stores === 'function') {
                stores = stores();
            }

            for (i = 0; i < stores.length; i++) {
                if (parseInt(stores[i].id, 10) === storeId) {
                    return stores[i].name;
                }
            }

            return '';
        },

        /** @return {import('./email-editor/editor-panels').EditorPanelApi} */
        getEditorPanelApi: function () {
            var self = this;

            if (!this._editorPanelApi) {
                this._editorPanelApi = editorPanels.create(this._getPanelState(), {
                    defer: $.Deferred,
                    readBuffers: this._readPanelBuffers.bind(this),
                    writeBuffers: this._writePanelBuffers.bind(this),
                    navigate: this._navigatePanel.bind(this),
                    loadVariables: function () {
                        return self._ajax(self.urls.variableLoadGroups, {template_id: self.currentTemplateId()},
                            'GET', self._operationRequestTimeout);
                    },
                    loadTemplates: function () {
                        return self._ajax(self.urls.loadList, {}, 'GET', self._operationRequestTimeout);
                    },
                    defaultSource: function () {
                        return Object.assign({}, self._defaultSource);
                    },
                    isDestructiveBusy: this._isDestructiveBusy.bind(this),
                    preview: function (revision) {
                        return self.renderPreview(revision);
                    },
                    save: function (revision, signal) {
                        return self.saveDraft(false, revision, signal);
                    }
                });
            }

            return this._editorPanelApi;
        },

        _getPanelState: function () {
            var self = this;

            if (!this._panelState) {
                this._panelState = panelState.create(function () {
                    return {
                        storeId: self.getEffectiveStoreId(),
                        storeName: self._getCurrentStoreName(),
                        templateIdentifier: self.currentTemplateId(),
                        templateStatus: self.currentTemplateStatus() || '',
                        legacyId: Number(self._legacyId) || null,
                        overrideId: Number(self._currentEntityId) || null,
                        overrideStoreId: self._currentOverrideStoreId,
                        hasDraft: !!self.hasDraft(),
                        hasPublished: !!self.hasPublished(),
                        readOnly: self.viewingDefault() || self.isReadOnly(),
                        viewingDefault: self.viewingDefault()
                    };
                }, function (error) {
                    if (window.console && typeof window.console.warn === 'function') {
                        window.console.warn('[EmailTemplateEditor] A panel subscriber failed.', error);
                    }
                });
            }

            return this._panelState;
        },

        _readPanelBuffers: function () {
            return {
                content: this.templateEditor ? this.templateEditor.getValue() : '',
                subject: this.subject() || '',
                customCss: this.customCssEditor ? this.customCssEditor.getValue() : '',
                themeCss: this.themeEditor ? this.themeEditor.getThemeCss() : ''
            };
        },

        /** @param {import('./email-editor/editor-panels').BufferPatch} patch */
        _writePanelBuffers: function (patch) {
            var previous = this._readPanelBuffers(),
                next;

            this._suppressChangeEvents = true;
            try {
                if (typeof patch.content === 'string' && patch.content !== previous.content && this.templateEditor) {
                    this.templateEditor.setValue(patch.content);
                }
                if (typeof patch.subject === 'string' && patch.subject !== previous.subject) {
                    this.subject(patch.subject);
                }
                if (typeof patch.customCss === 'string' && patch.customCss !== previous.customCss && this.customCssEditor) {
                    this.customCssEditor.setValue(patch.customCss);
                }
            } finally {
                this._suppressChangeEvents = false;
            }

            next = this._readPanelBuffers();
            if (next.content !== previous.content || next.subject !== previous.subject || next.customCss !== previous.customCss) {
                this.onContentChange();
            }

            return next;
        },

        _navigatePanel: function (identifier, revision, workingDraft) {
            var self = this,
                state = this._getPanelState(),
                context = state.snapshot(),
                reply = panelOperation.create($.Deferred(), state.snapshot),
                refusal = panelOperation.guard(context, revision, false, !workingDraft && state.canSelect()),
                generation = state.generation() + 1,
                request;

            if (refusal) {
                reply.finish(refusal);
            } else if (this._isDestructiveBusy() || this._saveDraftInFlight || this._isConfirmationOpen()) {
                reply.finish('busy');
            } else if (typeof identifier !== 'string' || !identifier.trim()) {
                reply.finish('invalid');
            } else if (workingDraft && !context.readOnly) {
                reply.finish('success');
            } else if (this.draftManager && this.draftManager.isDirty()) {
                reply.finish('dirty');
            } else {
                request = workingDraft
                    ? this.editWorkingDraft()
                    : this.loadTemplate(identifier.trim(), null, null, false);

                request.done(function (response) {
                    if (state.generation() !== generation) {
                        reply.finish('superseded');

                        return;
                    }

                    if (!response || !response.success || !state.snapshot().ready) {
                        reply.finish('failure');

                        return;
                    }

                    if (self.templateSidebar) {
                        self.templateSidebar.activeId(self.currentTemplateId());
                        self.templateSidebar.activeOverrideId(self._currentEntityId);
                        self.templateSidebar.activeLegacyId(self._legacyId);
                        self.templateSidebar.expandTemplate(self.currentTemplateId());
                    }
                    reply.finish('success');
                }).fail(function (xhr, status) {
                    reply.finish(state.generation() === generation ? panelOperation.transportStatus(status) : 'superseded');
                });
            }

            return reply.promise;
        },

        _isDestructiveBusy: function () {
            return this._publishing || this._confirming || this._confirmedRequests.size > 0;
        },

        _isConfirmationOpen: function () {
            return this.confirmModalVisible() || (this.publishDialog && this.publishDialog.isVisible());
        },

        _touchPanelRevision: function () {
            var preview = this._previewOperation,
                save = this._saveOperation,
                retry = save && !this._draftSaveRequest && this.draftManager && this.draftManager.isDirty();

            this._getPanelState().change();
            if (preview) {
                preview.finish('superseded');
            }
            if (save) {
                save.finish('superseded');
            }
            if (retry) {
                this.draftManager.reschedule();
            }
        },

        _retirePanelOperations: function (status) {
            clearTimeout(this._previewDebounceTimer);
            this._previewDebounceTimer = null;
            this._cancelPreview(status);
            if (this._saveOperation) {
                this._saveOperation.finish(status);
            }
        },


        /**
         * Toggle the more actions dropdown menu.
         */
        toggleMoreMenu: function () {
            if (this.moreMenu) {
                this.moreMenu.toggle();
            }
        },

        /**
         * Close the more actions dropdown menu.
         */
        _closeMoreMenu: function () {
            if (this.moreMenu) {
                this.moreMenu.close();
            }
        },

        /**
         * Open the variable chooser panel.
         */
        openVariableChooser: function () {
            if (this.variableChooser) {
                if (this.variableChooser.isOpen()) {
                    this.variableChooser.close();
                } else {
                    this.variableChooser.open(
                        this.currentTemplateId(),
                        this.getEffectiveStoreId()
                    );
                }
            }
        },

        /**
         * Open the version history panel for the current template.
         */
        openVersionHistory: function () {
            this._closeMoreMenu();

            if (this.currentTemplateId() && this.versionHistory) {
                this.versionHistory.show(
                    this.currentTemplateId(),
                    this._currentOverrideStoreId !== null
                        ? this._currentOverrideStoreId
                        : this.getEffectiveStoreId()
                );
            }
        },

        /**
         * Reload the current template from the server.
         */
        reloadTemplate: function () {
            if (this.currentTemplateId()) {
                this.loadTemplate(
                    this.currentTemplateId(),
                    this._currentEntityId
                );
            }
        },

        /**
         * Reload drafts for the current template via the draft list panel.
         */
        loadDrafts: function () {
            if (this.draftListPanel && this.currentTemplateId()) {
                this.draftListPanel.loadDrafts(
                    this.currentTemplateId(),
                    this.getEffectiveStoreId()
                );
            }
        },

        /**
         * Open a preview of the current template in a new browser tab.
         *
         * The tab is opened by submitting a form with a `_blank` target, which browsers
         * only allow while the click that triggered it is still the current interaction.
         * The form is therefore built and submitted in the same step as the click, without
         * waiting for a compile: an unstyled tab is a poor preview, but a tab the popup
         * blocker swallows is no preview at all. The styles it carries are the ones the
         * in-page preview is showing, which is what makes the two tabs agree.
         */
        previewInNewTab: function () {
            var content, form, fields, providerCode;

            this._closeMoreMenu();

            content = this.templateEditor ? this.templateEditor.getValue() : '';

            if (!content) {
                return;
            }

            form = document.createElement('form');
            form.method = 'POST';
            form.action = this.urls.preview;
            form.target = '_blank';

            providerCode = this.selectedProvider() || 'mock';

            fields = {
                template_content: content,
                theme_css: this.themeEditor ? this.themeEditor.getThemeCss() : '',
                custom_css: this.customCssEditor ? this.customCssEditor.getValue() : '',
                // Without these the tab renders the utility classes with no styles at all
                // and falls back to the mock data source, so it shows both a different look
                // and different values than the preview it was opened from.
                tailwind_css: this._lastTailwindCss || '',
                provider_code: providerCode,
                entity_id: this.selectedEntityId ? this.selectedEntityId() : '',
                template_identifier: this.currentTemplateId(),
                form_key: this.formKey,
                store_id: this.getEffectiveStoreId(),
                raw: '1'
            };

            if (providerCode === 'custom') {
                fields.custom_variables = this.customDataEditor ? this.customDataEditor.getValue() : '';
            }

            Object.keys(fields).forEach(function (key) {
                var input = document.createElement('input');

                input.type = 'hidden';
                input.name = key;
                input.value = fields[key];
                form.appendChild(input);
            });

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        },

        /**
         * Handle mousedown on the split-pane resizer to start drag resizing.
         *
         * @param {Object} data
         * @param {Event} event
         */
        startResize: function (data, event) {
            var self = this,
                leftPanel = $('#ete-panel-left'),
                startX = event.clientX,
                startWidth = leftPanel.width(),
                onMouseMove,
                onMouseUp;

            event.preventDefault();
            $('body').css('cursor', 'col-resize');

            onMouseMove = function (e) {
                var container = leftPanel.closest('.ete-panels-container'),
                    newWidth = startWidth + (e.clientX - startX),
                    minWidth = 300,
                    maxWidth = container.width() - 350;

                newWidth = Math.max(minWidth, Math.min(maxWidth, newWidth));
                leftPanel.css('width', newWidth + 'px');
            };

            onMouseUp = function () {
                $(document).off('mousemove.eteResize');
                $(document).off('mouseup.eteResize');
                $('body').css('cursor', '');

                if (self.templateEditor) {
                    self.templateEditor.refresh();
                }

                if (self.themeEditor) {
                    self.themeEditor.refresh();
                }

                if (self.customCssEditor) {
                    self.customCssEditor.refresh();
                }
            };

            $(document).on('mousemove.eteResize', onMouseMove);
            $(document).on('mouseup.eteResize', onMouseUp);
        },

        /**
         * Handle clicks on the document to close menus when clicking outside.
         *
         * @param {Object} data
         * @param {Event} event
         * @return {boolean}
         */
        handleDocumentClick: function (data, event) {
            var target = $(event.target);

            if (!target.closest('.ete-more-menu, .ete-toolbar-action-more').length) {
                this._closeMoreMenu();
            }

            if (!target.closest('.ete-entity-search').length) {
                this.entityResults([]);
            }

            return true;
        },

        /**
         * Clean up timers and subscriptions when the component is destroyed.
         */
        destroy: function () {
            this._getPanelState().dispose();
            this._retirePanelOperations('cancelled');
            this._abortPendingRequests();
            clearTimeout(this._savedStatusTimer);
            clearTimeout(this._sidebarLoadTimer);

            if (this._previewDebounceTimer) {
                clearTimeout(this._previewDebounceTimer);
                this._previewDebounceTimer = null;
            }

            if (this._entitySearchTimer) {
                clearTimeout(this._entitySearchTimer);
                this._entitySearchTimer = null;
            }

            if (this._panelLeftScrollTimer) {
                clearTimeout(this._panelLeftScrollTimer);
                this._panelLeftScrollTimer = null;
            }

            this._clearBusyIndicatorTimer();

            $(document).off('keydown.eteShortcuts');
            $('body').off('themeChange.eteEditor');

            tailwindCompiler.destroy();

            this._super();
        }
    });
});
