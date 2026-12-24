<div class="alert-dropdown">
    <div class="alert-dropdown__header">
        <p class="alert-dropdown__title">Alerts</p>
        @if ($unreadCount > 0)
            <button type="button" wire:click="markAllAsRead" class="alert-dropdown__mark-all">Mark all as read</button>
        @endif
    </div>
    <div class="alert-dropdown__list">
        @forelse ($unreadAlerts as $alert)
            @include('alert::livewire.alert-card', ['alert' => $alert])
        @empty
            <p class="alert-dropdown__empty">No unread alerts.</p>
        @endforelse
    </div>
    <a href="{{ $viewAllAlertsUrl }}" class="alert-dropdown__view-all">View all alerts</a>
</div>
