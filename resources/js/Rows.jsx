import Art from './Art'
import { left, shortDay, soon } from './format'
import { openReceipt } from './Shell'

const meta = (r) => {
    if (r.status === 'reading') return ['Reading…', '']
    if (r.status === 'failed') return ['Couldn’t be read', 'warn']
    if (r.status === 'review') return [r.shop ? `${r.shop}, not saved yet` : 'Not saved yet', 'warn']
    return [`${r.shop}, ${shortDay(r.boughtOn)}`, '']
}

export default function Rows({ rows }) {
    return (
        <ul className="rows">
            {rows.map((r) => {
                const [text, tone] = meta(r)
                return (
                    <li key={r.id}>
                        <button type="button" onClick={() => openReceipt(r.id)}>
                            <Art category={r.category} />
                            <span className="grow"><b>{r.item}</b><small className={tone}>{text}</small></span>
                            {r.total && <span className="sum"><b>{r.total}</b><small>{r.currency}</small></span>}
                        </button>
                    </li>
                )
            })}
        </ul>
    )
}

export function WarrantyCard({ row }) {
    return (
        <button type="button" className="covered" onClick={() => openReceipt(row.id)}>
            <Art category={row.category} />
            <span><b>{row.item}</b><small className={soon(row.left) ? 'warn' : 'blue'}>{left(row.left)}</small></span>
            <span className="meter" aria-hidden="true"><span className={soon(row.left) ? 'late' : ''} style={{ width: `${row.part * 100}%` }} /></span>
        </button>
    )
}
