@props(['maxBytes', 'label' => 'Anexar vídeo', 'disabled' => false, 'required' => false])

@php($limit = $maxBytes >= 1073741824 ? number_format($maxBytes / 1073741824, 1, ',', '.').' GiB' : number_format($maxBytes / 1048576, 1, ',', '.').' MiB')

<label {{ $attributes }}>
    {{ $label }}
    <input type="file" data-video-file accept="video/mp4,video/x-matroska,video/matroska,.mp4,.mkv" @disabled($disabled) @required($required)>
    @if ($disabled)
        {{ $slot }}
    @else
        <small>MP4 ou MKV, até {{ $limit }}.</small>
    @endif
</label>
