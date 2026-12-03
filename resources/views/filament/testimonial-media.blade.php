<div style="display:flex;flex-wrap:wrap;gap:12px;">
    @forelse ($media as $item)
        @if ($item->type === 'video')
            <video src="{{ route('admin.testimonial-media', $item) }}" controls preload="metadata" style="width:260px;border-radius:8px;"></video>
        @else
            <a href="{{ route('admin.testimonial-media', $item) }}" target="_blank" rel="noopener">
                <img src="{{ route('admin.testimonial-media', $item) }}" alt="Foto ulasan" style="width:200px;border-radius:8px;">
            </a>
        @endif
    @empty
        <p>Tidak ada foto atau video.</p>
    @endforelse
</div>
