{{--
    The chart's export buttons (the component's exportPdf and exportPng).
--}}
<div class="flex gap-2">
    <button wire:click="exportPdf" class="btn btn-secondary">
        PDF
    </button>
    <button wire:click="exportPng" class="btn btn-secondary">
        PNG
    </button>
</div>
