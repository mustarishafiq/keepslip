import { Head, useForm } from '@inertiajs/react'
import Field from '../Field'

export default function Access({ isNew }) {
    const form = useForm({ password: '' })
    const submit = (e) => {
        e.preventDefault()
        form.post(isNew ? '/setup' : '/login', { onError: () => form.reset() })
    }

    return (
        <main className="access">
            <Head title={isNew ? 'Welcome' : 'Log in'} />
            <form className="access-card" onSubmit={submit}>
                <img src="/icon.svg" alt="" width="60" height="60" />
                <h1>{isNew ? 'Welcome to Keepslip' : 'Log in to Keepslip'}</h1>
                {isNew && <p className="lead">Choose a password for this page. Next, you’ll connect your Telegram bot.</p>}
                <Field label="Password" secret autoFocus autoComplete={isNew ? 'new-password' : 'current-password'} value={form.data.password}
                    onChange={(v) => form.setData('password', v)} error={form.errors.password} hint={isNew ? 'At least 10 characters.' : null} />
                <button className="primary" disabled={form.processing}>{isNew ? 'Continue' : 'Log in'}</button>
                {!isNew && (
                    <details>
                        <summary>Forgot your password?</summary>
                        <p>On the computer that runs Keepslip, open its folder in a terminal and run:</p>
                        <code>docker compose exec app php artisan keepslip:password</code>
                    </details>
                )}
            </form>
        </main>
    )
}
