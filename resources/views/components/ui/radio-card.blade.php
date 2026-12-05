@props([
    'name',
    'value',
    'title',
    'description' => null,
    'checked' => false,
])

{{--
    ตัวเลือก radio แบบการ์ด: ใช้ <input type="radio"> จริง (คีย์บอร์ด/โปรแกรมอ่านหน้าจอใช้ได้ตามปกติ)
    class ไปที่การ์ด ส่วน attribute อื่น (wire:model, disabled, id ...) ไปที่ input
    slot ด้านขวา (ถ้ามี) ใช้แสดงราคา/ป้าย
--}}
<label {{ $attributes->only('class')->class([
    'flex cursor-pointer items-start gap-3 rounded-card border-2 border-slate-200 bg-white p-4 transition',
    'hover:border-primary/50 has-checked:border-primary has-checked:bg-primary-50',
    'has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary',
    'has-disabled:cursor-not-allowed has-disabled:opacity-60',
]) }}>
    <input type="radio" name="{{ $name }}" value="{{ $value }}" @checked($checked)
           {{ $attributes->except('class')->class('mt-0.5 size-5 shrink-0 accent-primary focus:outline-none') }}>
    <span class="min-w-0 flex-1">
        <span class="block font-semibold">{{ $title }}</span>
        @if ($description)<span class="mt-0.5 block text-sm text-slate-500">{{ $description }}</span>@endif
    </span>
    @if ($slot->isNotEmpty())<span class="shrink-0 text-right">{{ $slot }}</span>@endif
</label>
