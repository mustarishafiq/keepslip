// Draws the demo receipts. Every shop, address and number is invented.
// Usage: node demo/make.cjs   Needs Playwright, a Japanese font, and in FONTS a folder where
// @fontsource/noto-sans-{thai,arabic,kr} are installed.
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')

const out = path.join(__dirname, 'receipts')
const fonts = path.join(process.env.FONTS ?? process.cwd(), 'node_modules/@fontsource')
const plain = (n, d = 2) => n.toFixed(d)
const comma = (n, d = 2) => n.toFixed(d).replace(/\B(?<!\.\d*)(?=(\d{3})+(?!\d))/g, ',')
const euro = (n, d = 2) => comma(n, d).replace(/[.,]/g, (c) => (c === ',' ? '.' : ','))
const space = (n) => comma(n).replace(',', ' ').replace('.', ',')
const whole = (n) => comma(n, 0)

// iso, total and currency are the right answers. printed is what the paper says.
const receipts = [
    { id: 'us-camera', country: 'US', currency: 'USD', shop: 'Prairie Photo', lines: ['2140 Alder Street, Boise, ID 83702', 'Tel (208) 555-0142'], printed: '11/04/2026 03:42 PM', iso: '2026-11-04', sold: [['Compact Camera P7', 449], ['64GB SD Card', 18.5]], extra: [['Sales Tax 6.000%', 28.05]], sum: 'Subtotal', total: ['TOTAL', 495.55], f: (n) => '$' + comma(n), pay: 'VISA ************4471', foot: 'Returns within 30 days with receipt', item: 'Compact camera', category: 'electronics', wood: '#8a6248' },
    { id: 'us-diner', country: 'US', currency: 'USD', shop: "Marlow's Diner", lines: ['88 Harbor Road, Portland, ME 04101', 'Server: Dee   Table 12'], printed: '09/08/26 12:17 PM', iso: '2026-09-08', sold: [['2 Pancake Stack', 21], ['1 Omelet', 13.5], ['3 Coffee', 10.5]], extra: [['Tax', 3.6], ['Tip', 9]], sum: 'Subtotal', total: ['Total', 57.6], f: plain, pay: 'Card approved', foot: 'Thank you, come again!', item: 'Lunch for three', category: 'eating out', wood: '#4c5b56' },
    { id: 'gb-headphones', country: 'GB', currency: 'GBP', shop: 'Harbour Audio', lines: ['12 Quay Street, Bristol BS1 5XX', 'VAT No. 000 1234 56'], printed: '12/01/2026 14:22', iso: '2026-01-12', sold: [['Wireless Headphones H2', 149]], total: ['TOTAL', 149], f: (n) => '£' + comma(n), note: 'Includes VAT at 20%: £24.83', pay: 'Contactless', foot: 'Guaranteed for 24 months', item: 'Wireless headphones', category: 'electronics', wood: '#b58d63' },
    { id: 'ca-lamp', country: 'CA', currency: 'CAD', shop: 'Luma Home', lines: ['405 Rue Principale, Gatineau QC', 'TPS 00000 0000 RT0001'], printed: '03/11/2026 17:05', iso: '2026-11-03', sold: [['Lampe de bureau / Desk lamp', 69.99]], extra: [['TPS/GST 5%', 3.5], ['TVQ/QST 9.975%', 6.98]], sum: 'Sous-total', total: ['TOTAL', 80.47], f: (n) => '$' + plain(n), pay: 'Interac', foot: 'Merci! Thank you!', item: 'Desk lamp', category: 'home', wood: '#3f4f6b' },
    { id: 'au-drill', country: 'AU', currency: 'AUD', shop: 'Bolt & Board', lines: ['7 Wattle Lane, Geelong VIC 3220', 'ABN 00 000 000 000', 'TAX INVOICE'], printed: '14/10/2026 09:31', iso: '2026-10-14', sold: [['Cordless Drill 18V Kit', 189], ['Drill Bit Set 13pc', 24.95]], total: ['TOTAL', 213.95], f: (n) => '$' + comma(n), note: 'GST included $19.45', pay: 'EFTPOS', foot: '3 year warranty on power tools', item: 'Cordless drill', category: 'tools', wood: '#6f4b32' },
    { id: 'jp-pump', country: 'JP', currency: 'JPY', shop: '風見サイクル 川沿い店', lines: ['東京都架空区川沿い1-2-3', '電話 03-0000-0000'], printed: '2026年10月3日(土) 16:48', iso: '2026-10-03', sold: [['フロアポンプ', 4200], ['チューブ 700C', 980]], total: ['合計', 5180], f: (n) => '¥' + whole(n), note: '(内消費税等 10%  ¥470)', pay: '現金 ¥6,000   お釣り ¥820', foot: 'ありがとうございました', item: 'Bicycle pump', category: 'transport', wood: '#58656b' },
    { id: 'kr-kettle', country: 'KR', currency: 'KRW', shop: '하늘전자', lines: ['서울시 가상구 구름로 12', '사업자번호 000-00-00000'], printed: '2026-05-19 18:20:11', iso: '2026-05-19', sold: [['전기주전자 1.7L', 58900], ['머그컵 2P', 15000]], total: ['합계', 73900], f: whole, note: '부가세 포함 6,718', pay: '신용카드', foot: '감사합니다', item: 'Electric kettle', category: 'appliances', wood: '#a98a66' },
    { id: 'th-fan', country: 'TH', currency: 'THB', shop: 'ร้านลมเย็น', lines: ['99 ถนนสมมติ เชียงใหม่ 50000', 'ใบเสร็จรับเงิน'], printed: '17/04/2569 11:05', iso: '2026-04-17', sold: [['พัดลมตั้งพื้น 16 นิ้ว', 1290]], total: ['รวมทั้งสิ้น', 1290], f: comma, note: 'รวมภาษีมูลค่าเพิ่ม 7%', pay: 'เงินสด', foot: 'ขอบคุณค่ะ', item: 'Standing fan', category: 'appliances', wood: '#7a5a3a' },
    { id: 'id-shoes', country: 'ID', currency: 'IDR', shop: 'Toko Langkah Baru', lines: ['Jl. Khayalan No. 8, Bandung', 'NPWP 00.000.000.0-000.000'], printed: '21 Agustus 2026 19:12', iso: '2026-08-21', sold: [['Sepatu lari', 649000], ['Kaos kaki 2 psg', 59000]], extra: [['Diskon member', -50000]], sum: 'Subtotal', total: ['TOTAL', 658000], f: (n) => (n < 0 ? '-' : '') + 'Rp ' + euro(Math.abs(n), 0), pay: 'QRIS', foot: 'Terima kasih', item: 'Running shoes', category: 'clothing', wood: '#4b5a48' },
    { id: 'in-pressure-cooker', country: 'IN', currency: 'INR', shop: 'Sunrise Kitchenware', lines: ['14 Example Marg, Pune 411001', 'GSTIN 27AAAAA0000A1Z5'], printed: '05/06/2026 13:40', iso: '2026-06-05', sold: [['Pressure Cooker 5L', 2450], ['Mixer Grinder 750W', 4899]], extra: [['Discount', -349]], sum: 'Sub Total', total: ['Grand Total', 7000], f: (n) => (n < 0 ? '-₹' : '₹') + comma(Math.abs(n)), note: 'CGST and SGST included', pay: 'UPI', foot: 'Warranty as per manufacturer', item: 'Mixer grinder', category: 'appliances', wood: '#7c4a3c' },
    { id: 'ae-perfume', country: 'AE', currency: 'AED', shop: 'دار الندى للعطور', company: 'Dar Al Nada Perfumes', lines: ['شارع الخيال، الشارقة', 'فاتورة ضريبية  Tax Invoice'], printed: '27/02/2026 20:15', iso: '2026-02-27', sold: [['عطر ورد Rose Perfume 50ml', 185], ['بخور Incense', 45]], total: ['المجموع Total', 230], f: plain, note: 'VAT 5% included 10.95', pay: 'نقداً Cash', foot: 'شكراً لزيارتكم', item: 'Rose perfume', category: 'health', wood: '#8c6f52' },
    { id: 'kw-watch', country: 'KW', currency: 'KWD', shop: 'Pearl Time', lines: ['Block 4, Imaginary Street, Salmiya', 'Receipt 000318'], printed: '09-07-2026 18:33', iso: '2026-07-09', sold: [["Men's Watch Classic", 42.75], ['Leather Strap', 6.5]], total: ['TOTAL KD', 49.25], f: (n) => plain(n, 3), pay: 'KNET', foot: 'Two year guarantee', item: 'Watch', category: 'other', wood: '#33373f' },
    { id: 'de-jacket', country: 'DE', currency: 'EUR', shop: 'Nordpfad Outdoor', company: 'Nordpfad Handels GmbH', lines: ['Musterweg 5, 20095 Hamburg', 'USt-IdNr. DE000000000'], printed: '02.11.2026 15:58', iso: '2026-11-02', sold: [['Regenjacke Gr. M', 129.9], ['Pflegemittel', 12.95]], total: ['SUMME EUR', 142.85], f: euro, note: 'inkl. 19% MwSt 22,81', pay: 'Girocard', foot: 'Vielen Dank für Ihren Einkauf', item: 'Rain jacket', category: 'clothing', wood: '#5a4a3f' },
    { id: 'fr-books', country: 'FR', currency: 'EUR', shop: 'Librairie du Pont Bleu', lines: ['3 rue Imaginaire, 69001 Lyon', 'SIRET 000 000 000 00000'], printed: '21/11/2026 11:26', iso: '2026-11-21', sold: [['Roman poche', 8.9], ['Bande dessinée', 14.5]], total: ['TOTAL TTC', 23.4], f: (n) => space(n) + ' €', note: 'dont TVA 5,5% : 1,22 €', pay: 'Carte bancaire', foot: 'Merci et à bientôt', item: 'Novel and comic book', category: 'books', wood: '#9a7d5e' },
    { id: 'it-coffee-machine', country: 'IT', currency: 'EUR', shop: 'Casa Aroma', company: 'Casa Aroma S.r.l.', lines: ['Via Inventata 21, Torino', 'P.IVA 00000000000'], printed: '06/03/2026 16:09', iso: '2026-03-06', sold: [['Macchina caffè espresso', 219], ['Caffè macinato 250g', 5.8]], total: ['TOTALE COMPLESSIVO', 224.8], f: euro, note: 'di cui IVA 40,02', pay: 'Pagamento elettronico', foot: 'Arrivederci e grazie', item: 'Espresso machine', category: 'appliances', wood: '#6b3f33' },
    { id: 'es-groceries', country: 'ES', currency: 'EUR', shop: 'Mercado La Higuera', lines: ['Plaza Ficticia 9, Valencia', 'NIF B00000000'], printed: '18-12-2026 10:02', iso: '2026-12-18', sold: [['Naranjas 2kg', 3.1], ['Aceite de oliva 1L', 9.45], ['Pan', 1.2], ['Queso curado', 7.8]], total: ['TOTAL', 21.55], f: (n) => euro(n) + ' €', note: 'IVA incluido', pay: 'Efectivo 25,00 €  Cambio 3,45 €', foot: 'Gracias por su visita', item: 'Weekly shop', category: 'groceries', wood: '#7f8b7a' },
    { id: 'ch-knives', country: 'CH', currency: 'CHF', shop: 'Berghaus Küche', lines: ['Beispielgasse 2, 3011 Bern', 'CHE-000.000.000 MWST'], printed: '24.07.2026 12:44', iso: '2026-07-24', sold: [["Messerblock 8-teilig", 1149.5], ['Schleifstein', 79]], total: ['Total CHF', 1228.5], f: (n) => comma(n).replace(',', "'"), note: 'inkl. MWST 8.1%', pay: 'TWINT', foot: 'Besten Dank', item: 'Knife set', category: 'home', wood: '#55606e' },
    { id: 'br-phone', country: 'BR', currency: 'BRL', shop: 'Loja Vento Sul', company: 'Vento Sul Comercio Ltda', lines: ['Rua Inventada 300, Florianópolis', 'CNPJ 00.000.000/0000-00'], printed: '10/08/2026 14:03', iso: '2026-08-10', sold: [['Smartphone 128GB', 1899.9], ['Capa protetora', 49.9]], extra: [['Desconto', -100]], sum: 'Subtotal', total: ['VALOR TOTAL R$', 1849.8], f: euro, pay: 'PIX', foot: 'Obrigado pela preferência', item: 'Smartphone', category: 'electronics', wood: '#45604f' },
    { id: 'mx-pharmacy', country: 'MX', currency: 'MXN', shop: 'Farmacia Colibrí', lines: ['Calle Ejemplo 45, Puebla', 'RFC XXX000000XX0'], printed: '12/05/2026 21:37', iso: '2026-05-12', sold: [['Termómetro digital', 189], ['Vitamina C', 96.5]], total: ['TOTAL', 285.5], f: (n) => '$' + comma(n), note: 'IVA incluido', pay: 'Tarjeta', foot: '¡Gracias por su compra!', item: 'Digital thermometer', category: 'health', wood: '#a06a4a' },
    { id: 'za-braai', country: 'ZA', currency: 'ZAR', shop: 'Veld & Vuur', company: 'Veld and Vuur (Pty) Ltd', lines: ['16 Protea Road, Paarl', 'VAT 0000000000'], printed: '2026/09/26 08:55', iso: '2026-09-26', sold: [['Charcoal Grill 57cm', 2399], ['Firelighters', 34.99]], total: ['TOTAL', 2433.99], f: (n) => 'R' + comma(n), note: 'VAT 15% included', pay: 'Tap to pay', foot: 'Keep this slip for your guarantee', item: 'Charcoal grill', category: 'home', wood: '#72563f' },
    { id: 'sg-chair', country: 'SG', currency: 'SGD', shop: 'Merbau & Co', lines: ['51 Fictional Crescent #02-07', 'GST Reg M0-0000000-0'], printed: '30 Jan 2026 19:48', iso: '2026-01-30', sold: [['Ergonomic Office Chair', 389]], extra: [['Delivery', 25]], sum: 'Subtotal', total: ['TOTAL', 414], f: (n) => '$' + plain(n), pay: 'PayNow', foot: '5 years on the frame', item: 'Office chair', category: 'home', wood: '#84705a' },
    { id: 'my-laptop', country: 'MY', currency: 'MYR', shop: 'Kedai Komputer Cerah', lines: ['18 Jalan Rekaan 3, Ipoh', 'No. resit A-00218'], printed: '02/03/2026 13:15', iso: '2026-03-02', sold: [['Laptop 14" 16GB', 2799], ['Beg laptop', 89]], total: ['JUMLAH', 2888], f: (n) => 'RM' + comma(n), pay: 'Kad debit', foot: 'Waranti pengeluar 24 bulan', item: 'Laptop', category: 'electronics', tax: ['lifestyle', 2799], wood: '#5d4634' },
    { id: 'my-racket', country: 'MY', currency: 'MYR', shop: 'Sukan Jaya', lines: ['7 Lorong Contoh, Melaka', 'Tax invoice 004417'], printed: '14/06/2026 17:30', iso: '2026-06-14', sold: [['Badminton racket', 159], ['T-shirt', 45]], total: ['TOTAL', 204], f: comma, note: 'All prices in RM', pay: 'E-wallet', foot: 'Terima kasih', item: 'Badminton racket', category: 'other', wood: '#6a7a5b' },
    { id: 'my-dentist', country: 'MY', currency: 'MYR', shop: 'Klinik Pergigian Senyum', lines: ['22 Jalan Andaian, Kuantan', 'RESIT RASMI'], printed: '10-04-2026', iso: '2026-04-10', sold: [['Scaling and polishing', 150], ['Tampalan / Filling', 120]], total: ['Jumlah Bayaran', 270], f: (n) => 'RM ' + comma(n), pay: 'Tunai', foot: 'Jaga gigi anda', item: 'Dental treatment', category: 'health', tax: ['dental', 270], wood: '#87a0a6' },
]

