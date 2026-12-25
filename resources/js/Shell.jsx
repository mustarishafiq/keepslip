import { Head, Link, router, usePage } from '@inertiajs/react'
import { useEffect, useState } from 'react'
import AddDialog from './AddDialog'
import ReceiptDialog from './ReceiptDialog'

const icons = {
    '/': 'M4 11l8-7 8 7v8a1.5 1.5 0 0 1-1.5 1.500H15v-6H9v6H5.500A1.5 1.5 0 0 1 4 19z',
    '/receipts': 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9.5 8h5M9.5 12h5',
    '/warranties': 'M12 3l7.5 3v5.500c0 4.5-3 7.7-7.5 9.5-4.5-1.8-7.5-5-7.5-9.500V6zM8.8 12l2.3 2.3 4.2-4.6',
    '/tax': 'M6 3h8.5L19 7.5V21H6zM14 3v5h5M9.5 17l5.5-5.5M10 12.2h.01M14.5 16.5h.01',
    '/settings': 'M4 7h9M19 7h1M4 17h1M11 17h9M16 4.500a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM8 14.500a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
    add: 'M12 5v14M5 12h14',
}
export const Icon = ({ name }) => <svg className="icon" viewBox="0 0 24 24" aria-hidden="true"><path d={icons[name]} /></svg>

/** Opens a receipt by adding it to the address, so the back button closes the panel again. */
export const openReceipt = (id) => showReceipt(id)
const closeReceipt = () => showReceipt(null)

function showReceipt(id) {
    const url = new URL(window.location.href)
    id === null ? url.searchParams.delete('open') : url.searchParams.set('open', id)
    router.visit(url.pathname + url.search, { only: ['opened', 'taxPacks', 'notice'], preserveState: true, preserveScroll: true, replace: id === null })
}

export default function Shell({ title, subtitle, children, plain }) {
    const { url, props } = usePage()
    const [adding, setAdding] = useState(false)
    const path = url.split('?')[0]
    const { opened, notice, demo } = props
    // Reading happens in the background, so look again until it is done.
    const waiting = opened?.status === 'reading' || [...(props.rows ?? []), ...(props.recent ?? [])].some((r) => r.status === 'reading')

    useEffect(() => {
        if (!waiting) return
        const timer = setInterval(() => router.reload(), 2500)
        return () => clearInterval(timer)
    }, [waiting])

    const link = (href, label) => (
        <Link href={href} className="nav-link" aria-current={path === href ? 'page' : undefined}><span><Icon name={href} /></span>{label}</Link>
    )

    return (
        <div className="shell">
            <Head title={title} />
            <div className="side">
                <Link href="/" className="brand"><img src="/icon.svg" alt="" width="38" height="38" /><span>Keepslip</span></Link>
                <nav aria-label="Main">
                    {link('/', 'Home')}
                    {link('/receipts', 'Receipts')}
                    {link('/warranties', 'Warranties')}
                    {link('/tax', 'Tax')}
                    <button type="button" className="nav-link nav-add" onClick={() => setAdding(true)}><span><Icon name="add" /></span>Add</button>
                    {!demo && link('/settings', 'Settings')}
                </nav>
            </div>
            <main className="main">
                <header className="top">
                    <div><h1>{title}</h1>{subtitle && <p>{subtitle}</p>}</div>
                    {!plain && <button type="button" className="primary top-add" onClick={() => setAdding(true)}><Icon name="add" />Add receipt</button>}
                    {!demo && <Link href="/settings" className="top-settings" aria-label="Settings"><Icon name="/settings" /></Link>}
                </header>
                {demo && <p className="demo"><b>Demo</b> All receipts here are invented. Restart to reset.</p>}
                {children}
            </main>
            <Toast notice={notice} />
            {adding && <AddDialog onClose={() => setAdding(false)} />}
            {opened && !adding && <ReceiptDialog key={`${opened.id}-${opened.status === 'reading'}`} receipt={opened} categories={props.categories} taxPacks={props.taxPacks ?? []} onClose={closeReceipt} />}
        </div>
    )
}

function Toast({ notice }) {
    const [shown, setShown] = useState(null)
    // Each notice has its own id, so the same words can appear twice in a row.
    useEffect(() => { if (notice) setShown(notice) }, [notice?.id])
    useEffect(() => {
        if (!shown) return
        const timer = setTimeout(() => setShown(null), 3500)
        return () => clearTimeout(timer)
    }, [shown])
    return <div className="toast" role="status">{shown && <span key={shown.id}>{shown.text}</span>}</div>
}
