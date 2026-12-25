@props([
    'rating' => null,
    'count' => 0,
    'size' => 'text-[10px]',
])

@php
    $count = (int) $count;
    $rating = $count > 0 ? max(0, min(5, (float) $rating)) : 0;
    $fullStars = (int) floor($rating);
    $fraction = $rating - $fullStars;
    $halfStar = $fraction >= 0.25 && $fraction < 0.75;
    $roundedFullStars = $fraction >= 0.75 ? $fullStars + 1 : $fullStars;
@endphp

<span
    class="inline-flex items-center gap-0.5"
    role="img"
    aria-label="{{ $count > 0 ? number_format($rating, 1).' out of 5 from '.$count.' '.($count === 1 ? 'review' : 'reviews').', may include receipt-checked reviews' : 'No reviews' }}"
    data-review-stars="5"
    data-filled-stars="{{ $count > 0 ? $roundedFullStars + ($halfStar ? 1 : 0) : 0 }}"
>
    @for ($star = 1; $star <= 5; $star++)
        @if ($count > 0 && ($star <= $fullStars || ($star === $fullStars + 1 && $fraction >= 0.75)))
            <i class="fa-solid fa-star {{ $size }} text-amber-500" aria-hidden="true"></i>
        @elseif ($count > 0 && $star === $fullStars + 1 && $halfStar)
            <i class="fa-solid fa-star-half-stroke {{ $size }} text-amber-500" aria-hidden="true"></i>
        @else
            <i class="fa-regular fa-star {{ $size }} text-amber-300" aria-hidden="true"></i>
        @endif
    @endfor
</span>
