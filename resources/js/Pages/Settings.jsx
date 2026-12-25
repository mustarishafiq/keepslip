import { Head, router, useForm, usePoll } from '@inertiajs/react'
import { QRCodeSVG } from 'qrcode.react'
import { useEffect, useRef, useState } from 'react'
import Dialog from '../Dialog'
import Field from '../Field'
import Shell from '../Shell'

const icons = {
    bot: ['#d8e4ff', <><path d="M6 22L42 7l-6 34-12-9-6 7-2-12z" fill="#2257e7" /><path d="M16 27l20-15-12 20z" fill="#cfe0ff" /></>],
    reader: ['#ffe8d2', <><path d="M12 5h24v38l-4-3-4 3-4-3-4 3-4-3-4 3z" fill="#fff" /><path d="M18 14h12M18 21h12M18 28h7" stroke="#1b2b4f" strokeWidth="3" strokeLinecap="round" /><circle cx="33" cy="31" r="7" fill="#cfe0ff" stroke="#ff8a3d" strokeWidth="3.500" /><path d="M38 36l5 5" stroke="#ff8a3d" strokeWidth="4" strokeLinecap="round" /></>],
    reminders: ['#fdeec4', <><path d="M24 6a13 13 0 0 1 13 13v11l5 6H6l5-6V19A13 13 0 0 1 24 6z" fill="#f2b705" /><path d="M17 20a7 7 0 0 1 5-7" stroke="#fff3c2" strokeWidth="3" strokeLinecap="round" /><path d="M18 39h12a6 6 0 0 1-12 0z" fill="#1b2b4f" /></>],
    people: ['#d5f3ee', <><circle cx="18" cy="16" r="8" fill="#12a594" /><path d="M4 40c0-9 6-14 14-14s14 5 14 14z" fill="#12a594" /><circle cx="34" cy="19" r="6" fill="#1b2b4f" /><path d="M34 28c6 0 10 4 10 12h-9c0-5-1-9-4-11z" fill="#1b2b4f" /></>],
}

function Tile({ kind }) {
    return <span className="tile" style={{ background: icons[kind][0] }}><svg viewBox="0 0 48 48" fill="none" aria-hidden="true">{icons[kind][1]}</svg></span>
}

export default function Settings({ bot, reader, models, people, ownerId, reminders, invite }) {
    const [open, setOpen] = useState(null)
    const close = () => setOpen(null)
    usePoll(4000, { only: ['bot', 'reader', 'people', 'ownerId', 'invite'] })

    const left = [bot.connected, reader.connected, ownerId !== null].filter((done) => !done).length
    useEffect(() => {
        // A first guess, so reminders come at a sensible hour without asking.
        if (!reminders.timezone) router.put('/reminders', { timezone: Intl.DateTimeFormat().resolvedOptions().timeZone, hour: reminders.hour }, { preserveScroll: true, preserveState: true })
    }, [])
    const Frame = left ? SetupFrame : Shell
    const model = models.find((m) => m.id === reader.model)?.name ?? reader.model

    return (
        <>
        <Frame title={left ? 'Set up Keepslip' : 'Settings'} plain subtitle={left ? `${left === 1 ? 'One step' : `${left} steps`} left before your first receipt.` : null}>
            <div className="settings">
                {!left && bot.status?.ok && !reader.error && (
                    <section className="ready">
                        <div><h2>Ready for receipts</h2><p>Send a photo of a receipt to @{bot.username}.</p></div>
                        <a className="button" href={`https://t.me/${bot.username}`} target="_blank" rel="noreferrer">Open Telegram</a>
                    </section>
                )}
                <ul className="cards">
                    <li>
                        <Tile kind="bot" />
                        <div className="about">
                            <h2>Telegram bot</h2>
                            {!bot.connected && <p>You send your receipts to this bot.</p>}
                            {bot.connected && <p>{bot.username ? `@${bot.username}` : 'Connected'}</p>}
                            {bot.connected && <Status ok={bot.status?.ok} text={bot.status?.text ?? 'Starting. If this stays for a minute, the bot program is not running.'} />}
                        </div>
                        <button type="button" className={bot.connected ? 'second' : 'primary'} onClick={() => setOpen('bot')}>{bot.connected ? 'Change bot' : 'Connect bot'}</button>
                    </li>
                    <li>
                        <Tile kind="reader" />
                        <div className="about">
                            <h2>Receipt reader</h2>
                            <p>{reader.connected ? model : 'An AI model reads the shop, date and total.'}</p>
                            {reader.connected && reader.error && <Status ok={false} text={`The last receipt could not be read. ${reader.error}`} />}
                            {reader.connected && reader.noLimit && <Status ok={false} text="Your key has no spending limit." link={['Set one', 'https://openrouter.ai/settings/keys']} />}
                        </div>
                        <button type="button" className={reader.connected ? 'second' : 'primary'} onClick={() => setOpen('reader')}>{reader.connected ? 'Change reader' : 'Add key'}</button>
                    </li>
                    <li>
                        <Tile kind="people" />
                        <div className="about">
                            <h2>People</h2>
                            {ownerId === null && <p>{bot.connected ? 'Link your own Telegram, so the bot knows it’s you.' : 'Connect the bot first, then link your Telegram.'}</p>}
                            {ownerId !== null && <p>Each person sees only their own receipts. This page shows yours.</p>}
                        </div>
                        <button type="button" className={ownerId !== null || !bot.connected ? 'second' : 'primary'} disabled={!bot.username}
                            onClick={() => { router.post('/invite', {}, { preserveScroll: true }); setOpen('invite') }}>{ownerId !== null ? 'Invite someone' : 'Link my Telegram'}</button>
                        {people.length > 0 && (
                            <ul className="people">
                                {people.map((p) => (
                                    <li key={p.id}><span><b>{p.name}{p.id === ownerId && ' (you)'}</b><small>ID {p.telegram_id}</small></span>
                                        <button type="button" className="quiet" aria-label={`Remove ${p.name}`} onClick={() => setOpen(p)}>Remove</button></li>
                                ))}
                            </ul>
                        )}
                    </li>
                    {!left && (
                        <li>
                            <Tile kind="reminders" />
                            <div className="about"><h2>Reminders</h2><p>30 days and 7 days before a warranty ends, from {clock(reminders.hour)} in {(reminders.timezone ?? 'UTC').replaceAll('_', ' ')}.</p></div>
                            <button type="button" className="second" onClick={() => setOpen('reminders')}>Change time</button>
                        </li>
                    )}
                </ul>
                <div className="account">
                    <button type="button" className="quiet" onClick={() => setOpen('password')}>Change password</button>
                    {!left && <button type="button" className="quiet" onClick={() => router.post('/logout')}>Log out</button>}
                </div>
            </div>
        </Frame>

            {open === 'bot' && <BotDialog connected={bot.connected} onClose={close} />}
            {open === 'reader' && <ReaderDialog reader={reader} models={models} onClose={close} />}
            {open === 'invite' && <InviteDialog first={ownerId === null} invite={invite} people={people} onClose={close} />}
            {open === 'reminders' && <RemindersDialog reminders={reminders} onClose={close} />}
            {open === 'password' && <PasswordDialog onClose={close} />}
            {open?.id && (
                <Dialog title={`Remove ${open.name}?`} onClose={close}>
                    <div className="dialog-body"><p>{open.id === ownerId ? 'Your receipts are kept, but this page is empty until you link a Telegram account again. Link the same one to get them back.' : 'They can’t use the bot any more. Their receipts are kept, and come back if you invite them again.'}</p></div>
                    <div className="dialog-foot">
                        <button type="button" className="second" onClick={close}>Keep</button>
                        <button type="button" className="danger" onClick={() => router.delete(`/people/${open.id}`, { preserveScroll: true, onSuccess: close })}>Remove</button>
                    </div>
                </Dialog>
            )}
        </>
    )
}

