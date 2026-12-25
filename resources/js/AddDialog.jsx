import { useForm, usePage } from '@inertiajs/react'
import Dialog from './Dialog'

export default function AddDialog({ onClose }) {
    const form = useForm({ photo: null })
    const { demo } = usePage().props
    const sample = () => form.post('/receipts/sample', { onSuccess: onClose })
    const choose = (e) => {
        const photo = e.target.files[0]
        if (!photo) return
        form.transform(() => ({ photo }))
        form.post('/receipts', { onSuccess: onClose })
        e.target.value = ''
    }

    return (
        <Dialog title="Add a receipt" onClose={onClose}>
            <div className="dialog-body">
                <label className="drop">
                    <svg viewBox="0 0 96 96" width="92" height="92" aria-hidden="true"><rect x="8" y="26" width="80" height="56" rx="14" fill="#1b2b4f" /><path d="M34 26l5-10h18l5 10z" fill="#1b2b4f" /><circle cx="48" cy="54" r="19" fill="#fff" /><circle cx="48" cy="54" r="13" fill="#2257e7" /><circle cx="77" cy="37" r="4" fill="#ff8a3d" /></svg>
                    <b>{form.processing ? 'Sending…' : 'Take or choose a photo'}</b>
                    <small>JPEG, PNG or WebP, up to 10 MB. Lay the receipt flat, with all four corners showing.</small>
                    <input type="file" accept="image/jpeg,image/png,image/webp" onChange={choose} disabled={form.processing} />
                    <span className="button" aria-hidden="true">{form.processing ? `${form.progress?.percentage ?? 0}%` : 'Choose photo'}</span>
                </label>
                {demo && <button type="button" className="second" onClick={sample} disabled={form.processing}>Use a sample photo</button>}
                {form.errors.photo && <p className="error" role="alert">{form.errors.photo}</p>}
            </div>
        </Dialog>
    )
}
