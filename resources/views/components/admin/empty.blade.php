@props(['icon' => 'inbox', 'text'])
<div class="empty">
    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
    <p>{{ $text }}</p>
    {{ $slot }}
</div>
