/** A uiComponent child with displayArea `editorPanels` can resolve its parent to obtain the editor API. */
export interface EditorPanelHost {
    getEditorPanelApi(): EditorPanelApi;
}

export interface EditorContext {
    readonly storeId: number;
    readonly storeName: string;
    readonly templateIdentifier: string;
    readonly templateStatus: string;
    readonly legacyId: number | null;
    readonly overrideId: number | null;
    readonly overrideStoreId: number | null;
    readonly hasDraft: boolean;
    readonly hasPublished: boolean;
    readonly readOnly: boolean;
    readonly viewingDefault: boolean;
    readonly loading: boolean;
    readonly ready: boolean;
    readonly revision: number;
}

export interface EditorBuffers {
    content: string;
    subject: string;
    customCss: string;
    themeCss: string;
}

export type BufferPatch = Partial<Pick<EditorBuffers, 'content' | 'subject' | 'customCss'>>;
export type EditorFailure = 'not_ready' | 'read_only' | 'invalid' | 'dirty' | 'empty' | 'busy'
    | 'superseded' | 'cancelled' | 'timeout' | 'failure';
export type EditorOutcome<T = object> = ({success: true; status: 'success'; context: EditorContext} & T)
    | {success: false; status: EditorFailure; context: EditorContext};

/** jQuery-compatible awaitable result. Every operation resolves with an outcome. */
export interface EditorOperation<T = object> extends PromiseLike<EditorOutcome<T>> {
    done(listener: (result: EditorOutcome<T>) => void): EditorOperation<T>;
}

export interface EditorVariableGroup {
    label: string;
    variables: Array<{label: string; value: string}>;
}

export interface EditorTemplate {
    id: string;
    label: string;
    module: string;
    overrides: Array<{status?: string; source?: string}>;
}

export interface EditorPanelApi {
    getContext(): EditorContext;
    /** Observe future changes. Read the initial snapshot with getContext(). */
    subscribe(listener: (context: EditorContext) => void): {dispose(): void};
    readBuffers(expectedRevision: number): EditorOutcome<{buffers: EditorBuffers}>;
    writeBuffers(patch: BufferPatch, expectedRevision: number): EditorOutcome<{buffers: EditorBuffers}>;
    editWorkingDraft(expectedRevision: number): EditorOperation;
    selectTemplate(identifier: string, expectedRevision: number): EditorOperation;
    listVariables(expectedRevision: number): EditorOperation<{groups: EditorVariableGroup[]}>;
    listTemplates(expectedRevision: number): EditorOperation<{templates: EditorTemplate[]}>;
    getDefaultSource(expectedRevision: number): EditorOperation<{source: {content: string; subject: string}}>;
    preview(expectedRevision: number): EditorOperation<{html: string}>;
    /** The signal cancels a save while it waits to send its request. */
    save(expectedRevision: number, signal?: AbortSignal): EditorOperation;
}