function SetupFrame({ title, subtitle, children }) {
    return (
        <>
            <Head title={title} />
            <header className="bar">
                <span className="brand"><img src="/icon.svg" alt="" width="36" height="36" />Keepslip</span>
                <button type="button" className="quiet" onClick={() => router.post('/logout')}>Log out</button>
            </header>
            <main className="page"><h1>{title}</h1><p className="lead">{subtitle}</p>{children}</main>
        </>
    )
}

function Status({ ok, text, link }) {
    return <p className={ok ? 'status ok' : 'status warn'}><span aria-hidden="true" />{text}{link && <> <a href={link[1]} target="_blank" rel="noreferrer">{link[0]}</a></>}</p>
}

function FormDialog({ title, form, url, button, busy, onClose, children }) {
    const submit = (e) => {
        e.preventDefault()
        form.put(url, { preserveScroll: true, onSuccess: onClose })
    }

    return (
        <Dialog title={title} onClose={onClose}>
            <form onSubmit={submit}>
                <div className="dialog-body">{children}</div>
                <div className="dialog-foot">
                    <button type="button" className="second" onClick={onClose}>Cancel</button>
                    <button className="primary" disabled={form.processing}>{form.processing ? busy : button}</button>
                </div>
            </form>
        </Dialog>
    )
}

function BotDialog({ connected, onClose }) {
    const form = useForm({ token: '' })

    return (
        <FormDialog title={connected ? 'Change bot' : 'Connect your bot'} form={form} url="/telegram" button="Connect bot" busy="Checking…" onClose={onClose}>
            <ol className="steps">
                <li>Open <a href="https://t.me/BotFather" target="_blank" rel="noreferrer">@BotFather</a> in Telegram.</li>
                <li>Send <code>/newbot</code> and choose a name for your bot.</li>
                <li>Copy its reply and paste it here. The whole message is fine.</li>
            </ol>
            <Field label="Bot token" secret autoComplete="off" value={form.data.token} onChange={(v) => form.setData('token', v)} error={form.errors.token} hint="Anyone with the token can control your bot. It is stored encrypted." />
        </FormDialog>
    )
}

