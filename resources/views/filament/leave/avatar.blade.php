{{-- An employee's profile picture, or their initials when there is none. --}}
@php
    $avatarName = $employee->getTranslation('full_name', 'en');
    $avatarInitials = str($avatarName)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('');
    $avatarSize = $size ?? 'size-12 text-base';
    $avatarTone = ($onDark ?? false)
        ? 'bg-white/20 text-white ring-white/40'
        : 'bg-primary-500/15 text-primary-700 ring-white dark:text-primary-300 dark:ring-gray-900';
@endphp
@if ($employee->getFilamentAvatarUrl())
    <img src="{{ $employee->getFilamentAvatarUrl() }}" alt="{{ $avatarName }}" class="{{ $avatarSize }} shrink-0 rounded-full object-cover ring-2 ring-white dark:ring-gray-900" />
@else
    <span class="{{ $avatarSize }} flex shrink-0 items-center justify-center rounded-full font-semibold ring-2 {{ $avatarTone }}">{{ $avatarInitials }}</span>
@endif
