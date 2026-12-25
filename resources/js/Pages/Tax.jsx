import { router } from '@inertiajs/react'
import { useState } from 'react'
import Art from '../Art'
import Dialog from '../Dialog'
import { day, shortDay } from '../format'
import Shell, { openReceipt } from '../Shell'

const setCountry = (country) => router.put('/tax/country', { country })
const decide = (id, tax_part, tax_amount) => router.put(`/tax/receipts/${id}`, { tax_part, tax_amount }, { preserveScroll: true, preserveState: true })
const guide = 'https://github.com/mustarishafiq/keepslip/blob/main/docs/tax-packs.md'

export default function Tax({ countries, pack, years, total, receipts, unread, hints, moreHints, reliefs }) {
    const [open, setOpen] = useState(null)

    if (!pack) {
        return (
            <Shell title="Tax">
                <section className="empty">
                    <Art category="folder" bare />
                    <h2>Where do you pay tax?</h2>
                    <p>Keepslip then shows what you can claim, and puts those receipts in one file.</p>
                    <div className="countries">{Object.entries(countries).map(([code, name]) => <button key={code} type="button" className="primary" onClick={() => setCountry(code)}>{name}</button>)}</div>
                    <a className="add-country" href={guide} target="_blank" rel="noreferrer">Add another country</a>
                </section>
            </Shell>
        )
    }
    const relief = reliefs.find((r) => r.id === open)
    const file = (name) => `/tax/${pack.year}/${name}`

    return (
        <Shell title={`Tax ${pack.year}`} subtitle={`${pack.name}, bought ${day(pack.starts, { day: 'numeric', month: 'long' })} to ${day(pack.ends, { day: 'numeric', month: 'long' })}`}>
            {years.length > 1 && <div className="chips" role="group" aria-label="Year">{years.map((y) => <button key={y} type="button" aria-pressed={y === pack.year} onClick={() => router.get('/tax', { year: y })}>{y}</button>)}</div>}
            <section className="hero">
                <div>
                    <p>Counted so far</p>
                    <h2>{pack.currency} {total}</h2>
                    <p>{receipts ? `From ${receipts} receipt${receipts === 1 ? '' : 's'}, after limits.` : 'Choose the receipts that count, then download them in one file.'}</p>
                </div>
                <Art category="folder" bare />
                {receipts > 0 && <div className="files"><a className="button" href={file('pack.zip')}>Download tax pack</a><a className="button faint" href={file('receipts.csv')}>Only the list</a></div>}
            </section>
            {unread > 0 && <button type="button" className="strip" onClick={() => router.get('/receipts', { show: 'check' })}>{unread} receipt{unread === 1 ? ' isn’t' : 's aren’t'} saved yet, so {unread === 1 ? 'it is' : 'they are'} not in here. <b>Check</b></button>}

            {hints.length > 0 && (
                <section>
                    <div className="section-head"><h2>Do these count?</h2></div>
                    <ul className="hints">
                        {hints.map((r) => (
                            <li key={r.id}>
                                <button type="button" className="what" onClick={() => openReceipt(r.id)}>
                                    <Art category={r.category} />
                                    <span className="grow"><b>{r.item}</b><small>{r.shop}, {shortDay(r.boughtOn)}</small></span>
                                    <span className="sum"><b>{r.amount}</b><small>{r.whole ? r.currency : `of ${r.total}`}</small></span>
                                </button>
                                <p>{r.relief}, because of “{r.because}”</p>
                                <div className="answers">
                                    <button type="button" className="primary" onClick={() => decide(r.id, r.hint, r.amount)} aria-label={`Count ${r.item}`}>Count it</button>
                                    <button type="button" className="second" onClick={() => decide(r.id, 'none')} aria-label={`Leave out ${r.item}`}>Leave out</button>
                                </div>
                            </li>
                        ))}
                    </ul>
                    {moreHints > 0 && <p className="aside">{moreHints} more after these.</p>}
                </section>
            )}

            <section>
                <div className="section-head"><h2>What you can claim</h2></div>
                <div className="reliefs">
                    {reliefs.map((r) => (
                        <button key={r.id} type="button" className="covered" onClick={() => setOpen(r.id)}>
                            <Art category={r.art} />
                            <span><b>{r.name}</b><small className={r.part ? 'blue' : ''}>{r.part ? `${r.counted} of ${r.limit}` : `Up to ${r.limit}`}</small></span>
                            <span className="meter" aria-hidden="true"><span className={r.part >= 1 ? 'full' : ''} style={{ width: `${r.part * 100}%` }} /></span>
                        </button>
                    ))}
                </div>
                <p className="aside">Something missing? Open any receipt and choose its relief. {pack.missing}</p>
            </section>

            <section className="fine-print">
                <h2>Before you file</h2>
                <p>Keepslip adds up what you choose. It doesn’t know if you meet every condition, so check with the tax office. {pack.keep}</p>
                <p>Limits last checked on {day(pack.checked)}:</p>
                <ul>{Object.values(pack.sources).map((s) => <li key={s.url}><a href={s.url} target="_blank" rel="noreferrer">{s.title}</a></li>)}</ul>
                <button type="button" className="quiet" onClick={() => setCountry(null)}>Change country</button>
            </section>

            {relief && (
                <Dialog title={relief.name} onClose={() => setOpen(null)}>
                    <div className="dialog-body relief">
                        <div className="tally"><Art category={relief.art} /><div><b>{pack.currency} {relief.counted}</b><small>of {relief.limit} counted</small></div></div>
                        {relief.over && <p className="note">You chose {pack.currency} {relief.claimed}. Only {relief.counted} counts, because of the limits.</p>}
                        {relief.parts.map((p) => (
                            <section key={p.id}>
                                <h3>{p.name}</h3>
                                {p.limit && <p><b>Up to {pack.currency} {p.limit}</b> of this relief.</p>}
                                <p>{p.covers}</p>
                                {p.excludes && <p><b>Not included:</b> {p.excludes}</p>}
                                {p.condition && <p><b>Condition:</b> {p.condition}</p>}
                                <a href={pack.sources[p.source].url} target="_blank" rel="noreferrer">{pack.sources[p.source].title}</a>
                            </section>
                        ))}
                        {relief.rows.length > 0 && <section><h3>Your receipts</h3>
                            <ul className="rows">{relief.rows.map((r) => (
                                <li key={r.id}><button type="button" onClick={() => { setOpen(null); openReceipt(r.id) }}>
                                    <Art category={r.category} />
                                    <span className="grow"><b>{r.item}</b><small>{r.shop}, {shortDay(r.boughtOn)}</small></span>
                                    <span className="sum"><b>{r.amount}</b></span></button></li>
                            ))}</ul></section>}
                    </div>
                </Dialog>
            )}
        </Shell>
    )
}