function ReaderDialog({ reader, models, onClose }) {
    const listed = models.some((m) => m.id === reader.model)
    const form = useForm({ key: '', model: reader.model })
    const [other, setOther] = useState(!listed)

    return (
        <FormDialog title="Receipt reader" form={form} url="/reader" button="Save reader" busy="Checking…" onClose={onClose}>
            <p>Photos are read by a model on <a href="https://openrouter.ai/settings/keys" target="_blank" rel="noreferrer">OpenRouter</a>. Make a key there, and give it a spending limit.</p>
            <Field label="OpenRouter key" secret autoComplete="off" value={form.data.key} onChange={(v) => form.setData('key', v)} error={form.errors.key}
                hint={reader.connected ? 'Leave empty to keep the current key.' : 'It is stored encrypted.'} />
            <fieldset>
                <legend>Model</legend>
                {models.map((m) => (
                    <label key={m.id} className="choice"><input type="radio" name="model" checked={!other && form.data.model === m.id} onChange={() => { setOther(false); form.setData('model', m.id) }} />
                        <span><b>{m.name}</b><small>{m.note}</small></span></label>
                ))}
                <label className="choice"><input type="radio" name="model" checked={other} onChange={() => { setOther(true); form.setData('model', listed ? '' : reader.model) }} />
                    <span><b>Another model</b><small>Not tested with Keepslip.</small></span></label>
            </fieldset>
            {other && <Field label="Model name" autoComplete="off" value={form.data.model} onChange={(v) => form.setData('model', v)} error={form.errors.model} hint="As OpenRouter writes it, such as maker/model." />}
        </FormDialog>
    )
}

function InviteDialog({ first, invite, people, onClose }) {
    const before = useRef(people.map((p) => p.id))
    const [self] = useState(first)
    const [copied, setCopied] = useState(false)
    const joined = people.find((p) => !before.current.includes(p.id))
    useEffect(() => setCopied(false), [invite])

    return (
        <Dialog title={self ? 'Link your Telegram' : 'Invite someone'} onClose={onClose}>
            <div className="dialog-body" aria-live="polite">
                {joined ? <p className="joined"><b>{joined.name}</b> can now send receipts to the bot.</p> : !invite ? <p>Making a link…</p> : (
                    <>
                        <p>{self ? 'Scan this with your phone, or open it on this device. Then press Start in Telegram.' : 'Send this link to one person. It works once, for one hour.'}</p>
                        <div className="qr"><QRCodeSVG value={invite} size={184} marginSize={2} title="QR code for the link" /></div>
                        {self ? <a className="button" href={invite} target="_blank" rel="noreferrer">Open Telegram</a> : (
                            <>
                                <div className="field"><label htmlFor="link">Link</label><div className="input"><input id="link" readOnly value={invite} onFocus={(e) => e.target.select()} /></div></div>
                                {navigator.clipboard && <button type="button" className="second" onClick={() => navigator.clipboard.writeText(invite).then(() => setCopied(true))}>{copied ? 'Copied' : 'Copy link'}</button>}
                            </>
                        )}
                    </>
                )}
            </div>
            {joined && <div className="dialog-foot"><button type="button" className="primary" onClick={onClose}>Done</button></div>}
        </Dialog>
    )
}

function PasswordDialog({ onClose }) {
    const form = useForm({ current: '', password: '' })

    return (
        <FormDialog title="Change password" form={form} url="/password" button="Change password" busy="Saving…" onClose={onClose}>
            <Field label="Current password" secret autoComplete="current-password" value={form.data.current} onChange={(v) => form.setData('current', v)} error={form.errors.current} />
            <Field label="New password" secret autoComplete="new-password" value={form.data.password} onChange={(v) => form.setData('password', v)} error={form.errors.password} hint="At least 10 characters. Other browsers will be logged out." />
        </FormDialog>
    )
}

const clock = (hour) => `${String(hour).padStart(2, '0')}:00`

function RemindersDialog({ reminders, onClose }) {
    const form = useForm({ timezone: reminders.timezone ?? 'UTC', hour: reminders.hour })
    const zones = [...new Set([form.data.timezone, 'UTC', ...Intl.supportedValuesOf('timeZone')])].sort()

    return (
        <FormDialog title="Reminder time" form={form} url="/reminders" button="Save time" busy="Saving…" onClose={onClose}>
            <div className="field"><label htmlFor="hour">From</label><div className="input"><select id="hour" value={form.data.hour} onChange={(e) => form.setData('hour', Number(e.target.value))}>
                {Array.from({ length: 24 }, (_, hour) => <option key={hour} value={hour}>{clock(hour)}</option>)}</select></div></div>
            <div className="field"><label htmlFor="zone">Time zone</label><div className="input"><select id="zone" value={form.data.timezone} onChange={(e) => form.setData('timezone', e.target.value)}>
                {zones.map((zone) => <option key={zone} value={zone}>{zone.replaceAll('_', ' ')}</option>)}</select></div>
                {form.errors.timezone && <p className="error" role="alert">{form.errors.timezone}</p>}</div>
            <p className="hint">Everyone who uses this bot gets reminders at this time. If this computer is off then, they come when it is back on.</p>
        </FormDialog>
    )
}
