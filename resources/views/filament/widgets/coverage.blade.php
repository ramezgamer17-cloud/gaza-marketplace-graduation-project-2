<x-filament-widgets::widget>
<x-filament::section heading="تغطية الشركة ومواعيدها">
    <form wire:submit="save" class="space-y-3">
        <p>الانطلاق الأساسي · {{ $company->zone?->name }}</p>
        @foreach(['pickup_zones'=>'مناطق استلام إضافية','destinations'=>'وجهات التسليم (الكل إن لم تحدد)'] as $key=>$title)
            <fieldset><legend>{{ $title }}</legend>
            @foreach($zones as $zone)
                <label style="margin-inline-end:14px"><input type="checkbox" wire:model="settings.{{ $key }}" value="{{ $zone->id }}"> {{ $zone->name }}</label>
            @endforeach
            </fieldset>
        @endforeach
        <p>بتوقيت غزة · اترك الوقتين فارغين للعمل طوال اليوم</p>
        <label>من <input type="time" wire:model="settings.shift_start"></label>
        <label>إلى <input type="time" wire:model="settings.shift_end"></label>
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <x-filament::button type="submit">حفظ التغطية</x-filament::button>
    </form>
</x-filament::section>
</x-filament-widgets::widget>
