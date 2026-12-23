import { apiRequest } from '@/lib/api';

let openDialog: (() => void) | null = null;
let pending: { promise: Promise<boolean>; resolve: (confirmed: boolean) => void } | null = null;

/** Asks the user to confirm their identity. Resolves to false if they cancel. */
export function requestSudo(): Promise<boolean> {
    if (openDialog === null) {
        return Promise.resolve(false);
    }

    if (pending === null) {
        let resolve: (confirmed: boolean) => void = () => {};
        const promise = new Promise<boolean>((done) => {
            resolve = done;
        });
        pending = { promise, resolve };
        openDialog();
    }

    return pending.promise;
}

export function settleSudo(confirmed: boolean): void {
    const current = pending;
    pending = null;
    current?.resolve(confirmed);
}

export function registerSudoDialog(open: () => void): () => void {
    openDialog = open;

    return () => {
        if (openDialog === open) {
            openDialog = null;
            settleSudo(false);
        }
    };
}

/** What an account can confirm its identity with. */
export interface SudoMethods {
    password: boolean;
    passkey: boolean;
    totp: boolean;
}

/** Resolves to true at once if the identity was confirmed in the last 10 minutes. */
export async function ensureSudo(): Promise<boolean> {
    const { data } = await apiRequest<SudoMethods & { confirmed: boolean }>('/sudo/methods');
    return data.confirmed || requestSudo();
}
