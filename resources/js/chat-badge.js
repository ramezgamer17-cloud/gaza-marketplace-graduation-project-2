const counter = document.querySelector('[data-chat-unread]')
if (counter) {
    const update = () => {
        const count = Number(counter.dataset.chatUnread)
        document.querySelectorAll('[data-chat-badge]').forEach(badge => {
            badge.hidden = !count
            badge.textContent = count > 99 ? '99+' : count
            badge.setAttribute('aria-label', count + ' رسالة غير مقروءة')
        })
    }
    update()
    new MutationObserver(update).observe(counter, {attributes:true, attributeFilter:['data-chat-unread']})
}
