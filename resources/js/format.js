export const day = (iso, options = { day: 'numeric', month: 'long', year: 'numeric' }) =>
    new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { timeZone: 'UTC', ...options })

export const shortDay = (iso) => day(iso, { day: 'numeric', month: 'short', year: iso.slice(0, 4) === String(new Date().getFullYear()) ? undefined : 'numeric' }).replaceAll(' ', '\u00a0')

export const left = (days) => {
    if (days === 0) return 'Last day'
    if (days < 60) return `${days} day${days === 1 ? '' : 's'} left`
    if (days < 730) return `${Math.floor(days / 30.44)} months left`
    return `${Math.floor((days / 365.25) * 10) / 10} years left`
}

export const soon = (days) => days <= 30
