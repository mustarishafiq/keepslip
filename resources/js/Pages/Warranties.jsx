import Art from '../Art'
import { day, left, soon } from '../format'
import Shell, { openReceipt } from '../Shell'

export default function Warranties({ rows }) {
    return (
        <Shell title="Warranties" subtitle={rows.length ? 'Soonest to end first' : null}>
            <div className="rings">
                {rows.map((r) => (
                    <button key={r.id} type="button" onClick={() => openReceipt(r.id)}>
                        <span className="ring">
                            <svg viewBox="0 0 92 92" aria-hidden="true"><circle cx="46" cy="46" r="42" /><circle cx="46" cy="46" r="42" className={soon(r.left) ? 'late' : 'fine'} pathLength="100" strokeDasharray={`${r.part * 100} 100`} transform="rotate(-90 46 46)" /></svg>
                            <Art category={r.category} />
                        </span>
                        <span><b>{r.item}</b><b className={soon(r.left) ? 'warn' : 'blue'}>{left(r.left)}</b><small>Ends {day(r.coverEndsOn)}</small></span>
                    </button>
                ))}
            </div>
            {!rows.length && <section className="empty"><Art category="appliances" bare /><h2>Nothing under warranty yet</h2><p>Open a receipt and set when its warranty ends. You’ll get a reminder before that day.</p></section>}
        </Shell>
    )
}
