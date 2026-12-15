@php
    $user = auth()->user();
    $store = $user?->vendorProfile;
    $roleBadges = [
        'admin' => ['label' => 'مدير النظام', 'class' => 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/20'],
        'vendor' => ['label' => 'بائع', 'class' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/20'],
        'company_manager' => ['label' => 'مدير شركة توصيل', 'class' => 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-500/20'],
        'delivery' => ['label' => 'مندوب توصيل', 'class' => 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-500/20'],
        'customer' => ['label' => 'مستخدم', 'class' => 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/20'],
    ];
    $userRoles = $user?->getRoleNames()->all() ?? [];
@endphp

@if ($user)
    <div class="border-b border-slate-200/70 px-3 py-2.5 dark:border-white/10">
        @if ($store?->store_name)
            <p class="text-xs font-extrabold text-emerald-700 dark:text-emerald-400">{{ $store->store_name }}</p>
        @endif
        <div class="mt-1 flex flex-wrap items-center gap-1">
            @forelse ($userRoles as $role)
                @php $badge = $roleBadges[$role] ?? ['label' => $role, 'class' => 'bg-slate-500/10 text-slate-600 dark:text-slate-300 border-slate-500/20']; @endphp
                <span class="rounded-md border px-1.5 py-0.5 text-[10px] font-semibold {{ $badge['class'] }}">
                    {{ $badge['label'] }}
                </span>
            @empty
                <span class="rounded-md border border-slate-500/20 bg-slate-500/10 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 dark:text-slate-300">
                    عضو
                </span>
            @endforelse
        </div>
    </div>
@endif
