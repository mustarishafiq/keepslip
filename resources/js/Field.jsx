import { useId, useState } from 'react'

export default function Field({ label, hint, error, secret, value, onChange, type = 'text', ...input }) {
    const id = useId()
    const [shown, setShown] = useState(false)

    return (
        <div className="field">
            <label htmlFor={id}>{label}</label>
            <div className="input">
                <input id={id} type={secret && !shown ? 'password' : type} value={value} onChange={(e) => onChange(e.target.value)}
                    aria-invalid={!!error} aria-describedby={`${id}-note`} autoCapitalize="none" spellCheck={false} {...input} />
                {secret && <button type="button" onClick={() => setShown(!shown)} aria-label={`${shown ? 'Hide' : 'Show'} ${label.toLowerCase()}`}>{shown ? 'Hide' : 'Show'}</button>}
            </div>
            <p id={`${id}-note`} className={error ? 'error' : 'hint'} role={error ? 'alert' : undefined}>{error || hint}</p>
        </div>
    )
}
