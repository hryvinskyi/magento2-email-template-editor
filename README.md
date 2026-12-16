# Hryvinskyi Email Template Editor for Magento 2

A professional, feature-rich email template editor for Magento 2 that replaces the default email template management with a modern, real-time editing experience.

![Editor Overview](docs/screenshots/editor-overview.jpg)

## Features

- **Visual Template Editor** — CodeMirror-powered code editor with syntax highlighting, code folding, and bracket matching
- **Live Preview** — Real-time split-pane preview with desktop/mobile viewport toggle
- **Template Sidebar with Filters** — Browse templates by module group, filter by All / Customized / Default
- **Draft Management** — Create, rename, duplicate, delete drafts with auto-save
- **Reset to Default** — Remove every customization of a template in the selected store view: drafts, scheduled and published versions, switched on or off. That store view then uses the All Store Views version when there is one, otherwise the template the store uses without the editor. The version history stays, so a published version can be restored as a draft. A customization saved under **Marketing** > **Communications** > **Email Templates** is not removed
- **Safe for Teams** — Two colleagues saving, publishing, deleting or resetting the same template in the same store view are handled one after the other, so one change never mixes with another. Deleting a version that a colleague published or deleted meanwhile is refused, and the message asks you to reload the template
- **AI Assistants** — With the separate add-on package `hryvinskyi/magento2-email-template-editor-mcp`, an assistant connected through MCP Server (Model Context Protocol, the standard AI tools use to connect to a store) can read and preview templates, and, once an administrator allows writing, save drafts kept apart from the draft you are editing. It never publishes: publishing stays in the Admin
- **Publish with Schedule** — Publish immediately or schedule for a date range, with changes summary
- **Schedule Timeline** — Visual progress bar with start/end dates, duration, and status (Active / Scheduled / Expired)
- **Version History** — Full history with diff viewer, preview, and one-click restore
- **Variable Chooser** — Searchable slide-in panel with grouped variables and recently used tracking
- **Theme System** — JSON-based themes with import/export
- **Custom CSS & Tailwind** — Write custom CSS or use Tailwind utilities, auto-inlined for email clients
- **Send Test Email** — Send preview to any email address for real client testing
- **Keyboard Shortcuts** — `Ctrl+S` save, `Ctrl+Shift+P` publish, `Ctrl+Enter` refresh, `Ctrl+Shift+H` history, `Ctrl+Shift+E` test email, `Escape` close
- **Confirmation Dialogs** — Styled modals for all destructive actions to prevent accidental data loss
- **Sample Data Providers** — Mock data, last order/customer, specific order search, or custom JSON variables
- **Store View Overrides** — Different templates per store view
- **Admin User Tracking** — Created by, last edited by, timestamps on all overrides

## Requirements

- Magento 2.4.6+
- PHP 8.1+
- `hryvinskyi/magento2-configuration-fields`

## Installation

### Composer

```bash
composer require hryvinskyi/magento2-email-template-editor
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

### Manual

1. Copy the module to `app/code/Hryvinskyi/EmailTemplateEditor/`
2. Run:
```bash
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

## Configuration

Navigate to **Stores > Configuration > Hryvinskyi > Email Template Editor > General Settings** to enable/disable the editor.

## Usage

### Accessing the Editor

Open **Marketing** > **Communications** > **Email Template Editor** in the Admin.

### Editing a Template

1. Select a template from the left sidebar
2. Edit the HTML content in the code editor
3. Preview changes in the right panel. The preview shows inline styles and embedded images. It disables links and blocks network requests, including images loaded by URL, to keep sample data private. These restrictions apply only to the preview.
4. Use the variable chooser to insert template variables
5. Add custom CSS or apply a theme
6. Save as draft or publish when ready

### Managing Overrides

Each template can have multiple overrides:
- **Drafts** - Work-in-progress versions (auto-saved)
- **Published** - Live overrides applied to transactional emails
- **Scheduled** - Overrides with active date ranges

Opening a template by name selects the newest active draft for the selected store view. If the editor shows an inherited version, saving a draft creates or updates the working draft in the selected store view. Scheduled versions are read-only. Use **Back to draft** to work on changes separately.

The editor shows one published version beside a template. The on/off switch, the notice above a draft and **View published version** all use that version. The editor uses only the versions of the template you opened. A copy of a template made for a theme (`<template>/<Vendor/theme>`) is a separate template in the list. You open, edit and publish it under its own name. The editor picks the published version as follows:

1. If you opened a published version, it is that version.
2. Otherwise, it is the template's own version in use for the store view now, chosen in this order:
   1. A version whose dates include today comes before a version without dates.
   2. Within each of these, the store view's version comes before the All Store Views version.
   3. If versions are still equal, the oldest one is used.
3. If no version is in use now, it is the newest version that was switched off, first in the store view and then in All Store Views. You can switch it back on from the toolbar.
4. A version whose start date is still in the future, or whose end date has passed, is not in use and is not offered as switched off. If no other version applies, the editor shows no published version. Change the dates of such a version from the sidebar.

### Publishing Workflow

1. Edit the template content
2. Click **Publish** (or `Ctrl+Shift+P`)
3. Review the changes summary
4. Add a version comment
5. Choose immediate or scheduled publishing
6. Confirm to publish

## Adding a panel

Register a child of the `emailTemplateEditor` UI component with `displayArea` set to `editorPanels`. Resolve the parent through `uiRegistry` and call `getEditorPanelApi()`. The [panel contract](view/adminhtml/web/js/email-editor/editor-panels.d.ts) lists the available operations and their results.

Read `getContext()` and check `ready` before using a buffer. Pass the current `revision` to each operation. `readBuffers()` includes the live HTML, subject, custom CSS and theme CSS. `writeBuffers()` accepts draft changes to the first three only. Call `editWorkingDraft()` to return from a read-only version. Await `preview()` or `save()` and check the returned `success` and `status` before reporting completion. Pass an optional `AbortSignal` to `save(revision, signal)` to cancel a save before submission. A request already sent can still complete. If a revision was superseded, read the new context before deciding whether to retry. Dispose the subscription returned by `subscribe()` when the panel closes permanently.

## License

MIT - Copyright (c) 2026 Volodymyr Hryvinskyi. All rights reserved.




