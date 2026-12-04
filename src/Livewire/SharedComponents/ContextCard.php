<?php

namespace Bale\Samvada\Livewire\SharedComponents;

use Bale\Samvada\Contracts\ContextActions;
use Bale\Samvada\Services\ContextRegistry;
use Bale\Samvada\Services\ContextResolver;
use Bale\Samvada\Support\ContactContext;
use Illuminate\Support\Str;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Kartu konteks di panel "Terkait".
 *
 * Data domain baru dimuat saat tombol detail diklik, sehingga membuka
 * percakapan tidak menembak tabel aduan/pengajuan.
 */
class ContextCard extends Component
{
    public string $type;

    public string $contextId;

    public bool $loaded = false;

    public ?string $name = null;

    public ?string $caption = null;

    public string $captionTone = 'gray';

    /** @var array<string, string> */
    public array $fields = [];

    /** @var array<int, array{label: string, url?: string, action?: string, tone?: string}> */
    public array $actions = [];

    public ?string $emptyMessage = null;

    public function mount(string $type, string $contextId): void
    {
        $this->type = $type;
        $this->contextId = $contextId;
    }

    public function load(): void
    {
        $this->fillFrom(app(ContextResolver::class)->resolveType($this->type, $this->contextId));
        $this->loaded = true;
    }

    public function runAction(string $action): void
    {
        $provider = app(ContextRegistry::class)->provider($this->type);

        if (! $provider instanceof ContextActions) {
            return;
        }

        try {
            $context = $provider->perform($this->contextId, $action);
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            $this->dispatch('toast', message: __('Gagal memperbarui data terkait.'), type: 'error');

            return;
        }

        if ($context === null) {
            $this->loaded = false;

            return;
        }

        $this->fillFrom($context);
        $this->loaded = true;
        $this->dispatch('toast', message: __('Data terkait diperbarui.'), type: 'success');
    }

    public function render()
    {
        return view('samvada::livewire.shared-components.context-card', [
            'source' => app(ContextRegistry::class)->provider($this->type)?->source() ?? Str::headline($this->type),
        ]);
    }

    private function fillFrom(ContactContext $context): void
    {
        $this->name = $context->name;
        $this->caption = $context->caption;
        $this->captionTone = $context->captionTone;
        $this->fields = $context->fields;
        $this->actions = $context->actions;
        $this->emptyMessage = $context->emptyMessage;
    }
}
