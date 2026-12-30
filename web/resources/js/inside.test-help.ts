// For the tests: runs something that belongs in a component, without a browser.
import { createRenderer } from 'vue';

Object.assign(globalThis, { document: { addEventListener: () => {}, removeEventListener: () => {} } });
const nothing = () => ({});
const { createApp } = createRenderer<object, object>({
    createElement: nothing, createText: nothing, createComment: nothing, setText: nothing, setElementText: nothing,
    insert: nothing, remove: nothing, patchProp: nothing, parentNode: () => null, nextSibling: () => null,
});

/** What `use` gives back, as if a page had asked for it. */
export function inside<T>(use: () => T): T {
    let made: T;
    createApp({ setup() { made = use(); return () => null; } }).mount({});
    return made!;
}
