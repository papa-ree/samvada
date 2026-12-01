{{-- Isi panel konteks. Dipakai dua kali: kolom tetap di layar lebar dan
     drawer di bawah 1280px. --}}
@php
    $badge = fn (string $tone) => match ($tone) {
        'teal' => 'bg-teal-50 text-teal-700 border-teal-100 dark:bg-teal-900/20 dark:text-teal-300 dark:border-teal-800/40',
        'amber' => 'bg-amber-50 text-amber-700 border-amber-100 dark:bg-amber-900/20 dark:text-amber-400 dark:border-amber-800/40',
        'rose' => 'bg-rose-50 text-rose-700 border-rose-100 dark:bg-rose-900/20 dark:text-rose-400 dark:border-rose-800/40',
        default => 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-white/10 dark:text-gray-300 dark:border-white/10',
    };
@endphp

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
        @foreach($contexts as $context)
            <section class="rounded-lg border border-gray-200 p-2.5 dark:border-white/10">
                <div class="flex items-center justify-between gap-2">
                    <p class="min-w-0 truncate text-[11px] font-semibold text-gray-500 dark:text-gray-400">{{ $context->source }}</p>

                    @if($context->matched() && $context->caption)
                        <span class="inline-flex shrink-0 items-center rounded-md border px-1.5 py-0.5 text-[10px] font-medium {{ $badge($context->captionTone) }}">
                            {{ $context->caption }}
                        </span>
                    @endif
                </div>

                @if($context->matched())
                    <div class="mt-2 flex items-center gap-2.5">
                        <span class="grid size-8 shrink-0 place-items-center rounded-full bg-purple-50 text-[11px] font-semibold text-purple-700 dark:bg-purple-500/20 dark:text-purple-200">
                            {{ mb_strtoupper(mb_substr($context->name, 0, 2)) }}
                        </span>

                        <p class="min-w-0 truncate text-[13px] font-semibold text-gray-900 dark:text-white">{{ $context->name }}</p>
                    </div>

                    @if($context->fields !== [])
                        <dl class="mt-2 space-y-1 text-[11px]">
                            @foreach($context->fields as $label => $value)
                                <div class="flex gap-2">
                                    <dt class="w-14 shrink-0 text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                    <dd class="min-w-0 flex-1 break-words text-gray-900 dark:text-gray-100">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif

                    @if($context->actions !== [])
                        <div class="mt-2 space-y-1.5">
                            @foreach($context->actions as $action)
                                <a href="{{ $action['url'] }}"
                                   class="inline-flex min-h-11 w-full items-center justify-center rounded-lg border border-gray-200 px-3 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-purple-500 dark:border-white/10 dark:text-gray-200 dark:hover:bg-white/5">
                                    {{ $action['label'] }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                @else
                    <div class="mt-2 flex flex-col items-center rounded-lg bg-gray-50 px-3 py-4 text-center dark:bg-white/5">
                        <x-lucide-user-round-search class="size-4 text-gray-400 dark:text-gray-500" />
                        <p class="mt-1.5 text-[11px] font-medium text-gray-700 dark:text-gray-300">
                            {{ $context->emptyMessage ?? __('Data terkait tidak tersedia.') }}
                        </p>
                    </div>
                @endif
            </section>
        @endforeach
    </div>
</div>
