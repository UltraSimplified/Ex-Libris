<time class="gop-day" datetime="{{ $event['next_on']->toDateString() }}">
    <span class="gop-day-name">{{ $event['next_on']->format('D') }}</span>
    <span class="gop-day-number">{{ $event['next_on']->format('j') }}</span>
</time>
<article class="gop-entry">
    @if ($settings->showImages && $event['image'])
        <a class="gop-entry-image" href="{{ $event['page'] }}" rel="noopener" tabindex="-1" aria-hidden="true">
            <img src="{{ $event['image'] }}" alt="" width="548" height="462" loading="lazy">
        </a>
    @endif
    <div class="gop-entry-body">
        <p class="gop-when">{{ $event['when'] }}@if ($event['time']) · {{ $event['time'] }}@endif</p>
        <h4 class="gop-title"><a href="{{ $event['page'] }}" rel="noopener">{{ $event['title'] }}</a></h4>
        @if ($event['dates_note'])
            <p class="gop-meta">{{ $event['dates_note'] }}</p>
        @endif
        @if ($settings->showVenue && $widget->spansVenues() && $event['venue_name'])
            <p class="gop-where"><strong>{{ $event['venue_name'] }}</strong> {{ $event['venue_address'] }}</p>
        @endif
        @if ($event['category'])
            <p class="gop-category">{{ $event['category'] }}</p>
        @endif
        @if ($event['summary'])
            <p class="gop-summary">{{ $event['summary'] }}</p>
        @endif
        <div class="gop-entry-foot">
            @if ($settings->showPrice && $event['price'])
                <span class="gop-price">{{ $event['price'] }}</span>
            @endif
            @include('embed.partials.button')
        </div>
    </div>
</article>
