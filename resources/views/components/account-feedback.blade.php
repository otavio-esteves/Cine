@props(['message'])

<div class="account-feedback" role="status" tabindex="-1" data-account-feedback>
    <x-icon name="check" />
    <span>{{ $message }}</span>
</div>
