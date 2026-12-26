@php
    $mine = (int) $msg->sender_id === (int) auth()->id();
    $attachmentUrl = $msg->attachmentUrl();
    $editing = $mine && $canSend && $editingMessageId === $msg->id;
@endphp
<div wire:key="message-{{ $msg->id }}" class="flex flex-wrap items-end gap-1 {{ $mine ? 'justify-start' : 'justify-end' }}"
     x-data="{ actions: false }" @click.outside="actions = false" @keydown.escape="actions = false">
    <div class="min-w-0 rounded-2xl px-3.5 py-2 text-xs leading-5 {{ $editing ? 'w-full' : 'max-w-[78%]' }} {{ $mine ? 'bg-emerald-600 text-white rounded-br-sm' : 'bg-slate-800 text-slate-100 rounded-bl-sm' }}">
        @if ($attachmentUrl)
            <button type="button" @click="$dispatch('chat-image-open', { url: @js($attachmentUrl) })"
                    aria-label="تكبير صورة المرفق" class="mb-1.5 block cursor-zoom-in overflow-hidden rounded-xl border border-white/15">
                <img loading="lazy" src="{{ $attachmentUrl }}" alt="مرفق صورة" class="max-h-52 w-full object-cover">
            </button>
        @endif
        @if ($editing)
            <form wire:key="edit-message-{{ $msg->id }}" wire:submit="saveEdit"
                  @keydown.escape.stop="$wire.cancelEdit()" class="space-y-2">
                <textarea wire:model="editedBody" maxlength="2000" rows="2" dir="auto"
                          x-init="$nextTick(() => $el.focus())" aria-label="تعديل نص الرسالة"
                          class="block w-full resize-y rounded-xl border border-white/30 bg-slate-950/40 px-3 py-2 text-sm text-white focus:outline-white"></textarea>
                @error('editedBody')<p role="alert" class="text-xs font-bold">{{ $message }}</p>@enderror
                <div class="flex items-center gap-2">
                    <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-white px-4 py-1.5 font-bold text-emerald-800">حفظ التعديل</button>
                    <button type="button" wire:click="cancelEdit" class="rounded-lg px-3 py-1.5 text-white hover:bg-white/15">إلغاء</button>
                </div>
            </form>
        @elseif (filled($msg->body))
            <p dir="auto" class="whitespace-pre-line [overflow-wrap:anywhere] text-white">{{ $msg->body }}</p>
        @endif
        <span class="mt-1 flex items-center gap-1 text-[10px] text-white/80">
            <time dir="ltr">{{ $msg->created_at?->format('H:i') }}</time>
            @if ($msg->edited_at) <span>· تم التعديل</span> @endif
        </span>
    </div>
    @if ($mine && $canSend && ! $editing)
        <button type="button" aria-label="خيارات الرسالة" :aria-expanded="actions"
                @click="actions = !actions" class="grid size-9 shrink-0 place-items-center rounded-full text-slate-300 hover:bg-slate-800 focus-visible:ring-2 focus-visible:ring-emerald-400">
            <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <circle cx="4" cy="10" r="1.7"/><circle cx="10" cy="10" r="1.7"/><circle cx="16" cy="10" r="1.7"/>
            </svg>
        </button>
        <div x-show="actions" style="display:none" class="flex basis-full flex-wrap gap-1 text-xs font-bold">
            <button type="button" @click="actions = false" wire:click="startEdit({{ $msg->id }})"
                    class="rounded-lg bg-slate-800 px-3 py-2 text-emerald-300 hover:bg-slate-700">
                {{ filled($msg->body) ? 'تعديل' : 'إضافة نص' }}
            </button>
            @if ($attachmentUrl && filled($msg->body))
                <button type="button" wire:click="deleteMessage({{ $msg->id }}, true)"
                        wire:confirm="حذف الصورة من المحادثة للطرفين مع الاحتفاظ بالنص؟"
                        class="rounded-lg bg-slate-800 px-3 py-2 text-rose-300 hover:bg-slate-700">حذف الصورة فقط</button>
            @endif
            <button type="button" wire:click="deleteMessage({{ $msg->id }})"
                    wire:confirm="حذف الرسالة ومرفقاتها للطرفين؟ لا يمكن التراجع عن الحذف."
                    class="rounded-lg bg-rose-950/70 px-3 py-2 text-rose-200 hover:bg-rose-900">حذف للجميع</button>
        </div>
    @endif
</div>
