// Whitelist display fields; no user/session data, forms or rendered page markup.
if ('serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register('/order-push-sw.js', {scope:'/'}).catch(() => {})
}
if (/^\/(?:stores|store\/[^/]+)?\/?$/.test(location.pathname) && !location.search) {
    const key = 'souq.public.v1'
    const products = [...document.querySelectorAll('[data-product][data-name]')].slice(0,100).map(({dataset:d}) =>
        ({name:d.name, price:d.price, image:d.image, store:d.store, description:d.description?.slice(0,500)}))
    const shops = [...document.querySelectorAll('a.store-card,a.store-strip,a.store-tile-hit')].slice(0,60)
        .map(a => ({name:a.getAttribute('aria-label') || a.innerText.trim(), path:a.pathname}))
    const page = {path:location.pathname, title:document.title, products, shops, time:Date.now(), y:0}
    function save() {
        try {
            page.y = window.scrollY
            const pages = JSON.parse(localStorage.getItem(key) || '[]')
            const next = [page,...pages.filter(p => p.path !== page.path)].slice(0,12)
            while (next.length) {
                try { localStorage.setItem(key,JSON.stringify(next)); break }
                catch { next.pop() }
            }
        } catch { /* Private mode or storage full. */ }
    }
    // Capture small previews of already loaded public photos, including first-install visits.
    const cards = document.querySelectorAll('[data-product][data-name]')
    function preview(img,index) {
        if (!img?.naturalWidth || !products[index] || !products[index].image) return
        try {
            const canvas = document.createElement('canvas')
            canvas.width = canvas.height = 160
            const scale = Math.min(160/img.naturalWidth,160/img.naturalHeight)
            const w = img.naturalWidth*scale, h = img.naturalHeight*scale
            canvas.getContext('2d').drawImage(img,(160-w)/2,(160-h)/2,w,h)
            const thumb = canvas.toDataURL('image/webp',.55)
            if (thumb.length < 16000) products[index].preview = thumb
        } catch {}
    }
    cards.forEach((card,i) => {
        if (i>=24) return
        const img = card.querySelector('img.product-image')
        if (img?.complete) preview(img,i)
        else img?.addEventListener('load',()=>{ preview(img,i); schedule() },{once:true})
    })
    save()
    let timer
    function schedule() { clearTimeout(timer); timer = setTimeout(save,400) }
    addEventListener('scroll', schedule, {passive:true})
    addEventListener('pagehide',save)
}
