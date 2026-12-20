{{-- Background marks: the stack's logos and a few shapes drifting at the edges, clear of the text.
     [kind, position, size px, float s, spin s, pointer depth px, shown on phones] --}}
@php
    $floaters = [
        ['react', 'left:7%;top:20%', 48, 9, 36, 26, true],
        ['laravel', 'right:9%;top:16%', 40, 11, 44, 18, true],
        ['ring', 'left:16%;top:9%', 74, 13, 60, 10, false],
        ['flutter', 'left:5%;top:60%', 36, 10, 40, 30, false],
        ['code', 'right:7%;top:42%', 40, 12, 0, 22, false],
        ['php', 'right:11%;bottom:16%', 54, 10, 50, 28, true],
        ['square', 'left:13%;bottom:13%', 30, 8, 24, 16, true],
        ['plus', 'right:22%;top:9%', 28, 9, 30, 12, false],
        ['git', 'left:36%;bottom:4%', 30, 12, 34, 14, false],
        ['firebase', 'right:28%;bottom:7%', 32, 10, 38, 20, false],
        ['braces', 'left:3%;top:36%', 36, 11, 0, 18, false],
        ['dart', 'right:9%;top:74%', 30, 9, 42, 24, false],
    ];
    $text = ['code' => '</>', 'braces' => '{ }', 'plus' => '+'];
@endphp
<div class="floaters" aria-hidden="true">
  @foreach ($floaters as [$kind, $pos, $size, $float, $spin, $depth, $phone])
    <span class="fl @unless ($phone) fl--wide @endunless" style="{{ $pos }};--s:{{ $size }}px;--fd:{{ $float }}s;--sd:{{ $spin ?: 1 }}s" data-depth="{{ $depth }}">
      @if (isset($text[$kind]))<i class="fl-text @if ($kind !== 'plus') fl-still @endif">{{ $text[$kind] }}</i>
      @elseif (in_array($kind, ['ring', 'square']))<i class="fl-{{ $kind }}"></i>
      @else<i class="fl-icon" style="--icon:url('{{ asset("media/icons/{$kind}.svg") }}')"></i>
      @endif
    </span>
  @endforeach
</div>
