<button type="button" class="quick-add w-full" data-quick="section" data-sort_order="{{ min(65535, $sections->max('sort_order') + 1) }}">＋ إضافة قسم</button>
<dialog id="store-editor" aria-labelledby="quick-title">
    <form method="post" action="{{ route('stores.manage', $vendorProfile) }}" enctype="multipart/form-data" class="grid gap-4">
        @csrf
        <div class="flex items-center justify-between">
            <h2 id="quick-title" class="text-lg font-bold"></h2>
            <button type="button" aria-label="إغلاق" onclick="this.closest('dialog').close()" class="size-10">✕</button>
        </div>
        <input type="hidden" name="action">
        <input type="hidden" name="record">
        <input type="hidden" name="section_id">
        <fieldset data-for="section product"><label>الاسم<input required maxlength="100" name="name"></label></fieldset>
        <fieldset data-for="section"><label>الترتيب (الأصغر أولاً)<input type="number" required min="0" max="65535" name="sort_order"></label></fieldset>
        <fieldset data-for="product">
            <div class="grid grid-cols-2 gap-3">
                <label>السعر بالشيكل<input required type="number" step=".01" min=".01" name="price"></label>
                <label>الكمية<input required type="number" min="0" value="1" name="stock"></label>
            </div>
            <label>التصنيف<select name="category_id">
                <option value="">بدون تصنيف</option>
                @foreach($quickCategories as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select></label>
            <label>الوصف<textarea name="description" maxlength="4000"></textarea></label>
        </fieldset>
        <fieldset data-for="story"><label>تعليق اختياري<input name="caption" maxlength="200"></label></fieldset>
        <fieldset data-for="story product"><label>الصورة · حتى 5 ميجابايت<input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif"></label></fieldset>
        <p role="alert" class="text-red-500"></p>
        <button type="submit" class="quick-add">حفظ</button>
    </form>
</dialog>
