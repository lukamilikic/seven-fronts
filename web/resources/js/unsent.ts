// Text that was written but not sent yet. This tab keeps it through a reload, a dropped connection or a look at the map, and signing out clears it.
export const unsent = {
    read: (key: string) => sessionStorage.getItem(key),
    keep: (key: string, text: string) => { if (text) sessionStorage.setItem(key, text); else sessionStorage.removeItem(key); },
};
