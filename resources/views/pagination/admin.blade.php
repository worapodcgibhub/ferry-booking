{{-- แบ่งหน้าภาษาไทยสำหรับ Livewire (แอดมิน): "แสดง 1–15 จาก 32 รายการ" + ก่อนหน้า/ถัดไป ใช้กับ ->links('pagination.admin') --}}
@php $pageName = $paginator->getPageName(); @endphp
<div>
    @if ($paginator->total() > 0)
        <nav role="navigation" aria-label="การแบ่งหน้า" class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-slate-600" data-pagination-summary>
                แสดง <span class="font-semibold">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</span>
                จาก <span class="font-semibold">{{ $paginator->total() }}</span> รายการ
            </p>
            @if ($paginator->hasPages())
                <div class="flex items-center justify-between gap-2 sm:justify-end">
                    @if ($paginator->onFirstPage())
                        <span aria-disabled="true" aria-label="ไปหน้าก่อนหน้า" class="inline-flex min-h-11 items-center rounded-control border border-slate-200 bg-slate-100 px-4 text-sm font-semibold text-slate-400">‹ ก่อนหน้า</span>
                    @else
                        <button type="button" wire:click="previousPage('{{ $pageName }}')" wire:loading.attr="disabled" aria-label="ไปหน้าก่อนหน้า" rel="prev"
                                class="inline-flex min-h-11 items-center rounded-control border border-primary bg-white px-4 text-sm font-semibold text-primary hover:bg-primary-50">‹ ก่อนหน้า</button>
                    @endif
                    <span class="px-2 text-sm text-slate-600">หน้า {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
                    @if ($paginator->hasMorePages())
                        <button type="button" wire:click="nextPage('{{ $pageName }}')" wire:loading.attr="disabled" aria-label="ไปหน้าถัดไป" rel="next"
                                class="inline-flex min-h-11 items-center rounded-control border border-primary bg-white px-4 text-sm font-semibold text-primary hover:bg-primary-50">ถัดไป ›</button>
                    @else
                        <span aria-disabled="true" aria-label="ไปหน้าถัดไป" class="inline-flex min-h-11 items-center rounded-control border border-slate-200 bg-slate-100 px-4 text-sm font-semibold text-slate-400">ถัดไป ›</span>
                    @endif
                </div>
            @endif
        </nav>
    @endif
</div>
