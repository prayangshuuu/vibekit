import { ErrorNotice } from '@/components/error-notice';
import { FormField } from '@/components/form-field';
import { SubmitButton } from '@/components/submit-button';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useApiAction } from '@/hooks/use-api-action';
import { apiRequest, apiSubmit } from '@/lib/api';
import { provePasskey } from '@/lib/passkeys';
import { registerSudoDialog, settleSudo, type SudoMethods } from '@/lib/sudo';
import { type FormEvent, useEffect, useState } from 'react';

const PASSWORD_ONLY: SudoMethods = { password: true, passkey: false, totp: false };

/** Confirms identity in place, so the user keeps their page and anything they have typed. */
export function SudoDialog() {
    const [open, setOpen] = useState(false);
    const [methods, setMethods] = useState<SudoMethods>(PASSWORD_ONLY);
    const [password, setPassword] = useState('');
    const [code, setCode] = useState('');
    const { run, pending, error } = useApiAction();

    useEffect(
        () =>
            registerSudoDialog(() => {
                // If this fails, asking for the password is still right for most accounts.
                void apiRequest<SudoMethods>('/sudo/methods')
                    .then(({ data }) => setMethods(data))
                    .catch(() => setMethods(PASSWORD_ONLY))
                    .finally(() => setOpen(true));
            }),
        [],
    );

    const codeError = error?.field('code');
    const passwordError = error?.field('password');
    const needsCode = methods.totp || Boolean(codeError);
    const canConfirm = methods.password || methods.passkey;

    function close(confirmed: boolean) {
        setOpen(false);
        setPassword('');
        setCode('');
        settleSudo(confirmed);
    }

    async function submit(event: FormEvent) {
        event.preventDefault();
        event.stopPropagation();
        if (!methods.password) {
            return confirmWithPasskey();
        }
        if ((await run('password', () => apiSubmit('/sudo', 'POST', { password, code: code || null }))).ok) {
            close(true);
        }
    }

    async function confirmWithPasskey() {
        const result = await run('passkey', async () =>
            apiSubmit('/sudo/passkey/verify', 'POST', { ...(await provePasskey('/sudo/passkey/options')), code: code || null }),
        );
        if (result.ok) {
            close(true);
        }
    }

    async function emailPasswordLink() {
        if ((await run('link', () => apiSubmit('/sudo/password-link', 'POST'))).ok) {
            window.location.assign('/login');
        }
    }

    return (
        <Dialog open={open} onOpenChange={(next) => !next && close(false)}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{canConfirm ? 'Confirm your identity' : 'Set a password first'}</DialogTitle>
                    <DialogDescription>
                        {canConfirm
                            ? 'This protects sensitive actions. You will not be asked again for 10 minutes.'
                            : 'Sensitive actions need a password or passkey, and your account has neither yet. We can email you a link to set a password. You will be signed out until you use it.'}
                    </DialogDescription>
                </DialogHeader>
                {error && !passwordError && !codeError && <ErrorNotice error={error} />}
                {canConfirm ? (
                    <form onSubmit={(event) => void submit(event)} className="space-y-4">
                        {methods.password && (
                            <FormField id="sudo-dialog-password" label="Current password" error={passwordError}>
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="password"
                                        autoComplete="current-password"
                                        required
                                        autoFocus
                                        value={password}
                                        onChange={(e) => setPassword(e.target.value)}
                                    />
                                )}
                            </FormField>
                        )}
                        {needsCode && (
                            <FormField id="sudo-dialog-code" label="Authenticator code" error={codeError}>
                                {(control) => (
                                    <Input
                                        {...control}
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        maxLength={6}
                                        required
                                        autoFocus={!methods.password || Boolean(codeError)}
                                        value={code}
                                        onChange={(e) => setCode(e.target.value)}
                                    />
                                )}
                            </FormField>
                        )}
                        {methods.password && methods.passkey && (
                            <SubmitButton
                                type="button"
                                variant="outline"
                                className="w-full"
                                pending={pending === 'passkey'}
                                disabled={pending !== null || (needsCode && code.length !== 6)}
                                onClick={() => void confirmWithPasskey()}
                            >
                                Use a passkey instead
                            </SubmitButton>
                        )}
                        <DialogFooter className="gap-2 sm:gap-0">
                            <Button type="button" variant="outline" onClick={() => close(false)}>
                                Cancel
                            </Button>
                            <SubmitButton pending={pending !== null}>{methods.password ? 'Confirm' : 'Confirm with passkey'}</SubmitButton>
                        </DialogFooter>
                    </form>
                ) : (
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button type="button" variant="outline" onClick={() => close(false)}>
                            Cancel
                        </Button>
                        <SubmitButton type="button" pending={pending !== null} onClick={() => void emailPasswordLink()}>
                            Email me a link
                        </SubmitButton>
                    </DialogFooter>
                )}
            </DialogContent>
        </Dialog>
    );
}
