@props(['user', 'preset' => null])
@php
    $avatar = $preset ?? $user->avatar;
    $illustrated = isset(\App\Models\User::AVATARS[$avatar ?? '']);
@endphp
<span {{ $attributes->class(['profile-avatar', 'profile-avatar-illustrated' => $illustrated, 'profile-avatar-'.$avatar => $illustrated]) }} aria-hidden="true">@unless ($illustrated){{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}@endunless</span>
