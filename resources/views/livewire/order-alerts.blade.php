<div wire:poll.5s="checkOrders"
     dir="rtl" aria-live="polite"
     class="pointer-events-none fixed inset-x-3 top-4 z-[10000] mx-auto flex max-w-sm flex-col gap-2"
     x-data="{
        items: [],
        close(id) { this.items = this.items.filter(item => item.id !== id) },
        show(alerts) {
            for (const alert of alerts) {
                this.items = this.items.filter(item => item.order !== alert.order)
                this.items.push(alert)
                setTimeout(() => this.close(alert.id), 10000)
            }
        }
     }"
     x-on:order-toasts.window="show($event.detail.alerts)">
    <template x-for="item in items" :key="item.id">
        <div class="pointer-events-auto flex items-start gap-3 rounded-2xl border border-white/20 p-4 text-white shadow-xl"
             :class="item.ready ? 'bg-emerald-800' : 'bg-slate-900'">
            <a :href="item.url" class="min-w-0 flex-1 text-start text-white">
                <strong class="block text-sm font-bold" x-text="item.title"></strong>
                <span class="mt-1 block text-xs leading-5" x-text="item.body"></span>
                <span class="mt-2 block text-xs font-bold underline" x-text="item.catalog ? 'عرض المتجر' : 'عرض الطلب'">عرض الطلب</span>
            </a>
            <button type="button" aria-label="إغلاق الإشعار" class="size-8 shrink-0 rounded-full bg-white/10"
                    x-on:click="close(item.id)">✕</button>
        </div>
    </template>
</div>
