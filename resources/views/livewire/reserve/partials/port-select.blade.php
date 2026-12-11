{{-- ตัวเลือกท่าบนฝั่งของขาหนึ่ง: $label, $name (property ของ wizard), $ports, $selected, $placeholder --}}
<div wire:key="field-{{ $name }}">
    <x-ui.select :label="$label" :name="$name" wire:model.live="{{ $name }}" :selected="$selected"
                 :options="$ports->pluck('name', 'id')->all()" :placeholder="$placeholder" />
</div>
