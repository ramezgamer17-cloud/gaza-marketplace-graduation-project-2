<div class="{{ $embedded ? 'w-full' : '' }} font-sans" dir="rtl"
     x-data="{ imageUrl: '' }"
     @chat-image-open="imageUrl = $event.detail.url; $refs.imageDialog.showModal()">
    @auth
        @unless($embedded)
            <span hidden @if(!$isOpen) wire:poll.7s @endif data-chat-unread="{{ $this->totalUnread }}"></span>
        @endunless
        {{-- Chat Panel / Drawer (Dark high-contrast theme) --}}
        @if ($isOpen || $embedded)
            <div wire:poll.3s
                 class="grid grid-rows-1 overflow-hidden overscroll-contain border border-slate-700 bg-slate-900 text-slate-100 md:grid-cols-3 {{ $embedded
                    ? 'h-[min(640px,80dvh)] rounded-2xl shadow-lg'
                    : 'fixed inset-x-3 top-[min(4rem,6dvh)] z-[80] h-[calc(94dvh-5rem-env(safe-area-inset-bottom))] rounded-3xl shadow-2xl md:inset-x-auto md:left-5 md:top-[min(5rem,10dvh)] md:h-[min(540px,88dvh)] md:w-[min(760px,95vw)]' }}">

                {{-- Sidebar: Conversations & User Search --}}
                <aside class="min-h-0 min-w-0 flex-col overflow-hidden border-b border-slate-800 bg-slate-950/90 md:border-b-0 md:border-e md:border-slate-800 {{ $activeConversationId ? 'hidden md:flex' : 'flex' }}">
                    <div class="flex items-center justify-between border-b border-slate-800 px-3.5 py-3">
                        <div>
                            <h3 class="text-sm font-extrabold text-white">الرسائل</h3>
                            <p class="text-[10px] text-slate-400">تحديث مباشر</p>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button type="button" wire:click="openSupportChat" class="rounded-lg bg-emerald-500/20 px-2.5 py-1 text-[10px] font-bold text-emerald-300 transition hover:bg-emerald-500/30">
                                الدعم
                            </button>
                            @if (! $embedded)
                                <button type="button" wire:click="closeWidget" class="grid size-7 place-items-center rounded-lg bg-slate-800 text-xs font-bold text-slate-200 hover:bg-slate-700">
                                    ✕
                                </button>
                            @endif
                        </div>
                    </div>

                    {{-- Search users/stores to start chat (Admin excluded; use Support button) --}}
                    <div class="border-b border-slate-800 p-2.5">
                        <input type="text"
                               wire:model.live.debounce.300ms="userSearch"
                               placeholder="ابحث عن مستخدم أو متجر..."
                               class="w-full rounded-xl border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-white placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none">

                        @if ($this->searchedUsers->isNotEmpty())
                            <div class="mt-1.5 max-h-[min(10rem,23dvh)] space-y-1 overflow-y-auto overscroll-contain rounded-xl border border-slate-700 bg-slate-900 p-1.5 shadow-lg">
                                @foreach ($this->searchedUsers as $foundUser)
                                    @php
                                        $badges = [];
                                        if ($foundUser->hasRole('admin')) {
                                            $badges[] = 'مدير النظام · دعم الإدارة';
                                        }
                                        if ($foundUser->vendorProfile) {
                                            $badges[] = 'متجر: ' . $foundUser->vendorProfile->store_name;
                                        }
                                        if ($foundUser->deliveryProfile?->is_active && $foundUser->deliveryProfile->type === 'driver') {
                                            $badges[] = 'مندوب توصيل';
                                        } elseif ($foundUser->deliveryProfile?->is_active && $foundUser->deliveryProfile->type === 'manager') {
                                            $badges[] = 'مدير شركة توصيل';
                                        }
                                        $foundSubtitle = $badges !== [] ? implode(' · ', $badges) : 'مستخدم';
                                    @endphp
                                    <button type="button"
                                            wire:click="startUserChat({{ $foundUser->id }})"
                                            class="flex w-full items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-right text-xs text-slate-100 hover:bg-slate-800">
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate font-bold text-white">{{ $foundUser->name }}</p>
                                            <p class="truncate text-[10px] text-slate-400">{{ $foundSubtitle }}</p>
                                        </div>
                                        <span class="shrink-0 text-[10px] font-bold text-emerald-400">مراسلة</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- Channel Filter --}}
                    <div class="flex shrink-0 gap-1 overflow-x-auto border-b border-slate-800 px-2.5 py-2 text-[10px] font-bold">
                        @foreach (['all' => 'الكل', 'user_vendor' => 'متاجر', 'user_courier' => 'توصيل', 'user_user' => 'أشخاص', 'admin_support' => 'الدعم'] as $key => $label)
                            <button type="button"
                                    wire:click="$set('channelFilter', '{{ $key }}')"
                                    class="shrink-0 rounded-full px-2.5 py-1 transition {{ $channelFilter === $key ? 'bg-emerald-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' }}">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>

                    {{-- Conversation List --}}
                    <div aria-label="قائمة المحادثات" tabindex="0" class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-2 space-y-1">
                        @forelse ($this->conversations as $conv)
                            @php
                                $other = $conv->otherParticipant(auth()->user());
                                $displayName = $other?->name ?? 'محادثة #' . $conv->id;
                                $channelLabel = \App\Models\Conversation::channelLabels()[$conv->channel_type] ?? $conv->channel_type;
                                $otherBadges = [];
                                if ($other?->hasRole('admin')) {
                                    $otherBadges[] = 'مدير النظام · دعم الإدارة';
                                }
                                if ($other?->vendorProfile) {
                                    $otherBadges[] = 'متجر: ' . $other->vendorProfile->store_name;
                                }
                                if ($other?->deliveryProfile?->is_active && $other->deliveryProfile->type === 'driver') {
                                    $otherBadges[] = 'مندوب توصيل';
                                } elseif ($other?->deliveryProfile?->is_active && $other->deliveryProfile->type === 'manager') {
                                    $otherBadges[] = 'مدير شركة توصيل';
                                }
                                $workSubtitle = $otherBadges !== [] ? implode(' · ', $otherBadges) : $channelLabel;
                                $isSelected = (int) $activeConversationId === (int) $conv->id;
                            @endphp
                            <button type="button"
                                    wire:key="conversation-{{ $conv->id }}" wire:click="selectConversation({{ $conv->id }})"
                                    class="flex w-full items-center gap-2.5 rounded-2xl p-2.5 text-right transition {{ $isSelected ? 'bg-emerald-600 text-white shadow-sm' : 'bg-slate-900 text-slate-100 hover:bg-slate-800' }}">
                                <span class="grid size-9 shrink-0 place-items-center rounded-xl text-xs font-extrabold {{ $isSelected ? 'bg-white/20 text-white' : 'bg-emerald-500/20 text-emerald-300' }}">
                                    {{ mb_substr($displayName, 0, 1) }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-1">
                                        <p class="truncate text-xs font-bold text-white">{{ $displayName }}</p>
                                        @if ($conv->unread_count > 0)
                                            <span class="rounded-full bg-amber-400 px-1.5 py-0.5 text-[9px] font-black text-slate-900">{{ $conv->unread_count }}</span>
                                        @endif
                                    </div>
                                    <div class="mt-0.5 flex items-center justify-between text-[10px] {{ $isSelected ? 'text-white/80' : 'text-slate-400' }}">
                                        <span class="truncate">{{ $workSubtitle }} @if($conv->order) · {{ $conv->order->order_number }} @endif</span>
                                        @if ($conv->is_archived)
                                            <span>مؤرشفة</span>
                                        @endif
                                    </div>
                                </div>
                            </button>
                        @empty
                            <p class="py-10 text-center text-xs text-slate-400">لا توجد محادثات بعد.</p>
                        @endforelse
                    </div>
                </aside>

                {{-- Active Conversation Pane --}}
                <section class="min-h-0 min-w-0 flex-col overflow-hidden bg-slate-900 md:col-span-2 {{ ! $activeConversationId ? 'hidden md:flex' : 'flex' }}">
                    @if ($this->activeConversation)
                        @php
                            $conv = $this->activeConversation;
                            $other = $conv->otherParticipant(auth()->user());
                            $peerName = $other?->name ?? 'مستخدم';
                            $peerStore = $other?->vendorProfile;
                            $isPeerAdmin = (bool) $other?->hasRole('admin');
                            $isPeerDriver = (bool) ($other?->deliveryProfile?->is_active && $other->deliveryProfile->type === 'driver');
                            $isPeerManager = (bool) ($other?->deliveryProfile?->is_active && $other->deliveryProfile->type === 'manager');
                            $isCourierViewer = $conv->channel_type === \App\Models\Conversation::CHANNEL_USER_COURIER
                                && $conv->order
                                && (int) $conv->order->delivery_user_id === (int) auth()->id();
                            $customerPhone = $conv->order?->customer?->phone;
                            $canSend = $conv->canSendMessage(auth()->user());
                        @endphp

                        <header class="flex shrink-0 items-center justify-between border-b border-slate-800 px-4 py-3">
                            <div class="flex min-w-0 items-center gap-2.5">
                                    <button type="button" aria-label="العودة للمحادثات" wire:click="backToConversations" class="rounded-lg bg-slate-800 px-2 py-1 text-xs font-bold text-slate-200 md:hidden">
                                        →
                                    </button>
                                <div class="min-w-0 truncate">
                                    @if ($other)
                                        <a href="{{ route('users.show', $other) }}" class="text-sm font-extrabold text-white no-underline hover:text-emerald-400">
                                            {{ $peerName }}
                                        </a>
                                    @else
                                        <h4 class="text-sm font-extrabold text-white">{{ $peerName }}</h4>
                                    @endif
                                    <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-400">
                                        @if ($isPeerAdmin)
                                            <span class="rounded bg-rose-500/20 px-1.5 py-0.5 font-bold text-rose-300">مدير النظام · دعم الإدارة</span>
                                        @endif
                                        @if ($peerStore)
                                            <a href="{{ route('stores.show', $peerStore) }}" class="rounded bg-emerald-500/15 px-1.5 py-0.5 font-bold text-emerald-300 no-underline hover:bg-emerald-500/25">
                                                متجر: {{ $peerStore->store_name }}
                                            </a>
                                        @endif
                                        @if ($isPeerDriver)
                                            <span class="rounded bg-sky-500/15 px-1.5 py-0.5 font-bold text-sky-300">مندوب توصيل</span>
                                        @elseif ($isPeerManager)
                                            <span class="rounded bg-indigo-500/15 px-1.5 py-0.5 font-bold text-indigo-300">مدير شركة توصيل</span>
                                        @endif
                                        @if (! $isPeerAdmin && ! $peerStore && ! $isPeerDriver && ! $isPeerManager)
                                            <span>مستخدم</span>
                                        @endif
                                        @if ($conv->order) <span>· طلب {{ $conv->order->order_number }}</span> @endif
                                    </p>
                                </div>
                            </div>

                            @if (! $embedded)
                                <button type="button" wire:click="closeWidget" class="hidden size-7 place-items-center rounded-lg bg-slate-800 text-xs font-bold text-slate-200 hover:bg-slate-700 md:grid">
                                    ✕
                                </button>
                            @endif
                        </header>

                        {{-- Courier Customer Phone Banner --}}
                        @if ($isCourierViewer && $customerPhone)
                            <div class="flex items-center justify-between bg-sky-950/60 px-4 py-2 text-xs text-sky-200">
                                <span class="font-bold">رقم جوال الزبون للتنسيق:</span>
                                <a href="tel:{{ $customerPhone }}" dir="ltr" class="rounded-lg bg-sky-600 px-2.5 py-1 font-extrabold text-white">
                                    {{ $customerPhone }}
                                </a>
                            </div>
                        @endif

                        {{-- Messages --}}
                        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain bg-slate-900 p-4" id="chat-messages-scroll"
                             wire:key="thread-{{ $conv->id }}" tabindex="0" aria-label="رسائل المحادثة"
                             x-data="{
                                follow: true,
                                observer: null,
                                bottom() { this.$el.scrollTop = this.$el.scrollHeight },
                                init() {
                                    this.observer = new ResizeObserver(() => { if (this.follow) this.bottom() })
                                    this.observer.observe(this.$el.firstElementChild)
                                    this.observer.observe(this.$el)
                                },
                                destroy() { this.observer.disconnect() }
                             }"
                             @scroll="follow = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 48"
                             @chat-message-sent.window="follow = true; $nextTick(() => bottom())">
                          <div class="space-y-2.5">
                            @forelse ($conv->messages as $msg)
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
                                                <img src="{{ $attachmentUrl }}" alt="مرفق صورة" class="max-h-52 w-full object-cover">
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
                            @empty
                                <p class="py-12 text-center text-xs text-slate-400">ابدأ المحادثة الآن...</p>
                            @endforelse
                          </div>
                        </div>

                        @if ($errorNotice)
                            <div class="bg-rose-950/70 px-4 py-2 text-xs font-bold text-rose-300">{{ $errorNotice }}</div>
                        @endif

                        @error('attachment')
                            <div class="bg-rose-950/70 px-4 py-2 text-xs font-bold text-rose-300">{{ $message }}</div>
                        @enderror

                        {{-- Composer or Archived Notice --}}
                        @if ($canSend)
                            @if ($attachment)
                                <div class="flex items-center justify-between border-t border-slate-800 bg-slate-950/80 px-3 py-2 text-[11px] text-emerald-300">
                                    <span class="truncate">صورة مرفقة جاهزة للإرسال: {{ $attachment->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="$set('attachment', null)" class="rounded bg-slate-800 px-2 py-0.5 text-[10px] font-bold text-rose-300 hover:bg-slate-700">إزالة</button>
                                </div>
                            @endif
                            <form wire:submit="sendMessage" class="flex shrink-0 items-center gap-2 border-t border-slate-800 bg-slate-950/60 p-3">
                                <label class="grid size-9 shrink-0 cursor-pointer place-items-center rounded-xl border border-slate-700 bg-slate-800 text-slate-300 transition hover:border-emerald-500 hover:text-emerald-300" title="إرفاق لقطة شاشة (أقل من 1MB)">
                                    <input type="file" wire:model="attachment" accept="image/*" class="hidden">
                                    <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                        <circle cx="8.5" cy="8.5" r="1.5"/>
                                        <polyline points="21 15 16 10 5 21"/>
                                    </svg>
                                </label>
                                <input type="text"
                                       wire:model="messageBody"
                                       placeholder="اكتب رسالتك هنا أو أرفق صورة..."
                                       class="min-w-0 flex-1 rounded-xl border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-white placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none">
                                <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-extrabold text-white transition hover:bg-emerald-500">
                                    إرسال
                                </button>
                            </form>
                        @else
                            <div class="border-t border-slate-800 bg-amber-950/40 px-4 py-3 text-center text-xs font-bold text-amber-300">
                                هذه المحادثة مؤرشفة ومغلقة لأن حالة الطلب لم تعد «في الطريق».
                            </div>
                        @endif
                    @else
                        <div class="flex flex-1 flex-col items-center justify-center p-6 text-center text-slate-400">
                            <p class="text-sm font-bold text-white">اختر محادثة أو ابدأ محادثة جديدة</p>
                            <p class="mt-1 text-xs text-slate-400">يمكنك مراسلة المتاجر، المستخدمين، المندوب أثناء التوصيل، أو دعم الإدارة.</p>
                        </div>
                    @endif
                </section>
            </div>
        @endif
    @endauth
    <dialog x-ref="imageDialog" wire:ignore @close="imageUrl = ''" @click.self="$refs.imageDialog.close()"
            class="fixed inset-0 m-auto max-h-[94dvh] w-[min(94vw,960px)] max-w-none overflow-visible rounded-2xl border-0 bg-transparent p-0 text-white backdrop:bg-black/85">
        <div class="relative flex items-center justify-center rounded-2xl bg-slate-950 p-2 pt-12 shadow-2xl">
            <button type="button" autofocus @click="$refs.imageDialog.close()" aria-label="إغلاق الصورة"
                    class="absolute end-2 top-2 grid size-9 place-items-center rounded-full bg-slate-700 text-xl hover:bg-slate-600">×</button>
            <template x-if="imageUrl">
                <img :src="imageUrl" alt="صورة المرفق بالحجم الكبير" class="max-h-[78dvh] max-w-full rounded-lg object-contain">
            </template>
        </div>
    </dialog>
</div>
