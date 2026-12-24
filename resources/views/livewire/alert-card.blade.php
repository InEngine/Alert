@php
    $hasLink = ($alert['link'] ?? '') !== '';
@endphp
<div wire:key="alert-{{ $alert['id'] }}" @class(['alert-card', 'alert-card--linked' => $hasLink])>
    @if (! empty($alert['icon'] ?? ''))
        <span class="alert-card__icon">{!! $alert['icon'] !!}</span>
    @endif
    <div class="alert-card__main">
        <p class="alert-card__title">{{ $alert['title'] }}</p>
        @if ($alert['body'] !== '')
            <p class="alert-card__body">{{ $alert['body'] }}</p>
        @endif
        @if (! empty($alert['created_at']))
            <p class="alert-card__time">{{ $alert['created_at'] }}</p>
        @endif
    </div>
    @if ($hasLink)
        <a href="{{ $alert['link'] }}"
           wire:click.prevent="markAlertAsReadAndFollow(@js($alert['id']))"
           class="alert-card__overlay"
           aria-label="{{ $alert['title'] }}"></a>
    @endif
    <button
        type="button"
        wire:click.stop="markAlertAsRead(@js($alert['id']))"
        class="alert-card__dismiss"
        aria-label="{{ __('Mark as read') }}"
        title="{{ __('Mark as read') }}"
    >
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="alert-card__dismiss-icon" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
        </svg>
    </button>
</div>
