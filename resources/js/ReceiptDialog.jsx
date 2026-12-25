import { router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import Art from './Art'
import Dialog from './Dialog'
import Field from './Field'
import { day } from './format'

const addYears = (iso, years) => {
    const [y, m, d] = iso.split('-').map(Number)
    // 29 February becomes 28 February in a year without one.
    const last = new Date(Date.UTC(y + years, m, 0)).getUTCDate()
    return `${y + years}-${String(m).padStart(2, '0')}-${String(Math.min(d, last)).padStart(2, '0')}`
}

export default function ReceiptDialog({ receipt, categories, onClose }) {
    const [deleting, setDeleting] = useState(false)
    const form = useForm({
        item: receipt.named ?? '', shop: receipt.shop ?? '', category: receipt.category ?? 'other', currency: receipt.currency ?? '',
        total: receipt.amount, bought_on: receipt.boughtOn ?? '', cover_ends_on: receipt.coverEndsOn ?? '',
    })
    const field = (name, label, more) => (
        <Field label={label} value={form.data[name]} error={form.errors[name]} onChange={(v) => { form.setData(name, v); form.clearErrors(name) }} autoCapitalize="sentences" {...more} />
    )
    const reading = receipt.status === 'reading'

    if (deleting) {
        return (
            <Dialog title="Delete this receipt?" onClose={() => setDeleting(false)}>
                <div className="dialog-body"><p>{receipt.item} and its photo will be deleted. This can’t be undone.</p></div>
                <div className="dialog-foot">
                    <button type="button" className="second" onClick={() => setDeleting(false)}>Keep</button>
                    <button type="button" className="danger" onClick={() => router.delete(`/receipts/${receipt.id}`)}>Delete</button>
                </div>
            </Dialog>
        )
    }

    return (
        <Dialog title={reading ? 'New receipt' : receipt.item} onClose={onClose} wide>
            <form onSubmit={(e) => { e.preventDefault(); form.put(`/receipts/${receipt.id}`) }}>
                <div className="dialog-body receipt">
                    <a className="photo" href={`/receipts/${receipt.id}/photo`} target="_blank" rel="noreferrer">
                        <img src={`/receipts/${receipt.id}/photo`} alt={`Receipt${receipt.shop ? ` from ${receipt.shop}` : ''}`} />
                        <span>Open photo</span>
                    </a>
                    {reading ? <p className="reading" role="status">Photo saved. Reading it now…</p> : (
                        <div className="fields">
                            {receipt.status === 'failed' && (
                                <div className="note"><p>This photo couldn’t be read. Type the details, or try again.</p>
                                    <button type="button" onClick={() => router.post(`/receipts/${receipt.id}/retry`, {}, { preserveState: true })}>Try again</button></div>
                            )}
                            {receipt.notes.map((note) => <p key={note} className="note">{note}</p>)}
                            {receipt.choices.length > 0 && (
                                <div className="note" role="group" aria-label="Purchase date">
                                    <p>Which day is {receipt.printed}?</p>
                                    <div>{receipt.choices.map((iso) => <button key={iso} type="button" aria-pressed={form.data.bought_on === iso} onClick={() => { form.setData('bought_on', iso); form.clearErrors('bought_on') }}>{day(iso)}</button>)}</div>
                                </div>
                            )}
                            <div className="with-art"><Art category={form.data.category} />{field('item', 'Item', { maxLength: 100, placeholder: 'What did you buy?' })}</div>
                            <div className="field"><label htmlFor="category">Kind</label>
                                <div className="input"><select id="category" value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
                                    {categories.map((c) => <option key={c} value={c}>{c[0].toUpperCase() + c.slice(1)}</option>)}</select></div></div>
                            {field('shop', 'Shop', { maxLength: 100, hint: receipt.company && receipt.company !== receipt.shop ? receipt.company : '' })}
                            <div className="money">{field('currency', 'Currency', { maxLength: 3, autoCapitalize: 'characters' })}{field('total', 'Total', { inputMode: 'decimal' })}</div>
                            {field('bought_on', 'Bought on', { type: 'date', hint: form.data.bought_on ? day(form.data.bought_on) : '' })}
                            {field('cover_ends_on', 'Warranty ends (optional)', { type: 'date', hint: form.data.cover_ends_on ? day(form.data.cover_ends_on) : '' })}
                            {form.data.bought_on && (
                                <div className="years" role="group" aria-label="Warranty length">
                                    {[1, 2, 3].map((n) => {
                                        const iso = addYears(form.data.bought_on, n)
                                        return <button key={n} type="button" aria-pressed={form.data.cover_ends_on === iso} onClick={() => { form.setData('cover_ends_on', iso); form.clearErrors('cover_ends_on') }}>{n} year{n > 1 && 's'}</button>
                                    })}
                                    <button type="button" aria-pressed={!form.data.cover_ends_on} onClick={() => form.setData('cover_ends_on', '')}>None</button>
                                </div>
                            )}
                            <button type="button" className="quiet delete" onClick={() => setDeleting(true)}>Delete receipt</button>
                        </div>
                    )}
                </div>
                {!reading && (
                    <div className="dialog-foot">
                        <button type="button" className="second" onClick={onClose}>Cancel</button>
                        <button className="primary" disabled={form.processing}>{form.processing ? 'Saving…' : 'Save receipt'}</button>
                    </div>
                )}
            </form>
        </Dialog>
    )
}
