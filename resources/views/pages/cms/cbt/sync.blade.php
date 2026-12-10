<?php

use App\Models\CbtSyncLog;
use App\Models\CbtResultStaging;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('CBT Connectivity & Sync')] class extends Component {
    use WithPagination;

    public string $tokenName = '';
    public string $generatedToken = '';
    public bool $showTokenModal = false;
    public bool $showRegenerateModal = false;
    public ?int $regeneratingTokenId = null;
    public string $regeneratingTokenLabel = '';

    public function mount(): void
    {
        Gate::authorize('cbt_sync.view');
    }

    public function refresh(): void
    {
        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Status synchronized with database.',
        ]);
    }

    public function openNewTokenModal(): void
    {
        Gate::authorize('cbt_sync.manage_tokens');
        $this->reset(['tokenName', 'generatedToken']);
        $this->resetValidation();
        $this->showTokenModal = true;
    }

    public function generateToken(): void
    {
        Gate::authorize('cbt_sync.manage_tokens');
        $this->validate([
            'tokenName' => 'required|string|min:3|max:50',
        ]);

        $token = auth()->user()->createToken('cbt_lab_' . $this->tokenName, ['cbt:sync']);
        $this->generatedToken = $token->plainTextToken;
        $this->showTokenModal = true;
        $this->tokenName = '';
    }

    public function confirmRegenerateToken(int $id): void
    {
        Gate::authorize('cbt_sync.manage_tokens');

        $token = auth()->user()->tokens()
            ->where('name', 'like', 'cbt_lab_%')
            ->findOrFail($id);

        $this->regeneratingTokenId = $token->id;
        $this->regeneratingTokenLabel = str_replace('cbt_lab_', '', $token->name);
        $this->showRegenerateModal = true;
    }

    public function regenerateToken(?int $id = null): void
    {
        Gate::authorize('cbt_sync.manage_tokens');

        $targetId = $id ?? $this->regeneratingTokenId;
        if (! $targetId) {
            return;
        }

        $oldToken = auth()->user()->tokens()
            ->where('name', 'like', 'cbt_lab_%')
            ->findOrFail($targetId);

        $tokenName = $oldToken->name;
        $oldToken->delete();

        $newToken = auth()->user()->createToken($tokenName, ['cbt:sync']);
        $this->generatedToken = $newToken->plainTextToken;
        $this->reset(['showRegenerateModal', 'regeneratingTokenId', 'regeneratingTokenLabel']);
        $this->showTokenModal = true;

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Access token regenerated. Copy the new token below.',
        ]);
    }

    public function revokeToken($id): void
    {
        Gate::authorize('cbt_sync.manage_tokens');
        auth()->user()->tokens()->where('id', $id)->delete();

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Access token revoked.',
        ]);
    }

    public function with(): array
    {
        $instId = auth()->user()->institution_id;

        return [
            'stats' => [
                'last_sync' => CbtSyncLog::where('institution_id', $instId)->latest()->first(),
                'pending_results' => CbtResultStaging::whereHas('exam', function ($q) use ($instId) {
                    $q->where('institution_id', $instId);
                })->where('status', 'pending')->count(),
                'sync_count' => CbtSyncLog::where('institution_id', $instId)->where('status', 'success')->count(),
                'failed_count' => CbtSyncLog::where('institution_id', $instId)->where('status', '!=', 'success')->count(),
            ],
            'logs' => CbtSyncLog::where('institution_id', $instId)
                ->latest()
                ->paginate(20),
            'tokens' => auth()->user()->tokens()
                ->where('name', 'like', 'cbt_lab_%')
                ->paginate(10, ['*'], 'tokensPage'),
        ];
    }
}; ?>

