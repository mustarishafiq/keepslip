import { useLayoutEffect, useId, useRef } from 'react'

/** A window on a computer, a side panel on a tablet and a bottom panel on a phone (see app.css). */
export default function Dialog({ title, onClose, wide, children }) {
    const ref = useRef(null)
    const id = useId()
    // showModal keeps focus inside, closes on Esc and gives focus back. It must close before it leaves the page, hence the layout effect.
    useLayoutEffect(() => {
        const dialog = ref.current
        dialog.showModal()
        return () => dialog.close()
    }, [])

    return (
        <dialog ref={ref} className={wide ? 'wide' : undefined} aria-labelledby={id} onCancel={(e) => { e.preventDefault(); onClose() }}
            onMouseDown={(e) => e.target === ref.current && onClose()}>
            <div className="dialog">
                <div className="dialog-head">
                    <h2 id={id}>{title}</h2>
                    <button type="button" className="close" onClick={onClose} aria-label="Close">
                        <svg viewBox="0 0 18 18" aria-hidden="true"><path d="M3 3l12 12M15 3L3 15" /></svg>
                    </button>
                </div>
                {children}
            </div>
        </dialog>
    )
}
