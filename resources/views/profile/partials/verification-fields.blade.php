<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="identity-{{ $type }}" class="mb-1 block text-xs font-semibold text-gray-600">صورة الهوية أو مستند التحقق (اختياري)</label>
        <input id="identity-{{ $type }}" type="file" name="identity_document" accept="image/jpeg,image/png,image/webp,application/pdf"
               class="w-full rounded-xl border border-dashed border-gray-300 px-3 py-2 text-xs">
        @error('identity_document')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
        <p class="mt-1 text-[11px] text-gray-500">المستند خاص ويظهر للإدارة للمراجعة.</p>
    </div>
    <div>
        <label for="notes-{{ $type }}" class="mb-1 block text-xs font-semibold text-gray-600">ملاحظات للإدارة (اختياري)</label>
        <textarea id="notes-{{ $type }}" name="notes" maxlength="1000" rows="2"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm" placeholder="أي تفاصيل تساعد في التحقق">{{ old('account_type') === $type ? old('notes') : '' }}</textarea>
        @error('notes')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
    </div>
</div>