<div class="p-6 lg:p-10 space-y-12 max-w-7xl mx-auto">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Connectivity Dashboard') }}</flux:heading>
            <flux:subheading>{{ __('Monitor real-time data exchange and audit logs for Lab Servers.') }}
            </flux:subheading>
        </div>
        <div class="flex items-center gap-2">
            @can('cbt_sync.manage_tokens')
                <flux:button variant="primary" icon="plus" wire:click="openNewTokenModal">{{ __('New Token') }}
                </flux:button>
            @endcan
            <flux:button variant="subtle" icon="arrow-path" wire:click="refresh">{{ __('Refresh Status') }}
            </flux:button>
        </div>
    </div>

    {{-- System Status & Stats --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
        <flux:card
            class="p-6 flex items-center justify-between bg-zinc-900 text-white dark:bg-black border-none relative overflow-hidden">
            <div class="absolute right-0 top-0 opacity-10 translate-x-1/4 -translate-y-1/4">
                <flux:icon icon="server-stack" class="size-48" />
            </div>

            <div class="relative z-10">
                <flux:text size="sm" class="uppercase tracking-widest font-bold text-zinc-400 mb-2">
                    {{ __('System Status') }}
                </flux:text>
                @if($stats['last_sync'] && $stats['last_sync']->created_at->diffInMinutes(now()) < 60)
                    <div class="flex items-center gap-3">
                        <div class="relative flex size-4">
                            <span
                                class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full size-4 bg-green-500"></span>
                        </div>
                        <span class="text-2xl font-black text-white">{{ __('Online & Active') }}</span>
                    </div>
                @else
                    <div class="flex items-center gap-3">
                        <div class="relative flex size-4">
                            <span class="relative inline-flex rounded-full size-4 bg-zinc-500"></span>
                        </div>
                        <span class="text-2xl font-black text-white">{{ __('Standby') }}</span>
                    </div>
                @endif

                <div class="mt-4 text-sm text-zinc-400">
                    {{ __('Last seen:') }}
                    <span class="font-bold text-white">
                        @if($stats['last_sync'])
                            {{ $stats['last_sync']->created_at->diffForHumans() }}
                        @else
                            {{ __('Never') }}
                        @endif
                    </span>
                </div>
            </div>
        </flux:card>

        <flux:card
            class="p-6 bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 flex flex-col justify-between">
            <div class="flex justify-between items-start">
                <div class="p-2 bg-blue-50 dark:bg-blue-900/30 text-blue-600 rounded-lg">
                    <flux:icon icon="arrows-right-left" class="size-5" />
                </div>
                <flux:badge size="sm" color="zinc" variant="outline">{{ __('All Time') }}</flux:badge>
            </div>
            <div class="mt-4">
                <flux:text size="xs" class="uppercase font-bold text-zinc-500 mb-1">{{ __('Successful Syncs') }}
                </flux:text>
                <div class="text-3xl font-black">{{ $stats['sync_count'] }}</div>
            </div>
        </flux:card>

        <flux:card
            class="p-6 bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 flex flex-col justify-between">
            <div class="flex justify-between items-start">
                <div class="p-2 bg-orange-50 dark:bg-orange-900/30 text-orange-600 rounded-lg">
                    <flux:icon icon="document-text" class="size-5" />
                </div>
                <flux:button size="xs" variant="ghost" :href="route('cms.cbt.results')" wire:navigate>{{ __('Review') }}
                    &rarr;</flux:button>
            </div>
            <div class="mt-4">
                <flux:text size="xs" class="uppercase font-bold text-zinc-500 mb-1">{{ __('Pending Audits') }}
                </flux:text>
                <div class="text-3xl font-black text-orange-600">{{ $stats['pending_results'] }}</div>
            </div>
        </flux:card>

        <flux:card
            class="p-6 bg-zinc-50 dark:bg-zinc-900 border-zinc-200 dark:border-zinc-700 flex flex-col justify-between">
            <div class="flex justify-between items-start">
                <div class="p-2 bg-purple-50 dark:bg-purple-900/30 text-purple-600 rounded-lg">
                    <flux:icon icon="key" class="size-5" />
                </div>
                <flux:badge size="sm" color="purple" variant="outline">{{ __('Active') }}</flux:badge>
            </div>
            <div class="mt-4">
                <flux:text size="xs" class="uppercase font-bold text-zinc-500 mb-1">{{ __('Lab Access Tokens') }}
                </flux:text>
                <div class="text-3xl font-black text-purple-600">{{ count($tokens) }}</div>
            </div>
        </flux:card>
    </div>


    {{-- Token Management --}}

    <div
        class="p-6 border-b border-zinc-200 dark:border-zinc-700 flex items-center justify-between bg-zinc-50 dark:bg-zinc-900/50">
        <div>
            <flux:heading size="lg">{{ __('Lab Server Access Tokens') }}</flux:heading>
            <flux:text size="sm" class="text-zinc-500">{{ __('Secure tokens for CBT Lab Server authentication.') }}
            </flux:text>
        </div>
    </div>
    <div class="p-0">
        @if($tokens->total() > 0)
            <flux:card>
                <div class="relative overflow-x-auto">
                    <flux:table :paginate="$tokens">
                <flux:table.columns>
                    <flux:table.column class="px-8">{{ __('Server / Label') }}</flux:table.column>
                    <flux:table.column class="px-8">{{ __('Last Used') }}</flux:table.column>
                    <flux:table.column class="px-8"></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach($tokens as $token)
                        <flux:table.row>
                            <flux:table.cell class="px-8 py-4">
                                <div class="font-bold text-zinc-900 dark:text-white">
                                    {{ str_replace('cbt_lab_', '', $token->name) }}
                                </div>
                                <div class="text-[10px] font-mono text-zinc-400 uppercase tracking-tighter">{{ __('ID:') }}
                                    {{ $token->id }}
                                </div>
                            </flux:table.cell>
                            <flux:table.cell class="px-8">
                                <span class="text-xs text-zinc-500">
                                    {{ $token->last_used_at ? $token->last_used_at->diffForHumans() : __('Never used') }}
                                </span>
                            </flux:table.cell>
                            <flux:table.cell class="px-8 text-right">
                                @can('cbt_sync.manage_tokens')
                                    <div class="inline-flex items-center justify-end gap-1">
                                        <flux:button variant="ghost" icon="arrow-path" size="xs"
                                            wire:click="confirmRegenerateToken({{ $token->id }})"
                                            title="{{ __('Regenerate Token') }}"
                                            aria-label="{{ __('Regenerate Token') }}" />
                                        <flux:button variant="ghost" icon="trash" size="xs" color="red"
                                            wire:click="revokeToken({{ $token->id }})"
                                            wire:confirm="{{ __('Revoke this access token?') }}"
                                            title="{{ __('Revoke Token') }}"
                                            aria-label="{{ __('Revoke Token') }}" />
                                    </div>
                                @endcan
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
                    </flux:table>
                </div>
            </flux:card>
        @else
            <div class="p-12 text-center text-zinc-500 italic text-sm">
                {{ __('No active lab server tokens found.') }}
            </div>
        @endif
    </div>

    {{-- Token Generation Modal --}}
    <flux:modal wire:model="showTokenModal" class="w-full max-w-lg">
        <div class="space-y-6">
            @if($generatedToken)
                <div class="text-center">
                    <div
                        class="size-16 rounded-full bg-green-100 dark:bg-green-900/30 text-green-600 flex items-center justify-center mx-auto mb-4">
                        <flux:icon icon="key" class="size-8" />
                    </div>
                    <flux:heading size="lg">{{ __('Token Generated Successfully') }}</flux:heading>
                    <flux:text class="mt-2">
                        {{ __('Copy this token now. It will not be shown again for security reasons.') }}
                    </flux:text>
                </div>

                <div
                    x-data="{
                        copied: false,
                        copyGeneratedToken() {
                            const input = this.$refs.tokenInput;
                            const text = input ? input.value : '';
                            if (!text) return;

                            const markCopied = () => {
                                this.copied = true;
                                window.dispatchEvent(new CustomEvent('notify', {
                                    detail: { type: 'success', message: @js(__('Token copied to clipboard.')) }
                                }));
                                setTimeout(() => this.copied = false, 2000);
                            };

                            const fallback = () => {
                                input.focus();
                                input.select();
                                input.setSelectionRange(0, text.length);
                                document.execCommand('copy');
                                markCopied();
                            };

                            if (navigator.clipboard && window.isSecureContext) {
                                navigator.clipboard.writeText(text).then(markCopied).catch(fallback);
                            } else {
                                fallback();
                            }
                        }
                    }"
                    class="flex items-center gap-2 p-2.5 bg-zinc-100 dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800"
                >
                    <input
                        x-ref="tokenInput"
                        type="text"
                        readonly
                        value="{{ $generatedToken }}"
                        x-on:click="$el.select()"
                        aria-label="{{ __('Generated Access Token') }}"
                        class="w-full bg-transparent border-0 font-mono text-sm text-zinc-900 dark:text-zinc-100 focus:outline-none focus:ring-0 px-2 select-all"
                    />
                    <flux:button
                        type="button"
                        size="sm"
                        variant="subtle"
                        x-on:click="copyGeneratedToken()"
                        title="{{ __('Copy Token') }}"
                        aria-label="{{ __('Copy Token') }}"
                        class="shrink-0"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <flux:icon.clipboard-document x-show="!copied" class="size-4" />
                            <flux:icon.check x-show="copied" x-cloak class="size-4 text-green-600" />
                            <span x-text="copied ? '{{ __('Copied') }}' : '{{ __('Copy') }}'"></span>
                        </span>
                    </flux:button>
                </div>

                <div class="flex justify-center">
                    <flux:button variant="primary" wire:click="$set('generatedToken', ''); $set('showTokenModal', false)">
                        {{ __('I have copied the token') }}
                    </flux:button>
                </div>
            @else
                <div>
                    <flux:heading size="lg">{{ __('Generate Lab Access Token') }}</flux:heading>
                    <flux:subheading>{{ __('Identify this server with a unique label (e.g., Lab 1, Annex Server).') }}
                    </flux:subheading>
                </div>

                <flux:input label="{{ __('Server Label') }}" wire:model="tokenName"
                    placeholder="{{ __('e.g. Main Lab Server') }}" />

                <div class="flex gap-2 justify-end pt-4">
                    <flux:button wire:click="showTokenModal = false">{{ __('Cancel') }}</flux:button>
                    <flux:button variant="primary" wire:click="generateToken">{{ __('Generate Token') }}</flux:button>
                </div>
            @endif
        </div>
    </flux:modal>

    {{-- Regenerate Token Confirmation Modal --}}
    <flux:modal wire:model="showRegenerateModal" class="w-full max-w-md sm:max-w-lg">
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-start gap-4 text-center sm:text-left">
                <div
                    class="size-12 rounded-2xl bg-amber-50 dark:bg-amber-900/30 text-amber-600 flex items-center justify-center mx-auto sm:mx-0 flex-shrink-0">
                    <flux:icon icon="arrow-path" class="size-6" />
                </div>
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('Regenerate Access Token?') }}</flux:heading>
                    <flux:subheading>
                        {{ __('Regenerate this access token? The previous token will stop working immediately.') }}
                    </flux:subheading>
                    @if($regeneratingTokenLabel !== '')
                        <div class="pt-1">
                            <flux:badge color="zinc" variant="outline">{{ $regeneratingTokenLabel }}</flux:badge>
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-4 border-t border-zinc-100 dark:border-zinc-800">
                <flux:button class="w-full sm:w-auto" wire:click="$set('showRegenerateModal', false)">
                    {{ __('Cancel') }}
                </flux:button>
                <flux:button class="w-full sm:w-auto" variant="danger" wire:click="regenerateToken">
                    {{ __('Regenerate Token') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>