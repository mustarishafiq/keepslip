import { Link } from '@inertiajs/react'
import Art from '../Art'
import { day, left, soon } from '../format'
import Rows, { WarrantyCard } from '../Rows'
import Shell, { openReceipt } from '../Shell'

export default function Home({ counts, toCheck, covered, recent, reminders }) {
    const next = covered[0] && soon(covered[0].left) ? covered[0] : null

    return (
        <Shell title="Your things" subtitle={counts.all ? `${counts.covered} of ${counts.all} under warranty` : null}>
            {!counts.all && (
                <section className="empty">
                    <Art category="other" bare />
                    <h2>Your first receipt goes here</h2>
                    <p>Send a photo to your Telegram bot, or press Add.</p>
                </section>
            )}
            {(next || toCheck) && (
                <div className="lead-cards">
                    {next && (
                        <section className="hero">
                            <div>
                                <p>{next.item}</p>
                                <h2>{next.left === 0 ? 'Last day of warranty' : `${left(next.left).replace(' left', '')} of warranty left`}</h2>
                                <p>It ends on {day(next.coverEndsOn)}.</p>
                                <button type="button" onClick={() => openReceipt(next.id)}>Open receipt</button>
                            </div>
                            <Art category={next.category} bare />
                        </section>
                    )}
                    {toCheck && (
                        <section className="check">
                            <div><Art category={toCheck.category} />
                                <div><h2>{toCheck.choices ? 'Which day did you buy this?' : toCheck.status === 'failed' ? 'A receipt couldn’t be read' : 'Check this receipt'}</h2>
                                    <p>{toCheck.item}{toCheck.choices && `. The receipt says ${toCheck.printed}.`}</p></div></div>
                            <button type="button" onClick={() => openReceipt(toCheck.id)}>{toCheck.choices ? 'Set the date' : 'Check it'}</button>
                            {counts.toCheck > 1 && <Link href="/receipts?show=check">See all {counts.toCheck} to check</Link>}
                        </section>
                    )}
                </div>
            )}
            {covered.length > 0 && (
                <section>
                    <div className="section-head"><h2>Under warranty</h2><Link href="/warranties">See all</Link></div>
                    <div className="covers">{covered.map((r) => <WarrantyCard key={r.id} row={r} />)}</div>
                </section>
            )}
            {recent.length > 0 && (
                <div className={reminders.length ? 'columns' : ''}>
                    <section><div className="section-head"><h2>Just added</h2><Link href="/receipts">See all</Link></div><Rows rows={recent} /></section>
                    {reminders.length > 0 && (
                        <section><div className="section-head"><h2>Next reminders</h2></div>
                            <ul className="reminders">
                                {reminders.map((m) => (
                                    <li key={`${m.id}-${m.days}`}>
                                        <time dateTime={m.on}><b>{day(m.on, { day: 'numeric' })}</b>{day(m.on, { month: 'short' })}</time>
                                        <span><b>{m.item}</b><small>Warranty ends in {m.days} days</small></span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            )}
        </Shell>
    )
}
