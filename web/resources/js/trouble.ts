/**
 * For `onHttpException`: the server is busy or down for a moment, so the page stays and nothing written on it is lost.
 * Any other refusal, such as a game that is gone, shows its own page.
 */
export const stay = (then: () => void) => ({ status }: { status: number }) => {
    if (status !== 429 && status < 500) return;
    then();
    return false;
};
