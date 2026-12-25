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

export default function ReceiptDialog({ receipt, categories, taxPacks, onClose }) {
    const [deleting, setDeleting] = useState(false)
    const form = useForm({
        item: receipt.named ?? '', shop: receipt.shop ?? '', category: receipt.category ?? 'other', currency: receipt.currency ?? '',
        total: receipt.amount, bought_on: receipt.boughtOn ?? '', cover_ends_on: receipt.coverEndsOn ?? '',
        tax_part: receipt.taxPart ?? '', tax_amount: receipt.taxAmount ?? '',
    })
    const pack = taxPacks.find((p) => form.data.bought_on >= p.starts && form.data.bought_on <= p.ends)
    const part = pack?.reliefs.flatMap((r) => r.parts).find((p) => p.id === form.data.tax_part)
    const sameMoney = pack?.currency === form.data.currency.trim().toUpperCase()
    const choosePart = (id, amount) => {
        form.setData((data) => ({ ...data, tax_part: id, tax_amount: ['', 'none'].includes(id) ? '' : amount ?? (data.tax_amount || (sameMoney ? data.total : '')) }))
        form.clearErrors('tax_part', 'tax_amount')
    }
    // Another year has other reliefs, so a choice made for the old one does not carry over.
    form.transform((data) => (pack ? data : { ...data, tax_part: data.tax_part === 'none' ? 'none' : '', tax_amount: '' }))
    const field = (name, label, more) => (
        <Field label={label} value={form.data[name]} error={form.errors[name]} onChange={(v) => { form.setData(name, v); form.clearErrors(name) }} autoCapitalize="sentences" {...more} />
    )
    const reading = receipt.status === 'reading'

    if (deleting) {
        return (
            <Dialog title="Delete this receipt?" onClose={() => setDeleting(false)}>
                <div className="dialog-body"><p>{receipt.item} and its photo will be deleted. This can’t be undone.{receipt.taxAmount && ' It counts for tax, so you may need it later.'}</p></div>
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
                            <div className="money">{field('currency', 'Currency', { maxLength: 3, autoCapitalize: 'characters' })}{field('total', 'Total', { inputMode: 'decimal', onChange: (v) => {
                                form.setData((data) => ({ ...data, total: v, tax_amount: part && sameMoney && data.tax_amount === data.total ? v : data.tax_amount }))
                                form.clearErrors('total')
                            } })}</div>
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
                            {pack && (
                                <>
                                    <div className="field"><label htmlFor="tax">Tax {pack.year}</label>
                                        <div className="input"><select id="tax" value={part || form.data.tax_part === 'none' ? form.data.tax_part : ''} onChange={(e) => choosePart(e.target.value)}>
                                            <option value="">Not decided</option><option value="none">Not for tax</option>
                                            {pack.reliefs.map((r) => (r.parts.length === 1
                                                ? <option key={r.id} value={r.parts[0].id}>{r.name}</option>
                                                : <optgroup key={r.id} label={r.name}>{r.parts.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</optgroup>))}
                                        </select></div>
                                        {form.errors.tax_part ? <p className="error" role="alert">{form.errors.tax_part}</p> : part && <p className="hint">{part.covers}{part.condition && ` ${part.condition}`}</p>}
                                    </div>
                                    {receipt.hint && !form.data.tax_part && <button type="button" className="second" onClick={() => choosePart(receipt.hint.part, receipt.hint.amount)}>Count {pack.currency} {receipt.hint.amount} for {pack.reliefs.find((r) => r.parts.some((p) => p.id === receipt.hint.part)).name}?</button>}
                                    {part && field('tax_amount', `Amount for tax (${pack.currency})`, { inputMode: 'decimal', hint: 'Leave out anything on the receipt that doesn’t count.' })}
                                </>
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
