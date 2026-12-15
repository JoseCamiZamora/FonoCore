<a
    {{ $attributes->merge(['class' => 'underline text-sm underline-offset-2 text-accent-content']) }}
    wire:navigate
>
    {{ $slot }}
</a>
