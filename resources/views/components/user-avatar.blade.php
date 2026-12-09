@props([
    'user' => null,
    'size' => 'w-8 h-8',
    'bg' => 'bg-[#74826B]',
    'textSize' => 'text-xs',
    'border' => '',
])

@php
    $name = trim((string) ($user?->name ?? 'User'));
    $initial = strtoupper(substr($name !== '' ? $name : 'U', 0, 1));
    $avatarUrl = trim((string) ($user?->avatar ?? ''));
    $hasSafeAvatar = $avatarUrl !== '' && ! preg_match('/^\s*(javascript|data|vbscript):/i', $avatarUrl);
@endphp

<div {{ $attributes->merge(['class' => "{$size} rounded-full {$bg} text-white flex items-center justify-center {$textSize} font-bold overflow-hidden shrink-0 {$border}"]) }}>
    @if($hasSafeAvatar)
        <img
            src="{{ $avatarUrl }}"
            alt="{{ $name }}"
            referrerpolicy="no-referrer"
            class="w-full h-full object-cover"
            onerror="this.style.display='none'; if (this.nextElementSibling) { this.nextElementSibling.style.display='flex'; }"
        />
        <span style="display: none;" class="w-full h-full items-center justify-center">{{ $initial }}</span>
    @else
        <span>{{ $initial }}</span>
    @endif
</div>
