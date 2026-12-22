import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface SudoProps {
    requiresTotp: boolean;
}

export default function Sudo({ requiresTotp }: SudoProps) {
    const { data, setData, post, processing, errors } = useForm({
        password: '',
        code: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/sudo');
    };

    return (
        <AuthLayout title="Confirm your identity" description="Sudo confirmation is valid for 10 minutes.">
            <Head title="Confirm identity" />

            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-2">
                    <Label htmlFor="sudo-password">Password</Label>
                    <Input
                        id="sudo-password"
                        type="password"
                        required
                        autoFocus
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                    />
                    <InputError message={errors.password} />
                </div>

                {requiresTotp && (
                    <div className="grid gap-2">
                        <Label htmlFor="sudo-code">Authenticator code</Label>
                        <Input
                            id="sudo-code"
                            type="text"
                            inputMode="numeric"
                            maxLength={6}
                            required
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value)}
                            placeholder="123456"
                        />
                        <InputError message={errors.code} />
                    </div>
                )}

                <Button type="submit" className="w-full" disabled={processing}>
                    Confirm
                </Button>
            </form>
        </AuthLayout>
    );
}
