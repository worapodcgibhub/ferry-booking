{{-- ตัวเลือกเกาะของขาหนึ่ง: $label, $name (property ของ wizard), $islands, $selected, $empty --}}
<fieldset wire:key="field-{{ $name }}">
    <legend class="mb-1.5 font-semibold">{{ $label }}</legend>
    <div class="space-y-2">
        @forelse ($islands as $island)
            <x-ui.radio-card wire:key="{{ $name }}-{{ $island->id }}" :name="$name" value="{{ $island->id }}" :title="$island->name"
                             :checked="$selected === $island->id" wire:model.live="{{ $name }}" />
        @empty
            <p class="rounded-control bg-slate-100 p-3 text-warning text-slate-600">{{ $empty }}</p>
        @endforelse
    </div>
    @error($name)<x-ui.alert class="mt-2">{{ $message }}</x-ui.alert>@enderror
</fieldset>
