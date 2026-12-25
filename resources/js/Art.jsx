const o = (x, y, r) => `M${x - r} ${y}a${r} ${r} 0 1 0 ${2 * r} 0a${r} ${r} 0 1 0 ${-2 * r} 0z`
const box = (x, y, w, h, r) => `M${x + r} ${y}h${w - 2 * r}a${r} ${r} 0 0 1 ${r} ${r}v${h - 2 * r}a${r} ${r} 0 0 1 ${-r} ${r}h${2 * r - w}a${r} ${r} 0 0 1 ${-r} ${-r}v${2 * r - h}a${r} ${r} 0 0 1 ${r} ${-r}z`
const navy = '#1b2b4f'

// Each shape is a path, its fill, and for lines a colour and width.
const art = {
    electronics: ['#d8e4ff', [['M18 58V46a30 30 0 0 1 60 0v12', 'none', navy, 8], ['M24 42a25 25 0 0 1 13-18', 'none', '#6f86bd', 3], [box(8, 50, 20, 34, 9) + box(68, 50, 20, 34, 9), '#ff8a3d'], [box(23, 53, 9, 28, 4.5) + box(64, 53, 9, 28, 4.5), navy], ['M14 59v12M82 59v12', 'none', '#ffd0ae', 3]]],
    appliances: ['#cfe3fb', [[box(12, 8, 72, 80, 9), '#fff'], ['M21 8h54a9 9 0 0 1 9 9v9H12v-9a9 9 0 0 1 9-9z', '#b9d0f0'], [box(19, 13, 20, 8, 3), '#fff'], [o(66, 17, 4) + o(76, 17, 2.5), '#2257e7'], [o(48, 57, 25), navy], [o(48, 57, 18), '#d9ebff'], ['M30 58q9-8 18 0t18 0a18 18 0 0 1-36 0z', '#4b8bf5'], ['M37 49a13 13 0 0 1 8-5', 'none', '#fff', 3.5]]],
    home: ['#d5f3ee', [['M61 36L84 74H26z', '#ffe9a8'], [box(14, 80, 46, 8, 4), navy], ['M37 80L24 50L50 26', 'none', navy, 5], [o(24, 50, 5), '#0e8f7e'], [o(58, 42, 9), '#fff6d6'], ['M45 15l27 20a3 3 0 0 1 0 4L51 55a3 3 0 0 1-4-1L38 30z', '#12a594'], ['M46 23l-3 9 4 11', 'none', '#8fe0d5', 3], [o(47, 21, 5), '#0b6f62']]],
    clothing: ['#dbeaf5', [['M34 14L14 26 6 66l14 4 5-24v40h46V46l5 24 14-4-8-40-20-12z', '#f2b705'], ['M34 14a14 11 0 0 0 28 0l-5-6H39z', '#c48f00'], ['M48 26v60', 'none', navy, 3], ['M31 62h10M55 62h10', 'none', navy, 3.5], ['M25 46l3-12M71 46l-3-12', 'none', '#c48f00', 3], ['M25 80h46M8 58l14 4M88 58l-14 4', 'none', '#fff3c2', 4]]],
    health: ['#ffe3e0', [[box(18, 26, 40, 62, 10), '#ff8a3d'], [box(22, 10, 32, 18, 5), '#fff'], ['M29 15v8M38 15v8M47 15v8', 'none', '#c9d3e6', 2.5], [box(18, 42, 40, 30, 0), '#fff'], ['M38 49v16M30 57h16', 'none', '#e2574c', 5], ['M55 77L78 54a7 7 0 0 1 10 10L65 87a7 7 0 0 1-10-10z', '#f3c39a'], ['M65 67l5-5 10 10-5 5z', '#fff1e2']]],
    books: ['#fdeec4', [[box(16, 16, 28, 70, 4), '#e2574c'], [box(16, 26, 28, 9, 0) + box(16, 72, 28, 5, 0), '#ffd9d4'], ['M49 24l25-7a4 4 0 0 1 5 3l14 56a4 4 0 0 1-3 5l-24 6a4 4 0 0 1-5-3L46 29a4 4 0 0 1 3-5z', '#2257e7'], ['M53 36l24-6M61 71l24-6', 'none', '#bcd0ff', 5], ['M24 45v18M36 45v18', 'none', '#b93a32', 3], ['M66 45l5 15', 'none', '#fff', 4], [box(10, 86, 80, 4, 2), navy]]],
    groceries: ['#d9f2dd', [['M30 44c-6-14 0-28 8-32M40 44c-4-12-2-24 6-34', 'none', '#2e9e5b', 6], [o(64, 34, 15), '#e2574c'], ['M64 20q1-7 7-9', 'none', '#2e9e5b', 4], ['M57 28a9 9 0 0 1 5-4', 'none', '#ffb3ab', 3.5], ['M12 42h72l-7 40a6 6 0 0 1-6 5H25a6 6 0 0 1-6-5z', '#ff8a3d'], [box(8, 38, 80, 11, 5), navy], ['M34 58l2 20M48 58v20M62 58l-2 20', 'none', '#ffd0ae', 4]]],
    'eating out': ['#fddfd3', [['M34 10q-6 7 0 13t0 12M50 10q-6 7 0 13t0 12', 'none', '#e09a7c', 4], ['M70 48h6a11 11 0 0 1 0 22h-8', 'none', '#fff', 7], ['M14 40h58v20a22 22 0 0 1-22 22H36a22 22 0 0 1-22-22z', '#fff'], ['M20 46h46v5H20z', '#7a4a2b'], ['M22 58a15 15 0 0 0 8 13', 'none', '#d9e2f2', 4], [box(8, 82, 70, 7, 3.5), navy]]],
    tools: ['#e6e0fb', [['M22 88l-9-9 40-40 9 9z', '#ff8a3d'], ['M20 79l28-28', 'none', '#ffd0ae', 3.5], ['M46 34l16-16q14-10 26 2L74 24l-2 8 8 6-20 20z', navy], ['M57 28l8-8', 'none', '#6f86bd', 3.5], [box(58, 68, 26, 18, 4), '#2257e7'], [o(71, 77, 4), '#fff']]],
    transport: ['#dfe8f7', [['M8 58q0-10 10-12l12-3 10-16a8 8 0 0 1 7-4h18a10 10 0 0 1 9 6l7 15q8 2 8 10v14a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z', '#2257e7'], ['M38 43l8-13a3 3 0 0 1 3-1h5v14zM59 29h6a4 4 0 0 1 4 3l5 11H59z', '#d9ebff'], [box(8, 56, 10, 7, 3), '#ffe9a8'], [box(80, 54, 9, 7, 3), '#e2574c'], [o(28, 72, 11) + o(69, 72, 11), navy], [o(28, 72, 4.5) + o(69, 72, 4.5), '#dfe8f7']]],
    other: ['#edf1f8', [['M22 10h52v78l-9-7-8 7-9-7-9 7-8-7-9 7z', '#fff'], ['M33 26h30M33 38h30M33 50h16', 'none', '#b9c5dc', 5], ['M33 66h10', 'none', navy, 5], ['M54 63l6 6 11-13', 'none', '#ff8a3d', 6]]],
}

/** The picture for a kind of thing, on its own colour. Decoration only: the name is always next to it. */
export default function Art({ category, bare, className = '' }) {
    const [tint, shapes] = art[category] ?? art.other
    return (
        <span className={`art ${className}`} style={bare ? undefined : { background: tint }}>
            <svg viewBox="0 0 96 96" fill="none" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                {shapes.map(([d, fill, stroke, width], i) => <path key={i} d={d} fill={fill} stroke={stroke} strokeWidth={width} />)}
            </svg>
        </span>
    )
}
