@extends('layouts.app')

@section('title', $user->name)

@section('content')
    @php
        $avatarUrl = $user->avatar ? Storage::disk('public')->url($user->avatar) : null;
        $store = $user->vendorProfile;
    @endphp

    <section class="panel mx-auto max-w-2xl p-6">
        <div class="flex flex-wrap items-center gap-4">
            <span class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-2xl bg-emerald-700 text-2xl font-extrabold text-white">
                @if ($avatarUrl)
                    <img src="{{ $avatarUrl }}" alt="{{ $user->name }}" class="size-full object-cover">
                @else
                    {{ mb_substr($user->name, 0, 1) }}
                @endif
            </span>

            <div class="min-w-0 flex-1">
                <h1 class="text-xl font-extrabold text-ink">{{ $user->name }}</h1>
                <p class="mt-1 text-xs text-gray-500">عضو في سوق غزة منذ {{ $user->created_at?->format('Y-m-d') }}</p>

                @if ($store && $store->is_active)
                    <a href="{{ route('stores.show', $store) }}" class="mt-2 inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700">
                        متجر: {{ $store->store_name }}
                    </a>
                @endif
            </div>

            @auth
                @if ((int) auth()->id() !== (int) $user->id)
                    <button type="button"
                            onclick="window.Livewire?.dispatch('open-user-chat', { userId: {{ $user->id }} })"
                            class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-extrabold text-white transition hover:bg-emerald-700">
                        مراسلة المستخدم
                    </button>
                @endif
            @else
                <a href="{{ route('login') }}" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-extrabold text-white no-underline">
                    سجّل للمراسلة
                </a>
            @endauth
        </div>
    </section>
@endsection
