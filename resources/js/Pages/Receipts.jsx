import { router } from '@inertiajs/react'
import { useEffect, useRef, useState } from 'react'
import { day } from '../format'
import Rows from '../Rows'
import Shell from '../Shell'

const filters = [['all', 'All'], ['covered', 'Under warranty'], ['check', 'To check']]

export default function Receipts({ rows, more, query, show, total }) {
    const [text, setText] = useState(query)
    const sent = useRef(query)
    const go = (q, filter) => {
        sent.current = q
        router.get('/receipts', { ...(q && { q }), ...(filter !== 'all' && { show: filter }) }, { preserveState: true, preserveScroll: true, replace: true })
    }

    useEffect(() => {
        // Only when the words changed: searching again would close an open receipt.
        const timer = setTimeout(() => text.trim() !== sent.current && go(text.trim(), show), 250)
        return () => clearTimeout(timer)
    }, [text])

    const groups = []
    for (const row of rows) {
        const name = row.status !== 'saved' ? 'To check' : day(row.boughtOn, { month: 'long', year: 'numeric' })
        if (groups.at(-1)?.name !== name) groups.push({ name, rows: [] })
        groups.at(-1).rows.push(row)
    }

    return (
        <Shell title="Receipts" subtitle={`${total} kept`}>
            <div className="tools">
                <div className="search">
                    <label htmlFor="find" className="hidden">Find a receipt</label>
                    <svg className="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M17 17l4 4M19 11a8 8 0 1 1-16 0a8 8 0 0 1 16 0z" /></svg>
                    <input id="find" type="search" value={text} onChange={(e) => setText(e.target.value)} placeholder="Shop or item" />
                </div>
                <div className="chips" role="group" aria-label="Show">
                    {filters.map(([id, label]) => <button key={id} type="button" aria-pressed={show === id} onClick={() => go(text.trim(), id)}>{label}</button>)}
                </div>
            </div>
            {groups.map((g) => <section key={g.name}><div className="section-head"><h2>{g.name}</h2></div><Rows rows={g.rows} /></section>)}
            {more && <button type="button" className="second more" onClick={() => router.reload({ data: { limit: more } })}>Show more</button>}
            {!rows.length && (
                <section className="empty">
                    <h2>{total ? (query ? `Nothing found for “${query}”` : 'Nothing here right now') : 'No receipts yet'}</h2>
                    {total > 0 ? <button type="button" className="primary" onClick={() => { setText(''); go('', 'all') }}>Show all receipts</button> : <p>Send a photo to your Telegram bot, or press Add.</p>}
                </section>
            )}
        </Shell>
    )
}