const face = (name) => ['400', '700'].map((w) => {
    const css = fs.readFileSync(path.join(fonts, name, `${w}.css`), 'utf8')
    return css.replace(/url\(\.\/files\/([^)]+\.woff2)\)/g, (_, f) => `url(file://${path.join(fonts, name, 'files', f)})`)
}).join('')

const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;')
const page = (r, n) => {
    const row = ([name, amount]) => `<div class="row"><span>${esc(name)}</span><span>${r.f(amount)}</span></div>`
    const family = n % 3 === 1 ? "'DejaVu Sans Mono', monospace" : n % 3 === 2 ? "'Liberation Sans Narrow', 'Liberation Sans', sans-serif" : "'Liberation Mono', monospace"
    const sold = r.sold.reduce((sum, [, amount]) => sum + amount, 0)
    return `<!doctype html><meta charset="utf-8"><style>${face('noto-sans-thai')}${face('noto-sans-arabic')}${face('noto-sans-kr')}
    * { margin: 0; box-sizing: border-box }
    body { width: 720px; padding: 56px 0; display: grid; place-items: center; background: repeating-linear-gradient(${88 + (n * 7) % 9}deg, #0000 0 34px, #0001 34px 36px, #fff1 36px 70px), ${r.wood}; }
    main { width: ${470 + (n * 37) % 90}px; padding: 38px 32px 46px; transform: rotate(${((n * 53) % 50) / 10 - 2.5}deg); background: linear-gradient(100deg, #f4f2ec, #fdfcf9 40%, #ebe8e0); color: #26262b;
        font: 21px/1.5 ${family}, 'Noto Sans Thai', 'Noto Sans Arabic', 'Noto Sans KR', 'IPAGothic'; box-shadow: 0 2px 4px #0005, 0 22px 40px #0006; text-align: center; overflow-wrap: anywhere;
        clip-path: polygon(0 0, 100% 0, ${Array.from({ length: 41 }, (_, i) => `${100 - i * 2.5}% ${i % 2 ? '100%' : 'calc(100% - 9px)'}`).join(',')}) }
    h1 { font-size: 34px; line-height: 1.25 } hr { border: 0; border-top: 2px dashed #777; margin: 16px 0 }
    .row { display: flex; justify-content: space-between; gap: 18px; text-align: left } .row :last-child { white-space: nowrap }
    .total { font-size: 29px; font-weight: 700; margin: 8px 0 } small { font-size: 18px }
    </style><main><h1>${esc(r.shop)}</h1>${r.company ? `<p>${esc(r.company)}</p>` : ''}${r.lines.map((l) => `<p>${esc(l)}</p>`).join('')}<hr>
    <p>${r.printed}</p><hr>${r.sold.map(row).join('')}${r.extra ? `<hr>${row([r.sum, sold])}${r.extra.map(row).join('')}` : ''}<hr>
    <div class="row total"><span>${r.total[0]}</span><span>${r.f(r.total[1])}</span></div>${r.note ? `<small>${esc(r.note)}</small>` : ''}<hr><p>${esc(r.pay)}</p><p>${esc(r.foot)}</p></main>`
}

