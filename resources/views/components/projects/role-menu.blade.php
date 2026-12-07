@props(['current', 'roles', 'action', 'id'])

{{-- The role of a member or an invitation; the slot holds the actions after the roles. --}}
<flux:dropdown position="bottom" align="end">
    <flux:button size="sm" variant="ghost" icon:trailing="chevron-down" class="shrink-0">{{ $current->label() }}</flux:button>
    <flux:menu>
        @foreach ($roles as $option)
            <flux:menu.item wire:click="{{ $action }}({{ $id }}, '{{ $option->value }}')" :disabled="$option === $current">
                <div>
                    <div>{{ $option->label() }}</div>
                    <div class="text-xs text-zinc-500">{{ $option->description() }}</div>
                </div>
            </flux:menu.item>
        @endforeach
        <flux:menu.separator />
        {{ $slot }}
    </flux:menu>
</flux:dropdown>
