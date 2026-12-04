{{-- Isi panel konteks. Dipakai dua kali: kolom tetap di layar lebar dan
     drawer di bawah 1280px. Tiap kartu memuat datanya sendiri secara lazy. --}}

<div class="flex h-full flex-col">
    <div class="flex h-14 shrink-0 items-center justify-between gap-2 border-b border-gray-200 px-3 dark:border-white/10">
        <h2 class="text-[13px] font-semibold text-gray-900 dark:text-white">{{ __('Terkait') }}</h2>

        @if($showClose ?? false)
            <button type="button"
                    @click="closePanel()"
                    class="-mr-1 flex size-11 shrink-0 items-center justify-center rounded-lg text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-purple-500 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white"
                    aria-label="{{ __('Tutup panel') }}">
                <x-lucide-x class="size-4" />
            </button>
        @endif
    </div>

    <div class="min-h-0 flex-1 space-y-2 overflow-y-auto overscroll-contain p-2 scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-600 scrollbar-track-gray-200 dark:scrollbar-track-gray-800 scrollbar-thumb-rounded-full">
        @foreach($contextRefs as $index => $ref)
            <livewire:samvada.shared-components.context-card
                :type="$ref['type']"
                :context-id="$ref['id']"
                wire:key="samvada-context-{{ ($showClose ?? false) ? 'mobile' : 'desktop' }}-{{ $index }}-{{ $ref['id'] }}" />
        @endforeach

        @if($hasMore ?? false)
            <button type="button" wire:click="loadMoreContexts" wire:loading.attr="disabled" wire:target="loadMoreContexts"
                class="inline-flex min-h-9 w-full items-center justify-center rounded-lg border border-gray-200 px-3 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-purple-500 disabled:opacity-60 dark:border-white/10 dark:text-gray-200 dark:hover:bg-white/5">
                <span wire:loading.remove wire:target="loadMoreContexts">{{ __('Tampilkan lebih banyak') }}</span>
                <span wire:loading wire:target="loadMoreContexts">{{ __('Memuat...') }}</span>
            </button>
        @endif
    </div>
</div>