;(async () => {
    const browser = await chromium.launch()
    const tab = await browser.newPage({ viewport: { width: 720, height: 400 } })
    for (const [n, r] of receipts.entries()) {
        const sum = [...r.sold, ...(r.extra ?? [])].reduce((s, [, amount]) => s + amount, 0)
        if (Math.abs(sum - r.total[1]) > 0.0005) throw new Error(`${r.id} adds up to ${sum}`)
        const file = path.join(out, `.${r.id}.html`)
        fs.writeFileSync(file, page(r, n))
        await tab.goto(`file://${file}`)
        await tab.evaluate(() => document.fonts.ready)
        await tab.screenshot({ path: path.join(out, `${r.id}.jpg`), type: 'jpeg', quality: 72, fullPage: true })
        fs.unlinkSync(file)
        const digits = { JPY: 0, KRW: 0, KWD: 3 }[r.currency] ?? 2
        fs.writeFileSync(path.join(out, `${r.id}.json`), JSON.stringify({
            merchant: r.shop, date: r.iso, currency: r.currency, total: r.total[1].toFixed(digits), country: r.country,
            item: r.item, category: r.category, ...(r.tax ? { tax: r.tax } : {}),
        }, null, 2) + '\n')
    }
    await browser.close()
    console.log(receipts.length, 'receipts drawn')
})()
