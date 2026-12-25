const dialog = document.querySelector('#store-editor')
if (dialog) {
    const form = dialog.querySelector('form')
    const { photo } = form.elements
    const error = form.querySelector('[role=alert]')
    const submit = form.querySelector('[type=submit]')
    const labels = { section: 'قسم', product: 'منتج', story: 'ستوري' }
    document.querySelectorAll('[data-quick]').forEach(button => button.onclick = () => {
        const data = button.dataset
        form.reset()
        error.textContent = ''
        form.querySelectorAll('fieldset').forEach(group => {
            group.hidden = group.disabled = !group.dataset.for.split(' ').includes(data.quick)
        })
        form.elements.action.value = data.quick
        form.elements.section_id.value = data.section || ''
        for (const key of ['record','name','sort_order','price','stock','description','category_id']) {
            form.elements[key].value = data[key] ?? (key === 'stock' ? 1 : '')
        }
        photo.required = data.quick === 'story'
        dialog.querySelector('h2').textContent = (data.record ? 'تعديل ' : 'إضافة ') + labels[data.quick]
        dialog.showModal()
    })
    dialog.addEventListener('cancel', event => { if (submit.disabled) event.preventDefault() })
    form.onsubmit = async event => {
        event.preventDefault()
        if (submit.disabled) return
        submit.disabled = true
        dialog.querySelector('[aria-label="إغلاق"]').disabled = true
        const file = photo.files[0]
        try {
            if (file) {
                if (file.size > 5242880) throw Error('حجم الصورة يتجاوز 5 ميجابايت')
                const image = await createImageBitmap(file)
                const story = photo.required
                const scale = Math.min(1, (story ? 900 : 1100)/image.width, (story ? 1600 : 1100)/image.height)
                const canvas = document.createElement('canvas')
                canvas.width = Math.max(1, Math.round(image.width * scale))
                canvas.height = Math.max(1, Math.round(image.height * scale))
                canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height)
                image.close()
                const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', .83))
                if (!blob) throw Error()
                const transfer = new DataTransfer()
                transfer.items.add(new File([blob], 'upload.' + blob.type.split('/')[1], { type: blob.type }))
                photo.files = transfer.files
            }
            HTMLFormElement.prototype.submit.call(form)
        } catch (e) {
            error.textContent = file?.size > 5242880 ? e.message : 'تعذّرت معالجة الصورة، جرّب صورة أخرى.'
            dialog.querySelector('[aria-label="إغلاق"]').disabled = false
            submit.disabled = false
        }
    }
}
