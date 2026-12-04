@php
    $badge = fn (string $tone) => match ($tone) {
        'teal' => 'bg-teal-50 text-teal-700 border-teal-100 dark:bg-teal-900/20 dark:text-teal-300 dark:border-teal-800/40',
        'amber' => 'bg-amber-50 text-amber-700 border-amber-100 dark:bg-amber-900/20 dark:text-amber-400 dark:border-amber-800/40',
        'rose' => 'bg-rose-50 text-rose-700 border-rose-100 dark:bg-rose-900/20 dark:text-rose-400 dark:border-rose-800/40',
        default => 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-white/10 dark:text-gray-300 dark:border-white/10',
    };
@endphp

<section wire:init="load" class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
    <div class="flex items-center justify-between gap-2">
        <p class="min-w-0 truncate text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ $source }}</p>

        @if($loaded && $caption)
            <span class="inline-flex shrink-0 items-center rounded-md border px-1.5 py-0.5 text-[10px] font-medium {{ $badge($captionTone) }}">
                {{ $caption }}
            </span>
        @endif
    </div>

    @if(! $loaded)
        <div class="mt-2 space-y-2" aria-hidden="true">
            <div class="h-3.5 w-2/3 animate-pulse rounded bg-gray-100 dark:bg-white/10"></div>
            <div class="h-3 w-full animate-pulse rounded bg-gray-100 dark:bg-white/10"></div>
            <div class="h-3 w-4/5 animate-pulse rounded bg-gray-100 dark:bg-white/10"></div>
        </div>
    @elseif($name !== null)
        <p class="mt-1 truncate text-[13px] font-semibold text-gray-900 dark:text-white">{{ $name }}</p>

        @if($fields !== [])
            <dl class="mt-1.5 space-y-0.5 text-xs">
                @foreach($fields as $label => $value)
                    <div class="flex gap-2">
                        <dt class="w-16 shrink-0 text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="min-w-0 flex-1 break-words text-gray-900 dark:text-gray-100">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if($actions !== [])
            <div class="mt-2.5 flex flex-wrap gap-1.5">
                @foreach($actions as $index => $action)
                    @if(! empty($action['url']))
                        <a href="{{ $action['url'] }}" wire:key="context-link-{{ $index }}"
                            class="inline-flex min-h-9 items-center gap-1 rounded-md border border-gray-200 px-2.5 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-purple-500 dark:border-white/10 dark:text-gray-200 dark:hover:bg-white/5">
                            {{ $action['label'] }}
                            <x-lucide-arrow-up-right class="size-3.5" aria-hidden="true" />
                        </a>
                    @elseif(! empty($action['action']))
                        <button type="button" wire:key="context-action-{{ $index }}"
                            wire:click="runAction('{{ $action['action'] }}')"
                            wire:loading.attr="disabled" wire:target="runAction"
                            class="inline-flex min-h-9 items-center rounded-md bg-purple-600 px-2.5 text-xs font-semibold text-white transition-colors hover:bg-purple-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-purple-500 focus-visible:ring-offset-2 disabled:opacity-60 dark:focus-visible:ring-offset-gray-900">
                            {{ $action['label'] }}
                        </button>
                    @endif
                @endforeach
            </div>
        @endif
    @else
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
            {{ $emptyMessage ?? __('Data terkait tidak tersedia.') }}
        </p>
    @endif
</section>
